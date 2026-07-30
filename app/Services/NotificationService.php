<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\UserFcmToken;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FirebaseNotification;
use Kreait\Firebase\Exception\MessagingException;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    protected $messaging;
    protected $firebaseAvailable = false;

    public function __construct()
    {
        try {
            $credentialsPath = config('firebase.credentials.file');
            
            // Check if Firebase credentials exist
            if (file_exists($credentialsPath)) {
                $factory = (new Factory)->withServiceAccount($credentialsPath);
                $this->messaging = $factory->createMessaging();
                $this->firebaseAvailable = true;
                Log::info('Firebase initialized successfully');
            } else {
                Log::warning('Firebase credentials file not found at: ' . $credentialsPath);
                Log::info('Notifications will be saved to database only (no push notifications)');
            }
        } catch (\Exception $e) {
            Log::error('Failed to initialize Firebase: ' . $e->getMessage());
            Log::info('Notifications will be saved to database only (no push notifications)');
            $this->firebaseAvailable = false;
        }
    }

    /**
     * Send notification to a user
     *
     * @param int $userId
     * @param string $type - 'schedule', 'points', 'announcement', etc.
     * @param string $category - 'schedule_accepted', 'schedule_completed', etc.
     * @param string $title
     * @param string $message
     * @param array $data - Additional metadata
     * @param string $priority - 'low', 'normal', 'high', 'urgent'
     * @return bool
     */
    public function sendToUser(
        int $userId,
        string $type,
        string $category,
        string $title,
        string $message,
        array $data = [],
        string $priority = 'normal'
    ): bool {
        try {
            // 1. Save notification to database
            $notification = Notification::create([
                'user_id' => $userId,
                'type' => $type,
                'category' => $category,
                'title' => $title,
                'message' => $message,
                'icon' => $this->getIcon($category),
                'priority' => $priority,
                'data' => $data,
            ]);

            Log::info("Notification saved to database", [
                'notification_id' => $notification->id,
                'user_id' => $userId,
                'category' => $category,
            ]);

            // 2. If Firebase is not available, return early
            if (!$this->firebaseAvailable) {
                Log::info('Skipping FCM push (Firebase not initialized)');
                return true;
            }

            // 3. Get active FCM tokens for this user
            $tokens = UserFcmToken::where('user_id', $userId)
                ->where('is_active', true)
                ->pluck('fcm_token')
                ->toArray();

            if (empty($tokens)) {
                Log::info('No active FCM tokens found for user', ['user_id' => $userId]);
                return true;
            }

            Log::info('Found FCM tokens', [
                'user_id' => $userId,
                'token_count' => count($tokens),
            ]);

            // 4. Send FCM push notification to each token
            $notification = FirebaseNotification::create($title, $message);
            
            $successCount = 0;
            foreach ($tokens as $token) {
                try {
                    $message = CloudMessage::withTarget('token', $token)
                        ->withNotification($notification)
                        ->withData(array_map('strval', $data)); // FCM requires string values

                    $this->messaging->send($message);
                    $successCount++;

                    // Update last_used_at
                    UserFcmToken::where('fcm_token', $token)->update([
                        'last_used_at' => now(),
                    ]);

                    Log::info('FCM notification sent successfully', ['token' => substr($token, 0, 20) . '...']);
                    
                } catch (MessagingException $e) {
                    Log::warning('Failed to send FCM notification', [
                        'token' => substr($token, 0, 20) . '...',
                        'error' => $e->getMessage(),
                    ]);

                    // If token is invalid, deactivate it
                    if ($this->isInvalidTokenError($e)) {
                        UserFcmToken::where('fcm_token', $token)->update([
                            'is_active' => false,
                        ]);
                        Log::info('Deactivated invalid FCM token');
                    }
                } catch (\Exception $e) {
                    Log::error('Unexpected error sending FCM notification', [
                        'token' => substr($token, 0, 20) . '...',
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info('FCM notification batch completed', [
                'success_count' => $successCount,
                'total_tokens' => count($tokens),
            ]);

            return true;

        } catch (\Exception $e) {
            Log::error('Failed to send notification', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return false;
        }
    }

    /**
     * Get icon based on category
     *
     * @param string $category
     * @return string
     */
    protected function getIcon(string $category): string
    {
        return match($category) {
            'schedule_accepted' => 'ic_check',
            'schedule_completed' => 'ic_check_circle',
            'schedule_cancelled' => 'ic_cancel',
            'points_earned' => 'ic_star',
            'reminder' => 'ic_bell',
            default => 'ic_notification',
        };
    }

    /**
     * Check if error is due to invalid token
     *
     * @param MessagingException $e
     * @return bool
     */
    protected function isInvalidTokenError(MessagingException $e): bool
    {
        $message = strtolower($e->getMessage());
        return str_contains($message, 'not found') ||
               str_contains($message, 'invalid') ||
               str_contains($message, 'unregistered');
    }

    /**
     * Send notification to schedule accepted
     *
     * @param int $userId
     * @param int $scheduleId
     * @param string $scheduleDay
     * @param string $pickupTime
     * @return bool
     */
    public function sendScheduleAccepted(
        int $userId,
        int $scheduleId,
        string $scheduleDay,
        string $pickupTime
    ): bool {
        return $this->sendToUser(
            userId: $userId,
            type: 'schedule',
            category: 'schedule_accepted',
            title: 'Jadwal Penjemputan Diterima! 🎉',
            message: "Mitra telah menerima jadwal penjemputan Anda pada {$scheduleDay} pukul {$pickupTime}.",
            data: [
                'schedule_id' => $scheduleId,
                'schedule_day' => $scheduleDay,
                'pickup_time' => $pickupTime,
                'action' => 'view_schedule',
            ],
            priority: 'high'
        );
    }

    /**
     * Send notification for schedule completed
     *
     * @param int $userId
     * @param int $scheduleId
     * @param float $totalWeight
     * @param int $pointsEarned
     * @param int $totalPoints
     * @return bool
     */
    public function sendScheduleCompleted(
        int $userId,
        int $scheduleId,
        float $totalWeight,
        int $pointsEarned,
        int $totalPoints
    ): bool {
        return $this->sendToUser(
            userId: $userId,
            type: 'schedule',
            category: 'schedule_completed',
            title: 'Penjemputan Selesai! ✅',
            message: "Sampah Anda telah berhasil dijemput seberat {$totalWeight} kg. Anda mendapatkan {$pointsEarned} poin! Total poin: {$totalPoints}.",
            data: [
                'schedule_id' => $scheduleId,
                'total_weight' => $totalWeight,
                'points_earned' => $pointsEarned,
                'total_points' => $totalPoints,
                'action' => 'view_history',
            ],
            priority: 'high'
        );
    }
}
