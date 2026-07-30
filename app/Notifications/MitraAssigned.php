<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\DatabaseMessage;
use App\Models\PickupSchedule;
use App\Models\User;

class MitraAssigned extends Notification implements ShouldQueue
{
    use Queueable;

    protected $schedule;
    protected $mitra;

    /**
     * Create a new notification instance.
     */
    public function __construct(PickupSchedule $schedule, User $mitra)
    {
        $this->schedule = $schedule;
        $this->mitra = $mitra;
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
            'action' => 'mitra_assigned',
            'title' => 'Mitra Menerima Jadwal Anda!',
            'message' => "Mitra {$this->mitra->name} menerima jadwal pengambilan Anda.",
            'data' => [
                'schedule_id' => $this->schedule->id,
                'schedule_status' => 'assigned',
                'mitra' => [
                    'id' => $this->mitra->id,
                    'name' => $this->mitra->name,
                    'phone' => $this->mitra->phone ?? 'N/A',
                    'vehicle_type' => $this->mitra->mitraProfile?->vehicle_type ?? 'N/A',
                    'vehicle_plate' => $this->mitra->mitraProfile?->vehicle_plate ?? 'N/A',
                ],
                'scheduled_pickup_at' => $this->schedule->scheduled_pickup_at?->toISOString(),
            ],
            'action_url' => "/activity/schedule/{$this->schedule->id}",
            'icon' => 'ic_truck.png',
            'is_read' => false,
            'created_at' => now()->toISOString(),
        ];
    }
}
