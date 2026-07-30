<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MitraRating extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'mitra_profile_id',
        'user_id',
        'pickup_schedule_id',
        'rating',
        'review',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    // ── Relationships ──

    public function mitraProfile()
    {
        return $this->belongsTo(MitraProfile::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
