<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WasteSchedule;
use App\Http\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class WasteScheduleController extends Controller
{
    use ApiResponseTrait;

    /**
     * Get user waste schedules with filtering
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $user = Auth::user();
            
            // Query builder
            $query = WasteSchedule::where('user_id', $user->id)
                                  ->with(['mitra' => function($q) {
                                      $q->select('id', 'name', 'vehicle_type', 'vehicle_plate', 'phone');
                                  }]);
            
            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }
            
            // Filter by date
            if ($request->has('date')) {
                $date = \Carbon\Carbon::parse($request->date);
                $query->whereDate('scheduled_at', $date);
            }
            
            // Filter by waste_type
            if ($request->has('waste_type')) {
                $query->where('waste_type', $request->waste_type);
            }
            
            // Pagination
            $perPage = $request->input('per_page', 20);
            $schedules = $query->orderBy('scheduled_at', 'desc')
                              ->paginate($perPage);
            
            // Summary statistics
            $summary = [
                'total_schedules' => WasteSchedule::where('user_id', $user->id)->count(),
                'active_count' => WasteSchedule::where('user_id', $user->id)
                                              ->whereIn('status', ['pending', 'in_progress'])
                                              ->count(),
                'completed_count' => WasteSchedule::where('user_id', $user->id)
                                                  ->where('status', 'completed')
                                                  ->count(),
                'cancelled_count' => WasteSchedule::where('user_id', $user->id)
                                                  ->where('status', 'cancelled')
                                                  ->count(),
                'by_status' => [
                    'pending' => WasteSchedule::where('user_id', $user->id)->where('status', 'pending')->count(),
                    'in_progress' => WasteSchedule::where('user_id', $user->id)->where('status', 'in_progress')->count(),
                    'completed' => WasteSchedule::where('user_id', $user->id)->where('status', 'completed')->count(),
                    'cancelled' => WasteSchedule::where('user_id', $user->id)->where('status', 'cancelled')->count(),
                ],
            ];
            
            return $this->successResponse(
                [
                    'schedules' => $schedules->items(),
                    'pagination' => [
                        'current_page' => $schedules->currentPage(),
                        'per_page' => $schedules->perPage(),
                        'total' => $schedules->total(),
                        'last_page' => $schedules->lastPage(),
                        'from' => $schedules->firstItem(),
                        'to' => $schedules->lastItem(),
                    ],
                    'summary' => $summary,
                ],
                'Schedules retrieved successfully',
                200
            );
            
        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to retrieve schedules',
                500,
                ['server' => [$e->getMessage()]]
            );
        }
    }
    
    /**
     * Get schedule detail
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        try {
            $user = Auth::user();
            
            $schedule = WasteSchedule::where('id', $id)
                                    ->where('user_id', $user->id)
                                    ->with(['mitra' => function($q) {
                                        $q->select('id', 'name', 'vehicle_type', 'vehicle_plate', 'phone', 'rating');
                                    }])
                                    ->first();
            
            if (!$schedule) {
                return $this->errorResponse('Schedule not found', 404);
            }
            
            return $this->successResponse(
                ['schedule' => $schedule],
                'Schedule detail retrieved successfully',
                200
            );
            
        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to retrieve schedule detail',
                500,
                ['server' => [$e->getMessage()]]
            );
        }
    }
    
    /**
     * Create new schedule
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        try {
            $user = Auth::user();
            
            // Validation
            $validator = Validator::make($request->all(), [
                'service_type' => 'required|string|max:100',
                'waste_type' => 'required|in:Organik,Anorganik,B3,Elektronik',
                'pickup_address' => 'required|string',
                'pickup_latitude' => 'nullable|numeric',
                'pickup_longitude' => 'nullable|numeric',
                'scheduled_at' => 'required|date|after:now',
                'notes' => 'nullable|string',
                'estimated_weight' => 'nullable|numeric|min:0',
            ]);
            
            if ($validator->fails()) {
                return $this->errorResponse(
                    'Validation error',
                    422,
                    $validator->errors()->toArray()
                );
            }
            
            // Create schedule
            $schedule = WasteSchedule::create([
                'user_id' => $user->id,
                'service_type' => $request->service_type,
                'waste_type' => $request->waste_type,
                'pickup_address' => $request->pickup_address,
                'pickup_latitude' => $request->pickup_latitude,
                'pickup_longitude' => $request->pickup_longitude,
                'scheduled_at' => $request->scheduled_at,
                'notes' => $request->notes,
                'estimated_weight' => $request->estimated_weight,
                'status' => 'pending',
            ]);
            
            // TODO: Send notification to available mitra
            // TODO: Create notification for user
            
            return $this->successResponse(
                ['schedule' => $schedule],
                'Schedule created successfully',
                201
            );
            
        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to create schedule',
                500,
                ['server' => [$e->getMessage()]]
            );
        }
    }
    
    /**
     * Cancel schedule
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function cancel(Request $request, $id)
    {
        try {
            $user = Auth::user();
            
            $schedule = WasteSchedule::where('id', $id)
                                    ->where('user_id', $user->id)
                                    ->whereIn('status', ['pending', 'in_progress'])
                                    ->first();
            
            if (!$schedule) {
                return $this->errorResponse(
                    'Schedule not found or cannot be cancelled',
                    404
                );
            }
            
            $schedule->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $request->input('reason', 'Cancelled by user'),
            ]);
            
            // TODO: Send notification to mitra if assigned
            // TODO: Create notification for user
            
            return $this->successResponse(
                ['schedule' => $schedule->fresh()],
                'Schedule cancelled successfully',
                200
            );
            
        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to cancel schedule',
                500,
                ['server' => [$e->getMessage()]]
            );
        }
    }
}
