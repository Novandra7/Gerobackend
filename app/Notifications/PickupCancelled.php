<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\DatabaseMessage;
use App\Models\PickupSchedule;

class PickupCancelled extends Notification implements ShouldQueue
{
    use Queueable;

    protected $schedule;
    protected $reason;

    /**
     * Create a new notification instance.
     */
    public function __construct(PickupSchedule $schedule, string $reason)
    {
        $this->schedule = $schedule;
        $this->reason = $reason;
    }

    /**
     * Get the notification's delivery channels.
     */
    public function via($notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray($notifiable): array
    {
        return [
            'type' => 'pickup_status',
            'action' => 'pickup_cancelled',
            'title' => 'Jadwal Dibatalkan',
            'message' => "Mitra membatalkan jadwal pengambilan. Alasan: {$this->reason}",
            'data' => [
                'schedule_id' => $this->schedule->id,
                'schedule_status' => 'pending',
                'cancellation_reason' => $this->reason,
                'cancelled_at' => now()->toISOString(),
            ],
            'action_url' => "/activity",
            'icon' => 'ic_notification.png',
            'is_read' => false,
            'created_at' => now()->toISOString(),
        ];
    }
}
