<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrackingLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'schedule_id',
        'mitra_id',
        'user_id',
        'latitude',
        'longitude',
        'accuracy',
        'speed',
        'bearing',
        'altitude',
        'status',
        'distance_to_destination'
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'accuracy' => 'float',
        'speed' => 'float',
        'bearing' => 'float',
        'altitude' => 'float',
        'distance_to_destination' => 'float'
    ];

    // Relationships
    public function schedule()
    {
        return $this->belongsTo(PickupSchedule::class, 'schedule_id');
    }

    public function mitra()
    {
        return $this->belongsTo(User::class, 'mitra_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
