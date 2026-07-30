<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserAddress extends Model
{
    protected $fillable = [
        'user_id',
        'label',
        'address',
        'address_text',
        'latitude',
        'longitude',
        'subscription_status',
        'subscription_start_date',
        'subscription_end_date',
        'is_default',
        'is_verified',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'is_default' => 'boolean',
            'is_verified' => 'boolean',
            'subscription_start_date' => 'datetime',
            'subscription_end_date' => 'datetime',
        ];
    }

    // ── Relationships ──

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class, 'address_id');
    }

    // ── Methods ──

    public function setAsDefault(): void
    {
        $this->user->addresses()
            ->where('id', '!=', $this->id)
            ->update(['is_default' => false]);

        $this->update(['is_default' => true]);
    }

    public function hasActiveSubscription(): bool
    {
        if (!$this->subscription_status) {
            return false;
        }

        if ($this->subscription_end_date) {
            return now()->lte($this->subscription_end_date);
        }

        return true;
    }
}
