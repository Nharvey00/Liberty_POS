<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Branch extends Model
{
    protected $fillable = [
        'id',
        'name',
        'code',
        'address',
        'contact_number',
        'is_active',
    ];

    public function setIsActiveAttribute($value): void
    {
        $driver = DB::connection()->getDriverName();
        $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN);
        $this->attributes['is_active'] = $driver === 'pgsql' ? ($bool ? 'true' : 'false') : $bool;
    }

    public function getIsActiveAttribute($value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function scopeActive($query)
    {
        $driver = DB::connection()->getDriverName();
        return $driver === 'pgsql'
            ? $query->whereRaw('is_active = true')
            : $query->where('is_active', true);
    }

    public static function defaultBranchId(): int
    {
        if (!Schema::hasTable('branches')) {
            return 1;
        }

        $id = static::query()->where('code', 'LIB')->value('id')
            ?? static::query()->orderBy('id')->value('id');

        return $id ? (int) $id : 1;
    }

    public static function defaultBranch(): ?self
    {
        if (!Schema::hasTable('branches')) {
            return null;
        }

        return static::query()->where('code', 'LIB')->first()
            ?? static::query()->orderBy('id')->first();
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function inventories()
    {
        return $this->hasMany(BranchInventory::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function stockIns()
    {
        return $this->hasMany(StockIn::class);
    }

    public function stockOuts()
    {
        return $this->hasMany(StockOut::class);
    }

    public function outgoingTransfers()
    {
        return $this->hasMany(StockTransfer::class, 'from_branch_id');
    }

    public function incomingTransfers()
    {
        return $this->hasMany(StockTransfer::class, 'to_branch_id');
    }

    public function inventoryMovements()
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function tankLoans()
    {
        return $this->hasMany(TankLoan::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
