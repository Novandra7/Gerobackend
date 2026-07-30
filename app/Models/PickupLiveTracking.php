<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PickupLiveTracking extends Model
{
    use HasFactory;

    protected $table = 'pickup_live_tracking';

    protected $fillable = [
        'pickup_schedule_id',
        'latitude',
        'longitude',
        'last_update',
        'estimated_arrival_time',
        'distance_to_user_meters',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'last_update' => 'datetime',
        'estimated_arrival_time' => 'datetime',
        'distance_to_user_meters' => 'integer',
    ];

    public function pickupSchedule()
    {
        return $this->belongsTo(PickupSchedule::class);
    }
}
