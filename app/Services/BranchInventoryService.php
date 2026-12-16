<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BranchInventoryService
{
    private static bool $syncingProduct = false;

    public static function isSyncingProduct(): bool
    {
        return self::$syncingProduct;
    }

    /**
     * Initialize branch_inventory rows across all branches for a newly created Product.
     */
    public static function initializeForProduct(Product $product, ?int $primaryBranchId = null): void
    {
        if (!Schema::hasTable('branch_inventory') || !Schema::hasTable('branches')) {
            return;
        }

        $primaryBranchId = $primaryBranchId ?: BranchContextService::operationalBranchId();
        $branchIds = Branch::orderBy('id')->pluck('id')->all();

        if (empty($branchIds)) {
            $branchIds = [$primaryBranchId];
        }

        foreach ($branchIds as $branchId) {
            $isPrimary = ((int) $branchId === (int) $primaryBranchId);

            BranchInventory::firstOrCreate(
                [
                    'branch_id'  => (int) $branchId,
                    'product_id' => (int) $product->id,
                ],
                [
                    'stock_quantity' => $isPrimary ? (int) $product->stock_quantity : 0,
                    'empty_quantity' => $isPrimary ? (int) $product->empty_quantity : 0,
                    'reorder_level'  => (int) ($product->reorder_level ?? 5),
                ]
            );
        }

        self::syncProductGlobalTotals($product);
    }

    /**
     * Retrieve or lazily initialize the BranchInventory row for ($branchId, $product->id).
     */
    public static function getOrCreate(Product $product, int $branchId): BranchInventory
    {
        $existing = BranchInventory::where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        // If no branch_inventory rows exist yet for this product at all, seed primary branch with product's current counts
        $anyExists = BranchInventory::where('product_id', $product->id)->exists();

        return BranchInventory::create([
            'branch_id'      => $branchId,
            'product_id'     => $product->id,
            'stock_quantity' => !$anyExists ? (int) $product->stock_quantity : 0,
            'empty_quantity' => !$anyExists ? (int) $product->empty_quantity : 0,
            'reorder_level'  => (int) ($product->reorder_level ?? 5),
        ]);
    }

    /**
     * Acquire a pessimistic row lock (SELECT ... FOR UPDATE) on the branch_inventory row.
     */
    public static function lockForUpdate(Product $product, int $branchId): BranchInventory
    {
        self::getOrCreate($product, $branchId);

        return BranchInventory::where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Lock multiple product rows for a branch in ascending product_id order to prevent deadlocks.
     *
     * @param  iterable<int>  $productIds
     */
    public static function lockManyInOrder(iterable $productIds, int $branchId): void
    {
        if (!Schema::hasTable('branch_inventory')) {
            return;
        }

        $sortedIds = collect($productIds)->map(fn ($id) => (int) $id)->unique()->sort()->values();
        if ($sortedIds->isEmpty()) {
            return;
        }

        $products = Product::withTrashed()->whereIn('id', $sortedIds)->orderBy('id')->get();
        foreach ($products as $product) {
            self::getOrCreate($product, $branchId);
        }

        BranchInventory::where('branch_id', $branchId)
            ->whereIn('product_id', $sortedIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Update a branch's filled & empty stock for a product and recalculate the consolidated Product totals.
     */
    public static function setBranchStock(Product $product, int $branchId, int $filledQty, int $emptyQty, ?int $reorderLevel = null): BranchInventory
    {
        $inv = self::lockForUpdate($product, $branchId);
        $inv->stock_quantity = max(0, $filledQty);
        $inv->empty_quantity = max(0, $emptyQty);
        if ($reorderLevel !== null) {
            $inv->reorder_level = max(0, $reorderLevel);
        }
        $inv->save();

        self::syncProductGlobalTotals($product);

        return $inv;
    }

    /**
     * Adjust a branch's filled & empty stock by delta amounts and recalculate consolidated Product totals.
     */
    public static function adjustBranchStock(Product $product, int $branchId, int $filledDelta, int $emptyDelta = 0): BranchInventory
    {
        $inv = self::lockForUpdate($product, $branchId);
        $newFilled = max(0, (int) $inv->stock_quantity + $filledDelta);
        $newEmpty  = max(0, (int) $inv->empty_quantity + $emptyDelta);

        $inv->stock_quantity = $newFilled;
        $inv->empty_quantity = $newEmpty;
        $inv->save();

        self::syncProductGlobalTotals($product);

        return $inv;
    }

    /**
     * Synchronize products.stock_quantity and products.empty_quantity as the sum across all branches.
     */
    public static function syncProductGlobalTotals(Product $product): void
    {
        if (!Schema::hasTable('branch_inventory')) {
            return;
        }

        $totals = DB::table('branch_inventory')
            ->where('product_id', $product->id)
            ->selectRaw('COALESCE(SUM(stock_quantity), 0) as total_filled, COALESCE(SUM(empty_quantity), 0) as total_empty')
            ->first();

        $totalFilled = (int) ($totals->total_filled ?? 0);
        $totalEmpty  = (int) ($totals->total_empty ?? 0);

        self::$syncingProduct = true;
        try {
            DB::table('products')
                ->where('id', $product->id)
                ->update([
                    'stock_quantity' => $totalFilled,
                    'empty_quantity' => $totalEmpty,
                    'updated_at'     => now(),
                ]);

            $product->setAttribute('stock_quantity', $totalFilled);
            $product->setAttribute('empty_quantity', $totalEmpty);
            $product->syncOriginalAttributes(['stock_quantity', 'empty_quantity']);
        } finally {
            self::$syncingProduct = false;
        }
    }

    /**
     * Hydrate a Collection or Paginator of Product models with branch-specific stock_quantity,
     * empty_quantity, and reorder_level in a single batch query (zero N+1 queries).
     * When $branchId is null (All Branches consolidated view), loads per-branch breakdown as well.
     */
    public static function hydrateProducts(Collection|LengthAwarePaginator $products, ?int $branchId): Collection|LengthAwarePaginator
    {
        if (!Schema::hasTable('branch_inventory')) {
            return $products;
        }

        $items = $products instanceof LengthAwarePaginator
            ? collect($products->items())
            : $products;

        if ($items->isEmpty()) {
            return $products;
        }

        $productIds = $items->pluck('id')->all();

        if ($branchId !== null) {
            $inventories = BranchInventory::where('branch_id', $branchId)
                ->whereIn('product_id', $productIds)
                ->get()
                ->keyBy('product_id');

            foreach ($items as $product) {
                $inv = $inventories->get($product->id);
                if (!$inv) {
                    $inv = self::getOrCreate($product, $branchId);
                }
                $product->setAttribute('stock_quantity', (int) $inv->stock_quantity);
                $product->setAttribute('empty_quantity', (int) $inv->empty_quantity);
                $product->setAttribute('reorder_level', (int) $inv->reorder_level);
                $product->setRelation('activeBranchInventory', $inv);
            }
        } else {
            // Consolidated mode: attach all branch inventories with branch relation for breakdown pills
            $allInventories = BranchInventory::with('branch')
                ->whereIn('product_id', $productIds)
                ->orderBy('branch_id')
                ->get()
                ->groupBy('product_id');

            foreach ($items as $product) {
                $product->setRelation('branchInventories', $allInventories->get($product->id, collect()));
            }
        }

        return $products;
    }
}
