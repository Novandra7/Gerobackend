<?php

namespace App\Http\Controllers\Api\Mitra;

use App\Http\Controllers\Controller;
use App\Models\PickupSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

/**
 * Mitra Pickup Schedule Controller
 * 
 * Handles mitra operations for pickup schedules:
 * - Accept schedule (CRITICAL for Flutter notification)
 * - View available schedules
 * - View my schedules
 * - Start journey
 * - Mark arrived
 * - Complete pickup
 */
class PickupScheduleController extends Controller
{
    /**
     * ✅ CRITICAL FUNCTION: Mitra terima jadwal
     * 
     * POST /api/mitra/pickup-schedules/{id}/accept
     * 
     * Saat endpoint ini dipanggil:
     * 1. Update status ke 'assigned'
     * 2. Update assigned_mitra_id
     * 3. Update assigned_at timestamp
     * 4. Flutter akan detect perubahan dalam 10-30 detik
     * 5. Popup notifikasi "Jadwal Diterima!" muncul otomatis di app user
     */
    public function acceptSchedule($id)
    {
        try {
            $schedule = PickupSchedule::findOrFail($id);
            $mitra = Auth::user();

            // Log untuk debugging
            Log::info("Mitra {$mitra->id} ({$mitra->name}) attempting to accept schedule {$id}");

            // Validasi: Pastikan user adalah mitra
            if ($mitra->role !== 'mitra') {
                Log::warning("User {$mitra->id} is not a mitra (role: {$mitra->role})");
                
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya mitra yang dapat menerima jadwal',
                ], 403);
            }

            // Validasi: Hanya jadwal dengan status 'pending' yang bisa diterima
            if ($schedule->status !== 'pending') {
                Log::warning("Schedule {$id} is not pending (status: {$schedule->status})");
                
                return response()->json([
                    'success' => false,
                    'message' => 'Jadwal sudah tidak tersedia atau sudah diterima mitra lain',
                    'current_status' => $schedule->status,
                ], 400);
            }

            // Validasi: Pastikan belum di-assign ke mitra lain
            if ($schedule->assigned_mitra_id && $schedule->assigned_mitra_id !== $mitra->id) {
                Log::warning("Schedule {$id} already assigned to mitra {$schedule->assigned_mitra_id}");
                
                return response()->json([
                    'success' => false,
                    'message' => 'Jadwal sudah diterima mitra lain',
                ], 400);
            }

            // ✅ UPDATE STATUS - INI YANG PALING PENTING!
            // Status 'assigned' akan trigger notification di Flutter
            DB::beginTransaction();
            
            $schedule->update([
                'status' => 'assigned',           // Unified status for mitra assignment
                'assigned_mitra_id' => $mitra->id,
                'assigned_at' => now(),
            ]);

            DB::commit();

            Log::info("✅ Schedule {$id} accepted by mitra {$mitra->id}");

            // Response dengan data lengkap (load relasi)
            $schedule->load('user', 'mitra');

            return response()->json([
                'success' => true,
                'message' => 'Jadwal berhasil diterima',
                'data' => [
                    'id' => $schedule->id,
                    'user_id' => $schedule->user_id,
                    'user_name' => $schedule->user?->name,
                    'mitra_id' => $schedule->assigned_mitra_id,
                    'mitra_name' => $schedule->mitra?->name,
                    'status' => $schedule->status,
                    'pickup_address' => $schedule->pickup_address,
                    'pickup_location' => [
                        'latitude' => $schedule->pickup_latitude ? (float) $schedule->pickup_latitude : null,
                        'longitude' => $schedule->pickup_longitude ? (float) $schedule->pickup_longitude : null,
                        'formatted_address' => $schedule->pickup_address_full ?? $schedule->pickup_address,
                    ],
                    'schedule_day' => $schedule->schedule_day,
                    'pickup_time_start' => $schedule->pickup_time_start,
                    'scheduled_pickup_at' => $schedule->scheduled_pickup_at?->format('Y-m-d H:i:s'),
                    'waste_summary' => $schedule->waste_summary,
                    'estimated_weights' => $schedule->estimated_weights,
                    'notes' => $schedule->notes,
                    'assigned_at' => $schedule->assigned_at?->format('Y-m-d H:i:s'),
                ],
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::error("Schedule {$id} not found");
            
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak ditemukan',
            ], 404);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error accepting schedule {$id}: " . $e->getMessage());
            Log::error($e->getTraceAsString());
            
            return response()->json([
                'success' => false,
                'message' => 'Gagal menerima jadwal: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get available schedules (pending)
     * 
     * GET /api/mitra/pickup-schedules/available
     * 
     * Untuk list jadwal yang bisa diterima mitra
     */
    public function availableSchedules(Request $request)
    {
        try {
            $mitra = Auth::user();

            // Get pending schedules that are not assigned yet
            $query = PickupSchedule::where('status', 'pending')
                ->whereNull('assigned_mitra_id')
                ->with('user:id,name,phone,profile_picture')
                ->orderBy('scheduled_pickup_at', 'asc');

            // Optional: Filter by distance (if mitra has lat/long)
            // TODO: Implement distance-based filtering

            // Pagination
            $perPage = $request->get('per_page', 20);
            $schedules = $query->paginate($perPage);

            // Transform data to include GPS coordinates
            $schedules->getCollection()->transform(function ($schedule) {
                $schedule->pickup_location = [
                    'latitude' => $schedule->pickup_latitude ? (float) $schedule->pickup_latitude : null,
                    'longitude' => $schedule->pickup_longitude ? (float) $schedule->pickup_longitude : null,
                    'formatted_address' => $schedule->pickup_address_full ?? $schedule->pickup_address,
                ];
                return $schedule;
            });

            return response()->json([
                'success' => true,
                'message' => 'Available schedules retrieved',
                'data' => $schedules,
            ]);
            
        } catch (\Exception $e) {
            Log::error("Error getting available schedules: " . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get mitra's accepted schedules
     * 
     * GET /api/mitra/pickup-schedules/my-schedules
     * 
     * Untuk list jadwal yang sudah diterima mitra
     */
    public function mySchedules(Request $request)
    {
        try {
            $mitra = Auth::user();
            
            // Get schedules assigned to this mitra
            $query = PickupSchedule::where('assigned_mitra_id', $mitra->id)
                ->with('user:id,name,phone,profile_picture')
                ->orderBy('scheduled_pickup_at', 'asc');

            // Filter by status if provided
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            } else {
                // Default: only show active schedules
                $query->whereIn('status', ['assigned', 'on_the_way', 'arrived']);
            }

            // Filter by date range
            if ($request->filled('date_from')) {
                $query->whereDate('scheduled_pickup_at', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->whereDate('scheduled_pickup_at', '<=', $request->date_to);
            }

            $perPage = $request->get('per_page', 20);
            $schedules = $query->paginate($perPage);

            // Transform data to include GPS coordinates
            $schedules->getCollection()->transform(function ($schedule) {
                $schedule->pickup_location = [
                    'latitude' => $schedule->pickup_latitude ? (float) $schedule->pickup_latitude : null,
                    'longitude' => $schedule->pickup_longitude ? (float) $schedule->pickup_longitude : null,
                    'formatted_address' => $schedule->pickup_address_full ?? $schedule->pickup_address,
                ];
                return $schedule;
            });

            return response()->json([
                'success' => true,
                'message' => 'My schedules retrieved',
                'data' => $schedules,
            ]);
            
        } catch (\Exception $e) {
            Log::error("Error getting my schedules: " . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mitra start journey (optional)
     * 
     * POST /api/mitra/pickup-schedules/{id}/start-journey
     * 
     * Update status ke 'on_the_way'
     */
    public function startJourney($id)
    {
        try {
            $schedule = PickupSchedule::findOrFail($id);
            $mitra = Auth::user();

            // Authorization: hanya mitra yang di-assign
            if ($schedule->assigned_mitra_id !== $mitra->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Anda tidak memiliki akses ke jadwal ini',
                ], 403);
            }

            // Validasi status
            if (!in_array($schedule->status, ['assigned'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Status jadwal tidak valid untuk memulai perjalanan',
                    'current_status' => $schedule->status,
                ], 400);
            }

            $schedule->update([
                'status' => 'on_the_way',
                'on_the_way_at' => now(),
            ]);

            Log::info("Mitra {$mitra->id} started journey for schedule {$id}");

            return response()->json([
                'success' => true,
                'message' => 'Perjalanan dimulai',
                'data' => $schedule->fresh(),
            ]);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak ditemukan',
            ], 404);
            
        } catch (\Exception $e) {
            Log::error("Error starting journey for schedule {$id}: " . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mitra arrived at location (optional)
     * 
     * POST /api/mitra/pickup-schedules/{id}/arrived
     * 
     * Update status ke 'arrived'
     */
    public function markArrived($id)
    {
        try {
            $schedule = PickupSchedule::findOrFail($id);
            $mitra = Auth::user();

            // Authorization
            if ($schedule->assigned_mitra_id !== $mitra->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 403);
            }

            // Validasi status
            if ($schedule->status !== 'on_the_way') {
                return response()->json([
                    'success' => false,
                    'message' => 'Status tidak valid. Mitra harus dalam perjalanan untuk mark arrived.',
                    'current_status' => $schedule->status,
                ], 400);
            }

            $schedule->update([
                'status' => 'arrived',
                'arrived_at' => now(),
            ]);

            Log::info("Mitra {$mitra->id} arrived at location for schedule {$id}");

            return response()->json([
                'success' => true,
                'message' => 'Mitra sudah tiba di lokasi',
                'data' => $schedule->fresh(),
            ]);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak ditemukan',
            ], 404);
            
        } catch (\Exception $e) {
            Log::error("Error marking arrived for schedule {$id}: " . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Complete pickup (sudah berfungsi di controller lain, tapi dipindah ke sini)
     * 
     * POST /api/mitra/pickup-schedules/{id}/complete
     * 
     * Input: total_weight_kg, photo_proof
     */
    public function completePickup(Request $request, $id)
    {
        try {
            $validated = $request->validate([
                'total_weight_kg' => 'required|numeric|min:0.1|max:1000',
                'actual_weights' => 'nullable|array',
                'actual_weights.*.type' => 'required_with:actual_weights|string',
                'actual_weights.*.weight' => 'required_with:actual_weights|numeric|min:0',
                'photo_proof' => 'nullable|string',
                'pickup_photos' => 'nullable|array',
                'pickup_photos.*' => 'string',
                'notes' => 'nullable|string|max:500',
            ]);

            $schedule = PickupSchedule::findOrFail($id);
            $mitra = Auth::user();

            // Authorization
            if ($schedule->assigned_mitra_id !== $mitra->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 403);
            }

            // Validasi status
            if (!$schedule->canBeCompleted()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Status tidak valid untuk menyelesaikan pickup',
                    'current_status' => $schedule->status,
                ], 400);
            }

            // Calculate points (1kg = 10 points)
            $points = (int)($validated['total_weight_kg'] * 10);

            // Prepare photo array
            $photos = [];
            if (isset($validated['photo_proof'])) {
                $photos[] = $validated['photo_proof'];
            }
            if (isset($validated['pickup_photos'])) {
                $photos = array_merge($photos, $validated['pickup_photos']);
            }

            DB::beginTransaction();

            // Update schedule
            $schedule->update([
                'status' => 'completed',
                'total_weight' => $validated['total_weight_kg'],
                'total_points' => $points,
                'actual_weights' => $validated['actual_weights'] ?? null,
                'completed_at' => now(),
                'pickup_photos' => !empty($photos) ? $photos : null,
                'notes' => isset($validated['notes']) 
                    ? ($schedule->notes ? $schedule->notes . "\n\nMitra: " . $validated['notes'] : $validated['notes'])
                    : $schedule->notes,
            ]);

            // Update user points
            $user = $schedule->user;
            if ($user) {
                $user->increment('total_points', $points);
                Log::info("User {$user->id} earned {$points} points from schedule {$id}");
            }

            DB::commit();

            Log::info("Schedule {$id} completed by mitra {$mitra->id}. Weight: {$validated['total_weight_kg']}kg, Points: {$points}");

            return response()->json([
                'success' => true,
                'message' => 'Penjemputan selesai!',
                'data' => [
                    'schedule' => $schedule->fresh()->load('user'),
                    'points_earned' => $points,
                    'total_weight_kg' => $validated['total_weight_kg'],
                    'user_total_points' => $user?->total_points,
                ],
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $e->errors(),
            ], 422);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak ditemukan',
            ], 404);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error completing schedule {$id}: " . $e->getMessage());
            Log::error($e->getTraceAsString());
            
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get schedule detail
     * 
     * GET /api/mitra/pickup-schedules/{id}
     */
    public function show($id)
    {
        try {
            $mitra = Auth::user();
            $schedule = PickupSchedule::with(['user', 'mitra'])->findOrFail($id);

            // Authorization: mitra can view pending or their own assigned schedules
            if ($schedule->status !== 'pending' && $schedule->assigned_mitra_id !== $mitra->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'message' => 'Schedule detail retrieved',
                'data' => $schedule,
            ]);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak ditemukan',
            ], 404);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }
}
