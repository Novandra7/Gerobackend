<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\TrackingController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\RatingController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\BalanceController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\PickupChatController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\FeedbackController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\SubscriptionPlanController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ChangelogController;
use App\Http\Controllers\Api\Mitra\MitraTrackingController;
use App\Http\Controllers\Api\User\UserAddressController;
use App\Http\Controllers\Api\WasteScheduleController;

/**
 * @OA\Get(
 *     path="/api/health",
 *     summary="Health check endpoint",
 *     tags={"Health"},
 *     @OA\Response(
 *         response=200,
 *         description="Service is healthy",
 *         @OA\JsonContent(
 *             @OA\Property(property="status", type="string", example="ok")
 *         )
 *     )
 * )
 */
Route::get('/health', fn() => response()->json(['status' => 'ok']));
Route::get('/ping', fn() => response()->json([
	'status' => 'ok',
	'message' => 'Gerobaks API is running',
	'timestamp' => now()->toDateTimeString(),
	'environment' => config('app.env')
]));

// Public auth endpoints
Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register']);

// Email validation endpoint (with rate limiting)
Route::middleware('throttle:10,1')->get('/check-email', [AuthController::class, 'checkEmail']);

// Public settings
Route::get('/settings', [SettingsController::class, 'index']);

// Public subscription plans (anyone can view plans)
Route::get('/subscription-plans', [SubscriptionPlanController::class, 'index']);

// Changelog endpoints (public untuk Swagger UI)
Route::get('/changelog', [ChangelogController::class, 'index']);
Route::get('/changelog/stats', [ChangelogController::class, 'stats']);
Route::get('/settings/api-config', [SettingsController::class, 'apiConfig']);

// Authenticated user info & logout
Route::middleware('auth:sanctum')->group(function () {
	Route::get('/auth/me', [AuthController::class, 'me']);
	Route::post('/auth/logout', [AuthController::class, 'logout']);

	// User profile management
	Route::post('/user/update-profile', [UserController::class, 'updateProfile']);
	Route::post('/user/change-password', [UserController::class, 'changePassword']);
	Route::post('/user/upload-profile-image', [UserController::class, 'uploadProfileImage']);

	// User GPS Management
	Route::post('/user/update-gps', [\App\Http\Controllers\API\UserGPSController::class, 'updateGPS']);
	Route::get('/user/get-gps', [\App\Http\Controllers\API\UserGPSController::class, 'getGPS']);

	// User Address Management (CRUD)
	Route::get('/user/addresses', [UserAddressController::class, 'index']);
	Route::post('/user/addresses', [UserAddressController::class, 'store']);
	Route::get('/user/addresses/{id}', [UserAddressController::class, 'show']);
	Route::patch('/user/addresses/{id}', [UserAddressController::class, 'update']);
	Route::delete('/user/addresses/{id}', [UserAddressController::class, 'destroy']);
	Route::post('/user/addresses/{id}/set-default', [UserAddressController::class, 'setDefault']);

	// GPS Tracking - moved to /user/tracking prefix (see line 205-211)

	// Changelog cache management (authenticated only)
	Route::post('/changelog/clear-cache', [ChangelogController::class, 'clearCache']);
});

// Schedules (read public / write requires authentication)
Route::get('/schedules', [ScheduleController::class, 'index']);
Route::get('/schedules/{id}', [ScheduleController::class, 'show']);

// Authenticated schedule operations
Route::middleware(['auth:sanctum'])->group(function () {
	// All authenticated users can create, update (own), and cancel schedules
	Route::post('/schedules', [ScheduleController::class, 'store']);
	Route::post('/schedules/mobile', [ScheduleController::class, 'storeMobileFormat']);
	Route::put('/schedules/{id}', [ScheduleController::class, 'update']);
	Route::patch('/schedules/{id}', [ScheduleController::class, 'update']);
	Route::post('/schedules/{id}/cancel', [ScheduleController::class, 'cancel']);

	// Mitra/Admin only operations
	Route::middleware(['role:mitra,admin'])->group(function () {
		Route::delete('/schedules/{id}', [ScheduleController::class, 'destroy']);
		Route::post('/schedules/{id}/complete', [ScheduleController::class, 'complete']);
	});

	// Waste Schedules (Activity & History)
	Route::prefix('waste-schedules')->group(function () {
		Route::get('/', [WasteScheduleController::class, 'index']);           // Get user's schedules
		Route::get('/{id}', [WasteScheduleController::class, 'show']);        // Get schedule detail
		Route::post('/', [WasteScheduleController::class, 'store']);          // Create new schedule
		Route::post('/{id}/cancel', [WasteScheduleController::class, 'cancel']); // Cancel schedule
	});
});

// Tracking (write requires mitra)
Route::get('/tracking', [TrackingController::class, 'index']);
Route::get('/tracking/{id}', [TrackingController::class, 'show']);
Route::get('/tracking/schedule/{scheduleId}', [TrackingController::class, 'historyBySchedule']);
Route::middleware(['auth:sanctum', 'role:mitra,admin'])->group(function () {
	Route::post('/tracking', [TrackingController::class, 'store']);
	Route::put('/tracking/{id}', [TrackingController::class, 'update']);
	Route::patch('/tracking/{id}', [TrackingController::class, 'update']);
	Route::delete('/tracking/{id}', [TrackingController::class, 'destroy'])->middleware('role:admin');
});

// Services (public list, modifications restricted)
Route::get('/services', [ServiceController::class, 'index']);
Route::get('/services/{id}', [ServiceController::class, 'show']);
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
	Route::post('/services', [ServiceController::class, 'store']);
	Route::put('/services/{id}', [ServiceController::class, 'update']);
	Route::patch('/services/{id}', [ServiceController::class, 'update']);
	Route::delete('/services/{id}', [ServiceController::class, 'destroy']);
});

// Mitra Pickup System
use App\Http\Controllers\Api\Mitra\MitraPickupController;
use App\Http\Controllers\Api\Mitra\LocationController as MitraLocationController;
use App\Http\Controllers\Api\PickupScheduleController;
use App\Http\Controllers\Api\User\FcmTokenController;
use App\Http\Controllers\Api\User\NotificationController as UserNotificationController;
use App\Http\Controllers\Api\User\TrackingController as UserTrackingController;

Route::middleware(['auth:sanctum', 'role:mitra'])->prefix('mitra')->group(function () {
	// ✅ STATISTICS FOR MITRA DASHBOARD
	Route::get('/statistics', [\App\Http\Controllers\Api\Mitra\StatisticsController::class, 'getStatistics']);
	Route::get('/statistics/debug', [\App\Http\Controllers\Api\Mitra\StatisticsController::class, 'getStatisticsDebug']);

	// ✅ GPS LOCATION TRACKING (NEW)
	Route::post('/update-location', [MitraLocationController::class, 'updateLocation']);
	Route::get('/my-location', [MitraLocationController::class, 'getMyLocation']);

	// ✅ GPS TRACKING WITH TRACKING_LOGS TABLE
	Route::post('/tracking/update', [MitraTrackingController::class, 'updateLocationNew']);
	Route::get('/tracking/history/{schedule_id}', [MitraTrackingController::class, 'getTrackingHistory']);

	Route::prefix('pickup-schedules')->group(function () {
		Route::get('/available', [MitraPickupController::class, 'availableSchedules']);
		Route::get('/my-active', [MitraPickupController::class, 'myActiveSchedules']);
		Route::get('/history', [MitraPickupController::class, 'history']);
		Route::get('/{id}', [MitraPickupController::class, 'showSchedule']);

		Route::post('/{id}/accept', [MitraPickupController::class, 'acceptSchedule']);
		Route::post('/{id}/release', [MitraPickupController::class, 'releaseSchedule']);
		Route::post('/{id}/start-journey', [MitraPickupController::class, 'startJourney']);
		Route::post('/{id}/arrive', [MitraPickupController::class, 'arrive']);
		Route::post('/{id}/complete', [MitraPickupController::class, 'completePickup']);
		Route::post('/{id}/cancel', [MitraPickupController::class, 'cancelSchedule']);
	});

	// ✅ TRACKING ROUTES FOR MITRA
	Route::prefix('tracking')->group(function () {
		Route::post('/update-location', [MitraTrackingController::class, 'updateLocation']);
		Route::post('/stop', [MitraTrackingController::class, 'stopTracking']);
	});
});

// User routes (FCM tokens and notifications)
Route::middleware(['auth:sanctum'])->prefix('user')->group(function () {
	// FCM Token Management
	Route::post('/fcm-token', [FcmTokenController::class, 'store']);
	Route::delete('/fcm-token', [FcmTokenController::class, 'destroy']);
	Route::get('/fcm-tokens', [FcmTokenController::class, 'index']);

	// User Notifications (different from general notifications)
	Route::get('/notifications', [UserNotificationController::class, 'index']);
	Route::get('/notifications/unread-count', [UserNotificationController::class, 'unreadCount']);
	Route::put('/notifications/{id}/read', [UserNotificationController::class, 'markAsRead']);
	Route::post('/notifications/mark-all-read', [UserNotificationController::class, 'markAllAsRead']);
	Route::delete('/notifications/{id}', [UserNotificationController::class, 'destroy']);

	// Pickup Schedules for Polling (Frontend polls every 30 seconds)
	Route::get('/pickup-schedules', [PickupScheduleController::class, 'index']);
	Route::get('/pickup-schedules/{id}', [PickupScheduleController::class, 'show']);

	// ✅ REAL-TIME GPS TRACKING (NEW) - Polling every 5-10 seconds
	Route::middleware('throttle:60,1')->prefix('tracking')->group(function () {
		Route::get('/{scheduleId}', [UserTrackingController::class, 'show']);
		Route::get('/{scheduleId}/history', [UserTrackingController::class, 'history']);
	});
});

// Orders (creation by end_user, assign/update by mitra)
Route::middleware(['auth:sanctum'])->group(function () {
	Route::get('/orders', [OrderController::class, 'index']);
	Route::get('/orders/{id}', [OrderController::class, 'show']);
	Route::post('/orders', [OrderController::class, 'store'])->middleware('role:end_user');
	Route::put('/orders/{id}', [OrderController::class, 'update'])->middleware('role:end_user,mitra,admin');
	Route::patch('/orders/{id}', [OrderController::class, 'update'])->middleware('role:end_user,mitra,admin');
	Route::delete('/orders/{id}', [OrderController::class, 'destroy'])->middleware('role:end_user,admin');
	Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel'])->middleware('role:end_user');
	Route::patch('/orders/{id}/assign', [OrderController::class, 'assign'])->middleware('role:mitra');
	Route::patch('/orders/{id}/status', [OrderController::class, 'updateStatus'])->middleware('role:mitra,admin');
});

// Payments (auth required)
Route::middleware(['auth:sanctum'])->group(function () {
	Route::get('/payments', [PaymentController::class, 'index']);
	Route::get('/payments/{id}', [PaymentController::class, 'show']);
	Route::post('/payments', [PaymentController::class, 'store']);
	Route::put('/payments/{id}', [PaymentController::class, 'update']);
	Route::patch('/payments/{id}', [PaymentController::class, 'update']);
	Route::delete('/payments/{id}', [PaymentController::class, 'destroy'])->middleware('role:admin');
	Route::post('/payments/{id}/mark-paid', [PaymentController::class, 'markPaid']);
});

// Ratings (public read; create must be authenticated end_user)
Route::get('/ratings', [RatingController::class, 'index']);
Route::get('/ratings/{id}', [RatingController::class, 'show']);
Route::middleware(['auth:sanctum', 'role:end_user'])->group(function () {
	Route::post('/ratings', [RatingController::class, 'store']);
	Route::put('/ratings/{id}', [RatingController::class, 'update']);
	Route::patch('/ratings/{id}', [RatingController::class, 'update']);
	Route::delete('/ratings/{id}', [RatingController::class, 'destroy']);
});

// Pickup Schedules (Jadwal Penjemputan)
Route::middleware(['auth:sanctum'])->group(function () {
	// End user: CRUD jadwal
	Route::get('/pickup-schedules', [PickupScheduleController::class, 'index']);
	Route::get('/pickup-schedules/{id}', [PickupScheduleController::class, 'show']);
	Route::post('/pickup-schedules', [PickupScheduleController::class, 'store'])->middleware('role:end_user');
	Route::put('/pickup-schedules/{id}', [PickupScheduleController::class, 'update'])->middleware('role:end_user');
	Route::delete('/pickup-schedules/{id}', [PickupScheduleController::class, 'destroy']);

	// Mitra: Terima dan proses jadwal
	Route::post('/pickup-schedules/{id}/assign', [PickupScheduleController::class, 'assign'])->middleware('role:mitra,admin');
	Route::post('/pickup-schedules/{id}/start', [PickupScheduleController::class, 'start'])->middleware('role:mitra');
	Route::post('/pickup-schedules/{id}/pickup', [PickupScheduleController::class, 'pickup'])->middleware('role:mitra');
	Route::post('/pickup-schedules/{id}/complete', [PickupScheduleController::class, 'complete'])->middleware('role:mitra');
});

// Notifications (auth required)
Route::middleware(['auth:sanctum'])->group(function () {
	// Get notifications list with filters
	Route::get('/notifications', [NotificationController::class, 'index']);

	// Get unread count
	Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);

	// Mark as read
	Route::post('/notifications/{id}/mark-read', [NotificationController::class, 'markAsRead']);

	// Mark all as read
	Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead']);

	// Delete notification
	Route::delete('/notifications/{id}', [NotificationController::class, 'destroy']);

	// Clear all read notifications
	Route::delete('/notifications/clear-read', [NotificationController::class, 'clearRead']);
});

// Balance (auth)
Route::middleware(['auth:sanctum'])->group(function () {
	// Main balance endpoint
	Route::get('/balance', [BalanceController::class, 'index']);
	Route::get('/balance/ledger', [BalanceController::class, 'ledger']);
	Route::get('/balance/summary', [BalanceController::class, 'summary']);
	Route::post('/balance/topup', [BalanceController::class, 'topup']);
	Route::post('/balance/withdraw', [BalanceController::class, 'withdraw']);
});

// Chat (auth)
Route::middleware(['auth:sanctum'])->group(function () {
	// Conversations endpoint (alias for chats)
	Route::get('/chat/conversations', [ChatController::class, 'index']);
	Route::get('/chats', [ChatController::class, 'index']);
	Route::get('/chats/{id}', [ChatController::class, 'show']);
	Route::post('/chats', [ChatController::class, 'store']);
	Route::put('/chats/{id}', [ChatController::class, 'update']);
	Route::patch('/chats/{id}', [ChatController::class, 'update']);
	Route::delete('/chats/{id}', [ChatController::class, 'destroy']);

	// Pickup chat (room per pickup_schedule)
	Route::get('/chat/rooms/{pickupScheduleId}', [PickupChatController::class, 'roomByPickupSchedule']);
	Route::get('/chat/rooms/{roomId}/messages', [PickupChatController::class, 'messages']);
	Route::post('/chat/rooms/{roomId}/messages', [PickupChatController::class, 'sendMessage']);
	Route::patch('/chat/rooms/{roomId}/read', [PickupChatController::class, 'markRead']);
	Route::patch('/chat/messages/{messageId}/status', [PickupChatController::class, 'updateMessageStatus']);
});

// Feedback (auth required)
Route::middleware(['auth:sanctum'])->group(function () {
	// Support both singular and plural
	Route::get('/feedbacks', [FeedbackController::class, 'index']);
	Route::get('/feedback', [FeedbackController::class, 'index']);
	Route::get('/feedbacks/{id}', [FeedbackController::class, 'show']);
	Route::get('/feedback/{id}', [FeedbackController::class, 'show']);
	Route::post('/feedbacks', [FeedbackController::class, 'store']);
	Route::post('/feedback', [FeedbackController::class, 'store']);
	Route::put('/feedback/{id}', [FeedbackController::class, 'update']);
	Route::patch('/feedback/{id}', [FeedbackController::class, 'update']);
	Route::delete('/feedback/{id}', [FeedbackController::class, 'destroy']);
});

// Subscription routes (auth required)
Route::middleware(['auth:sanctum'])->group(function () {
	// Subscription Plans (public can view)
	Route::get('/subscription/plans', [SubscriptionPlanController::class, 'index']);
	Route::get('/subscription/plans/{plan}', [SubscriptionPlanController::class, 'show']);
	Route::post('/subscription/plans', [SubscriptionPlanController::class, 'store'])->middleware('role:admin');
	Route::put('/subscription/plans/{plan}', [SubscriptionPlanController::class, 'update'])->middleware('role:admin');
	Route::patch('/subscription/plans/{plan}', [SubscriptionPlanController::class, 'update'])->middleware('role:admin');
	Route::delete('/subscription/plans/{plan}', [SubscriptionPlanController::class, 'destroy'])->middleware('role:admin');

	// User Subscriptions
	Route::get('/subscriptions', [SubscriptionController::class, 'index']); // Get all user subscriptions
	Route::get('/subscriptions/{id}', [SubscriptionController::class, 'show']); // Get specific subscription
	Route::get('/subscription/current', [SubscriptionController::class, 'getCurrentSubscription']); // Get current active subscription
	Route::post('/subscriptions', [SubscriptionController::class, 'store']); // Create new subscription
	Route::put('/subscriptions/{id}', [SubscriptionController::class, 'update']); // Update subscription
	Route::patch('/subscriptions/{id}', [SubscriptionController::class, 'update']); // Update subscription (partial)
	Route::post('/subscriptions/{id}/activate', [SubscriptionController::class, 'activate']); // Activate subscription
	Route::post('/subscriptions/{id}/cancel', [SubscriptionController::class, 'cancel']); // Cancel subscription
	Route::delete('/subscriptions/{id}', [SubscriptionController::class, 'destroy'])->middleware('role:admin'); // Delete subscription (admin only)
});

// Dashboard summaries (auth + role scope)
Route::middleware(['auth:sanctum'])->group(function () {
	// General dashboard endpoint
	Route::get('/dashboard', [DashboardController::class, 'index']);
	Route::get('/dashboard/mitra/{id}', [DashboardController::class, 'mitra'])->middleware('role:mitra,admin');
	Route::get('/dashboard/user/{id}', [DashboardController::class, 'user'])->middleware('role:end_user,admin');
});

// Reports (auth required)
Route::middleware(['auth:sanctum'])->group(function () {
	Route::get('/reports', [ReportController::class, 'index']);
	Route::get('/reports/{id}', [ReportController::class, 'show']);
	Route::post('/reports', [ReportController::class, 'store']);
	Route::put('/reports/{id}', [ReportController::class, 'update'])->middleware('role:admin');
	Route::patch('/reports/{id}', [ReportController::class, 'update'])->middleware('role:admin');
	Route::delete('/reports/{id}', [ReportController::class, 'destroy'])->middleware('role:admin');
});

// Admin endpoints (admin only)
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
	// User management (simplified)
	Route::get('/users', [UserController::class, 'index']);

	Route::get('/admin/stats', [AdminController::class, 'getStatistics']);

	// Users management
	Route::get('/admin/users', [AdminController::class, 'getUsers']);
	Route::get('/admin/users/{id}', [AdminController::class, 'getUser']);
	Route::post('/admin/users', [AdminController::class, 'createUser']);
	Route::put('/admin/users/{id}', [AdminController::class, 'updateUser']);
	Route::patch('/admin/users/{id}', [AdminController::class, 'updateUser']);
	Route::delete('/admin/users/{id}', [AdminController::class, 'deleteUser']);

	// Logs and system
	Route::get('/admin/logs', [AdminController::class, 'getLogs']);
	Route::delete('/admin/logs', [AdminController::class, 'clearLogs']);
	Route::get('/admin/export', [AdminController::class, 'exportData']);
	Route::post('/admin/notifications', [AdminController::class, 'sendNotification']);
	Route::get('/admin/health', [AdminController::class, 'getSystemHealth']);
});

// Admin settings
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
	Route::get('/settings/admin', [SettingsController::class, 'admin']);
	Route::put('/settings', [SettingsController::class, 'update']);
	Route::patch('/settings', [SettingsController::class, 'update']);
	Route::delete('/settings/{key}', [SettingsController::class, 'destroy']);
});
