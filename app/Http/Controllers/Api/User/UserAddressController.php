<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\UserAddress;
use App\Http\Traits\ApiResponseTrait;
use Illuminate\Http\Request;

class UserAddressController extends Controller
{
    use ApiResponseTrait;

    public function index(Request $request)
    {
        $addresses = $request->user()->addresses()->orderByDesc('is_default')->get();

        return $this->successResponse($addresses, 'Addresses retrieved successfully');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'label' => 'required|string|max:100',
            'address' => 'required|string|max:500',
            'address_text' => 'string|max:500',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'is_default' => 'sometimes|boolean',
        ]);

        $user = $request->user();

        // If this is the first address or marked as default, set as default
        if (($data['is_default'] ?? false) || $user->addresses()->count() === 0) {
            $user->addresses()->update(['is_default' => false]);
            $data['is_default'] = true;
        }

        $address = $user->addresses()->create($data);

        return $this->successResponse($address, 'Address created successfully', 201);
    }

    public function show(Request $request, $id)
    {
        $address = $request->user()->addresses()->findOrFail($id);

        return $this->successResponse($address);
    }

    public function update(Request $request, $id)
    {
        $address = $request->user()->addresses()->findOrFail($id);

        $data = $request->validate([
            'label' => 'sometimes|string|max:100',
            'address' => 'sometimes|string|max:500',
            'address_text' => 'sometimes|string|max:500',
            'latitude' => 'sometimes|numeric|between:-90,90',
            'longitude' => 'sometimes|numeric|between:-180,180',
        ]);

        $address->update($data);

        return $this->successResponse($address->fresh(), 'Address updated successfully');
    }

    public function destroy(Request $request, $id)
    {
        $address = $request->user()->addresses()->findOrFail($id);

        if ($address->is_default && $request->user()->addresses()->count() > 1) {
            return $this->errorResponse('Cannot delete default address. Set another address as default first.', 422);
        }

        $address->delete();

        return $this->successResponse(null, 'Address deleted successfully');
    }

    public function setDefault(Request $request, $id)
    {
        $address = $request->user()->addresses()->findOrFail($id);
        $address->setAsDefault();

        return $this->successResponse($address->fresh(), 'Default address updated');
    }
}
