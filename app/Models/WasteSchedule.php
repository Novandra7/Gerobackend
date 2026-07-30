<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WasteSchedule extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'mitra_id',
        'service_type',
        'waste_type',
        'pickup_address',
        'pickup_latitude',
        'pickup_longitude',
        'scheduled_at',
        'status',
        'notes',
        'accepted_at',
        'started_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
        'estimated_weight',
        'actual_weight',
        'photo_proof',
    ];

    protected $casts = [
        'pickup_latitude' => 'decimal:8',
        'pickup_longitude' => 'decimal:8',
        'estimated_weight' => 'decimal:2',
        'actual_weight' => 'decimal:2',
        'scheduled_at' => 'datetime',
        'accepted_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the user that owns the schedule
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the mitra assigned to the schedule
     */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mitra_id');
    }

    /**
     * Scope a query to only include pending schedules
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope a query to only include in progress schedules
     */
    public function scopeInProgress($query)
    {
        return $query->where('status', 'in_progress');
    }

    /**
     * Scope a query to only include completed schedules
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope a query to only include cancelled schedules
     */
    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }

    /**
     * Scope a query to only include active schedules (pending + in_progress)
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', ['pending', 'in_progress']);
    }

    /**
     * Scope a query to filter by waste type
     */
    public function scopeByWasteType($query, $wasteType)
    {
        return $query->where('waste_type', $wasteType);
    }

    /**
     * Scope a query to filter by status
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope a query to filter by date
     */
    public function scopeByDate($query, $date)
    {
        return $query->whereDate('scheduled_at', $date);
    }

    /**
     * Scope a query for a specific user
     */
    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope a query for a specific mitra
     */
    public function scopeForMitra($query, $mitraId)
    {
        return $query->where('mitra_id', $mitraId);
    }

    /**
     * Check if schedule can be cancelled
     */
    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['pending', 'in_progress']);
    }

    /**
     * Check if schedule is active
     */
    public function isActive(): bool
    {
        return in_array($this->status, ['pending', 'in_progress']);
    }

    /**
     * Check if schedule is completed
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Check if schedule is cancelled
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * Mark schedule as accepted by mitra
     */
    public function markAsAccepted($mitraId): bool
    {
        return $this->update([
            'mitra_id' => $mitraId,
            'status' => 'in_progress',
            'accepted_at' => now(),
        ]);
    }

    /**
     * Mark schedule as started
     */
    public function markAsStarted(): bool
    {
        return $this->update([
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
    }

    /**
     * Mark schedule as completed
     */
    public function markAsCompleted(array $data = []): bool
    {
        return $this->update(array_merge([
            'status' => 'completed',
            'completed_at' => now(),
        ], $data));
    }

    /**
     * Mark schedule as cancelled
     */
    public function markAsCancelled(string $reason = null): bool
    {
        return $this->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancellation_reason' => $reason ?? 'Cancelled by user',
        ]);
    }

    /**
     * Get formatted scheduled time
     */
    public function getFormattedScheduledAtAttribute(): string
    {
        return $this->scheduled_at->format('d M Y, H:i');
    }

    /**
     * Get time until scheduled
     */
    public function getTimeUntilScheduledAttribute(): string
    {
        return $this->scheduled_at->diffForHumans();
    }
}
