<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\UserAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class UserGPSController extends Controller
{
    /**
     * Update GPS coordinates for a specific address (or default address)
     */
    public function updateGPS(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'address_id' => 'nullable|integer|exists:user_addresses,id',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'source' => 'nullable|string|in:registration,profile_update,manual'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();

        // Find the target address
        if ($request->address_id) {
            $address = $user->addresses()->findOrFail($request->address_id);
        } else {
            $address = $user->defaultAddress;
            if (!$address) {
                // Create default address if none exists
                $address = $user->addresses()->create([
                    'label' => 'Alamat Utama',
                    'address' => 'Alamat belum diisi',
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'is_default' => true,
                    'is_verified' => true,
                ]);
            }
        }

        $address->update([
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'is_verified' => true,
        ]);

        Log::info("User address GPS updated", [
            'user_id' => $user->id,
            'address_id' => $address->id,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'source' => $request->source ?? 'unknown'
        ]);

        return response()->json([
            'success' => true,
            'message' => 'GPS coordinates updated successfully',
            'data' => [
                'user_id' => $user->id,
                'address_id' => $address->id,
                'label' => $address->label,
                'latitude' => (float) $address->latitude,
                'longitude' => (float) $address->longitude,
                'address' => $address->address,
                'is_verified' => (bool) $address->is_verified,
                'updated_at' => $address->updated_at?->toIso8601String()
            ]
        ]);
    }

    /**
     * Get user GPS coordinates from default address (for tracking reference)
     */
    public function getGPS(Request $request)
    {
        $user = $request->user();
        $address = $user->defaultAddress;

        if (!$address || !$address->latitude || !$address->longitude) {
            return response()->json([
                'success' => false,
                'message' => 'GPS coordinates not available. Please update your address.'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'user_id' => $user->id,
                'address_id' => $address->id,
                'label' => $address->label,
                'latitude' => (float) $address->latitude,
                'longitude' => (float) $address->longitude,
                'address' => $address->address,
                'is_verified' => (bool) $address->is_verified,
                'subscription_status' => $address->subscription_status,
                'updated_at' => $address->updated_at?->toIso8601String()
            ]
        ]);
    }
}
