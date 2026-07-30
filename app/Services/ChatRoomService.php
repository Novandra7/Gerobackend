<?php

namespace App\Services;

use App\Models\ChatRoom;
use App\Models\PickupSchedule;
use Illuminate\Support\Facades\DB;

class ChatRoomService
{
    private const ACTIVE_PICKUP_STATUSES = ['assigned', 'on_the_way', 'arrived'];
    private const CLOSED_PICKUP_STATUSES = ['completed', 'cancelled'];

    public function syncWithPickupSchedule(PickupSchedule $schedule): ?ChatRoom
    {
        $status = (string) $schedule->status;

        if ($this->isActivePickupStatus($status)) {
            if (empty($schedule->user_id) || empty($schedule->assigned_mitra_id)) {
                return null;
            }

            $room = ChatRoom::updateOrCreate(
                ['pickup_schedule_id' => $schedule->id],
                [
                    'user_id' => $schedule->user_id,
                    'mitra_id' => $schedule->assigned_mitra_id,
                    'status' => 'active',
                    'closed_reason' => null,
                ]
            );

            $this->ensureParticipants($room);
            return $room;
        }

        $room = ChatRoom::where('pickup_schedule_id', $schedule->id)->first();
        if (!$room) {
            return null;
        }

        $room->update([
            'status' => 'closed',
            'closed_reason' => $this->isClosedPickupStatus($status) ? $status : 'manual',
        ]);

        return $room;
    }

    public function ensureParticipants(ChatRoom $room): void
    {
        $now = now();
        DB::table('chat_participants')->updateOrInsert(
            [
                'room_id' => $room->id,
                'participant_type' => 'user',
                'participant_id' => $room->user_id,
            ],
            [
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        DB::table('chat_participants')->updateOrInsert(
            [
                'room_id' => $room->id,
                'participant_type' => 'mitra',
                'participant_id' => $room->mitra_id,
            ],
            [
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }

    public function isActivePickupStatus(string $status): bool
    {
        return in_array($status, self::ACTIVE_PICKUP_STATUSES, true);
    }

    public function isClosedPickupStatus(string $status): bool
    {
        return in_array($status, self::CLOSED_PICKUP_STATUSES, true);
    }
}
