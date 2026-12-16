<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'sku',
        'price',
        'cost_price',
        'new_cylinder_price',
        'stock_quantity',
        'empty_quantity',
        'reorder_level',
        'standard_capacity_kg',
        'created_by',
        'updated_by',
    ];

    protected $appends = ['is_accessory', 'is_cylinder', 'is_discount_eligible'];

    protected static function booted(): void
    {
        static::created(function (Product $product) {
            if (!\App\Services\BranchInventoryService::isSyncingProduct()) {
                \App\Services\BranchInventoryService::initializeForProduct($product);
            }
        });

        static::updated(function (Product $product) {
            if (\App\Services\BranchInventoryService::isSyncingProduct()) {
                return;
            }

            if (!\Illuminate\Support\Facades\Schema::hasTable('branch_inventory')) {
                return;
            }

            if ($product->wasChanged(['stock_quantity', 'empty_quantity'])) {
                $branchId = \App\Services\BranchContextService::operationalBranchId();
                $totals = \Illuminate\Support\Facades\DB::table('branch_inventory')
                    ->where('product_id', $product->id)
                    ->selectRaw('COALESCE(SUM(stock_quantity), 0) as total_filled, COALESCE(SUM(empty_quantity), 0) as total_empty')
                    ->first();

                $filledDiff = $product->wasChanged('stock_quantity')
                    ? ((int) $product->stock_quantity - (int) ($totals->total_filled ?? 0))
                    : 0;
                $emptyDiff = $product->wasChanged('empty_quantity')
                    ? ((int) $product->empty_quantity - (int) ($totals->total_empty ?? 0))
                    : 0;

                if ($filledDiff !== 0 || $emptyDiff !== 0) {
                    \App\Services\BranchInventoryService::adjustBranchStock($product, $branchId, $filledDiff, $emptyDiff);
                }
            }
        });
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        if (
            in_array($column, ['stock_quantity', 'empty_quantity'], true) &&
            !\App\Services\BranchInventoryService::isSyncingProduct() &&
            \Illuminate\Support\Facades\Schema::hasTable('branch_inventory')
        ) {
            $branchId = \App\Services\BranchContextService::operationalBranchId();
            $filledDelta = $column === 'stock_quantity' ? (int) $amount : 0;
            $emptyDelta  = $column === 'empty_quantity' ? (int) $amount : 0;
            \App\Services\BranchInventoryService::adjustBranchStock($this, $branchId, $filledDelta, $emptyDelta);
            if (!empty($extra)) {
                $this->forceFill($extra)->save();
            }
            return 1;
        }

        return parent::increment($column, $amount, $extra);
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        if (
            in_array($column, ['stock_quantity', 'empty_quantity'], true) &&
            !\App\Services\BranchInventoryService::isSyncingProduct() &&
            \Illuminate\Support\Facades\Schema::hasTable('branch_inventory')
        ) {
            $branchId = \App\Services\BranchContextService::operationalBranchId();
            $filledDelta = $column === 'stock_quantity' ? -((int) $amount) : 0;
            $emptyDelta  = $column === 'empty_quantity' ? -((int) $amount) : 0;
            \App\Services\BranchInventoryService::adjustBranchStock($this, $branchId, $filledDelta, $emptyDelta);
            if (!empty($extra)) {
                $this->forceFill($extra)->save();
            }
            return 1;
        }

        return parent::decrement($column, $amount, $extra);
    }

    public function isAccessory(): bool
    {
        return is_null($this->standard_capacity_kg) || (float) $this->standard_capacity_kg <= 0;
    }

    public function isCylinder(): bool
    {
        return !$this->isAccessory();
    }

    public function isGasul(): bool
    {
        return stripos((string) $this->name, 'gasul') !== false
            || stripos((string) $this->sku, 'GSL') !== false
            || stripos((string) $this->sku, 'GASUL') !== false;
    }

    public function isDiscountEligible(): bool
    {
        return $this->isCylinder() && $this->isGasul();
    }

    public function getIsAccessoryAttribute(): bool
    {
        return $this->isAccessory();
    }

    public function getIsCylinderAttribute(): bool
    {
        return $this->isCylinder();
    }

    public function getIsDiscountEligibleAttribute(): bool
    {
        return $this->isDiscountEligible();
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function stockIns()
    {
        return $this->hasMany(StockIn::class);
    }

    public function stockOuts()
    {
        return $this->hasMany(StockOut::class);
    }

    public function tankLoans()
    {
        return $this->hasMany(TankLoan::class);
    }

    public function inventoryMovements()
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function branchInventories()
    {
        return $this->hasMany(BranchInventory::class);
    }

    public function stockForBranch(int $branchId): ?BranchInventory
    {
        return $this->branchInventories()->where('branch_id', $branchId)->first();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }
}