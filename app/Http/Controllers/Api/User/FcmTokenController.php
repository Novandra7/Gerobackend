<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\UserFcmToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class FcmTokenController extends Controller
{
    /**
     * Store or update FCM token for the authenticated user
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'fcm_token' => 'required|string',
                'device_type' => 'required|in:android,ios,web',
                'device_name' => 'nullable|string|max:100',
            ]);

            $user = $request->user();

            // Update or create FCM token
            $fcmToken = UserFcmToken::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'fcm_token' => $validated['fcm_token'],
                ],
                [
                    'device_type' => $validated['device_type'],
                    'device_name' => $validated['device_name'] ?? null,
                    'is_active' => true,
                    'last_used_at' => now(),
                ]
            );

            Log::info('FCM token registered', [
                'user_id' => $user->id,
                'device_type' => $validated['device_type'],
                'token_id' => $fcmToken->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'FCM token registered successfully',
                'data' => [
                    'token_id' => $fcmToken->id,
                    'device_type' => $fcmToken->device_type,
                    'is_active' => $fcmToken->is_active,
                ],
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Failed to register FCM token', [
                'user_id' => $request->user()->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to register FCM token',
            ], 500);
        }
    }

    /**
     * Delete FCM token (logout)
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Request $request)
    {
        try {
            $validated = $request->validate([
                'fcm_token' => 'required|string',
            ]);

            $user = $request->user();

            UserFcmToken::where('user_id', $user->id)
                ->where('fcm_token', $validated['fcm_token'])
                ->delete();

            Log::info('FCM token removed', [
                'user_id' => $user->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'FCM token removed successfully',
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to remove FCM token', [
                'user_id' => $request->user()->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to remove FCM token',
            ], 500);
        }
    }

    /**
     * Get all FCM tokens for the authenticated user
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            $tokens = UserFcmToken::where('user_id', $user->id)
                ->orderBy('last_used_at', 'desc')
                ->get(['id', 'device_type', 'device_name', 'is_active', 'last_used_at', 'created_at']);

            return response()->json([
                'success' => true,
                'message' => 'FCM tokens retrieved successfully',
                'data' => [
                    'tokens' => $tokens,
                    'total' => $tokens->count(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to retrieve FCM tokens', [
                'user_id' => $request->user()->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve FCM tokens',
            ], 500);
        }
    }
}
