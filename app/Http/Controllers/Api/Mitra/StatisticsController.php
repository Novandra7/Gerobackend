<?php

namespace App\Http\Controllers\Api\Mitra;

use App\Http\Controllers\Controller;
use App\Models\PickupSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StatisticsController extends Controller
{
    /**
     * Get mitra dashboard statistics (DEBUG VERSION)
     * Includes additional info for troubleshooting
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStatisticsDebug()
    {
        try {
            $mitra = Auth::user();
            
            if (!$mitra || $mitra->role !== 'mitra') {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 401);
            }

            // 1. Completed today
            $completedToday = PickupSchedule::where('assigned_mitra_id', $mitra->id)
                ->where('status', 'completed')
                ->whereDate('completed_at', today())
                ->count();
            
            // All time completed
            $completedAllTime = PickupSchedule::where('assigned_mitra_id', $mitra->id)
                ->where('status', 'completed')
                ->count();
            
            // Last completed schedule
            $lastCompleted = PickupSchedule::where('assigned_mitra_id', $mitra->id)
                ->where('status', 'completed')
                ->orderBy('completed_at', 'desc')
                ->first();

            // 2. Pending pickups
            $pendingPickups = PickupSchedule::where('assigned_mitra_id', $mitra->id)
                ->whereIn('status', ['assigned', 'on_the_way', 'arrived'])
                ->count();
            
            // Breakdown by status
            $pendingBreakdown = PickupSchedule::where('assigned_mitra_id', $mitra->id)
                ->whereIn('status', ['assigned', 'on_the_way', 'arrived'])
                ->selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->get()
                ->pluck('count', 'status');

            return response()->json([
                'success' => true,
                'debug_info' => [
                    'mitra_id' => $mitra->id,
                    'mitra_name' => $mitra->name,
                    'today' => today()->toDateString(),
                    'current_time' => now()->toDateTimeString(),
                ],
                'data' => [
                    'completed_today' => $completedToday,
                    'completed_all_time' => $completedAllTime,
                    'last_completed_date' => $lastCompleted ? $lastCompleted->completed_at?->toDateString() : null,
                    'last_completed_days_ago' => $lastCompleted && $lastCompleted->completed_at 
                        ? $lastCompleted->completed_at->diffInDays(now()) 
                        : null,
                    'pending_pickups' => $pendingPickups,
                    'pending_breakdown' => [
                        'assigned' => $pendingBreakdown['assigned'] ?? 0,
                        'on_the_way' => $pendingBreakdown['on_the_way'] ?? 0,
                        'arrived' => $pendingBreakdown['arrived'] ?? 0,
                    ],
                ],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get mitra dashboard statistics
     * Updated: December 9, 2025 - Support auto-refresh frontend
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStatistics()
    {
        try {
            $mitra = Auth::user();
            
            if (!$mitra || $mitra->role !== 'mitra') {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 401);
            }

            // 1. ✅ Completed Today
            // Count pickups completed by this mitra today
            $completedToday = PickupSchedule::where('assigned_mitra_id', $mitra->id)
                ->where('status', 'completed')
                ->whereDate('completed_at', today())
                ->count();

            // 2. ✅ Available Schedules (FIELD BARU - menggantikan rating)
            // Count schedules that are:
            // - Status: pending (belum ada yang ambil)
            // - assigned_mitra_id: NULL (belum ada mitra yang mengambil)
            // - is_scheduled_active: true (aktif)
            // Konsisten dengan query di MitraPickupController::availableSchedules()
            $availableSchedules = PickupSchedule::whereNull('assigned_mitra_id')
                ->where('status', 'pending')
                ->where('is_scheduled_active', true)
                ->count();

            // 3. ✅ Active Hours Today
            // Calculate total active hours from all activities today
            // From first pickup accepted today until now
            $firstActivity = PickupSchedule::where('assigned_mitra_id', $mitra->id)
                ->whereDate('assigned_at', today())
                ->whereNotNull('assigned_at')
                ->orderBy('assigned_at', 'asc')
                ->first();
            
            $activeHours = 0.0;
            if ($firstActivity && $firstActivity->assigned_at) {
                // Calculate hours from first activity until now
                $diffInMinutes = $firstActivity->assigned_at->diffInMinutes(now());
                $activeHours = round($diffInMinutes / 60, 1); // Round to 1 decimal (e.g. 3.5)
            }

            // 4. ✅ Pending Pickups
            // Count of schedules currently being handled by this mitra
            // Includes: assigned, on_the_way, arrived (sedang berjalan)
            $pendingPickups = PickupSchedule::where('assigned_mitra_id', $mitra->id)
                ->whereIn('status', ['assigned', 'on_the_way', 'arrived'])
                ->count();

            return response()->json([
                'success' => true,
                'data' => [
                    'completed_today' => $completedToday,
                    'available_schedules' => $availableSchedules,  // ✅ NEW FIELD (replaces rating)
                    'active_hours' => $activeHours,
                    'pending_pickups' => $pendingPickups,
                ],
                'message' => 'Statistics retrieved successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
