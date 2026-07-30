<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\PickupSchedule;
use Illuminate\Http\Request;
use Carbon\Carbon;

class PickupScheduleController extends Controller
{
    /**
     * ✅ CRITICAL FUNCTION: Get user's pickup schedules
     * Used by Flutter app for polling (every 10-30 seconds)
     * 
     * This endpoint is polled automatically by Flutter to detect status changes
     * and trigger popup notifications when mitra accepts schedule.
     * 
     * Updated: December 10, 2025 - Fix datetime display
     * Flutter now uses schedule_date + pickup_time_start instead of created_at
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Get all user's schedules with mitra relationship
        // ⚠️ CRITICAL: Must load 'mitra' or 'assignedMitra' for mitra_name accessor
        $schedules = PickupSchedule::where('user_id', $user->id)
            ->with('mitra:id,name,phone')  // Load mitra relationship for accessor
            ->orderBy('scheduled_pickup_at', 'desc')
            ->get();

        // Format data according to frontend requirements
        // ⚠️ IMPORTANT: Use accessors from model (schedule_day, pickup_time_start, mitra_name)
        // These are automatically added via $appends in PickupSchedule model
        $data = $schedules->map(function ($schedule) {
            return [
                'id' => $schedule->id,
                'user_id' => $schedule->user_id,
                'status' => $schedule->status,  // ⚠️ Flutter checks this for status changes!
                'pickup_address' => $schedule->pickup_address,
                
                // ✅ CRITICAL FIX: Send schedule_date explicitly for Flutter datetime display
                // Flutter app uses this to show correct scheduled date, NOT created_at
                'schedule_date' => $schedule->scheduled_pickup_at?->format('Y-m-d'),  // YYYY-MM-DD
                
                'schedule_day' => $schedule->schedule_day,  // From accessor (auto-appended)
                'waste_type_scheduled' => $schedule->waste_type_scheduled,
                'scheduled_weight' => $schedule->scheduled_weight,  // ✅ NEW: Perkiraan berat terjadwal
                
                // ✅ CRITICAL FIX: Send pickup_time_start explicitly (HH:mm:ss format)
                // This is the TIME component from scheduled_pickup_at, not from created_at
                'pickup_time_start' => $schedule->scheduled_pickup_at?->format('H:i:s'),  // HH:mm:ss
                'pickup_time_end' => $schedule->pickup_time_end,
                
                // ✅ ADDITIONAL: Send full scheduled datetime for compatibility
                'scheduled_at' => $schedule->scheduled_pickup_at?->format('Y-m-d H:i:s'),
                'scheduled_pickup_at' => $schedule->scheduled_pickup_at?->format('Y-m-d H:i:s'),
                
                'waste_summary' => $schedule->waste_summary,
                'total_estimated_weight' => $schedule->total_estimated_weight,
                'mitra_id' => $schedule->assigned_mitra_id,
                'mitra_name' => $schedule->mitra_name,  // From accessor (auto-appended)
                'mitra_phone' => $schedule->mitra?->phone,
                'total_weight_kg' => $schedule->total_weight,
                'total_points' => $schedule->total_weight ? (int)($schedule->total_weight * 10) : null,
                
                // ⚠️ created_at is for audit only, NOT for display datetime
                'created_at' => $schedule->created_at?->toIso8601String(),
                'updated_at' => $schedule->updated_at?->toIso8601String(),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Success',
            'data' => $data
        ]);
    }

    /**
     * Get single schedule detail
     * Updated: December 10, 2025 - Fix datetime display
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $user = auth()->user();
        
        $schedule = PickupSchedule::where('user_id', $user->id)
            ->where('id', $id)
            ->with('assignedMitra:id,name,phone,vehicle_type,vehicle_plate')
            ->firstOrFail();

        // Parse scheduled_pickup_at for dynamic formatting
        $scheduledAt = $schedule->scheduled_pickup_at ? Carbon::parse($schedule->scheduled_pickup_at) : null;
        
        if ($scheduledAt) {
            Carbon::setLocale('id');
            $scheduleDay = $scheduledAt->translatedFormat('l, d M Y');
            $pickupTimeStart = $scheduledAt->format('H:i');
            $scheduleDate = $scheduledAt->format('Y-m-d');  // ✅ NEW: Separate date component
        } else {
            $scheduleDay = null;
            $pickupTimeStart = null;
            $scheduleDate = null;
        }

        // Convert pickup_photos to full URLs
        $photosWithUrls = [];
        if (!empty($schedule->pickup_photos)) {
            $photos = is_array($schedule->pickup_photos) 
                ? $schedule->pickup_photos 
                : json_decode($schedule->pickup_photos, true);
            
            if (is_array($photos)) {
                foreach ($photos as $photo) {
                    if (str_starts_with($photo, 'http://') || str_starts_with($photo, 'https://')) {
                        $photosWithUrls[] = $photo;
                    } else {
                        $photosWithUrls[] = url(ltrim($photo, '/'));
                    }
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Schedule detail retrieved successfully',
            'data' => [
                'id' => $schedule->id,
                'status' => $schedule->status,
                'pickup_address' => $schedule->pickup_address,
                'latitude' => (float) $schedule->latitude,
                'longitude' => (float) $schedule->longitude,
                
                // ✅ CRITICAL FIX: Send schedule_date explicitly
                'schedule_date' => $scheduleDate,  // YYYY-MM-DD
                
                'schedule_day' => $scheduleDay,
                'pickup_time_start' => $pickupTimeStart,  // HH:mm
                
                // ✅ ADDITIONAL: Full scheduled datetime
                'scheduled_at' => $schedule->scheduled_pickup_at?->format('Y-m-d H:i:s'),
                'scheduled_pickup_at' => $schedule->scheduled_pickup_at?->format('Y-m-d H:i:s'),
                
                'waste_type_scheduled' => $schedule->waste_type_scheduled,
                'scheduled_weight' => $schedule->scheduled_weight,  // ✅ NEW: Perkiraan berat terjadwal
                'is_scheduled_active' => $schedule->is_scheduled_active,
                'estimated_weights' => $schedule->estimated_weights,
                'total_estimated_weight' => $schedule->total_estimated_weight,
                'actual_weights' => $schedule->actual_weights,
                'total_weight_kg' => $schedule->total_weight,
                'total_points' => $schedule->total_weight ? (int)($schedule->total_weight * 10) : null,
                'notes' => $schedule->notes,
                'mitra' => $schedule->assignedMitra ? [
                    'id' => $schedule->assignedMitra->id,
                    'name' => $schedule->assignedMitra->name,
                    'phone' => $schedule->assignedMitra->phone,
                    'vehicle_type' => $schedule->assignedMitra->mitraProfile?->vehicle_type ?? 'N/A',
                    'vehicle_plate' => $schedule->assignedMitra->mitraProfile?->vehicle_plate ?? 'N/A',
                ] : null,
                'pickup_photos' => $photosWithUrls,
                'assigned_at' => $schedule->assigned_at?->format('Y-m-d H:i:s'),
                'on_the_way_at' => $schedule->on_the_way_at?->format('Y-m-d H:i:s'),
                'picked_up_at' => $schedule->picked_up_at?->format('Y-m-d H:i:s'),
                'completed_at' => $schedule->completed_at?->format('Y-m-d H:i:s'),
                'updated_at' => $schedule->updated_at?->toIso8601String(),
                
                // ⚠️ created_at is for audit only, NOT for display datetime
                'created_at' => $schedule->created_at?->format('Y-m-d H:i:s'),
            ]
        ]);
    }
}
