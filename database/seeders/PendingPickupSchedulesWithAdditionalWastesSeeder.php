<?php

namespace Database\Seeders;

use App\Models\PickupSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class PendingPickupSchedulesWithAdditionalWastesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::with('defaultAddress')->find(3);
        if (!$user) {
            $this->command?->warn('User with id=3 not found. Run UserAndMitraSeeder first.');
            return;
        }

        $targetCount = 3;
        $additionalWasteTypes = ['Campuran', 'Organik', 'Anorganik', 'B3', 'Elektronik'];

        PickupSchedule::where('user_id', 3)
            ->where('status', 'pending')
            ->where('notes', 'Seeder pending schedule dengan additional_wastes')
            ->delete();

        for ($i = 0; $i < $targetCount; $i++) {
            $defaultAddress = $user->defaultAddress;

            $scheduledPickupAt = Carbon::tomorrow()
                ->addDays($i % 5)
                ->setTime(6, 0, 0);

            $scheduleDay = $this->mapEnglishDayToIndonesian(
                strtolower($scheduledPickupAt->englishDayOfWeek)
            );

            $wasteTypeScheduled = $this->getWasteTypeForDay($scheduleDay);
            $scheduledWeight = round(mt_rand(150, 600) / 100, 2); // 1.50 - 6.00 kg

            // Ensure additional wastes are always present (as requested)
            $pickedAdditionalTypes = collect($additionalWasteTypes)
                ->reject(fn ($type) => $type === $wasteTypeScheduled)
                ->shuffle()
                ->take(2)
                ->values();

            $additionalWastes = $pickedAdditionalTypes->map(function ($type) {
                return [
                    'type' => $type,
                    'estimated_weight' => round(mt_rand(50, 400) / 100, 2), // 0.50 - 4.00 kg
                ];
            })->toArray();

            $estimatedWeights = [
                $wasteTypeScheduled => $scheduledWeight,
            ];

            foreach ($additionalWastes as $waste) {
                $estimatedWeights[$waste['type']] = $waste['estimated_weight'];
            }

            PickupSchedule::create([
                'user_id' => $user->id,
                'pickup_address' => $defaultAddress?->address ?? 'Alamat belum diisi',
                'latitude' => $defaultAddress?->latitude,
                'longitude' => $defaultAddress?->longitude,
                'address_id' => $defaultAddress?->id,
                'user_name' => $user->name,
                'user_phone' => $user->phone,
                'schedule_day' => $scheduleDay,
                'waste_type_scheduled' => $wasteTypeScheduled,
                'scheduled_weight' => $scheduledWeight,
                'estimated_weights' => $estimatedWeights,
                'is_scheduled_active' => true,
                'pickup_time_start' => '06:00:00',
                'pickup_time_end' => '08:00:00',
                'scheduled_pickup_at' => $scheduledPickupAt,
                'additional_wastes' => $additionalWastes,
                'notes' => 'Seeder pending schedule dengan additional_wastes',
                'status' => 'pending',
            ]);
        }

        $this->command?->info("Created {$targetCount} pending pickup schedules with additional_wastes.");
    }

    private function mapEnglishDayToIndonesian(string $englishDay): string
    {
        return match ($englishDay) {
            'monday' => 'senin',
            'tuesday' => 'selasa',
            'wednesday' => 'rabu',
            'thursday' => 'kamis',
            'friday' => 'jumat',
            'saturday' => 'sabtu',
            'sunday' => 'minggu',
            default => 'senin',
        };
    }

    private function getWasteTypeForDay(string $day): string
    {
        return match ($day) {
            'senin' => 'Organik',
            'selasa' => 'Anorganik',
            'rabu' => 'B3',
            'kamis' => 'Campuran',
            'jumat' => 'Organik',
            'sabtu' => 'Elektronik',
            'minggu' => 'Campuran',
            default => 'Campuran',
        };
    }
}
