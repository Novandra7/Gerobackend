<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PickupSchedule extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'pickup_address',
        'latitude',
        'longitude',
        'address_id',
        'user_name',
        'user_phone',
        'schedule_day',
        'waste_type_scheduled',
        'scheduled_weight',
        'estimated_weights',
        'is_scheduled_active',
        'pickup_time_start',
        'pickup_time_end',
        'scheduled_pickup_at',
        'additional_wastes',
        'notes',
        'waste_image',
        'status',
        'assigned_mitra_id',
        'assigned_at',
        'on_the_way_at',
        'arrived_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
        'released_at',
        'released_by',
        'release_reason',
        'actual_weights',
        'total_weight',
        'total_points',
        'pickup_photos',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'is_scheduled_active' => 'boolean',
        'additional_wastes' => 'array',
        'estimated_weights' => 'array',
        'actual_weights' => 'array',
        'pickup_photos' => 'array',
        'scheduled_weight' => 'decimal:2',
        'total_weight' => 'decimal:2',
        'scheduled_pickup_at' => 'datetime',
        'assigned_at' => 'datetime',
        'on_the_way_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'released_at' => 'datetime',
        'arrived_at' => 'datetime',
    ];

    /**
     * Append accessors to JSON output
     * CRITICAL for Flutter notification system
     */
    protected $appends = [
        'schedule_day',
        'pickup_time_start',
        'schedule_date',
        'scheduled_at',
        'mitra_name',
        'has_additional_waste',
        'user_waste_types',
        'waste_summary',
    ];

    /**
     * Relasi ke User (End User yang buat jadwal)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Relasi ke Mitra (Driver yang ditugaskan)
     */
    public function assignedMitra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_mitra_id');
    }

    /**
     * Alias untuk assignedMitra (untuk konsistensi API)
     */
    public function mitra(): BelongsTo
    {
        return $this->assignedMitra();
    }

    /**
     * ✅ Get tracking logs for this pickup schedule
     */
    public function trackingLogs()
    {
        return $this->hasMany(PickupTrackingLog::class);
    }

    /**
     * Live tracking data (separated table to reduce write contention)
     */
    public function liveTracking()
    {
        return $this->hasOne(PickupLiveTracking::class);
    }

    /**
     * Relasi ke UserAddress (alamat asal)
     */
    public function address(): BelongsTo
    {
        return $this->belongsTo(UserAddress::class, 'address_id');
    }

    public function chatRoom(): HasOne
    {
        return $this->hasOne(ChatRoom::class, 'pickup_schedule_id');
    }

    /**
     * Accessor: Derive has_additional_waste from additional_wastes
     */
    public function getHasAdditionalWasteAttribute(): bool
    {
        return !empty($this->additional_wastes) && count($this->additional_wastes) > 0;
    }

    /**
     * Accessor: Derive user_waste_types from estimated_weights keys
     */
    public function getUserWasteTypesAttribute(): ?string
    {
        if (!$this->estimated_weights) {
            return null;
        }

        return implode(', ', array_keys($this->estimated_weights));
    }

    /**
     * Accessor: Generate waste_summary from waste_type_scheduled + additional_wastes
     */
    public function getWasteSummaryAttribute(): ?string
    {
        $types = [];

        if ($this->waste_type_scheduled) {
            $types[] = $this->waste_type_scheduled;
        }

        if (!empty($this->additional_wastes)) {
            foreach ($this->additional_wastes as $waste) {
                if (!empty($waste['type'])) {
                    $types[] = ucfirst($waste['type']);
                }
            }
        }

        return !empty($types) ? implode(', ', array_unique($types)) : null;
    }

    /**
     * Helper: Hitung total estimasi berat dari sampah tambahan
     */
    public function getTotalEstimatedWeightAttribute(): float
    {
        if (!$this->has_additional_waste || !$this->additional_wastes) {
            return 0;
        }

        $total = 0;
        foreach ($this->additional_wastes as $waste) {
            $total += (float) ($waste['estimated_weight'] ?? 0);
        }

        return $total;
    }

    /**
     * Helper: Get daftar jenis sampah sebagai string
     */
    public function getWasteTypesListAttribute(): string
    {
        $types = [];

        if ($this->is_scheduled_active) {
            $types[] = $this->waste_type_scheduled;
        }

        if ($this->has_additional_waste && $this->additional_wastes) {
            foreach ($this->additional_wastes as $waste) {
                $types[] = ucfirst($waste['type'] ?? '');
            }
        }

        return implode(', ', array_filter($types));
    }

    /**
     * Scope: Filter by status
     */
    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope: Filter by user
     */
    public function scopeByUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope: Filter by mitra
     */
    public function scopeByMitra($query, int $mitraId)
    {
        return $query->where('assigned_mitra_id', $mitraId);
    }

    /**
     * Scope: Pending schedules (belum di-assign)
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope: Active schedules (assigned, on_the_way, arrived)
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', ['assigned', 'on_the_way', 'arrived']);
    }

    /**
     * Scope: Today's schedules
     */
    public function scopeToday($query)
    {
        return $query->whereDate('scheduled_pickup_at', today());
    }

    /**
     * Scope: Upcoming schedules
     */
    public function scopeUpcoming($query)
    {
        return $query->where('scheduled_pickup_at', '>=', now())
                    ->whereIn('status', ['pending', 'assigned']);
    }

    /**
     * Helper: Check if can be cancelled
     */
    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['pending', 'assigned']);
    }

    /**
     * Helper: Check if can be assigned
     */
    public function canBeAssigned(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Helper: Check if can be accepted by mitra
     */
    public function canBeAccepted(): bool
    {
        return $this->status === 'pending' && is_null($this->assigned_mitra_id);
    }

    /**
     * Helper: Check if mitra can start pickup
     */
    public function canStartPickup(): bool
    {
        return $this->status === 'assigned';
    }

    /**
     * Helper: Check if can be completed
     */
    public function canBeCompleted(): bool
    {
        return in_array($this->status, ['on_the_way', 'arrived']);
    }

    /**
     * Accessor: Get schedule_day in Indonesian format
     * Format: "Minggu, 17 Nov 2025"
     * CRITICAL for Flutter notification system
     */
    public function getScheduleDayAttribute(): ?string
    {
        if (!$this->scheduled_pickup_at) {
            return null;
        }

        // Set locale to Indonesian
        \Carbon\Carbon::setLocale('id');
        
        // Format: "Rabu, 20 Nov 2025"
        return $this->scheduled_pickup_at->isoFormat('dddd, DD MMM YYYY');
    }

    /**
     * Accessor: Get pickup_time_start in HH:mm format
     * Format: "10:28" (no seconds)
     */
    public function getPickupTimeStartAttribute(): ?string
    {
        if (!$this->scheduled_pickup_at) {
            return null;
        }

        return $this->scheduled_pickup_at->format('H:i:s');
    }

    /**
     * Accessor: Get mitra name (if assigned)
     */

    /**
     * Accessor: Get schedule_date in YYYY-MM-DD format
     * Format: "2025-12-13"
     */
    public function getScheduleDateAttribute(): ?string
    {
        if (!$this->scheduled_pickup_at) {
            return null;
        }
        
        return $this->scheduled_pickup_at->format('Y-m-d');
    }

    /**
     * Accessor: Get scheduled_at in YYYY-MM-DD HH:mm:ss format
     * Format: "2025-12-13 06:00:00"
     */
    public function getScheduledAtAttribute(): ?string
    {
        if (!$this->scheduled_pickup_at) {
            return null;
        }
        
        return $this->scheduled_pickup_at->format('Y-m-d H:i:s');
    }

    public function getMitraNameAttribute(): ?string
    {
        return $this->mitra?->name;
    }

    /**
     * Accessor: Get mitra phone (if assigned)
     */
    public function getMitraPhoneAttribute(): ?string
    {
        return $this->mitra?->phone;
    }
}
