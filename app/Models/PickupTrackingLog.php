<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PickupTrackingLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'pickup_schedule_id',
        'mitra_id',
        'latitude',
        'longitude',
        'accuracy',
        'speed',
        'heading',
        'battery_level',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'accuracy' => 'decimal:2',
        'speed' => 'decimal:2',
        'heading' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    // Disable updated_at (we only need created_at for logs)
    public $timestamps = false;

    protected $dates = ['created_at'];

    /**
     * Override boot to auto-set created_at
     */
    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($model) {
            $model->created_at = now();
        });
    }

    /**
     * Get pickup schedule
     */
    public function pickupSchedule()
    {
        return $this->belongsTo(PickupSchedule::class);
    }

    /**
     * Get mitra
     */
    public function mitra()
    {
        return $this->belongsTo(User::class, 'mitra_id');
    }
}
