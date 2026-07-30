<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Notification;
use App\Models\Schedule;
use Illuminate\Console\Command;
use Carbon\Carbon;

class SendTomorrowReminder extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notifications:send-tomorrow-reminder';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send reminder for tomorrow waste pickup schedule';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('🔔 Sending tomorrow reminder notifications...');
        
        // Get tomorrow's day name
        $tomorrow = Carbon::tomorrow()->locale('id');
        $tomorrowDayMapping = [
            'Monday' => 'senin',
            'Tuesday' => 'selasa',
            'Wednesday' => 'rabu',
            'Thursday' => 'kamis',
            'Friday' => 'jumat',
            'Saturday' => 'sabtu',
            'Sunday' => 'minggu',
        ];
        $tomorrowDayName = $tomorrowDayMapping[$tomorrow->format('l')];
        
        $this->info("Tomorrow is: " . ucfirst($tomorrowDayName));
        
        // Get tomorrow's waste schedule
        $tomorrowSchedules = \DB::table('pickup_schedules')
            ->where('schedule_day', $tomorrowDayName)
            ->where('is_scheduled_active', true)
            ->get();
        
        if ($tomorrowSchedules->isEmpty()) {
            $this->warn("No schedule found for tomorrow (" . ucfirst($tomorrowDayName) . ")");
            return Command::FAILURE;
        }
        
        // Group by waste_type and get the most common one
        $wasteTypeCounts = [];
        foreach ($tomorrowSchedules as $schedule) {
            $type = $schedule->waste_type_scheduled;
            $wasteTypeCounts[$type] = ($wasteTypeCounts[$type] ?? 0) + 1;
        }
        arsort($wasteTypeCounts);
        $wasteType = array_key_first($wasteTypeCounts);
        
        $this->info("Waste type tomorrow: $wasteType");
        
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
            Notification::create([
                'user_id' => $user->id,
                'type' => 'reminder',
                'category' => 'waste_schedule',
                'title' => "Besok Jadwal Sampah $wasteType",
                'message' => "Besok adalah hari pengambilan sampah $wasteType. Siapkan sampah Anda sebelum jam 06:00 pagi.",
                'icon' => 'calendar_today',
                'priority' => 'normal',
                'is_read' => false,
                'data' => [
                    'waste_type' => $wasteType,
                    'schedule_day' => $tomorrowDayName,
                    'pickup_time' => '06:00 - 08:00',
                ],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            
            $count++;
        }
        
        $this->info("✅ Sent $count reminder notifications for tomorrow");
        return Command::SUCCESS;
    }
}
