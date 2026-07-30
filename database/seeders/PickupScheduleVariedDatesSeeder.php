<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\PickupSchedule;
use App\Models\User;
use Carbon\Carbon;

class PickupScheduleVariedDatesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * 
     * Create pickup schedules dengan tanggal & waktu BERBEDA untuk testing
     */
    public function run(): void
    {
        echo "🗓️  Creating pickup schedules dengan tanggal BERBEDA-BEDA...\n\n";
        
        // Get all end_user IDs
        $endUsers = User::where('role', 'end_user')->pluck('id')->toArray();
        
        // Get all mitra IDs
        $mitras = User::where('role', 'mitra')->pluck('id')->toArray();
        
        if (empty($endUsers)) {
            echo "❌ No end_user found. Please run UserSeeder first.\n";
            return;
        }
        
        // Jakarta addresses with GPS (5 areas)
        $jakartaAddresses = [
            [
                'area' => 'Jakarta Selatan',
                'streets' => ['Jl. Senopati', 'Jl. Kemang Raya', 'Jl. Fatmawati', 'Jl. Prapanca', 'Jl. Blok M'],
                'latitude' => -6.2608,
                'longitude' => 106.7834,
            ],
            [
                'area' => 'Jakarta Pusat',
                'streets' => ['Jl. Sudirman', 'Jl. Thamrin', 'Jl. MH Thamrin', 'Jl. Kebon Sirih', 'Jl. Cikini'],
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ],
            [
                'area' => 'Jakarta Timur',
                'streets' => ['Jl. MT Haryono', 'Jl. Gatot Subroto', 'Jl. Cawang', 'Jl. Rawamangun', 'Jl. Pulo Gadung'],
                'latitude' => -6.2250,
                'longitude' => 106.9004,
            ],
            [
                'area' => 'Jakarta Utara',
                'streets' => ['Jl. Pluit', 'Jl. Kelapa Gading', 'Jl. Ancol', 'Jl. Sunter', 'Jl. Yos Sudarso'],
                'latitude' => -6.1385,
                'longitude' => 106.8631,
            ],
            [
                'area' => 'Jakarta Barat',
                'streets' => ['Jl. Panjang', 'Jl. Meruya', 'Jl. Daan Mogot', 'Jl. Kembangan', 'Jl. Cengkareng'],
                'latitude' => -6.1675,
                'longitude' => 106.7593,
            ],
        ];
        
        // Waste types berdasarkan hari
        $wasteTypesByDay = [
            'senin' => 'Organik',
            'selasa' => 'Anorganik',
            'rabu' => 'B3',
            'kamis' => 'Campuran',
            'jumat' => 'Organik',
            'sabtu' => 'Elektronik',
            'minggu' => 'Campuran',
        ];
        
        // Days in Indonesian
        $daysIndo = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
        
        // Statuses dengan probabilitas
        $statusPool = [
            'pending' => 40,     // 40%
            'assigned' => 25,    // 25%
            'on_the_way' => 15,  // 15%
            'arrived' => 10,     // 10%
            'completed' => 5,    // 5%
            'cancelled' => 5,    // 5%
        ];
        
        $created = 0;
        
        // Create 30 schedules dengan tanggal BERBEDA
        for ($i = 1; $i <= 30; $i++) {
            // Random user
            $userId = $endUsers[array_rand($endUsers)];
            
            // Random location
            $location = $jakartaAddresses[array_rand($jakartaAddresses)];
            $street = $location['streets'][array_rand($location['streets'])];
            $houseNumber = rand(1, 999);
            $address = "{$street} No. {$houseNumber}, {$location['area']}, DKI Jakarta";
            
            // Random GPS offset (±500 meters)
            $latOffset = (rand(-50, 50) / 10000);
            $lngOffset = (rand(-50, 50) / 10000);
            
            // ✅ GENERATE RANDOM DATE & TIME (BERBEDA untuk tiap schedule)
            // Range: 5 hari yang lalu sampai 10 hari ke depan
            $daysOffset = rand(-5, 10);
            $scheduledDate = Carbon::now()->addDays($daysOffset)->startOfDay();
            
            // Random time slot: 06:00, 08:00, 10:00, 12:00, 14:00, 16:00
            $timeSlots = ['06:00', '08:00', '10:00', '12:00', '14:00', '16:00'];
            $timeSlot = $timeSlots[array_rand($timeSlots)];
            list($hour, $minute) = explode(':', $timeSlot);
            $scheduledDateTime = $scheduledDate->copy()->setHour((int)$hour)->setMinute((int)$minute)->setSecond(0);
            
            // Get day name
            $dayOfWeek = strtolower($scheduledDateTime->locale('id')->dayName);
            $dayMapping = [
                'monday' => 'senin',
                'tuesday' => 'selasa', 
                'wednesday' => 'rabu',
                'thursday' => 'kamis',
                'friday' => 'jumat',
                'saturday' => 'sabtu',
                'sunday' => 'minggu',
            ];
            $englishDay = strtolower($scheduledDateTime->englishDayOfWeek);
            $scheduleDay = $dayMapping[$englishDay] ?? 'senin';
            
            // Waste type based on day
            $wasteType = $wasteTypesByDay[$scheduleDay];
            
            // Random status (weighted)
            $statusRand = rand(1, 100);
            $status = 'pending';
            $cumulative = 0;
            foreach ($statusPool as $stat => $probability) {
                $cumulative += $probability;
                if ($statusRand <= $cumulative) {
                    $status = $stat;
                    break;
                }
            }
            
            // Assign mitra jika status bukan pending
            $assignedMitraId = null;
            $assignedAt = null;
            $onTheWayAt = null;
            $pickedUpAt = null;
            $completedAt = null;
            $cancelledAt = null;
            
            if ($status !== 'pending' && !empty($mitras)) {
                $assignedMitraId = $mitras[array_rand($mitras)];
                $assignedAt = $scheduledDateTime->copy()->subHours(rand(1, 6));
                
                if (in_array($status, ['on_the_way', 'arrived', 'completed'])) {
                    $onTheWayAt = $assignedAt->copy()->addMinutes(rand(10, 30));
                }
                
                if (in_array($status, ['arrived', 'completed'])) {
                    $pickedUpAt = $onTheWayAt->copy()->addMinutes(rand(15, 45));
                }
                
                if ($status === 'completed') {
                    $completedAt = $pickedUpAt->copy()->addMinutes(rand(5, 20));
                }
                
                if ($status === 'cancelled') {
                    $cancelledAt = $assignedAt->copy()->addMinutes(rand(5, 60));
                }
            }
            
            // Created at: random dalam 7 hari terakhir
            $createdAt = Carbon::now()->subDays(rand(0, 7))->subHours(rand(0, 23));
            
            // Additional waste (30% chance)
            $hasAdditionalWaste = rand(1, 100) <= 30;
            $additionalWastes = null;
            $wasteSummary = $wasteType;
            
            if ($hasAdditionalWaste) {
                $extraTypes = ['B3', 'Elektronik', 'Minyak Jelantah'];
                $extraType = $extraTypes[array_rand($extraTypes)];
                $additionalWastes = json_encode([
                    ['type' => $extraType, 'estimated_weight' => rand(1, 5)]
                ]);
                $wasteSummary = "{$wasteType}, {$extraType}";
            }
            
            // Create schedule
            $schedule = PickupSchedule::create([
                'user_id' => $userId,
                'pickup_address' => $address,
                'pickup_latitude' => $location['latitude'] + $latOffset,
                'pickup_longitude' => $location['longitude'] + $lngOffset,
                'pickup_address_full' => $address,
                'latitude' => $location['latitude'] + $latOffset,
                'longitude' => $location['longitude'] + $lngOffset,
                'schedule_day' => $scheduleDay,
                'waste_type_scheduled' => $wasteType,
                'scheduled_weight' => rand(2, 10) . ' kg',
                'is_scheduled_active' => $status !== 'cancelled',
                'pickup_time_start' => $timeSlot . ':00',
                'pickup_time_end' => sprintf('%02d:00:00', (int)$hour + 2),
                'scheduled_pickup_at' => $scheduledDateTime,
                'additional_wastes' => $additionalWastes,
                'notes' => $hasAdditionalWaste ? "Ada sampah tambahan" : null,
                'status' => $status,
                'assigned_mitra_id' => $assignedMitraId,
                'assigned_at' => $assignedAt,
                'on_the_way_at' => $onTheWayAt,
                'picked_up_at' => $pickedUpAt,
                'completed_at' => $completedAt,
                'cancelled_at' => $cancelledAt,
                'cancellation_reason' => $status === 'cancelled' ? 'User membatalkan jadwal' : null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
            
            $created++;
            
            // Display info
            $dateFormatted = $scheduledDateTime->locale('id')->isoFormat('dddd, D/M/YYYY - HH:mm');
            $statusEmoji = [
                'pending' => '⏳',
                'assigned' => '👤',
                'on_the_way' => '🚗',
                'arrived' => '📦',
                'completed' => '✅',
                'cancelled' => '❌',
            ];
            
            echo sprintf(
                "  %s #%03d: %s | %s | %s\n",
                $statusEmoji[$status] ?? '⚪',
                $i,
                $dateFormatted,
                $location['area'],
                ucfirst($status)
            );
        }
        
        echo "\n✅ Created {$created} pickup schedules dengan tanggal BERBEDA-BEDA\n\n";
        
        // Statistics
        $stats = PickupSchedule::selectRaw('
            COUNT(*) as total,
            MIN(scheduled_pickup_at) as earliest,
            MAX(scheduled_pickup_at) as latest,
            COUNT(DISTINCT DATE(scheduled_pickup_at)) as unique_dates
        ')->first();
        
        echo "📊 Statistics:\n";
        echo "   Total Schedules: {$stats->total}\n";
        echo "   Earliest: " . Carbon::parse($stats->earliest)->locale('id')->isoFormat('dddd, D MMMM YYYY HH:mm') . "\n";
        echo "   Latest: " . Carbon::parse($stats->latest)->locale('id')->isoFormat('dddd, D MMMM YYYY HH:mm') . "\n";
        echo "   Unique Dates: {$stats->unique_dates}\n";
        
        echo "\n✅ Backend ready! Frontend should see different dates now.\n";
    }
}
