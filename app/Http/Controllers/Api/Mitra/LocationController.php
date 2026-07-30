<?php

namespace App\Http\Controllers\Api\Mitra;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

/**
 * Mitra Location Controller
 * 
 * Handles real-time GPS tracking for mitra (waste collectors)
 * Mitra app should send GPS coordinates every 10-30 seconds while active
 */
class LocationController extends Controller
{
    /**
     * Update mitra's current GPS location
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * 
     * @endpoint POST /api/mitra/update-location
     * @auth Bearer token (mitra role)
     * 
     * @bodyParam latitude float required GPS latitude (-90 to 90). Example: -6.2088
     * @bodyParam longitude float required GPS longitude (-180 to 180). Example: 106.8456
     * 
     * @response 200 {
     *   "success": true,
     *   "message": "Location updated successfully",
     *   "data": {
     *     "mitra_id": 5,
     *     "current_location": {
     *       "latitude": -6.2088,
     *       "longitude": 106.8456,
     *       "last_update": "2025-12-03 10:30:45"
     *     }
     *   }
     * }
     * 
     * @response 422 {
     *   "success": false,
     *   "message": "Validation error",
     *   "errors": {
     *     "latitude": ["The latitude field is required."]
     *   }
     * }
     */
    public function updateLocation(Request $request)
    {
        // Validate GPS coordinates
        $validator = Validator::make($request->all(), [
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ], [
            'latitude.required' => 'GPS latitude is required',
            'latitude.numeric' => 'Latitude must be a number',
            'latitude.between' => 'Latitude must be between -90 and 90',
            'longitude.required' => 'GPS longitude is required',
            'longitude.numeric' => 'Longitude must be a number',
            'longitude.between' => 'Longitude must be between -180 and 180',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $mitra = $request->user();
            
            // Verify user is actually a mitra
            if ($mitra->role !== 'mitra') {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Only mitra can update location.',
                ], 403);
            }

            // Update mitra's current location via mitraProfile
            $mitra->mitraProfile()->updateOrCreate(
                ['user_id' => $mitra->id],
                [
                    'current_latitude' => $request->latitude,
                    'current_longitude' => $request->longitude,
                    'last_location_update' => now(),
                ]
            );

            // Log location update for debugging/analytics
            Log::info('Mitra location updated', [
                'mitra_id' => $mitra->id,
                'mitra_name' => $mitra->name,
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'timestamp' => now()->toDateTimeString(),
            ]);

            $mitraProfile = $mitra->mitraProfile;

            return response()->json([
                'success' => true,
                'message' => 'Location updated successfully',
                'data' => [
                    'mitra_id' => $mitra->id,
                    'current_location' => [
                        'latitude' => (float) $mitraProfile->current_latitude,
                        'longitude' => (float) $mitraProfile->current_longitude,
                        'last_update' => $mitraProfile->last_location_update->format('Y-m-d H:i:s'),
                    ]
                ]
            ], 200);

        } catch (\Exception $e) {
            Log::error('Failed to update mitra location', [
                'mitra_id' => $request->user()->id ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update location. Please try again.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Get mitra's current location
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * 
     * @endpoint GET /api/mitra/my-location
     * @auth Bearer token (mitra role)
     * 
     * @response 200 {
     *   "success": true,
     *   "data": {
     *     "mitra_id": 5,
     *     "name": "Ahmad Kurniawan",
     *     "current_location": {
     *       "latitude": -6.2088,
     *       "longitude": 106.8456,
     *       "last_update": "2025-12-03 10:30:45"
     *     },
     *     "is_location_active": true
     *   }
     * }
     */
    public function getMyLocation(Request $request)
    {
        try {
            $mitra = $request->user();
            
            // Check if location has been updated recently (within last 5 minutes)
            $mitraProfile = $mitra->mitraProfile;
            $isLocationActive = $mitraProfile?->last_location_update && 
                                $mitraProfile->last_location_update->diffInMinutes(now()) <= 5;

            return response()->json([
                'success' => true,
                'data' => [
                    'mitra_id' => $mitra->id,
                    'name' => $mitra->name,
                    'current_location' => [
                        'latitude' => $mitraProfile?->current_latitude ? (float) $mitraProfile->current_latitude : null,
                        'longitude' => $mitraProfile?->current_longitude ? (float) $mitraProfile->current_longitude : null,
                        'last_update' => $mitraProfile?->last_location_update ? $mitraProfile->last_location_update->format('Y-m-d H:i:s') : null,
                    ],
                    'is_location_active' => $isLocationActive,
                ]
            ], 200);

        } catch (\Exception $e) {
            Log::error('Failed to get mitra location', [
                'mitra_id' => $request->user()->id ?? null,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to get location',
            ], 500);
        }
    }
}
