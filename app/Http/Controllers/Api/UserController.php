<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Traits\ApiResponseTrait;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    use ApiResponseTrait;

    /**
     * List all users (admin only)
     */
    public function index(Request $request)
    {
        $query = \App\Models\User::query();

        // Filter by role
        if ($request->filled('role')) {
            $query->where('role', $request->string('role'));
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%$search%")
                    ->orWhere('email', 'LIKE', "%$search%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $users = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => UserResource::collection($users),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ]
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = User::findOrFail(Auth::id());

        $rules = [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['sometimes', 'string', 'max:20', Rule::unique('users')->ignore($user->id)],
            'profile_picture' => ['sometimes', 'string', 'max:255'],
            // Address fields (stored in user_addresses)
            'address' => ['sometimes', 'string', 'max:255'],
            'latitude' => ['sometimes', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'numeric', 'between:-180,180'],
        ];

        if ($user->role === 'mitra') {
            $rules = array_merge($rules, [
                'employee_id' => ['sometimes', 'string', 'max:50'],
                'vehicle_type' => ['sometimes', 'string', 'max:100'],
                'vehicle_plate' => ['sometimes', 'string', 'max:20'],
                'work_area' => ['sometimes', 'string', 'max:100'],
            ]);
        }

        $data = $request->validate($rules);

        // Update user base fields
        $userFields = array_intersect_key($data, array_flip(['name', 'email', 'phone', 'profile_picture']));
        if (!empty($userFields)) {
            $user->update($userFields);
        }

        // Update default address if address fields provided
        $addressFields = array_intersect_key($data, array_flip(['address', 'latitude', 'longitude']));
        if (!empty($addressFields)) {
            $defaultAddress = $user->defaultAddress;
            if ($defaultAddress) {
                $defaultAddress->update($addressFields);
            } else {
                $user->addresses()->create(array_merge($addressFields, [
                    'label' => 'Alamat Utama',
                    'latitude' => $data['latitude'] ?? 0,
                    'longitude' => $data['longitude'] ?? 0,
                    'is_default' => true,
                ]));
            }
        }

        // Update mitra profile if mitra fields provided
        if ($user->role === 'mitra') {
            $mitraFields = array_intersect_key($data, array_flip(['employee_id', 'vehicle_type', 'vehicle_plate', 'work_area']));
            if (!empty($mitraFields)) {
                $user->mitraProfile()->updateOrCreate(
                    ['user_id' => $user->id],
                    $mitraFields
                );
            }
        }

        return $this->successResponse(
            new UserResource($user->fresh()->load(['defaultAddress', 'mitraProfile'])),
            'Profile updated successfully'
        );
    }

    public function changePassword(Request $request)
    {
        $user = User::findOrFail(Auth::id());

        $data = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        // Verify current password
        if (!Hash::check($data['current_password'], $user->password)) {
            return $this->errorResponse('Current password is incorrect', 422);
        }

        // Update password
        $user->update([
            'password' => Hash::make($data['new_password'])
        ]);

        return $this->successResponse(
            null,
            'Password changed successfully'
        );
    }

    public function uploadProfileImage(Request $request)
    {
        $request->validate([
            'image' => 'nullable|image|mimes:jpeg,png,jpg,heic|max:2048',
        ]);

        $user = User::findOrFail(Auth::id());

        // If image is null or empty, remove profile picture
        if (!$request->hasFile('image')) {
            $user->update(['profile_picture' => null]);

            return $this->successResponse([
                'image_url' => null,
                'user' => new UserResource($user->fresh())
            ], 'Profile picture removed successfully');
        }

        // Upload new image
        $image = $request->file('image');
        $imageName = time() . '_' . $image->getClientOriginalName();
        $path = $image->storeAs('uploads/profiles', $imageName, 'public');

        $user->update(['profile_picture' => $path]);

        return $this->successResponse([
            'image_url' => asset('storage/' . $path),
            'user' => new UserResource($user->fresh())
        ], 'Profile image uploaded successfully');
    }
}
