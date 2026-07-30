<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MitraProfile extends Model
{
    protected $fillable = [
        'user_id',
        'employee_id',
        'vehicle_type',
        'vehicle_plate',
        'work_area',
        'status',
        'current_latitude',
        'current_longitude',
        'last_location_update',
        'rating_cache',
        'total_collections_cache',
        'cache_last_updated',
    ];

    protected function casts(): array
    {
        return [
            'current_latitude' => 'decimal:8',
            'current_longitude' => 'decimal:8',
            'last_location_update' => 'datetime',
            'rating_cache' => 'decimal:2',
            'total_collections_cache' => 'integer',
            'cache_last_updated' => 'datetime',
        ];
    }

    // ── Relationships ──

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function mitraRatings()
    {
        return $this->hasMany(MitraRating::class);
    }

    // ── Methods ──

    public function refreshRatingCache(): void
    {
        $this->update([
            'rating_cache' => $this->mitraRatings()->avg('rating'),
            'cache_last_updated' => now(),
        ]);
    }
}
