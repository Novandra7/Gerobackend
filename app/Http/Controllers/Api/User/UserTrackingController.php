<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\PickupSchedule;
use App\Services\TrackingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class UserTrackingController extends Controller
{
    protected TrackingService $trackingService;

    public function __construct(TrackingService $trackingService)
    {
        $this->trackingService = $trackingService;
    }

    /**
     * Get mitra current location for active pickup
     * GET /api/user/tracking/{pickupScheduleId}
     * 
     * Response:
     * {
     *   "success": true,
     *   "data": {
     *     "pickup_schedule_id": 123,
     *     "status": "on_the_way",
     *     "mitra_info": {...},
     *     "user_location": {...},
     *     "mitra_location": {...},
     *     "tracking_info": {...}
     *   }
     * }
     */
    public function getTrackingInfo($pickupScheduleId)
    {
        try {
            // Get authenticated user
            $user = Auth::user();

            // Find schedule with ownership check
            $schedule = PickupSchedule::with(['assignedMitra', 'liveTracking'])
                ->findOrFail($pickupScheduleId);

            // Check ownership - return 403 if not owned by user
            if ($schedule->user_id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'This schedule does not belong to you',
                    'error_code' => 'UNAUTHORIZED_ACCESS',
                ], 403);
            }

            // Check if tracking is available - return 400 if not on_the_way or arrived
            if (!in_array($schedule->status, ['on_the_way', 'arrived'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tracking not available. Mitra has not started the journey yet',
                    'error_code' => 'TRACKING_NOT_STARTED',
                    'current_status' => $schedule->status,
                ], 400);
            }

            // Get live tracking data from separated table
            $tracking = $schedule->liveTracking;

            // Check if mitra location exists
            if (!$tracking || !$tracking->latitude || !$tracking->longitude) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mitra location not available yet',
                    'error_code' => 'LOCATION_NOT_AVAILABLE',
                ], 400);
            }

            // Check if location is stale (more than 30 seconds old)
            $isLocationStale = $this->trackingService->isLocationStale(
                $tracking->last_update,
                30
            );

            // Calculate distance_km from distance_to_user_meters
            $distanceMeters = $tracking->distance_to_user_meters ?? 0;
            $distanceKm = round($distanceMeters / 1000, 2);

            // Calculate eta_minutes from estimated_arrival_time
            $etaMinutes = $tracking->estimated_arrival_time
                ? max(1, (int) round($tracking->estimated_arrival_time->diffInMinutes(now())))
                : null;

            // Format distance for display
            $formattedDistance = $distanceKm >= 1 
                ? round($distanceKm, 1) . ' km'
                : round($distanceMeters) . ' m';

            // Format ETA for display
            $formattedEta = $etaMinutes ? $etaMinutes . ' menit' : 'Menghitung...';

            // Build response matching frontend documentation EXACTLY
            return response()->json([
                'success' => true,
                'message' => 'Tracking info retrieved successfully',
                'data' => [
                    'pickup_schedule_id' => $schedule->id,
                    'status' => $schedule->status,
                    'user_location' => [
                        'latitude' => (float) $schedule->latitude,
                        'longitude' => (float) $schedule->longitude,
                        'address' => $schedule->pickup_address,
                    ],
                    'mitra_location' => [
                        'latitude' => (float) $tracking->latitude,
                        'longitude' => (float) $tracking->longitude,
                        'last_update' => $tracking->last_update->toIso8601String(),
                        'is_stale' => $isLocationStale,
                    ],
                    'mitra_info' => [
                        'id' => $schedule->assignedMitra->id,
                        'name' => $schedule->assignedMitra->name ?? 'Mitra',
                        'phone' => $schedule->assignedMitra->phone ?? null,
                        'vehicle_number' => $schedule->assignedMitra->mitraProfile?->vehicle_plate ?? null,
                    ],
                    'tracking_info' => [
                        'distance_km' => $distanceKm,
                        'distance_meters' => (int) round($distanceMeters),
                        'eta_minutes' => $etaMinutes,
                        'formatted_distance' => $formattedDistance,
                        'formatted_eta' => $formattedEta,
                    ],
                ],
            ], 200);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Schedule not found',
                'error_code' => 'SCHEDULE_NOT_FOUND',
            ], 404);

        } catch (\Exception $e) {
            Log::error('Error getting tracking info', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
                'pickup_schedule_id' => $pickupScheduleId,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to get tracking info',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
            ], 500);
        }
    }

    /**
     * Get tracking history (for completed pickups)
     * GET /api/user/tracking/{pickupScheduleId}/history
     * 
     * Response:
     * {
     *   "success": true,
     *   "data": {
     *     "pickup_schedule_id": 123,
     *     "tracking_logs": [...],
     *     "total_points": 150
     *   }
     * }
     */
    public function getTrackingHistory($pickupScheduleId)
    {
        try {
            $schedule = PickupSchedule::where('id', $pickupScheduleId)
                ->where('user_id', Auth::id())
                ->with(['trackingLogs' => function ($query) {
                    $query->orderBy('created_at', 'asc');
                }])
                ->firstOrFail();

            $logs = $schedule->trackingLogs->map(function ($log) {
                return [
                    'latitude' => (float) $log->latitude,
                    'longitude' => (float) $log->longitude,
                    'accuracy' => $log->accuracy ? (float) $log->accuracy : null,
                    'speed' => $log->speed ? (float) $log->speed : null,
                    'heading' => $log->heading ? (float) $log->heading : null,
                    'timestamp' => $log->created_at->toIso8601String(),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'pickup_schedule_id' => $schedule->id,
                    'status' => $schedule->status,
                    'tracking_logs' => $logs,
                    'total_points' => $logs->count(),
                    'start_time' => $logs->first()['timestamp'] ?? null,
                    'end_time' => $logs->last()['timestamp'] ?? null,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Error getting tracking history', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
                'pickup_schedule_id' => $pickupScheduleId,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to get tracking history',
            ], 500);
        }
    }
}
