<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'customer_id',
        'user_id',
        'total_amount',
        'payment_method',
        'discount_amount',
        'discount_type',
        'discount_reference_name',
        'discount_reference_id',
        'senior_id',
        'invoice_number',
        'status',
        'voided_by',
        'voided_at',
        'void_reason',
        'transaction_date',
        'created_at',
    ];

    /**
     * Attribute casts for reliable type handling.
     */
    protected $casts = [
        'voided_at'        => 'datetime',
        'transaction_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            if (
                is_null($order->branch_id) &&
                \Illuminate\Support\Facades\Schema::hasTable('branches') &&
                \Illuminate\Support\Facades\Schema::hasColumn('orders', 'branch_id')
            ) {
                $cashierBranchId = $order->user_id
                    ? User::withTrashed()->where('id', $order->user_id)->value('branch_id')
                    : null;
                $order->branch_id = $cashierBranchId
                    ? (int) $cashierBranchId
                    : \App\Services\BranchContextService::operationalBranchId();
            }
        });
    }

    /**
     * Portable SQL expression resolving the effective transaction date (transaction_date fallback to created_at date).
     */
    public static function effectiveDateSql(string $table = 'orders'): string
    {
        $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
        if ($driver === 'pgsql') {
            return "COALESCE({$table}.transaction_date, {$table}.created_at::date)";
        }

        return "COALESCE(DATE({$table}.transaction_date), DATE({$table}.created_at))";
    }

    /**
     * Filter orders matching a single effective transaction date.
     */
    public function scopeWhereTransactionDate($query, $date)
    {
        $dateStr = $date instanceof \Carbon\CarbonInterface
            ? $date->toDateString()
            : \Carbon\Carbon::parse($date)->toDateString();

        return $query->whereRaw(self::effectiveDateSql($this->getTable()) . ' = ?', [$dateStr]);
    }

    /**
     * Filter orders whose effective transaction date falls between two dates (inclusive).
     */
    public function scopeWhereTransactionDateBetween($query, $fromDate, $toDate)
    {
        $from = $fromDate instanceof \Carbon\CarbonInterface
            ? $fromDate->toDateString()
            : \Carbon\Carbon::parse($fromDate)->toDateString();
        $to = $toDate instanceof \Carbon\CarbonInterface
            ? $toDate->toDateString()
            : \Carbon\Carbon::parse($toDate)->toDateString();

        return $query->whereRaw(self::effectiveDateSql($this->getTable()) . ' BETWEEN ? AND ?', [$from, $to]);
    }

    /**
     * Check if this order has been voided.
     */
    public function isVoided(): bool
    {
        return $this->status === 'voided';
    }

    /**
     * Scope query to exclude voided orders.
     */
    public function scopeExcludeVoided($query)
    {
        return $query->where('status', '!=', 'voided');
    }

    /**
     * Scope query to only include valid (non-voided) orders.
     */
    public function scopeValid($query)
    {
        return $query->where('status', '!=', 'voided');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * The manager/owner who voided this order.
     */
    public function voidedByUser()
    {
        return $this->belongsTo(User::class, 'voided_by')->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function ledger()
    {
        return $this->hasOne(CreditLedger::class);
    }

    public function inventoryMovements()
    {
        return $this->hasMany(InventoryMovement::class, 'source_id')
            ->where('source_type', 'Order');
    }
}