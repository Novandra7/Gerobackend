<?php

use App\Models\ChatRoom;
use Illuminate\Support\Facades\Broadcast;

Broadcast::routes(['middleware' => ['auth:sanctum']]);

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('chat.room.{roomId}', function ($user, int $roomId) {
    $room = ChatRoom::query()->select(['id', 'user_id', 'mitra_id'])->find($roomId);
    if (!$room) {
        return false;
    }

    return (int) $user->id === (int) $room->user_id || (int) $user->id === (int) $room->mitra_id;
});
