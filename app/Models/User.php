<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'profile_picture',
        'phone',
        'points_cache',
        'points_last_updated',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'points_cache' => 'integer',
            'points_last_updated' => 'datetime',
        ];
    }

    // ── Role checks ──

    public function isEndUser(): bool
    {
        return $this->role === 'end_user';
    }

    public function isMitra(): bool
    {
        return $this->role === 'mitra';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // ── Normalized relationships ──

    public function addresses()
    {
        return $this->hasMany(UserAddress::class);
    }

    public function defaultAddress()
    {
        return $this->hasOne(UserAddress::class)->where('is_default', true);
    }

    public function mitraProfile()
    {
        return $this->hasOne(MitraProfile::class);
    }

    public function pointsHistory()
    {
        return $this->hasMany(UserPointsHistory::class);
    }

    // ── Existing relationships ──

    public function schedules()
    {
        return $this->hasMany(Schedule::class, 'user_id');
    }

    public function mitraSchedules()
    {
        return $this->hasMany(Schedule::class, 'mitra_id');
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'user_id');
    }

    public function ratings()
    {
        return $this->hasMany(Rating::class, 'user_id');
    }

    public function chats()
    {
        return $this->hasMany(Chat::class, 'user_id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'user_id');
    }

    public function balanceEntries()
    {
        return $this->hasMany(BalanceEntry::class, 'user_id');
    }

    // ── Backward compatibility accessors ──

    public function getAddressAttribute()
    {
        return $this->defaultAddress?->address;
    }

    public function getSubscriptionStatusAttribute()
    {
        return $this->defaultAddress?->subscription_status;
    }

    // ── Subscription helpers ──

    public function hasActiveSubscription(): bool
    {
        return $this->addresses()
            ->whereNotNull('subscription_status')
            ->where(function ($query) {
                $query->whereNull('subscription_end_date')
                      ->orWhere('subscription_end_date', '>=', now());
            })
            ->exists();
    }
}
