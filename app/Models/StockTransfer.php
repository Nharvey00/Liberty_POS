<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockTransfer extends Model
{
    public const STATUS_PENDING     = 'pending';
    public const STATUS_IN_TRANSIT  = 'in_transit';
    public const STATUS_COMPLETED   = 'completed';
    public const STATUS_DISCREPANCY = 'discrepancy';
    public const STATUS_CANCELLED   = 'cancelled';
    public const STATUS_VOIDED      = 'voided';

    protected $fillable = [
        'transfer_number',
        'from_branch_id',
        'to_branch_id',
        'status',
        'initiated_by',
        'received_by',
        'cancelled_by',
        'voided_by',
        'driver_name',
        'vehicle_plate',
        'dispatched_at',
        'received_at',
        'cancelled_at',
        'voided_at',
        'notes',
        'discrepancy_notes',
        'void_reason',
    ];

    protected $casts = [
        'from_branch_id' => 'integer',
        'to_branch_id'   => 'integer',
        'dispatched_at'  => 'datetime',
        'received_at'    => 'datetime',
        'cancelled_at'   => 'datetime',
        'voided_at'      => 'datetime',
    ];

    public function isInTransit(): bool
    {
        return $this->status === self::STATUS_IN_TRANSIT;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function canBeReceivedBy(?User $user): bool
    {
        if (!$user || !$this->isInTransit()) {
            return false;
        }

        if ($user->isOwner()) {
            return true;
        }

        return $user->isManagerOrOwner() && (int) $user->branch_id === (int) $this->to_branch_id;
    }

    public function canBeCancelledBy(?User $user): bool
    {
        if (!$user || !$this->isInTransit()) {
            return false;
        }

        if ($user->isOwner()) {
            return true;
        }

        return $user->isManagerOrOwner() && (int) $user->branch_id === (int) $this->from_branch_id;
    }

    public function canBeVoidedBy(?User $user): bool
    {
        if (!$user || !$user->isOwner()) {
            return false;
        }

        return in_array($this->status, [self::STATUS_IN_TRANSIT, self::STATUS_COMPLETED], true);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING     => 'Pending Dispatch',
            self::STATUS_IN_TRANSIT  => 'In Transit',
            self::STATUS_COMPLETED   => 'Completed',
            self::STATUS_DISCREPANCY => 'Discrepancy',
            self::STATUS_CANCELLED   => 'Aborted',
            self::STATUS_VOIDED      => 'Voided',
            default                  => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function getStatusColorClassAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED                        => 'text-[#1E8E5A]',
            self::STATUS_IN_TRANSIT, self::STATUS_PENDING => 'text-[#B4700A]',
            self::STATUS_DISCREPANCY                      => 'text-[#C2410C]',
            self::STATUS_VOIDED, self::STATUS_CANCELLED   => 'text-[#B5504B]',
            default                                       => 'text-[#5B6472]',
        };
    }

    public function fromBranch()
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function toBranch()
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function initiator()
    {
        return $this->belongsTo(User::class, 'initiated_by')->withTrashed();
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    public function voider()
    {
        return $this->belongsTo(User::class, 'voided_by')->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(StockTransferItem::class);
    }
}
