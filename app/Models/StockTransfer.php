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

    protected $fillable = [
        'transfer_number',
        'from_branch_id',
        'to_branch_id',
        'status',
        'initiated_by',
        'received_by',
        'cancelled_by',
        'driver_name',
        'vehicle_plate',
        'dispatched_at',
        'received_at',
        'cancelled_at',
        'notes',
        'discrepancy_notes',
    ];

    protected $casts = [
        'from_branch_id' => 'integer',
        'to_branch_id'   => 'integer',
        'dispatched_at'  => 'datetime',
        'received_at'    => 'datetime',
        'cancelled_at'   => 'datetime',
    ];

    public function isInTransit(): bool
    {
        return $this->status === self::STATUS_IN_TRANSIT;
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

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING     => 'Pending Dispatch',
            self::STATUS_IN_TRANSIT  => 'In Transit',
            self::STATUS_COMPLETED   => 'Completed',
            self::STATUS_DISCREPANCY => 'Received with Discrepancy',
            self::STATUS_CANCELLED   => 'Cancelled',
            default                  => ucfirst(str_replace('_', ' ', (string) $this->status)),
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

    public function items()
    {
        return $this->hasMany(StockTransferItem::class);
    }
}
