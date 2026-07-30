<?php

namespace App\Http\Controllers\Api;

use App\Events\PickupChatMessageSent;
use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\ChatRoom;
use App\Models\PickupSchedule;
use App\Services\ChatRoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PickupChatController extends Controller
{
    public function __construct(private readonly ChatRoomService $chatRoomService) {}

    public function roomByPickupSchedule(Request $request, int $pickupScheduleId): JsonResponse
    {
        $schedule = PickupSchedule::findOrFail($pickupScheduleId);
        $participantType = $this->resolveParticipantType($request, $schedule->user_id, $schedule->assigned_mitra_id);

        $room = ChatRoom::where('pickup_schedule_id', $schedule->id)->first();
        if (!$room) {
            $room = $this->chatRoomService->syncWithPickupSchedule($schedule);
        }

        if (!$room) {
            return response()->json([
                'success' => false,
                'message' => 'Chat room belum tersedia untuk jadwal ini',
            ], 404);
        }

        $this->chatRoomService->ensureParticipants($room);
        $room->load(['pickupSchedule:id,status', 'lastMessage']);

        return response()->json([
            'success' => true,
            'message' => 'Chat room retrieved successfully',
            'data' => [
                'room' => $this->serializeRoom($room),
                'participant_type' => $participantType,
            ],
        ]);
    }

    public function messages(Request $request, int $roomId): JsonResponse
    {
        $room = ChatRoom::with('pickupSchedule:id,status')->findOrFail($roomId);
        $participantType = $this->resolveParticipantType($request, $room->user_id, $room->mitra_id);

        ChatMessage::where('room_id', $room->id)
            ->where('sender_id', '!=', $request->user()->id)
            ->where('status', 'sent')
            ->update([
                'status' => 'delivered',
                'delivered_at' => now(),
            ]);

        $limit = min(max((int) $request->query('limit', 50), 1), 200);
        $messages = ChatMessage::where('room_id', $room->id)
            ->orderBy('sent_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Chat messages retrieved successfully',
            'data' => [
                'room' => $this->serializeRoom($room),
                'participant_type' => $participantType,
                'messages' => $messages->map(fn(ChatMessage $message) => $this->serializeMessage($message)),
            ],
        ]);
    }

    public function sendMessage(Request $request, int $roomId): JsonResponse
    {
        $room = ChatRoom::with('pickupSchedule:id,status')->findOrFail($roomId);
        $participantType = $this->resolveParticipantType($request, $room->user_id, $room->mitra_id);
        $this->chatRoomService->ensureParticipants($room);

        if ($room->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'Room chat sudah ditutup (read-only)',
            ], 422);
        }

        $pickupStatus = (string) optional($room->pickupSchedule)->status;
        if (!$this->chatRoomService->isActivePickupStatus($pickupStatus)) {
            return response()->json([
                'success' => false,
                'message' => "Chat tidak aktif pada status pickup saat ini: {$pickupStatus}",
            ], 422);
        }

        $validated = $request->validate([
            'message_text' => 'nullable|string',
            'attachment_url' => 'nullable|string',
            'attachment' => 'nullable|file|image|mimes:jpeg,png,jpg,heic,webp|max:5120',
            'image' => 'nullable|file|image|mimes:jpeg,png,jpg,heic,webp|max:5120',
            'photo' => 'nullable|file|image|mimes:jpeg,png,jpg,heic,webp|max:5120',
            'waste_image' => 'nullable|file|image|mimes:jpeg,png,jpg,heic,webp|max:5120',
            'file' => 'nullable|file|image|mimes:jpeg,png,jpg,heic,webp|max:5120',
            'message_type' => 'nullable|in:text,image,system_event',
            'metadata' => 'nullable|array',
        ]);

        $uploadedAttachment = $this->resolveUploadedAttachment($request);
        $attachmentUrl = $validated['attachment_url'] ?? null;
        $metadata = $validated['metadata'] ?? [];

        if ($uploadedAttachment) {
            $path = $uploadedAttachment->store('uploads/chat-attachments', 'public');
            $attachmentUrl = $path;
            $metadata['attachment'] = [
                'path' => $path,
                'original_name' => $uploadedAttachment->getClientOriginalName(),
                'mime_type' => $uploadedAttachment->getMimeType(),
                'size' => $uploadedAttachment->getSize(),
            ];
        } elseif (is_string($attachmentUrl) && str_starts_with($attachmentUrl, 'data:image/')) {
            $storedDataUriAttachment = $this->storeDataUriImage($attachmentUrl);
            if (!$storedDataUriAttachment) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format attachment_url data URI tidak valid atau ukuran file melebihi 5MB',
                ], 422);
            }

            $attachmentUrl = $storedDataUriAttachment['path'];
            $metadata['attachment'] = [
                'path' => $storedDataUriAttachment['path'],
                'original_name' => $storedDataUriAttachment['original_name'],
                'mime_type' => $storedDataUriAttachment['mime_type'],
                'size' => $storedDataUriAttachment['size'],
            ];
        }

        if (empty($validated['message_text']) && empty($attachmentUrl)) {
            return response()->json([
                'success' => false,
                'message' => 'message_text, attachment_url, atau foto wajib diisi',
            ], 422);
        }

        $message = ChatMessage::create([
            'room_id' => $room->id,
            'sender_type' => $participantType,
            'sender_id' => $request->user()->id,
            'message_type' => $validated['message_type'] ?? ($uploadedAttachment ? 'image' : 'text'),
            'message_text' => $validated['message_text'] ?? null,
            'attachment_url' => $attachmentUrl,
            'metadata' => $metadata ?: null,
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $room->update([
            'last_message_id' => $message->id,
            'last_message_at' => $message->sent_at,
        ]);

        $receiverType = $participantType === 'user' ? 'mitra' : 'user';
        $receiverId = $participantType === 'user' ? $room->mitra_id : $room->user_id;
        ChatParticipant::where('room_id', $room->id)
            ->where('participant_type', $receiverType)
            ->where('participant_id', $receiverId)
            ->increment('unread_count');

        $serializedMessage = $this->serializeMessage($message);
        broadcast(new PickupChatMessageSent($room->id, $serializedMessage))->toOthers();

        return response()->json([
            'success' => true,
            'message' => 'Message sent successfully',
            'data' => $serializedMessage,
        ], 201);
    }

    public function markRead(Request $request, int $roomId): JsonResponse
    {
        $room = ChatRoom::findOrFail($roomId);
        $participantType = $this->resolveParticipantType($request, $room->user_id, $room->mitra_id);

        $now = now();
        $updatedCount = ChatMessage::where('room_id', $room->id)
            ->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->update([
                'status' => 'read',
                'delivered_at' => now(),
                'read_at' => now(),
            ]);

        $lastReadMessageId = ChatMessage::where('room_id', $room->id)
            ->where('sender_id', '!=', $request->user()->id)
            ->max('id');

        DB::table('chat_participants')->updateOrInsert(
            [
                'room_id' => $room->id,
                'participant_type' => $participantType,
                'participant_id' => $request->user()->id,
            ],
            [
                'last_read_message_id' => $lastReadMessageId,
                'last_read_at' => $now,
                'unread_count' => 0,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Messages marked as read',
            'data' => [
                'updated_count' => $updatedCount,
                'last_read_message_id' => $lastReadMessageId,
            ],
        ]);
    }

    public function updateMessageStatus(Request $request, int $messageId): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:delivered,read',
        ]);

        $message = ChatMessage::with('room')->findOrFail($messageId);
        if (!$message->room) {
            return response()->json([
                'success' => false,
                'message' => 'Chat room tidak ditemukan',
            ], 404);
        }

        $participantType = $this->resolveParticipantType($request, $message->room->user_id, $message->room->mitra_id);

        if ((int) $message->sender_id === (int) $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat mengubah status pesan milik sendiri',
            ], 422);
        }

        $now = now();
        if ($validated['status'] === 'delivered' && $message->status === 'sent') {
            $message->update([
                'status' => 'delivered',
                'delivered_at' => $now,
            ]);
        }

        if ($validated['status'] === 'read') {
            $message->update([
                'status' => 'read',
                'delivered_at' => $message->delivered_at ?? $now,
                'read_at' => $now,
            ]);

            DB::table('chat_participants')->updateOrInsert(
                [
                    'room_id' => $message->room_id,
                    'participant_type' => $participantType,
                    'participant_id' => $request->user()->id,
                ],
                [
                    'last_read_message_id' => $message->id,
                    'last_read_at' => $now,
                    'unread_count' => 0,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Message status updated',
            'data' => $this->serializeMessage($message->fresh()),
        ]);
    }

    private function resolveUploadedAttachment(Request $request): ?UploadedFile
    {
        foreach (['attachment', 'image', 'photo', 'waste_image', 'file'] as $fileKey) {
            if ($request->hasFile($fileKey)) {
                return $request->file($fileKey);
            }
        }

        return null;
    }

    private function storeDataUriImage(string $dataUri): ?array
    {
        if (!preg_match('/^data:image\\/(jpeg|jpg|png|webp|heic);base64,(.+)$/i', $dataUri, $matches)) {
            return null;
        }

        $extension = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
        $binary = base64_decode($matches[2], true);
        if ($binary === false || strlen($binary) > 5 * 1024 * 1024) {
            return null;
        }

        $fileName = now()->format('YmdHis') . '_' . Str::random(12) . '.' . $extension;
        $path = 'uploads/chat-attachments/' . $fileName;
        Storage::disk('public')->put($path, $binary);

        return [
            'path' => $path,
            'original_name' => $fileName,
            'mime_type' => 'image/' . $extension,
            'size' => strlen($binary),
        ];
    }

    private function resolveParticipantType(Request $request, int $userId, ?int $mitraId): string
    {
        $authUser = $request->user();
        if ((int) $authUser->id === (int) $userId && $authUser->role === 'end_user') {
            return 'user';
        }

        if ($mitraId && (int) $authUser->id === (int) $mitraId && $authUser->role === 'mitra') {
            return 'mitra';
        }

        abort(403, 'Akses chat hanya untuk user/mitra terkait pickup ini');
    }

    private function serializeRoom(ChatRoom $room): array
    {
        return [
            'id' => $room->id,
            'pickup_schedule_id' => $room->pickup_schedule_id,
            'status' => $room->status,
            'closed_reason' => $room->closed_reason,
            'last_message_id' => $room->last_message_id,
            'last_message_at' => $room->last_message_at?->toIso8601String(),
            'pickup_status' => optional($room->pickupSchedule)->status,
        ];
    }

    private function serializeMessage(ChatMessage $message): array
    {
        return [
            'id' => $message->id,
            'room_id' => $message->room_id,
            'sender_type' => $message->sender_type,
            'sender_id' => $message->sender_id,
            'message_type' => $message->message_type,
            'message_text' => $message->message_text,
            'attachment_url' => $message->attachment_url,
            'metadata' => $message->metadata,
            'status' => $message->status,
            'sent_at' => $message->sent_at?->toIso8601String(),
            'delivered_at' => $message->delivered_at?->toIso8601String(),
            'read_at' => $message->read_at?->toIso8601String(),
            'edited_at' => $message->edited_at?->toIso8601String(),
            'deleted_at' => $message->deleted_at?->toIso8601String(),
        ];
    }
}
