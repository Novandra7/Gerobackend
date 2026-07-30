<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserPointsHistory extends Model
{
    public $timestamps = false;

    protected $table = 'user_points_history';

    protected $fillable = [
        'user_id',
        'points',
        'balance_before',
        'balance_after',
        'type',
        'reference_type',
        'reference_id',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    // ── Relationships ──

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
