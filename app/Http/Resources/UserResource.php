<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'profile_picture' => $this->profile_picture ? asset('storage/' . $this->profile_picture) : null,
            'phone' => $this->phone,
            'points' => $this->points_cache ?? 0,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];

        // Default address data (backward compatible)
        $defaultAddress = $this->whenLoaded('defaultAddress', $this->defaultAddress);
        $data['address'] = $defaultAddress?->address;
        $data['subscription_status'] = $defaultAddress?->subscription_status;

        // Mitra profile data (from mitra_profiles table)
        $mitraProfile = $this->whenLoaded('mitraProfile', $this->mitraProfile);
        if ($this->role === 'mitra') {
            $data['employee_id'] = $mitraProfile?->employee_id;
            $data['vehicle_type'] = $mitraProfile?->vehicle_type;
            $data['vehicle_plate'] = $mitraProfile?->vehicle_plate;
            $data['work_area'] = $mitraProfile?->work_area;
            $data['status'] = $mitraProfile?->status ?? 'active';
            $data['rating'] = $mitraProfile?->rating_cache ? number_format($mitraProfile->rating_cache, 2) : null;
            $data['total_collections'] = $mitraProfile?->total_collections_cache ?? 0;
        }

        return $data;
    }
}
