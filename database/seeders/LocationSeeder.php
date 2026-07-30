<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\PickupSchedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Location Seeder
 * 
 * Populates GPS coordinates for:
 * 1. End users - Fixed address in Jakarta area
 * 2. Mitra - Current location in Jakarta area
 * 3. Pickup schedules - Based on user address
 */
class LocationSeeder extends Seeder
{
    /**
     * Jakarta area coordinates (different districts)
     * Real coordinates from Jakarta, Indonesia
     */
    private $jakartaAreas = [
        'pusat' => [
            'name' => 'Jakarta Pusat',
            'lat' => -6.2088,
            'lng' => 106.8456,
            'streets' => [
                'Jl. Sudirman',
                'Jl. Thamrin',
                'Jl. Wahid Hasyim',
                'Jl. Sabang',
                'Jl. Cikini Raya',
            ],
        ],
        'selatan' => [
            'name' => 'Jakarta Selatan',
            'lat' => -6.2608,
            'lng' => 106.7834,
            'streets' => [
                'Jl. Kemang Raya',
                'Jl. Senopati',
                'Jl. Cilandak',
                'Jl. Fatmawati',
                'Jl. TB Simatupang',
            ],
        ],
        'utara' => [
            'name' => 'Jakarta Utara',
            'lat' => -6.1385,
            'lng' => 106.8631,
            'streets' => [
                'Jl. Pluit',
                'Jl. Kelapa Gading',
                'Jl. Sunter',
                'Jl. Ancol',
                'Jl. Pantai Indah',
            ],
        ],
        'timur' => [
            'name' => 'Jakarta Timur',
            'lat' => -6.2250,
            'lng' => 106.9004,
            'streets' => [
                'Jl. Cakung',
                'Jl. Rawamangun',
                'Jl. Klender',
                'Jl. Matraman',
                'Jl. Jatinegara',
            ],
        ],
        'barat' => [
            'name' => 'Jakarta Barat',
            'lat' => -6.1675,
            'lng' => 106.7593,
            'streets' => [
                'Jl. Panjang',
                'Jl. Kebon Jeruk',
                'Jl. Meruya',
                'Jl. Cengkareng',
                'Jl. Tanjung Duren',
            ],
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Log::info('Starting LocationSeeder...');

        DB::beginTransaction();

        try {
            // 1. Update end users with address coordinates
            $this->seedUserAddresses();

            // 2. Update mitra with current location
            $this->seedMitraLocations();

            // 3. Update pickup schedules with pickup location
            $this->seedPickupScheduleLocations();

            DB::commit();
            
            Log::info('LocationSeeder completed successfully!');
            $this->command->info('✅ GPS coordinates populated successfully!');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('LocationSeeder failed: ' . $e->getMessage());
            $this->command->error('❌ Failed to populate GPS coordinates: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Seed end user addresses with GPS coordinates
     */
    private function seedUserAddresses(): void
    {
        $users = User::where('role', 'end_user')->get();
        $areaKeys = array_keys($this->jakartaAreas);
        $updatedCount = 0;

        foreach ($users as $index => $user) {
            // Distribute users across Jakarta areas
            $areaKey = $areaKeys[$index % count($areaKeys)];
            $area = $this->jakartaAreas[$areaKey];

            // Add random offset to create unique locations (within ~500m radius)
            $latOffset = (rand(-50, 50) / 10000); // ~0.005 degrees ≈ 500m
            $lngOffset = (rand(-50, 50) / 10000);

            $latitude = $area['lat'] + $latOffset;
            $longitude = $area['lng'] + $lngOffset;

            // Generate realistic street address
            $streetIndex = $index % count($area['streets']);
            $streetName = $area['streets'][$streetIndex];
            $houseNumber = rand(1, 999);
            $address = "{$streetName} No. {$houseNumber}, {$area['name']}, DKI Jakarta";

            // Update user's default address (in user_addresses table)
            $defaultAddress = $user->defaultAddress;
            if ($defaultAddress) {
                $defaultAddress->update([
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'address' => $address,
                ]);
            } else {
                $user->addresses()->create([
                    'label' => 'Alamat Utama',
                    'address' => $address,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'is_default' => true,
                ]);
            }

            $updatedCount++;
        }

        $this->command->info("✅ Updated {$updatedCount} end user addresses");
        Log::info("Updated {$updatedCount} end user addresses with GPS coordinates");
    }

    /**
     * Seed mitra current locations with GPS coordinates
     */
    private function seedMitraLocations(): void
    {
        $mitras = User::where('role', 'mitra')->get();
        $areaKeys = array_keys($this->jakartaAreas);
        $updatedCount = 0;

        foreach ($mitras as $index => $mitra) {
            // Place mitra in random Jakarta area (simulating they are moving around)
            $areaKey = $areaKeys[rand(0, count($areaKeys) - 1)];
            $area = $this->jakartaAreas[$areaKey];

            // Add random offset to simulate real-time movement
            $latOffset = (rand(-100, 100) / 10000); // ~1km radius
            $lngOffset = (rand(-100, 100) / 10000);

            $latitude = $area['lat'] + $latOffset;
            $longitude = $area['lng'] + $lngOffset;

            // Update mitra profile with current location
            $mitra->mitraProfile()->updateOrCreate(
                ['user_id' => $mitra->id],
                [
                    'current_latitude' => $latitude,
                    'current_longitude' => $longitude,
                    'last_location_update' => now()->subMinutes(rand(0, 30)),
                ]
            );

            $updatedCount++;
        }

        $this->command->info("✅ Updated {$updatedCount} mitra locations");
        Log::info("Updated {$updatedCount} mitra with current GPS locations");
    }

    /**
     * Seed pickup schedule locations (copy from user addresses)
     */
    private function seedPickupScheduleLocations(): void
    {
        $schedules = PickupSchedule::with('user')->get();
        $updatedCount = 0;
        $skippedCount = 0;

        foreach ($schedules as $schedule) {
            if (!$schedule->user) {
                $skippedCount++;
                continue;
            }

            // Copy GPS coordinates from user's default address
            $defaultAddress = $schedule->user->defaultAddress;
            $schedule->update([
                'pickup_latitude' => $defaultAddress?->latitude,
                'pickup_longitude' => $defaultAddress?->longitude,
                'pickup_address_full' => $defaultAddress?->address ?? $schedule->pickup_address,
            ]);

            $updatedCount++;
        }

        $this->command->info("✅ Updated {$updatedCount} pickup schedule locations");
        if ($skippedCount > 0) {
            $this->command->warn("⚠️  Skipped {$skippedCount} schedules (no user found)");
        }
        
        Log::info("Updated {$updatedCount} pickup schedules with GPS coordinates");
        if ($skippedCount > 0) {
            Log::warning("Skipped {$skippedCount} pickup schedules (no user found)");
        }
    }

    /**
     * Helper: Calculate distance between two points (for debugging)
     */
    private function calculateDistance($lat1, $lon1, $lat2, $lon2): float
    {
        $earthRadius = 6371; // km

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat/2) * sin($dLat/2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon/2) * sin($dLon/2);

        $c = 2 * atan2(sqrt($a), sqrt(1-$a));
        $distance = $earthRadius * $c;

        return round($distance, 2);
    }
}
