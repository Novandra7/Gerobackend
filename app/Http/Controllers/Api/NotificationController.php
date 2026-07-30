<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Http\Traits\ApiResponseTrait;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    use ApiResponseTrait;

    /**
     * @OA\Get(
     *     path="/api/notifications",
     *     summary="Get notifications list with pagination and filters",
     *     tags={"Notifications"},
     *     security={{"SanctumToken": {}}},
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         description="Page number",
     *         @OA\Schema(type="integer", default=1)
     *     ),
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         description="Items per page (max: 100)",
     *         @OA\Schema(type="integer", default=20)
     *     ),
     *     @OA\Parameter(
     *         name="type",
     *         in="query",
     *         description="Filter by type",
     *         @OA\Schema(type="string", enum={"schedule", "reminder", "info", "system", "promo"})
     *     ),
     *     @OA\Parameter(
     *         name="category",
     *         in="query",
     *         description="Filter by category",
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Parameter(
     *         name="is_read",
     *         in="query",
     *         description="Filter by read status",
     *         @OA\Schema(type="boolean")
     *     ),
     *     @OA\Parameter(
     *         name="priority",
     *         in="query",
     *         description="Filter by priority",
     *         @OA\Schema(type="string", enum={"low", "normal", "high", "urgent"})
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Notifications retrieved successfully"
     *     ),
     *     @OA\Response(response=401, description="Unauthorized")
     * )
     */
    public function index(Request $request)
    {
        $perPage = min($request->input('per_page', 20), 100);
        
        $query = Notification::forUser($request->user()->id)
            ->orderBy('created_at', 'desc');

        // Apply filters
        if ($request->filled('type')) {
            $query->byType($request->type);
        }

        if ($request->filled('category')) {
            $query->byCategory($request->category);
        }

        if ($request->filled('is_read')) {
            $isRead = filter_var($request->is_read, FILTER_VALIDATE_BOOLEAN);
            if ($isRead) {
                $query->read();
            } else {
                $query->unread();
            }
        }

        if ($request->filled('priority')) {
            $query->byPriority($request->priority);
        }

        $notifications = $query->paginate($perPage);

        // Get summary
        $unreadCount = Notification::forUser($request->user()->id)->unread()->count();
        
        $priorityCounts = Notification::forUser($request->user()->id)
            ->select('priority', DB::raw('count(*) as count'))
            ->groupBy('priority')
            ->pluck('count', 'priority')
            ->toArray();

        return $this->successResponse([
            'notifications' => NotificationResource::collection($notifications->items()),
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
                'last_page' => $notifications->lastPage(),
                'from' => $notifications->firstItem(),
                'to' => $notifications->lastItem(),
            ],
            'summary' => [
                'total_notifications' => $notifications->total(),
                'unread_count' => $unreadCount,
                'by_priority' => [
                    'urgent' => $priorityCounts['urgent'] ?? 0,
                    'high' => $priorityCounts['high'] ?? 0,
                    'normal' => $priorityCounts['normal'] ?? 0,
                    'low' => $priorityCounts['low'] ?? 0,
                ],
            ],
        ], 'Notifications retrieved successfully');
    }

    /**
     * @OA\Get(
     *     path="/api/notifications/unread-count",
     *     summary="Get unread notifications count",
     *     tags={"Notifications"},
     *     security={{"SanctumToken": {}}},
     *     @OA\Response(
     *         response=200,
     *         description="Unread count retrieved successfully"
     *     ),
     *     @OA\Response(response=401, description="Unauthorized")
     * )
     */
    public function unreadCount(Request $request)
    {
        $userId = $request->user()->id;

        $unreadCount = Notification::forUser($userId)->unread()->count();

        $byCategory = Notification::forUser($userId)
            ->unread()
            ->select('category', DB::raw('count(*) as count'))
            ->groupBy('category')
            ->pluck('count', 'category')
            ->toArray();

        $byPriority = Notification::forUser($userId)
            ->unread()
            ->select('priority', DB::raw('count(*) as count'))
            ->groupBy('priority')
            ->pluck('count', 'priority')
            ->toArray();

        $hasUrgent = Notification::forUser($userId)
            ->unread()
            ->byPriority('urgent')
            ->exists();

        return $this->successResponse([
            'unread_count' => $unreadCount,
            'by_category' => $byCategory,
            'by_priority' => [
                'urgent' => $byPriority['urgent'] ?? 0,
                'high' => $byPriority['high'] ?? 0,
                'normal' => $byPriority['normal'] ?? 0,
                'low' => $byPriority['low'] ?? 0,
            ],
            'has_urgent' => $hasUrgent,
        ], 'Unread count retrieved successfully');
    }

    /**
     * @OA\Post(
     *     path="/api/notifications/{id}/mark-read",
     *     summary="Mark notification as read",
     *     tags={"Notifications"},
     *     security={{"SanctumToken": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Notification ID",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Notification marked as read"
     *     ),
     *     @OA\Response(response=404, description="Notification not found")
     * )
     */
    public function markAsRead(Request $request, $id)
    {
        $notification = Notification::forUser($request->user()->id)->find($id);

        if (!$notification) {
            return $this->errorResponse(
                'Notification not found',
                404,
                ['notification' => ['Notification with ID ' . $id . ' not found or doesn\'t belong to you']]
            );
        }

        $notification->markAsRead();

        $remainingUnread = Notification::forUser($request->user()->id)->unread()->count();

        return $this->successResponse([
            'notification' => new NotificationResource($notification->fresh()),
            'remaining_unread' => $remainingUnread,
        ], 'Notification marked as read');
    }

    /**
     * @OA\Post(
     *     path="/api/notifications/mark-all-read",
     *     summary="Mark all notifications as read",
     *     tags={"Notifications"},
     *     security={{"SanctumToken": {}}},
     *     @OA\Response(
     *         response=200,
     *         description="All notifications marked as read"
     *     )
     * )
     */
    public function markAllAsRead(Request $request)
    {
        $markedCount = Notification::forUser($request->user()->id)
            ->unread()
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return $this->successResponse([
            'marked_count' => $markedCount,
            'unread_count' => 0,
        ], 'All notifications marked as read');
    }

    /**
     * @OA\Delete(
     *     path="/api/notifications/{id}",
     *     summary="Delete notification",
     *     tags={"Notifications"},
     *     security={{"SanctumToken": {}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Notification ID",
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Notification deleted successfully"
     *     ),
     *     @OA\Response(response=404, description="Notification not found")
     * )
     */
    public function destroy(Request $request, $id)
    {
        $notification = Notification::forUser($request->user()->id)->find($id);

        if (!$notification) {
            return $this->errorResponse(
                'Notification not found',
                404,
                ['notification' => ['Notification with ID ' . $id . ' not found or doesn\'t belong to you']]
            );
        }

        $notification->delete();

        return $this->successResponse([
            'id' => $notification->id,
            'deleted_at' => now()->toDateTimeString(),
        ], 'Notification deleted successfully');
    }

    /**
     * @OA\Delete(
     *     path="/api/notifications/clear-read",
     *     summary="Delete all read notifications",
     *     tags={"Notifications"},
     *     security={{"SanctumToken": {}}},
     *     @OA\Response(
     *         response=200,
     *         description="All read notifications deleted"
     *     )
     * )
     */
    public function clearRead(Request $request)
    {
        $deletedCount = Notification::forUser($request->user()->id)
            ->read()
            ->delete();

        return $this->successResponse([
            'deleted_count' => $deletedCount,
        ], 'All read notifications deleted');
    }
}

