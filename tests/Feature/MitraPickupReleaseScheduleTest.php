<?php

namespace Tests\Feature;

use App\Models\PickupSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MitraPickupReleaseScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_mitra_can_release_assigned_schedule_back_to_pending(): void
    {
        $user = User::factory()->create(['role' => 'end_user']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        $schedule = PickupSchedule::create([
            'user_id' => $user->id,
            'pickup_address' => 'Jl. Test 123',
            'schedule_day' => 'senin',
            'waste_type_scheduled' => 'Organik',
            'status' => 'assigned',
            'is_scheduled_active' => true,
            'assigned_mitra_id' => $mitra->id,
            'assigned_at' => now(),
        ]);

        Sanctum::actingAs($mitra);

        $response = $this->postJson("/api/mitra/pickup-schedules/{$schedule->id}/release", [
            'reason' => 'Kendala kendaraan',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.schedule.status', 'pending')
            ->assertJsonPath('data.schedule.assigned_mitra_id', null)
            ->assertJsonPath('data.schedule.release_reason', 'Kendala kendaraan');

        $this->assertDatabaseHas('pickup_schedules', [
            'id' => $schedule->id,
            'status' => 'pending',
            'assigned_mitra_id' => null,
            'released_by' => $mitra->id,
            'release_reason' => 'Kendala kendaraan',
        ]);
    }

    public function test_release_fails_when_schedule_status_is_not_assigned(): void
    {
        $user = User::factory()->create(['role' => 'end_user']);
        $mitra = User::factory()->create(['role' => 'mitra']);

        $schedule = PickupSchedule::create([
            'user_id' => $user->id,
            'pickup_address' => 'Jl. Test 123',
            'schedule_day' => 'selasa',
            'waste_type_scheduled' => 'Anorganik',
            'status' => 'on_the_way',
            'is_scheduled_active' => true,
            'assigned_mitra_id' => $mitra->id,
            'assigned_at' => now(),
        ]);

        Sanctum::actingAs($mitra);

        $response = $this->postJson("/api/mitra/pickup-schedules/{$schedule->id}/release");

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_release_fails_when_mitra_is_not_assignee(): void
    {
        $user = User::factory()->create(['role' => 'end_user']);
        $assignedMitra = User::factory()->create(['role' => 'mitra']);
        $otherMitra = User::factory()->create(['role' => 'mitra']);

        $schedule = PickupSchedule::create([
            'user_id' => $user->id,
            'pickup_address' => 'Jl. Test 123',
            'schedule_day' => 'rabu',
            'waste_type_scheduled' => 'B3',
            'status' => 'assigned',
            'is_scheduled_active' => true,
            'assigned_mitra_id' => $assignedMitra->id,
            'assigned_at' => now(),
        ]);

        Sanctum::actingAs($otherMitra);

        $response = $this->postJson("/api/mitra/pickup-schedules/{$schedule->id}/release");

        $response->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_release_returns_not_found_when_schedule_does_not_exist(): void
    {
        $mitra = User::factory()->create(['role' => 'mitra']);
        Sanctum::actingAs($mitra);

        $response = $this->postJson('/api/mitra/pickup-schedules/999999/release');

        $response->assertStatus(404)
            ->assertJsonPath('success', false);
    }
}
