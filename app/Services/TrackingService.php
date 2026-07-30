<?php

namespace App\Services;

use App\Models\PickupSchedule;
use App\Models\PickupLiveTracking;
use App\Models\PickupTrackingLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class TrackingService
{
    /**
     * Calculate distance between two coordinates using Haversine formula
     * Returns distance in meters
     * 
     * @param float $lat1 Latitude point 1
     * @param float $lon1 Longitude point 1
     * @param float $lat2 Latitude point 2
     * @param float $lon2 Longitude point 2
     * @return int Distance in meters
     */
    public function calculateDistance(
        float $lat1,
        float $lon1,
        float $lat2,
        float $lon2
    ): int {
        $earthRadius = 6371000; // Earth radius in meters

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        $distance = $earthRadius * $c;

        return (int) round($distance);
    }

    /**
     * Estimate arrival time based on distance and speed
     * 
     * @param int $distanceMeters Distance in meters
     * @param float|null $currentSpeedKmh Current speed in km/h (optional)
     * @return Carbon|null Estimated arrival time
     */
    public function estimateArrivalTime(
        int $distanceMeters,
        ?float $currentSpeedKmh = null
    ): ?Carbon {
        // Use current speed if available and reasonable (> 5 km/h)
        // Otherwise use average city speed (20 km/h)
        $speedKmh = ($currentSpeedKmh && $currentSpeedKmh > 5)
            ? $currentSpeedKmh
            : 20;

        // Convert km/h to m/s
        $speedMs = ($speedKmh * 1000) / 3600;

        // Prevent division by zero
        if ($speedMs <= 0) {
            $speedMs = 5.56; // Default to 20 km/h
        }

        // Calculate ETA in seconds
        $etaSeconds = $distanceMeters / $speedMs;

        // Add 20% buffer for traffic and stops
        $etaSeconds *= 1.2;

        // Add buffer time (minimum 2 minutes)
        $etaSeconds = max($etaSeconds, 120);

        return now()->addSeconds((int) $etaSeconds);
    }

    /**
     * Update mitra location and calculate tracking metrics
     * 
     * @param PickupSchedule $schedule The pickup schedule
     * @param float $latitude Mitra's current latitude
     * @param float $longitude Mitra's current longitude
     * @param array $additionalData Additional GPS data (accuracy, speed, heading, battery)
     * @return array Tracking metrics
     */
    public function updateMitraLocation(
        PickupSchedule $schedule,
        float $latitude,
        float $longitude,
        array $additionalData = []
    ): array {
        // Validate schedule has user location
        if (!$schedule->latitude || !$schedule->longitude) {
            throw new \Exception('User location not available for this schedule');
        }

        // Calculate distance to user
        $distance = $this->calculateDistance(
            $latitude,
            $longitude,
            $schedule->latitude,
            $schedule->longitude
        );

        // Estimate arrival time
        $eta = $this->estimateArrivalTime(
            $distance,
            $additionalData['speed'] ?? null
        );

        // Update live tracking table (separated to reduce write contention)
        PickupLiveTracking::updateOrCreate(
            ['pickup_schedule_id' => $schedule->id],
            [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'last_update' => now(),
                'distance_to_user_meters' => $distance,
                'estimated_arrival_time' => $eta,
            ]
        );

        // Log tracking data for history
        PickupTrackingLog::create([
            'pickup_schedule_id' => $schedule->id,
            'mitra_id' => $schedule->assigned_mitra_id,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $additionalData['accuracy'] ?? null,
            'speed' => $additionalData['speed'] ?? null,
            'heading' => $additionalData['heading'] ?? null,
            'battery_level' => $additionalData['battery_level'] ?? null,
        ]);

        Log::info('Mitra location updated', [
            'pickup_schedule_id' => $schedule->id,
            'mitra_id' => $schedule->assigned_mitra_id,
            'distance_meters' => $distance,
            'eta' => $eta->toIso8601String(),
            'speed_kmh' => $additionalData['speed'] ?? 'N/A',
        ]);

        return [
            'distance_meters' => $distance,
            'distance_km' => round($distance / 1000, 2),
            'estimated_arrival' => $eta->toIso8601String(),
            'eta_minutes' => max(1, (int) round($eta->diffInMinutes(now()))),
        ];
    }

    /**
     * Clear tracking data (when pickup completed or cancelled)
     * 
     * @param PickupSchedule $schedule
     * @return void
     */
    public function clearTrackingData(PickupSchedule $schedule): void
    {
        PickupLiveTracking::where('pickup_schedule_id', $schedule->id)->delete();

        Log::info('Tracking data cleared', [
            'pickup_schedule_id' => $schedule->id,
        ]);
    }

    /**
     * Check if location data is stale (too old)
     * 
     * @param Carbon|null $lastUpdate
     * @param int $thresholdSeconds Default 30 seconds
     * @return bool
     */
    public function isLocationStale(?Carbon $lastUpdate, int $thresholdSeconds = 30): bool
    {
        if (!$lastUpdate) {
            return true;
        }

        return $lastUpdate->diffInSeconds(now()) > $thresholdSeconds;
    }
}
