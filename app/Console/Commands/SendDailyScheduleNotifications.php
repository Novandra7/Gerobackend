<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Notification;
use App\Models\Schedule;
use Illuminate\Console\Command;
use Carbon\Carbon;

class SendDailyScheduleNotifications extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notifications:send-daily-schedule';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send daily waste pickup schedule notifications to all users';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('🔔 Sending daily schedule notifications...');
        
        // Get today's day name in Indonesian
        $today = Carbon::now()->locale('id');
        $todayDayMapping = [
            'Monday' => 'senin',
            'Tuesday' => 'selasa',
            'Wednesday' => 'rabu',
            'Thursday' => 'kamis',
            'Friday' => 'jumat',
            'Saturday' => 'sabtu',
            'Sunday' => 'minggu',
        ];
        $todayDayName = $todayDayMapping[$today->format('l')];
        
        $this->info("Today is: " . ucfirst($todayDayName));
        
        // Get today's waste schedule from pickup_schedules
        // Find the most common waste type scheduled for today
        $todaySchedules = \DB::table('pickup_schedules')
            ->where('schedule_day', $todayDayName)
            ->where('is_scheduled_active', true)
            ->get();
        
        if ($todaySchedules->isEmpty()) {
            $this->warn("No schedule found for today (" . ucfirst($todayDayName) . ")");
            return Command::FAILURE;
        }
        
        // Group by waste_type and get the most common one
        $wasteTypeCounts = [];
        foreach ($todaySchedules as $schedule) {
            $type = $schedule->waste_type_scheduled;
            $wasteTypeCounts[$type] = ($wasteTypeCounts[$type] ?? 0) + 1;
        }
        arsort($wasteTypeCounts);
        $wasteType = array_key_first($wasteTypeCounts); // Most common waste type
        
        $this->info("Waste type today: $wasteType");
        
        // Get all end users who have at least one address with active subscription
        $users = User::where('role', 'end_user')
                    ->whereHas('addresses', function ($q) {
                        $q->where('subscription_status', 'active');
                    })
                    ->get();
        
        if ($users->isEmpty()) {
            $this->warn('⚠️ No active end users found');
            return Command::FAILURE;
        }
        
        $count = 0;
        
        foreach ($users as $user) {
            // Create notification for each user
            Notification::create([
                'user_id' => $user->id,
                'type' => 'schedule',
                'category' => 'waste_pickup',
                'title' => "Pengambilan Sampah $wasteType Hari Ini!",
                'message' => "Jangan lupa! Hari ini adalah jadwal pengambilan sampah $wasteType. Pastikan sampah sudah dipisahkan dan siap diambil pada pukul 06:00 - 08:00.",
                'icon' => $this->getWasteIcon($wasteType),
                'priority' => 'high',
                'is_read' => false,
                'data' => [
                    'waste_type' => $wasteType,
                    'schedule_day' => $todayDayName,
                    'pickup_time' => '06:00 - 08:00',
                ],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            
            $count++;
        }
        
        $this->info("✅ Sent $count notifications for $wasteType pickup");
        return Command::SUCCESS;
    }
    
    /**
     * Get icon based on waste type
     */
    private function getWasteIcon($wasteType)
    {
        return match(strtolower($wasteType)) {
            'B3' => 'warning',
            'Organik' => 'eco',
            'Anorganik' => 'recycling',
            'Elektronik' => 'electrical_services',
            'Campuran' => 'delete_outline',
            default => 'delete_outline'
        };
    }
}
