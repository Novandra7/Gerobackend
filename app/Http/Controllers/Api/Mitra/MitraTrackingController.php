<?php

namespace App\Http\Controllers\Api\Mitra;

use App\Http\Controllers\Controller;
use App\Models\PickupSchedule;
use App\Models\TrackingLog;
use App\Services\TrackingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MitraTrackingController extends Controller
{
    protected TrackingService $trackingService;

    public function __construct(TrackingService $trackingService)
    {
        $this->trackingService = $trackingService;
    }

    /**
     * Update mitra current location
     * POST /api/mitra/tracking/update-location
     * 
     * Request Body:
     * {
     *   "pickup_schedule_id": 123,
     *   "latitude": -6.200000,
     *   "longitude": 106.816666,
     *   "accuracy": 10.5,
     *   "speed": 25.0,
     *   "heading": 180,
     *   "battery_level": 85
     * }
     */
    public function updateLocation(Request $request)
    {
        try {
            $validated = $request->validate([
                'pickup_schedule_id' => 'required|integer|exists:pickup_schedules,id',
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
                'accuracy' => 'nullable|numeric|min:0',
                'speed' => 'nullable|numeric|min:0',
                'heading' => 'nullable|numeric|between:0,360',
                'battery_level' => 'nullable|integer|between:0,100',
            ]);

            $mitra = Auth::guard('sanctum')->user();

            // Find schedule and verify ownership
            $schedule = PickupSchedule::where('id', $validated['pickup_schedule_id'])
                ->where('assigned_mitra_id', $mitra->id)
                ->whereIn('status', ['on_the_way', 'arrived'])
                ->firstOrFail();

            // Update location and get tracking metrics
            $trackingData = $this->trackingService->updateMitraLocation(
                $schedule,
                $validated['latitude'],
                $validated['longitude'],
                [
                    'accuracy' => $validated['accuracy'] ?? null,
                    'speed' => $validated['speed'] ?? null,
                    'heading' => $validated['heading'] ?? null,
                    'battery_level' => $validated['battery_level'] ?? null,
                ]
            );

            // Reload live tracking data
            $schedule->load('liveTracking');
            $tracking = $schedule->liveTracking;

            return response()->json([
                'success' => true,
                'message' => 'Location updated successfully',
                'data' => [
                    'pickup_schedule_id' => $schedule->id,
                    'current_location' => [
                        'latitude' => $tracking?->latitude,
                        'longitude' => $tracking?->longitude,
                    ],
                    'tracking_info' => $trackingData,
                    'updated_at' => $tracking?->last_update?->toIso8601String(),
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Pickup schedule not found, already completed, or not authorized',
            ], 404);

        } catch (\Exception $e) {
            Log::error('Error updating mitra location', [
                'error' => $e->getMessage(),
                'mitra_id' => Auth::guard('sanctum')->id(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update location: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Stop tracking (when pickup completed or cancelled)
     * POST /api/mitra/tracking/stop
     * 
     * Request Body:
     * {
     *   "pickup_schedule_id": 123
     * }
     */
    public function stopTracking(Request $request)
    {
        try {
            $validated = $request->validate([
                'pickup_schedule_id' => 'required|integer|exists:pickup_schedules,id',
            ]);

            $mitra = Auth::guard('sanctum')->user();

            $schedule = PickupSchedule::where('id', $validated['pickup_schedule_id'])
                ->where('assigned_mitra_id', $mitra->id)
                ->firstOrFail();

            $this->trackingService->clearTrackingData($schedule);

            return response()->json([
                'success' => true,
                'message' => 'Tracking stopped successfully',
                'data' => [
                    'pickup_schedule_id' => $schedule->id,
                    'stopped_at' => now()->toIso8601String(),
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Error stopping tracking', [
                'error' => $e->getMessage(),
                'mitra_id' => Auth::guard('sanctum')->id(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to stop tracking',
            ], 500);
        }
    }

    /**
     * Update mitra location with new tracking_logs table
     * Alternative endpoint for new GPS tracking system
     * POST /api/mitra/tracking/update
     */
    public function updateLocationNew(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'schedule_id' => 'required|exists:pickup_schedules,id',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'speed' => 'nullable|numeric|min:0',
            'bearing' => 'nullable|numeric|min:0|max:360',
            'altitude' => 'nullable|numeric',
            'status' => 'nullable|in:on_the_way,arrived,completed'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $mitra = auth()->user();
        $schedule = PickupSchedule::findOrFail($request->schedule_id);

        // Verify mitra owns this schedule
        if ($schedule->assigned_mitra_id !== $mitra->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access to this schedule'
            ], 403);
        }

        // Get user's registered GPS coordinates (destination) from default address
        $user = $schedule->user;
        $userAddress = $user->defaultAddress;
        if (!$userAddress || !$userAddress->latitude || !$userAddress->longitude) {
            return response()->json([
                'success' => false,
                'message' => 'User GPS coordinates not available'
            ], 400);
        }

        // Calculate distance to destination
        $distance = $this->calculateDistance(
            $request->latitude,
            $request->longitude,
            $userAddress->latitude,
            $userAddress->longitude
        );

        // Create tracking log
        $tracking = TrackingLog::create([
            'schedule_id' => $schedule->id,
            'mitra_id' => $mitra->id,
            'user_id' => $user->id,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'accuracy' => $request->accuracy,
            'speed' => $request->speed,
            'bearing' => $request->bearing,
            'altitude' => $request->altitude,
            'status' => $request->status ?? 'on_the_way',
            'distance_to_destination' => $distance
        ]);

        // Auto-update schedule status if arrived
        if ($distance <= 50 && $schedule->status !== 'arrived') {
            $schedule->update(['status' => 'arrived']);
            Log::info('Schedule auto-updated to arrived', [
                'schedule_id' => $schedule->id,
                'distance' => $distance
            ]);
        }

        // Calculate ETA (simple estimation: distance / average speed)
        $avgSpeed = $request->speed ?? 5; // Default 5 m/s if not provided
        $estimatedTime = $avgSpeed > 0 ? (int) ($distance / $avgSpeed) : null;

        return response()->json([
            'success' => true,
            'message' => 'Location updated successfully',
            'data' => [
                'tracking_id' => $tracking->id,
                'schedule_id' => $schedule->id,
                'mitra_id' => $mitra->id,
                'user_id' => $user->id,
                'latitude' => (float) $tracking->latitude,
                'longitude' => (float) $tracking->longitude,
                'distance_to_destination' => round($distance, 2),
                'estimated_time' => $estimatedTime,
                'status' => $tracking->status,
                'updated_at' => $tracking->updated_at->toIso8601String()
            ]
        ]);
    }

    /**
     * Calculate distance between two GPS coordinates (Haversine formula)
     * 
     * @param float $lat1
     * @param float $lon1
     * @param float $lat2
     * @param float $lon2
     * @return float Distance in meters
     */
    private function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371000; // Earth radius in meters

        $latFrom = deg2rad($lat1);
        $lonFrom = deg2rad($lon1);
        $latTo = deg2rad($lat2);
        $lonTo = deg2rad($lon2);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
             cos($latFrom) * cos($latTo) *
             sin($lonDelta / 2) * sin($lonDelta / 2);
        
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    /**
     * Get tracking history for a schedule
     * GET /api/mitra/tracking/history/{schedule_id}
     * 
     * @param int $scheduleId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getTrackingHistory($scheduleId)
    {
        $schedule = PickupSchedule::findOrFail($scheduleId);
        $user = auth()->user();

        // Verify user access (either mitra or user who created schedule)
        if ($schedule->user_id !== $user->id && $schedule->assigned_mitra_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access'
            ], 403);
        }

        $trackingLogs = TrackingLog::where('schedule_id', $scheduleId)
            ->orderBy('created_at', 'desc')
            ->limit(100) // Limit to last 100 points
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'latitude' => (float) $log->latitude,
                    'longitude' => (float) $log->longitude,
                    'accuracy' => (float) $log->accuracy,
                    'speed' => (float) $log->speed,
                    'bearing' => (float) $log->bearing,
                    'distance_to_destination' => (float) $log->distance_to_destination,
                    'status' => $log->status,
                    'timestamp' => $log->created_at->toIso8601String()
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'schedule_id' => $schedule->id,
                'total_points' => $trackingLogs->count(),
                'tracking_logs' => $trackingLogs
            ]
        ]);
    }

    /**
     * Get real-time tracking data for user
     * GET /api/user/tracking/{schedule_id}
     * 
     * @param int $scheduleId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserTracking($scheduleId)
    {
        $user = auth()->user();
        $schedule = PickupSchedule::with(['user', 'assignedMitra'])->findOrFail($scheduleId);

        // Verify user owns this schedule
        if ($schedule->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access'
            ], 403);
        }

        // Get latest mitra location
        $latestTracking = TrackingLog::where('schedule_id', $scheduleId)
            ->orderBy('created_at', 'desc')
            ->first();

        if (!$latestTracking) {
            return response()->json([
                'success' => false,
                'message' => 'No tracking data available yet'
            ], 404);
        }

        // Calculate ETA
        $avgSpeed = $latestTracking->speed ?? 5;
        $estimatedTime = $avgSpeed > 0 
            ? (int) ($latestTracking->distance_to_destination / $avgSpeed) 
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'schedule_id' => $schedule->id,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'address' => $userAddress?->address ?? $user->defaultAddress?->address,
                    'latitude' => (float) ($userAddress?->latitude ?? $user->defaultAddress?->latitude),
                    'longitude' => (float) ($userAddress?->longitude ?? $user->defaultAddress?->longitude)
                ],
                'mitra' => [
                    'id' => $schedule->assignedMitra->id,
                    'name' => $schedule->assignedMitra->name,
                    'phone' => $schedule->assignedMitra->phone,
                    'current_location' => [
                        'latitude' => (float) $latestTracking->latitude,
                        'longitude' => (float) $latestTracking->longitude,
                        'accuracy' => (float) $latestTracking->accuracy,
                        'speed' => (float) $latestTracking->speed,
                        'bearing' => (float) $latestTracking->bearing,
                        'updated_at' => $latestTracking->created_at->toIso8601String()
                    ]
                ],
                'distance' => round($latestTracking->distance_to_destination, 2),
                'estimated_time' => $estimatedTime,
                'status' => $latestTracking->status,
                'route_polyline' => $this->generatePolyline($schedule->id)
            ]
        ]);
    }

    /**
     * Generate polyline from tracking history (for route display)
     * 
     * @param int $scheduleId
     * @return string|null
     */
    private function generatePolyline($scheduleId)
    {
        $points = TrackingLog::where('schedule_id', $scheduleId)
            ->orderBy('created_at', 'asc')
            ->get(['latitude', 'longitude'])
            ->map(function ($point) {
                return [
                    'lat' => (float) $point->latitude,
                    'lng' => (float) $point->longitude
                ];
            })
            ->toArray();

        if (empty($points)) {
            return null;
        }

        // You can use a polyline encoding library here
        // For simplicity, return JSON array
        return json_encode($points);
    }
}
