<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\DatabaseMessage;
use App\Models\PickupSchedule;

class PickupCompleted extends Notification implements ShouldQueue
{
    use Queueable;

    protected $schedule;
    protected $points;

    /**
     * Create a new notification instance.
     */
    public function __construct(PickupSchedule $schedule, int $points)
    {
        $this->schedule = $schedule;
        $this->points = $points;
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
            'action' => 'pickup_completed',
            'title' => 'Pengambilan Selesai!',
            'message' => "Pengambilan sampah selesai. Anda mendapat +{$this->points} poin!",
            'data' => [
                'schedule_id' => $this->schedule->id,
                'schedule_status' => 'completed',
                'total_weight' => $this->schedule->total_weight,
                'actual_weights' => $this->schedule->actual_weights,
                'points_earned' => $this->points,
                'pickup_photos' => $this->schedule->pickup_photos,
                'completed_at' => $this->schedule->completed_at?->toISOString(),
            ],
            'action_url' => "/activity/schedule/{$this->schedule->id}",
            'icon' => 'ic_check.png',
            'is_read' => false,
            'created_at' => now()->toISOString(),
        ];
    }
}
