<?php

namespace App\Http\Controllers\Api\Mitra;

use App\Http\Controllers\Controller;
use App\Models\PickupSchedule;
use App\Models\PickupLiveTracking;
use App\Models\User;
use App\Models\UserPointsHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Notifications\MitraAssigned;
use App\Notifications\PickupCompleted;
use App\Notifications\PickupCancelled;
use Carbon\Carbon;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\FacadesLog;
use Illuminate\Validation\ValidationException;

class MitraPickupController extends Controller
{
    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }
    /**
     * Get available schedules for mitra
     */
    public function availableSchedules(Request $request)
    {
        $mitra = Auth::user();

        // Get pagination parameter
        $perPage = $request->get('per_page', 20);

        // Build query - NO work_area filter to show all schedules
        $query = PickupSchedule::where('status', 'pending')
            ->with('user:id,name,phone,profile_picture')
            ->whereNull('assigned_mitra_id')
            ->whereNull('deleted_at')
            ->where('is_scheduled_active', true);

        // Optional filters (from request only, not mitra profile)
        if ($request->has('waste_type')) {
            $query->where('waste_type_scheduled', $request->waste_type);
        }

        if ($request->has('area')) {
            $query->where('pickup_address', 'LIKE', "%{$request->area}%");
        }

        if ($request->has('date')) {
            $query->whereDate('scheduled_pickup_at', $request->date);
        }

        // Order by scheduled time
        $query->orderBy('scheduled_pickup_at', 'asc');

        // Paginate results
        $schedules = $query->paginate($perPage);

        // Format response with dynamic datetime generation
        $formattedSchedules = $schedules->map(function ($schedule) {
            // Parse scheduled_pickup_at and generate dynamic datetime fields
            $scheduledAt = $schedule->scheduled_pickup_at ? Carbon::parse($schedule->scheduled_pickup_at) : null;

            if ($scheduledAt) {
                Carbon::setLocale('id'); // Set Indonesia locale
                $duration = $schedule->pickup_duration ?? 2; // Default 2 hours

                // Generate schedule_day: "Jumat, 15 Nov 2025"
                $scheduleDay = $scheduledAt->isoFormat('dddd, DD MMM YYYY');

                // Generate pickup_time_start: "13:00"
                $pickupTimeStart = $scheduledAt->format('H:i');

                // Generate pickup_time_end: "15:00" (start + duration)
                $pickupTimeEnd = $scheduledAt->copy()->addHours($duration)->format('H:i');
            } else {
                // Fallback to database values if scheduled_pickup_at is null
                $scheduleDay = $schedule->schedule_day;
                $pickupTimeStart = $schedule->pickup_time_start;
                $pickupTimeEnd = $schedule->pickup_time_end;
            }

            return [
                'id' => $schedule->id,
                'user_id' => $schedule->user_id,
                'user_name' => $schedule->user?->name ?? $schedule->user_name,
                'user_phone' => $schedule->user?->phone ?? $schedule->user_phone,
                'profile_picture' => $schedule->user?->profile_picture
                    ? '/storage/' . ltrim(str_replace('storage/', '', $schedule->user->profile_picture), '/')
                    : null,
                'pickup_address' => $schedule->pickup_address,
                'latitude' => (float) $schedule->latitude,
                'longitude' => (float) $schedule->longitude,
                'schedule_day' => $scheduleDay,  // ✅ Generated from scheduled_pickup_at
                'waste_type_scheduled' => $schedule->waste_type_scheduled,
                'scheduled_weight' => $schedule->scheduled_weight,  // ✅ NEW: Perkiraan berat terjadwal
                'user_waste_types' => $schedule->user_waste_types,
                'estimated_weights' => $schedule->estimated_weights,
                'total_estimated_weight' => $schedule->total_estimated_weight,
                'scheduled_pickup_at' => $schedule->scheduled_pickup_at?->format('Y-m-d H:i:s'),
                'pickup_time_start' => $pickupTimeStart,  // ✅ Generated from scheduled_pickup_at
                'pickup_time_end' => $pickupTimeEnd,      // ✅ Generated from scheduled_pickup_at
                'additional_wastes' => $schedule->additional_wastes,
                'waste_summary' => $schedule->waste_summary,
                'waste_image' => $schedule->waste_image
                    ? '/storage/' . ltrim(str_replace('storage/', '', $schedule->waste_image), '/')
                    : null,
                'notes' => $schedule->notes,
                'status' => $schedule->status,
                'created_at' => $schedule->created_at?->format('Y-m-d H:i:s'),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Available schedules retrieved successfully',
            'data' => [
                'schedules' => $formattedSchedules,
                'total' => $schedules->total(),
                'current_page' => $schedules->currentPage(),
                'last_page' => $schedules->lastPage(),
                'per_page' => $schedules->perPage(),
            ]
        ]);
    }

    /**
     * Get schedule detail
     */
    public function showSchedule($id)
    {
        $schedule = PickupSchedule::with('user:id,name,email,phone,profile_picture')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Schedule detail retrieved successfully',
            'data' => [
                'schedule' => [
                    'id' => $schedule->id,
                    'user_id' => $schedule->user_id,
                    'user' => $schedule->user ? [
                        'id' => $schedule->user->id,
                        'name' => $schedule->user->name,
                        'email' => $schedule->user->email,
                        'phone' => $schedule->user->phone,
                        'address' => null, // address stored in user_addresses table
                        'profile_picture' => $schedule->user->profile_picture,
                    ] : null,
                    'pickup_address' => $schedule->pickup_address,
                    'latitude' => (float) $schedule->latitude,
                    'longitude' => (float) $schedule->longitude,
                    'waste_type_scheduled' => $schedule->waste_type_scheduled,
                    'scheduled_weight' => $schedule->scheduled_weight,  // ✅ NEW: Perkiraan berat terjadwal
                    'estimated_weights' => $schedule->estimated_weights,
                    'total_estimated_weight' => $schedule->total_estimated_weight,
                    'scheduled_pickup_at' => $schedule->scheduled_pickup_at?->format('Y-m-d H:i:s'),
                    'notes' => $schedule->notes,
                    'status' => $schedule->status,
                ]
            ]
        ]);
    }

    /**
     * Accept schedule (CRITICAL)
     */
    /**
     * ✅ CRITICAL FUNCTION: Mitra accept schedule
     * 
     * This function triggers Flutter notification system
     * When status changes to 'assigned', 
     * Flutter polls and detects the change within 10-30 seconds
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function acceptSchedule(Request $request, $id)
    {
        $mitra = Auth::user();

        //Log untuk debugging
        Log::info("Mitra {$mitra->id} ({$mitra->name}) attempting to accept schedule {$id}");

        try {
            $schedule = PickupSchedule::where('id', $id)
                ->where('status', 'pending')
                ->whereNull('assigned_mitra_id')
                ->lockForUpdate()  // Prevent race condition
                ->firstOrFail();

            DB::transaction(function () use ($schedule, $mitra) {
                // 1. ✅ UPDATE STATUS - This triggers Flutter notification AND appears in Tab Aktif!
                // Using 'assigned' (unified status for mitra assignment)
                $schedule->update([
                    'assigned_mitra_id' => $mitra->id,
                    'status' => 'assigned',
                    'assigned_at' => now(),
                ]);

                // 2. Send notification to user
                $schedule->user->notify(new MitraAssigned($schedule, $mitra));
            });

            Log::info("✅ Schedule {$id} accepted by mitra {$mitra->id}. Status changed to 'assigned'");

            // 3. Send Firebase notification
            $scheduledAt = Carbon::parse($schedule->scheduled_pickup_at);
            Carbon::setLocale('id');
            $this->notificationService->sendScheduleAccepted(
                userId: $schedule->user_id,
                scheduleId: $schedule->id,
                scheduleDay: $scheduledAt->isoFormat('dddd, DD MMM YYYY'),
                pickupTime: $scheduledAt->format('H:i')
            );

            return response()->json([
                'success' => true,
                'message' => 'Jadwal berhasil diterima',
                'data' => [
                    'schedule' => [
                        'id' => $schedule->id,
                        'status' => 'assigned',  // Return actual status
                        'assigned_mitra_id' => $mitra->id,
                        'assigned_at' => $schedule->assigned_at?->format('Y-m-d H:i:s'),
                        'mitra' => [
                            'id' => $mitra->id,
                            'name' => $mitra->name,
                            'phone' => $mitra->phone,
                            'vehicle_type' => $mitra->mitraProfile?->vehicle_type ?? 'N/A',
                            'vehicle_plate' => $mitra->mitraProfile?->vehicle_plate ?? 'N/A',
                        ]
                    ]
                ]
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::warning("Schedule {$id} not found or already accepted");

            return response()->json([
                'success' => false,
                'message' => 'Jadwal sudah diterima mitra lain atau tidak ditemukan'
            ], 409);
        } catch (\Exception $e) {
            Log::error("Error accepting schedule {$id}: " . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal menerima jadwal: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Start journey to pickup location
     * POST /api/mitra/pickup-schedules/{id}/start
     * 
     * ✅ Updated with proper error handling
     */
    public function startJourney(Request $request, $id)
    {
        try {
            $mitra = Auth::user();
            if (!$mitra) {
                return response()->json([
                    'success' => false,
                    'message' => 'User bukan mitra'
                ], 403);
            }

            // Find schedule first
            $schedule = PickupSchedule::find($id);

            if (!$schedule) {
                Log::error("PickupSchedule not found for start journey", ['id' => $id]);
                return response()->json([
                    'success' => false,
                    'message' => "Jadwal dengan ID $id tidak ditemukan"
                ], 404);
            }

            // Validate mitra ownership
            if ($schedule->assigned_mitra_id !== $mitra->id) {
                Log::warning("Mitra trying to start journey for schedule not assigned to them", [
                    'schedule_id' => $id,
                    'schedule_mitra_id' => $schedule->assigned_mitra_id,
                    'requesting_mitra_id' => $mitra->id,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Jadwal ini bukan milik Anda'
                ], 403);
            }

            // Validate status
            $allowedStatuses = ['assigned'];
            if (!in_array($schedule->status, $allowedStatuses)) {
                return response()->json([
                    'success' => false,
                    'message' => "Tidak bisa mulai perjalanan. Status saat ini: {$schedule->status}"
                ], 400);
            }

            // Update schedule
            $schedule->update([
                'status' => 'on_the_way',
                'on_the_way_at' => now()
            ]);

            // Create or update live tracking record
            PickupLiveTracking::updateOrCreate(
                ['pickup_schedule_id' => $schedule->id],
                [
                    'latitude' => $request->input('latitude'),
                    'longitude' => $request->input('longitude'),
                    'last_update' => now(),
                    'estimated_arrival_time' => null,
                    'distance_to_user_meters' => null,
                ]
            );

            Log::info("Journey started", [
                'schedule_id' => $id,
                'mitra_id' => $mitra->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Perjalanan dimulai',
                'data' => [
                    'schedule' => [
                        'id' => $schedule->id,
                        'status' => $schedule->status,
                        'on_the_way_at' => $schedule->on_the_way_at?->format('Y-m-d H:i:s'),
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            Log::error("Error starting journey", [
                'schedule_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memulai perjalanan: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Confirm arrival at pickup location
     * POST /api/mitra/pickup-schedules/{id}/arrive
     * 
     * ✅ Updated with proper error handling
     */
    public function arrive(Request $request, $id)
    {
        try {
            $mitra = Auth::user();
            if (!$mitra) {
                return response()->json([
                    'success' => false,
                    'message' => 'User bukan mitra'
                ], 403);
            }

            // Find schedule first
            $schedule = PickupSchedule::find($id);

            if (!$schedule) {
                Log::error("PickupSchedule not found for arrival", ['id' => $id]);
                return response()->json([
                    'success' => false,
                    'message' => "Jadwal dengan ID $id tidak ditemukan"
                ], 404);
            }

            // Validate mitra ownership
            if ($schedule->assigned_mitra_id !== $mitra->id) {
                Log::warning("Mitra trying to confirm arrival for schedule not assigned to them", [
                    'schedule_id' => $id,
                    'schedule_mitra_id' => $schedule->assigned_mitra_id,
                    'requesting_mitra_id' => $mitra->id,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Jadwal ini bukan milik Anda'
                ], 403);
            }

            // Validate status
            $allowedStatuses = ['on_the_way'];
            if (!in_array($schedule->status, $allowedStatuses)) {
                return response()->json([
                    'success' => false,
                    'message' => "Tidak bisa konfirmasi kedatangan. Status saat ini: {$schedule->status}"
                ], 400);
            }

            // Update schedule
            $schedule->update([
                'status' => 'arrived',
                'arrived_at' => now()
            ]);

            Log::info("Mitra arrived at location", [
                'schedule_id' => $id,
                'mitra_id' => $mitra->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Kedatangan dikonfirmasi',
                'data' => [
                    'schedule' => [
                        'id' => $schedule->id,
                        'status' => $schedule->status,
                        'arrived_at' => $schedule->arrived_at?->format('Y-m-d H:i:s'),
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            Log::error("Error confirming arrival", [
                'schedule_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal konfirmasi kedatangan: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Complete pickup with photos and weight (CRITICAL)
     * POST /api/mitra/pickup-schedules/{id}/complete
     * 
     * ✅ FIX: No query results for model error
     * - Find schedule first without filters
     * - Check existence separately
     * - Validate mitra ownership separately
     * - Validate status separately
     * - Better error messages for debugging
     */
    public function completePickup(Request $request, $id)
    {
        try {
            // 1. Get authenticated mitra
            $mitra = Auth::user();
            if (!$mitra) {
                return response()->json([
                    'success' => false,
                    'message' => 'User bukan mitra'
                ], 403);
            }

            // 2. ✅ Find schedule first - NO filters yet
            //    This prevents "No query results" error
            $schedule = PickupSchedule::find($id);

            if (!$schedule) {
                Log::error("PickupSchedule not found", ['id' => $id]);
                return response()->json([
                    'success' => false,
                    'message' => "Jadwal dengan ID $id tidak ditemukan"
                ], 404);
            }

            // 3. ✅ Validate mitra ownership AFTER finding the schedule
            if ($schedule->assigned_mitra_id !== $mitra->id) {
                Log::warning("Mitra trying to complete schedule not assigned to them", [
                    'schedule_id' => $id,
                    'schedule_mitra_id' => $schedule->assigned_mitra_id,
                    'requesting_mitra_id' => $mitra->id,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Jadwal ini bukan milik Anda'
                ], 403);
            }

            // 4. ✅ Validate status progression
            $allowedStatuses = ['on_the_way', 'arrived'];
            if (!in_array($schedule->status, $allowedStatuses)) {
                return response()->json([
                    'success' => false,
                    'message' => "Status jadwal harus 'arrived' untuk diselesaikan. Status saat ini: {$schedule->status}"
                ], 400);
            }

            // 5. Validate request data
            $validated = $request->validate([
                'actual_weights'          => 'required|array',
                'actual_weights.*.type'   => 'required|string|in:Campuran,Organik,Anorganik,B3,Elektronik',
                'actual_weights.*.weight' => 'required|numeric|min:0',
                'notes'                   => 'nullable|string|max:500',
                'photos'                  => 'nullable|array',
                'photos.*'                => 'image|mimes:jpeg,png,jpg|max:5120', // 5MB
            ]);

            // 6. Calculate total weight and points
            $totalWeight = 0;
            foreach ($validated['actual_weights'] as $waste) {
                $totalWeight += (float) ($waste['weight'] ?? 0);
            }
            $totalPoints = (int) ($totalWeight * 10); // 1kg = 10 points

            // 7. Handle photo uploads
            $photoUrls = [];
            if ($request->hasFile('photos')) {
                foreach ($request->file('photos') as $photo) {
                    $path = $photo->store("pickups/{$schedule->id}", 'public');
                    $photoUrls[] = Storage::url($path);
                }
            }

            // 8. ✅ Update schedule to completed
            DB::transaction(function () use ($schedule, $validated, $totalWeight, $totalPoints, $photoUrls, $mitra) {
                $schedule->update([
                    'status' => 'completed',
                    'actual_weights' => $validated['actual_weights'],
                    'total_weight' => $totalWeight,
                    'total_points' => $totalPoints,
                    'pickup_photos' => $photoUrls,
                    'notes' => $validated['notes'] ?? null,
                    'completed_at' => now(),
                ]);

                // 9. Update user points and record history
                $user = $schedule->user;
                $balanceBefore = $user->points_cache ?? 0;
                $balanceAfter = $balanceBefore + $totalPoints;
                
                $user->increment('points_cache', $totalPoints);
                
                // Record points history
                UserPointsHistory::create([
                    'user_id' => $user->id,
                    'points' => $totalPoints,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'type' => 'earned',
                    'reference_type' => 'App\Models\PickupSchedule',
                    'reference_id' => $schedule->id,
                    'description' => "Poin dari penjemputan sampah ({$totalWeight} kg)",
                    'created_at' => now(),
                ]);

                // 10. Update mitra statistics
                $mitra->mitraProfile?->increment('total_collections_cache');

                // 11. Send notification to user
                $schedule->user->notify(new PickupCompleted($schedule, $totalPoints));
            });

            Log::info("Pickup completed successfully", [
                'schedule_id' => $id,
                'mitra_id' => $mitra->id,
                'total_weight' => $totalWeight,
                'total_points' => $totalPoints,
            ]);

            // 12. Send Firebase notification
            $schedule->refresh(); // Get latest user points
            $this->notificationService->sendScheduleCompleted(
                userId: $schedule->user_id,
                scheduleId: $schedule->id,
                totalWeight: (float) $totalWeight,
                pointsEarned: $totalPoints,
                totalPoints: $schedule->user->points_cache
            );

            // 13. Convert pickup_photos to full URLs for response
            $photosWithUrls = [];
            if (!empty($photoUrls)) {
                foreach ($photoUrls as $photo) {
                    // If already full URL, return as is
                    if (str_starts_with($photo, 'http://') || str_starts_with($photo, 'https://')) {
                        $photosWithUrls[] = $photo;
                    } else {
                        // Convert relative path to full URL
                        $photosWithUrls[] = url(ltrim($photo, '/'));
                    }
                }
            }

            // 14. Return success response
            return response()->json([
                'success' => true,
                'message' => 'Penjemputan berhasil diselesaikan',
                'data' => [
                    'id' => $schedule->id,
                    'status' => $schedule->status,
                    'total_weight_kg' => (float) $totalWeight,
                    'total_points' => $totalPoints,
                    'completed_at' => $schedule->completed_at?->toIso8601String(),
                    'pickup_photos' => $photosWithUrls,
                ]
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error("Error completing pickup", [
                'schedule_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyelesaikan penjemputan: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Release assigned schedule back to pending
     */
    public function releaseSchedule(Request $request, $id)
    {
        $mitra = Auth::user();

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $schedule = PickupSchedule::find($id);
        if (!$schedule) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak ditemukan',
            ], 404);
        }

        if ((int) $schedule->assigned_mitra_id !== (int) $mitra->id) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal ini bukan milik Anda',
            ], 403);
        }

        if ($schedule->status !== 'assigned') {
            return response()->json([
                'success' => false,
                'message' => "Status jadwal harus 'assigned' untuk di-release. Status saat ini: {$schedule->status}",
            ], 422);
        }

        $releasedAt = now();
        $releaseReason = $validated['reason'] ?? 'Dilepas oleh mitra';

        DB::transaction(function () use ($schedule, $mitra, $releasedAt, $releaseReason) {
            $updated = PickupSchedule::where('id', $schedule->id)
                ->where('status', 'assigned')
                ->where('assigned_mitra_id', $mitra->id)
                ->update([
                    'status' => 'pending',
                    'assigned_mitra_id' => null,
                    'assigned_at' => null,
                    'on_the_way_at' => null,
                    'arrived_at' => null,
                    'released_at' => $releasedAt,
                    'released_by' => $mitra->id,
                    'release_reason' => $releaseReason,
                ]);

            if ($updated === 0) {
                throw new \RuntimeException('Jadwal gagal di-release karena perubahan status bersamaan.');
            }
        });

        $schedule->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil di-release dan kembali ke pending',
            'data' => [
                'schedule' => [
                    'id' => $schedule->id,
                    'status' => $schedule->status,
                    'assigned_mitra_id' => $schedule->assigned_mitra_id,
                    'assigned_at' => $schedule->assigned_at?->format('Y-m-d H:i:s'),
                    'released_at' => $schedule->released_at?->format('Y-m-d H:i:s'),
                    'released_by' => $schedule->released_by,
                    'release_reason' => $schedule->release_reason,
                ],
            ],
        ]);
    }

    /**
     * Cancel assigned schedule
     */
    public function cancelSchedule(Request $request, $id)
    {
        $mitra = Auth::user();

        $request->validate([
            'reason' => 'nullable|string'
        ]);

        $schedule = PickupSchedule::where('id', $id)
            ->where('assigned_mitra_id', $mitra->id)
            ->whereIn('status', ['assigned', 'on_the_way'])
            ->firstOrFail();

        $schedule->is_scheduled_active = false;
        $schedule->status = 'cancelled';
        $schedule->cancelled_at = now();
        $schedule->cancellation_reason = $request->reason ?? 'Dibatalkan oleh mitra';
        $schedule->save();
        $schedule->delete(); // Soft delete

        // Notify user
        $schedule->user->notify(new PickupCancelled($schedule, $schedule->cancellation_reason));

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil dibatalkan',
        ]);
    }

    /**
     * Get mitra's active schedules
     * Returns only: assigned, on_the_way, arrived
     */
    public function myActiveSchedules(Request $request)
    {
        $mitra = Auth::user();

        // Get pagination parameter
        $perPage = $request->get('per_page', 20);

        // Jadwal aktif mitra yang sedang berjalan
        $schedules = PickupSchedule::where('assigned_mitra_id', $mitra->id)
            ->whereIn('status', ['assigned', 'on_the_way', 'arrived'])
            ->whereNull('deleted_at')
            ->where('is_scheduled_active', true)
            ->with('user:id,name,phone,profile_picture')
            ->orderBy('scheduled_pickup_at', 'asc')
            ->paginate($perPage);

        // Transform schedules with dynamic datetime generation
        $formattedSchedules = $schedules->getCollection()->map(function ($schedule) {
            // Parse scheduled_pickup_at and generate dynamic datetime fields
            $scheduledAt = $schedule->scheduled_pickup_at ? Carbon::parse($schedule->scheduled_pickup_at) : null;

            if ($scheduledAt) {
                Carbon::setLocale('id'); // Set Indonesia locale
                $duration = $schedule->pickup_duration ?? 2; // Default 2 hours

                // Generate schedule_day: "Jumat, 15 Nov 2025"
                $scheduleDay = $scheduledAt->isoFormat('dddd, DD MMM YYYY');

                // Generate pickup_time_start: "13:00"
                $pickupTimeStart = $scheduledAt->format('H:i');

                // Generate pickup_time_end: "15:00" (start + duration)
                $pickupTimeEnd = $scheduledAt->copy()->addHours($duration)->format('H:i');
            } else {
                // Fallback to database values if scheduled_pickup_at is null
                $scheduleDay = $schedule->schedule_day;
                $pickupTimeStart = $schedule->pickup_time_start;
                $pickupTimeEnd = $schedule->pickup_time_end;
            }

            return [
                'id' => $schedule->id,
                'user_id' => $schedule->user_id,
                'user_name' => $schedule->user?->name ?? $schedule->user_name,
                'user_phone' => $schedule->user?->phone ?? $schedule->user_phone,
                'profile_picture' => $schedule->user?->profile_picture
                    ? '/storage/' . ltrim(str_replace('storage/', '', $schedule->user->profile_picture), '/')
                    : null,
                'pickup_address' => $schedule->pickup_address,
                'latitude' => (float) $schedule->latitude,
                'longitude' => (float) $schedule->longitude,
                'schedule_day' => $scheduleDay,
                'waste_type_scheduled' => $schedule->waste_type_scheduled,
                'scheduled_weight' => $schedule->scheduled_weight,
                'user_waste_types' => $schedule->user_waste_types,
                'estimated_weights' => $schedule->estimated_weights,
                'total_estimated_weight' => $schedule->total_estimated_weight,
                'scheduled_pickup_at' => $schedule->scheduled_pickup_at?->format('Y-m-d H:i:s'),
                'pickup_time_start' => $pickupTimeStart,
                'pickup_time_end' => $pickupTimeEnd,
                'additional_wastes' => $schedule->additional_wastes,
                'waste_summary' => $schedule->waste_summary,
                'waste_image' => $schedule->waste_image
                    ? '/storage/' . ltrim(str_replace('storage/', '', $schedule->waste_image), '/')
                    : null,
                'notes' => $schedule->notes,
                'status' => $schedule->status,
                'created_at' => $schedule->created_at?->format('Y-m-d H:i:s'),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Active schedules retrieved successfully',
            'data' => [
                'schedules' => $formattedSchedules,
                'total' => $schedules->total(),
                'current_page' => $schedules->currentPage(),
                'last_page' => $schedules->lastPage(),
                'per_page' => $schedules->perPage(),
            ]
        ]);
    }

    /**
     * Get mitra's completed schedules history
     * Returns only: completed, cancelled
     */
    public function history(Request $request)
    {
        $mitra = Auth::user();

        $query = PickupSchedule::where('assigned_mitra_id', $mitra->id)
            ->whereIn('status', ['completed', 'cancelled']);

        if ($request->has('date_from')) {
            $query->whereDate('completed_at', '>=', $request->date_from);
        }

        if ($request->has('date_to')) {
            $query->whereDate('completed_at', '<=', $request->date_to);
        }

        $perPage = $request->input('per_page', 20);
        $schedules = $query->with('user:id,name,phone,profile_picture')
            ->orderBy('updated_at', 'desc')
            ->paginate($perPage);

        // Convert pickup_photos to full URLs and generate dynamic datetime fields
        $schedules->getCollection()->transform(function ($schedule) {
            // Parse scheduled_pickup_at and generate dynamic datetime fields
            $scheduledAt = $schedule->scheduled_pickup_at ? Carbon::parse($schedule->scheduled_pickup_at) : null;

            if ($scheduledAt) {
                Carbon::setLocale('id'); // Set Indonesia locale
                $duration = $schedule->pickup_duration ?? 2; // Default 2 hours

                // Generate schedule_day: "Jumat, 15 Nov 2025"
                $schedule->schedule_day = $scheduledAt->isoFormat('dddd, DD MMM YYYY');

                // Generate pickup_time_start: "13:00"
                $schedule->pickup_time_start = $scheduledAt->format('H:i');

                // Generate pickup_time_end: "15:00" (start + duration)
                $schedule->pickup_time_end = $scheduledAt->copy()->addHours($duration)->format('H:i');
            }
            // If scheduled_pickup_at is null, keep original database values

            // Convert pickup_photos to full URLs for Flutter
            if (!empty($schedule->pickup_photos)) {
                // Handle both string (JSON) and array formats
                $photos = is_string($schedule->pickup_photos)
                    ? json_decode($schedule->pickup_photos, true)
                    : $schedule->pickup_photos;

                if (is_array($photos)) {
                    $schedule->pickup_photos = array_map(function ($photo) {
                        // If already full URL, return as is
                        if (str_starts_with($photo, 'http://') || str_starts_with($photo, 'https://')) {
                            return $photo;
                        }
                        // Convert relative path to full URL
                        return url(ltrim($photo, '/'));
                    }, $photos);
                }
            }

            return $schedule;
        });

        return response()->json([
            'success' => true,
            'message' => 'History retrieved successfully',
            'data' => [
                'schedules' => $schedules->items(),
                'pagination' => [
                    'current_page' => $schedules->currentPage(),
                    'total' => $schedules->total(),
                    'per_page' => $schedules->perPage(),
                    'last_page' => $schedules->lastPage(),
                    'from' => $schedules->firstItem(),
                    'to' => $schedules->lastItem(),
                ]
            ]
        ]);
    }
}
