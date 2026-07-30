<?php

namespace Tests\Feature;

use App\Events\PickupChatMessageSent;
use App\Models\PickupSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PickupChatFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_is_created_when_pickup_becomes_active(): void
    {
        $user = User::factory()->create(['role' => 'end_user']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        $schedule = PickupSchedule::create([
            'user_id' => $user->id,
            'pickup_address' => 'Jl. Chat 1',
            'schedule_day' => 'senin',
            'waste_type_scheduled' => 'Organik',
            'status' => 'assigned',
            'is_scheduled_active' => true,
            'assigned_mitra_id' => $mitra->id,
            'assigned_at' => now(),
        ]);

        $this->assertDatabaseHas('chat_rooms', [
            'pickup_schedule_id' => $schedule->id,
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'status' => 'active',
        ]);

        $roomId = (int) $schedule->chatRoom()->value('id');
        $this->assertDatabaseHas('chat_participants', [
            'room_id' => $roomId,
            'participant_type' => 'user',
            'participant_id' => $user->id,
        ]);
        $this->assertDatabaseHas('chat_participants', [
            'room_id' => $roomId,
            'participant_type' => 'mitra',
            'participant_id' => $mitra->id,
        ]);
    }

    public function test_message_flow_and_read_receipt_work(): void
    {
        Event::fake([PickupChatMessageSent::class]);

        $user = User::factory()->create(['role' => 'end_user']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        $schedule = PickupSchedule::create([
            'user_id' => $user->id,
            'pickup_address' => 'Jl. Chat 2',
            'schedule_day' => 'selasa',
            'waste_type_scheduled' => 'Anorganik',
            'status' => 'assigned',
            'is_scheduled_active' => true,
            'assigned_mitra_id' => $mitra->id,
            'assigned_at' => now(),
        ]);

        $roomId = (int) $schedule->chatRoom()->value('id');

        Sanctum::actingAs($user);
        $sendResponse = $this->postJson("/api/chat/rooms/{$roomId}/messages", [
            'message_text' => 'Halo mitra',
        ]);
        $sendResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'sent');

        $messageId = (int) $sendResponse->json('data.id');

        Event::assertDispatched(PickupChatMessageSent::class, function (PickupChatMessageSent $event) use ($roomId, $messageId) {
            return $event->roomId === $roomId
                && (int) ($event->message['id'] ?? 0) === $messageId;
        });

        Sanctum::actingAs($mitra);
        $this->getJson("/api/chat/rooms/{$roomId}/messages")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('chat_messages', [
            'id' => $messageId,
            'status' => 'delivered',
        ]);

        $this->patchJson("/api/chat/rooms/{$roomId}/read")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('chat_messages', [
            'id' => $messageId,
            'status' => 'read',
        ]);
    }

    public function test_room_becomes_read_only_when_pickup_completed(): void
    {
        $user = User::factory()->create(['role' => 'end_user']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        $schedule = PickupSchedule::create([
            'user_id' => $user->id,
            'pickup_address' => 'Jl. Chat 3',
            'schedule_day' => 'rabu',
            'waste_type_scheduled' => 'B3',
            'status' => 'assigned',
            'is_scheduled_active' => true,
            'assigned_mitra_id' => $mitra->id,
            'assigned_at' => now(),
        ]);

        $roomId = (int) $schedule->chatRoom()->value('id');

        Sanctum::actingAs($user);
        $this->postJson("/api/chat/rooms/{$roomId}/messages", [
            'message_text' => 'Sebelum selesai',
        ])->assertStatus(201);

        $schedule->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        $this->assertDatabaseHas('chat_rooms', [
            'id' => $roomId,
            'status' => 'closed',
            'closed_reason' => 'completed',
        ]);

        $this->postJson("/api/chat/rooms/{$roomId}/messages", [
            'message_text' => 'Setelah selesai',
        ])->assertStatus(422);

        $this->getJson("/api/chat/rooms/{$roomId}/messages")
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_send_message_can_store_photo_attachment(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'end_user']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        $schedule = PickupSchedule::create([
            'user_id' => $user->id,
            'pickup_address' => 'Jl. Chat 4',
            'schedule_day' => 'kamis',
            'waste_type_scheduled' => 'Organik',
            'status' => 'assigned',
            'is_scheduled_active' => true,
            'assigned_mitra_id' => $mitra->id,
            'assigned_at' => now(),
        ]);

        $roomId = (int) $schedule->chatRoom()->value('id');

        Sanctum::actingAs($user);
        $response = $this->post("/api/chat/rooms/{$roomId}/messages", [
            'image' => UploadedFile::fake()->image('pickup-photo.jpg'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.message_type', 'image');

        $attachmentUrl = (string) $response->json('data.attachment_url');
        $this->assertNotEmpty($attachmentUrl);
        $this->assertStringStartsWith('uploads/chat-attachments/', $attachmentUrl);

        Storage::disk('public')->assertExists($attachmentUrl);
    }

    public function test_send_message_can_store_photo_with_alias_field(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'end_user']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        $schedule = PickupSchedule::create([
            'user_id' => $user->id,
            'pickup_address' => 'Jl. Chat 5',
            'schedule_day' => 'jumat',
            'waste_type_scheduled' => 'Anorganik',
            'status' => 'assigned',
            'is_scheduled_active' => true,
            'assigned_mitra_id' => $mitra->id,
            'assigned_at' => now(),
        ]);

        $roomId = (int) $schedule->chatRoom()->value('id');

        Sanctum::actingAs($user);
        $response = $this->post("/api/chat/rooms/{$roomId}/messages", [
            'photo' => UploadedFile::fake()->image('chat-photo-alias.jpg'),
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.message_type', 'image');

        $attachmentUrl = (string) $response->json('data.attachment_url');
        $this->assertNotEmpty($attachmentUrl);
        $this->assertStringStartsWith('uploads/chat-attachments/', $attachmentUrl);

        Storage::disk('public')->assertExists($attachmentUrl);
    }
}
