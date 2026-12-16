<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class TankSwap extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference_no',
        'swap_date',
        'incoming_product_id',
        'incoming_condition',
        'outgoing_product_id',
        'outgoing_condition',
        'quantity',
        'customer_id',
        'customer_name',
        'incoming_filled_before',
        'incoming_filled_after',
        'incoming_empty_before',
        'incoming_empty_after',
        'outgoing_filled_before',
        'outgoing_filled_after',
        'outgoing_empty_before',
        'outgoing_empty_after',
        'notes',
        'user_id',
        'is_voided',
        'voided_at',
        'voided_by',
        'void_reason',
    ];

    /**
     * Note: 'is_voided' is intentionally NOT cast to 'boolean'. The mutator/accessor below
     * handles PostgreSQL boolean string semantics cleanly without skipping Eloquent dirty checks.
     */
    protected $casts = [
        'swap_date'              => 'date',
        'quantity'               => 'integer',
        'incoming_filled_before' => 'integer',
        'incoming_filled_after'  => 'integer',
        'incoming_empty_before'  => 'integer',
        'incoming_empty_after'   => 'integer',
        'outgoing_filled_before' => 'integer',
        'outgoing_filled_after'  => 'integer',
        'outgoing_empty_before'  => 'integer',
        'outgoing_empty_after'   => 'integer',
        'voided_at'              => 'datetime',
    ];

    public function setIsVoidedAttribute($value): void
    {
        $driver = DB::connection()->getDriverName();
        $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN);
        $this->attributes['is_voided'] = $driver === 'pgsql' ? ($bool ? 'true' : 'false') : $bool;
    }

    public function getIsVoidedAttribute($value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function scopeValid($query)
    {
        $driver = DB::connection()->getDriverName();
        return $driver === 'pgsql'
            ? $query->whereRaw('is_voided = false')
            : $query->where('is_voided', false);
    }

    public function scopeVoided($query)
    {
        $driver = DB::connection()->getDriverName();
        return $driver === 'pgsql'
            ? $query->whereRaw('is_voided = true')
            : $query->where('is_voided', true);
    }

    public static function swapDateSql(string $table = 'tank_swaps'): string
    {
        $driver = DB::connection()->getDriverName();
        return $driver === 'pgsql'
            ? "{$table}.swap_date"
            : "DATE({$table}.swap_date)";
    }

    public function scopeWhereSwapDate($query, $date)
    {
        $dateStr = $date instanceof CarbonInterface
            ? $date->toDateString()
            : Carbon::parse($date)->toDateString();

        return $query->whereRaw(self::swapDateSql($this->getTable()) . ' = ?', [$dateStr]);
    }

    public function scopeWhereSwapDateFrom($query, $date)
    {
        $dateStr = $date instanceof CarbonInterface
            ? $date->toDateString()
            : Carbon::parse($date)->toDateString();

        return $query->whereRaw(self::swapDateSql($this->getTable()) . ' >= ?', [$dateStr]);
    }

    public function scopeWhereSwapDateTo($query, $date)
    {
        $dateStr = $date instanceof CarbonInterface
            ? $date->toDateString()
            : Carbon::parse($date)->toDateString();

        return $query->whereRaw(self::swapDateSql($this->getTable()) . ' <= ?', [$dateStr]);
    }

    public function incomingProduct()
    {
        return $this->belongsTo(Product::class, 'incoming_product_id')->withTrashed();
    }

    public function outgoingProduct()
    {
        return $this->belongsTo(Product::class, 'outgoing_product_id')->withTrashed();
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function voidedByUser()
    {
        return $this->belongsTo(User::class, 'voided_by')->withTrashed();
    }

    public function getIncomingConditionLabelAttribute(): string
    {
        return $this->incoming_condition === 'filled' ? 'Filled Tank' : 'Empty Shell';
    }

    public function getOutgoingConditionLabelAttribute(): string
    {
        return $this->outgoing_condition === 'filled' ? 'Filled Tank' : 'Empty Shell';
    }
}
