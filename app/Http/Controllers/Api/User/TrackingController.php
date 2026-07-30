<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\PickupSchedule;
use App\Models\PickupLiveTracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * User Tracking Controller
 * 
 * Provides real-time tracking of mitra location for active pickup schedules
 * Includes distance calculation and ETA estimation
 */
class TrackingController extends Controller
{
    public function show(Request $request, $scheduleId)
    {
        try {
            $user = $request->user();

            // Find the pickup schedule with relationships
            $schedule = PickupSchedule::with(['user', 'mitra'])
                ->where('id', $scheduleId)
                ->where('user_id', $user->id)
                ->first();

            if (!$schedule) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pickup schedule not found or you do not have permission to view it',
                ], 404);
            }

            // Check if mitra is assigned
            if (!$schedule->assigned_mitra_id || !$schedule->mitra) {
                return response()->json([
                    'success' => false,
                    'message' => 'No mitra assigned to this schedule yet',
                    'data' => [
                        'schedule_id' => $schedule->id,
                        'status' => $schedule->status,
                        'user_location' => [
                            'latitude' => $schedule->latitude ? (float) number_format($schedule->latitude, 8, '.', '') : null,
                            'longitude' => $schedule->longitude ? (float) number_format($schedule->longitude, 8, '.', '') : null,
                            'address' => $schedule->pickup_address_full ?? $schedule->pickup_address,
                        ],
                    ]
                ], 200);
            }

            // Get live tracking data from pickup_live_tracking table
            $liveTracking = PickupLiveTracking::where('pickup_schedule_id', $schedule->id)->first();

            // Use live tracking data if available, otherwise fallback to mitra profile
            $mitraLatitude = null;
            $mitraLongitude = null;
            $lastUpdate = null;
            $estimatedArrival = null;
            $distanceMeters = null;

            if ($liveTracking && $liveTracking->latitude && $liveTracking->longitude) {
                // Use data from pickup_live_tracking table (most accurate)
                $mitraLatitude = $liveTracking->latitude;
                $mitraLongitude = $liveTracking->longitude;
                $lastUpdate = $liveTracking->last_update;
                $estimatedArrival = $liveTracking->estimated_arrival_time;
                $distanceMeters = $liveTracking->distance_to_user_meters;
            } else {
                // Fallback to mitra profile
                $mitraProfile = $schedule->mitra->mitraProfile;
                if ($mitraProfile && $mitraProfile->current_latitude && $mitraProfile->current_longitude) {
                    $mitraLatitude = $mitraProfile->current_latitude;
                    $mitraLongitude = $mitraProfile->current_longitude;
                    $lastUpdate = $mitraProfile->last_location_update;
                }
            }

            // Check if mitra location is available
            if (!$mitraLatitude || !$mitraLongitude) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mitra location not available yet. Please wait for mitra to enable GPS.',
                    'data' => [
                        'schedule_id' => $schedule->id,
                        'status' => $schedule->status,
                        'mitra' => [
                            'id' => $schedule->mitra->id,
                            'name' => $schedule->mitra->name,
                            'phone' => $schedule->mitra->phone,
                        ],
                    ]
                ], 200);
            }

            // Calculate distance using Haversine formula (in km)
            $distanceKm = $this->calculateDistance(
                $schedule->latitude,
                $schedule->longitude,
                $mitraLatitude,
                $mitraLongitude
            );

            // Use distance from tracking table if available, otherwise calculate
            if ($distanceMeters === null) {
                $distanceMeters = (int) ($distanceKm * 1000); // Convert km to meters
            } else {
                $distanceKm = $distanceMeters / 1000; // Convert meters to km
            }

            // Use estimated arrival from tracking table if available, otherwise calculate
            if ($estimatedArrival === null) {
                // Estimate arrival time (assuming 30 km/h average speed in city)
                $estimatedMinutes = $distanceKm > 0 ? round(($distanceKm / 30) * 60) : 0;
            } else {
                // Calculate minutes from now to estimated arrival
                $estimatedMinutes = max(0, now()->diffInMinutes($estimatedArrival, false));
            }

            // Check if mitra location is active (updated within last 5 minutes)
            $isLocationActive = $lastUpdate && $lastUpdate->diffInMinutes(now()) <= 5;

            // Get mitra profile for vehicle info
            $mitraProfile = $schedule->mitra->mitraProfile;
            // return response()->json([
            //     'estimated_arrival_time' => $estimatedMinutes
            // ], 200);

            return response()->json([
                'success' => true,
                'data' => [
                    'schedule_id' => $schedule->id,
                    'status' => $schedule->status,
                    'scheduled_date' => $schedule->scheduled_date,
                    'scheduled_time' => $schedule->scheduled_time ? substr($schedule->scheduled_time, 0, 5) : null,
                    'user_location' => [
                        'latitude' => $schedule->latitude ? (float) number_format($schedule->latitude, 8, '.', '') : null,
                        'longitude' => $schedule->longitude ? (float) number_format($schedule->longitude, 8, '.', '') : null,
                        'address' => $schedule->pickup_address_full ?? $schedule->pickup_address,
                    ],
                    'mitra_location' => [
                        'latitude' => (float) number_format($mitraLatitude, 8, '.', ''),
                        'longitude' => (float) number_format($mitraLongitude, 8, '.', ''),
                        'last_update' => $lastUpdate ? $lastUpdate->format('Y-m-d H:i:s') : null,
                        'is_active' => $isLocationActive,
                    ],
                    'mitra' => [
                        'id' => $schedule->mitra->id,
                        'name' => $schedule->mitra->name,
                        'phone' => $schedule->mitra->phone,
                        'vehicle_plate' => $mitraProfile->vehicle_plate ?? 'N/A',
                        'photo' => $schedule->mitra->profile_picture ?? null,
                    ],
                    'distance_km' => round($distanceKm, 2),
                    'distance_meters' => $distanceMeters,
                    'estimated_arrival_minutes' => max(1, $estimatedMinutes), // At least 1 minute
                    'estimated_arrival_time' => $estimatedArrival ? $estimatedArrival->format('Y-m-d H:i:s') : null,
                ]
            ], 200);
        } catch (\Exception $e) {
            Log::error('Failed to get tracking data', [
                'user_id' => $request->user()->id ?? null,
                'schedule_id' => $scheduleId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to get tracking data. Please try again.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Calculate distance between two GPS coordinates using Haversine formula
     * 
     * @param float|null $lat1 Starting latitude
     * @param float|null $lon1 Starting longitude
     * @param float|null $lat2 Destination latitude
     * @param float|null $lon2 Destination longitude
     * @return float Distance in kilometers
     */
    private function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        // Return 0 if any coordinate is missing
        if (is_null($lat1) || is_null($lon1) || is_null($lat2) || is_null($lon2)) {
            return 0;
        }

        // Earth radius in kilometers
        $earthRadius = 6371;

        // Convert degrees to radians
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        // Haversine formula
        $a = sin($dLat / 2) * sin($dLat / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $distance = $earthRadius * $c;

        return $distance;
    }

    /**
     * Get tracking history for a schedule (all location updates)
     * 
     * @param Request $request
     * @param int $scheduleId
     * @return \Illuminate\Http\JsonResponse
     * 
     * @endpoint GET /api/user/tracking/{scheduleId}/history
     * @auth Bearer token (end_user role)
     */
    public function history(Request $request, $scheduleId)
    {
        try {
            $user = $request->user();

            $schedule = PickupSchedule::with(['mitra'])
                ->where('id', $scheduleId)
                ->where('user_id', $user->id)
                ->first();

            if (!$schedule) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pickup schedule not found',
                ], 404);
            }

            // TODO: In future, implement location_tracking_logs table to store historical GPS data
            // For now, return current location only

            return response()->json([
                'success' => true,
                'message' => 'Tracking history not yet implemented. Use /api/user/tracking/{id} for current location.',
                'data' => [
                    'schedule_id' => $schedule->id,
                    'status' => $schedule->status,
                    'note' => 'Future feature: Will store all GPS location updates in a separate tracking_logs table',
                ]
            ], 200);
        } catch (\Exception $e) {
            Log::error('Failed to get tracking history', [
                'user_id' => $request->user()->id ?? null,
                'schedule_id' => $scheduleId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to get tracking history',
            ], 500);
        }
    }
}
