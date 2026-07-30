<?php

namespace App\Observers;

use App\Models\PickupSchedule;
use App\Services\ChatRoomService;

class PickupScheduleObserver
{
    public function __construct(private readonly ChatRoomService $chatRoomService)
    {
    }

    public function saved(PickupSchedule $pickupSchedule): void
    {
        $this->chatRoomService->syncWithPickupSchedule($pickupSchedule);
    }
}
