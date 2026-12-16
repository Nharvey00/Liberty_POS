<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Branch;
use App\Models\AuditLog;
use App\Models\InventoryMovement;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Services\AuditTrailService;
use App\Services\BranchContextService;
use App\Services\BranchInventoryService;
use App\Services\InventoryLedgerService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function searchApi(\Illuminate\Http\Request $request)
    {
        $search = $request->query('query');
        
        if (!$search || strlen($search) < 2) {
            return response()->json([]);
        }

        $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $products = Product::select('id', 'name')
            ->where('name', $like, "%{$search}%")
            ->take(10)
            ->get()
            ->map(function ($p) {
                return ['id' => $p->id, 'name' => $p->name];
            });
            
        return response()->json($products);
    }

    public function index(\Illuminate\Http\Request $request)
    {
        // Auto-correct any obvious accessory items (e.g., Regulator, Hose, Burner, Clamp, Stove)
        // that were accidentally created with a tank capacity when testing Add Product.
        Product::whereNotNull('standard_capacity_kg')
            ->get()
            ->each(function (Product $p) {
                if (
                    preg_match('/\b(regulator|hose|burner|clamp|stove|igniter|valve)\b/i', $p->name) &&
                    !preg_match('/\b(cylinder|tank|lpg\s*\d|kg)\b/i', $p->name)
                ) {
                    $p->update([
                        'standard_capacity_kg' => null,
                        'new_cylinder_price'   => null,
                        'empty_quantity'       => 0,
                    ]);
                }
            });

        $search = $request->query('search');
        $baseQuery = Product::orderBy('name');

        if ($search) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $baseQuery->where('name', $like, "%{$search}%");
        }

        $statusFilter = strtolower(trim((string) $request->query('status', '')));
        if (in_array($statusFilter, ['deleted', 'trashed', 'archived'], true)) {
            if (!auth()->check() || !auth()->user()->isOwner()) {
                abort(403, 'Only the Admin Owner can view deleted product records.');
            }
            $baseQuery->onlyTrashed();
        }

        $tankProducts = (clone $baseQuery)
            ->whereNotNull('standard_capacity_kg')
            ->where('standard_capacity_kg', '>', 0)
            ->paginate(15, ['*'], 'tanks_page')
            ->withQueryString();

        $accessoryProducts = (clone $baseQuery)
            ->where(function ($q) {
                $q->whereNull('standard_capacity_kg')
                  ->orWhere('standard_capacity_kg', '<=', 0);
            })
            ->paginate(15, ['*'], 'items_page')
            ->withQueryString();

        $products = (clone $baseQuery)->paginate(15)->withQueryString();

        $activeBranchId = BranchContextService::activeBranchId();
        $activeBranch = BranchContextService::activeBranch();
        $isConsolidated = BranchContextService::isConsolidated();

        BranchInventoryService::hydrateProducts($tankProducts, $activeBranchId);
        BranchInventoryService::hydrateProducts($accessoryProducts, $activeBranchId);
        BranchInventoryService::hydrateProducts($products, $activeBranchId);

        return view('products.index', compact(
            'products',
            'tankProducts',
            'accessoryProducts',
            'search',
            'activeBranch',
            'isConsolidated'
        ));
    }

    public function create()
    {
        $activeBranch = BranchContextService::operationalBranch();
        $branches = BranchContextService::allActiveBranches();
        return view('products.create', compact('activeBranch', 'branches'));
    }

    public function store(StoreProductRequest $request)
    {
        $validated = $request->validated();
        $branchId = BranchContextService::operationalBranchId(
            !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null
        );
        unset($validated['branch_id']);

        $isAccessory = ($validated['ui_product_type'] ?? null) === 'accessory';
        unset($validated['ui_product_type']);
        
        $validated['stock_quantity'] = (isset($validated['stock_quantity']) && $validated['stock_quantity'] !== '') ? (int) $validated['stock_quantity'] : 0;
        $validated['empty_quantity'] = (!$isAccessory && isset($validated['empty_quantity']) && $validated['empty_quantity'] !== '') ? (int) $validated['empty_quantity'] : 0;
        $validated['cost_price'] = (isset($validated['cost_price']) && $validated['cost_price'] !== '') ? (float) $validated['cost_price'] : 0.00;
        $validated['reorder_level'] = (isset($validated['reorder_level']) && $validated['reorder_level'] !== '') ? (int) $validated['reorder_level'] : 5;
        $validated['new_cylinder_price'] = (!$isAccessory && isset($validated['new_cylinder_price']) && $validated['new_cylinder_price'] !== '') ? $validated['new_cylinder_price'] : null;
        $validated['standard_capacity_kg'] = (!$isAccessory && isset($validated['standard_capacity_kg']) && $validated['standard_capacity_kg'] !== '') ? $validated['standard_capacity_kg'] : null;
        $validated['created_by'] = Auth::id();
        $validated['updated_by'] = Auth::id();

        DB::transaction(function () use ($validated, $branchId) {
            AuditTrailService::resetCorrelationId();
            $correlationId = AuditTrailService::correlationId();

            $initialFilled = (int) $validated['stock_quantity'];
            $initialEmpty  = (int) $validated['empty_quantity'];

            $product = Product::withoutEvents(fn () => Product::create($validated));
            BranchInventoryService::initializeForProduct($product, $branchId);
            $referenceNo = $product->sku ?: ('PRD-' . str_pad((string) $product->id, 4, '0', STR_PAD_LEFT));

            if ($initialFilled > 0 || $initialEmpty > 0) {
                InventoryLedgerService::recordMovement($product, [
                    'branch_id'         => $branchId,
                    'reference_no'      => $referenceNo,
                    'movement_type'     => InventoryMovement::TYPE_INITIAL_STOCK,
                    'filled_qty_before' => 0,
                    'filled_qty_change' => $initialFilled,
                    'filled_qty_after'  => $initialFilled,
                    'empty_qty_before'  => 0,
                    'empty_qty_change'  => $initialEmpty,
                    'empty_qty_after'   => $initialEmpty,
                    'unit_cost'         => $product->cost_price,
                    'unit_price'        => $product->price,
                    'source_type'       => 'Product',
                    'source_id'         => $product->id,
                    'user_id'           => Auth::id(),
                    'approved_by'       => Auth::id(),
                    'reason'            => 'Initial stock registered upon product creation',
                ]);
            }

            AuditTrailService::record([
                'correlation_id'        => $correlationId,
                'branch_id'             => $branchId,
                'module'                => 'products',
                'action'                => 'product.created',
                'entity_type'           => 'Product',
                'entity_id'             => $product->id,
                'transaction_reference' => $referenceNo,
                'status'                => 'completed',
                'after_values'          => [
                    'name'                 => $product->name,
                    'sku'                  => $product->sku,
                    'price'                => (float) $product->price,
                    'cost_price'           => (float) $product->cost_price,
                    'new_cylinder_price'   => $product->new_cylinder_price !== null ? (float) $product->new_cylinder_price : null,
                    'standard_capacity_kg' => $product->standard_capacity_kg !== null ? (float) $product->standard_capacity_kg : null,
                    'stock_quantity'       => $initialFilled,
                    'empty_quantity'       => $initialEmpty,
                    'reorder_level'        => (int) $product->reorder_level,
                ],
                'reason'                => 'New product registered in catalog',
            ]);
        });

        return redirect()->route('products.index')->with('success', 'Product registered successfully.');
    }

    public function show(Product $product)
    {
        $activeBranchId = BranchContextService::activeBranchId();
        $activeBranch = BranchContextService::activeBranch();
        $isConsolidated = BranchContextService::isConsolidated();

        $product->load([
            'branchInventories.branch',
            'stockIns' => function ($query) use ($activeBranchId) {
                $query->with(['user', 'branch'])
                    ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
                    ->latest()
                    ->take(10);
            }, 
            'stockOuts' => function ($query) use ($activeBranchId) {
                $query->with(['user', 'branch'])
                    ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
                    ->latest()
                    ->take(10);
            },
            'inventoryMovements' => function ($query) use ($activeBranchId) {
                $query->with(['user', 'approver', 'branch'])
                    ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
                    ->latest()
                    ->take(25);
            },
        ]);

        if ($activeBranchId !== null) {
            BranchInventoryService::hydrateProducts(collect([$product]), $activeBranchId);
        }

        $productAuditLogs = AuditLog::where('entity_type', 'Product')
            ->where('entity_id', (string) $product->id)
            ->orderByDesc('created_at')
            ->take(20)
            ->get();

        return view('products.show', compact('product', 'productAuditLogs', 'activeBranch', 'isConsolidated'));
    }

    public function edit(Product $product)
    {
        return view('products.edit', compact('product'));
    }

    public function update(UpdateProductRequest $request, Product $product)
    {
        // STRICT RULE: UpdateProductRequest explicitly EXCLUDES stock_quantity and empty_quantity
        // This enforces the business rule that stock can only be adjusted via Stock In/Out controllers
        $validated = $request->validated();
        $isAccessory = ($validated['ui_product_type'] ?? null) === 'accessory';
        unset($validated['ui_product_type']);

        $validated['new_cylinder_price'] = (!$isAccessory && isset($validated['new_cylinder_price']) && $validated['new_cylinder_price'] !== '') ? $validated['new_cylinder_price'] : null;
        $validated['standard_capacity_kg'] = (!$isAccessory && isset($validated['standard_capacity_kg']) && $validated['standard_capacity_kg'] !== '') ? $validated['standard_capacity_kg'] : null;
        if ($isAccessory) {
            $validated['empty_quantity'] = 0;
        }
        if (isset($validated['cost_price']) && $validated['cost_price'] !== '') {
            $validated['cost_price'] = (float) $validated['cost_price'];
        }
        if (isset($validated['reorder_level']) && $validated['reorder_level'] !== '') {
            $validated['reorder_level'] = (int) $validated['reorder_level'];
        }
        $validated['updated_by'] = Auth::id();

        $beforeValues = [
            'name'                 => $product->name,
            'sku'                  => $product->sku,
            'price'                => (float) $product->price,
            'cost_price'           => (float) ($product->cost_price ?? 0),
            'new_cylinder_price'   => $product->new_cylinder_price !== null ? (float) $product->new_cylinder_price : null,
            'standard_capacity_kg' => $product->standard_capacity_kg !== null ? (float) $product->standard_capacity_kg : null,
            'reorder_level'        => (int) ($product->reorder_level ?? 5),
        ];

        $priceChanged = ((float) $product->price !== (float) $validated['price'])
            || ((float) ($product->new_cylinder_price ?? 0) !== (float) ($validated['new_cylinder_price'] ?? 0))
            || (isset($validated['cost_price']) && (float) ($product->cost_price ?? 0) !== (float) $validated['cost_price']);

        $product->update($validated);
        $product->refresh();

        $afterValues = [
            'name'                 => $product->name,
            'sku'                  => $product->sku,
            'price'                => (float) $product->price,
            'cost_price'           => (float) ($product->cost_price ?? 0),
            'new_cylinder_price'   => $product->new_cylinder_price !== null ? (float) $product->new_cylinder_price : null,
            'standard_capacity_kg' => $product->standard_capacity_kg !== null ? (float) $product->standard_capacity_kg : null,
            'reorder_level'        => (int) ($product->reorder_level ?? 5),
        ];

        $referenceNo = $product->sku ?: ('PRD-' . str_pad((string) $product->id, 4, '0', STR_PAD_LEFT));

        AuditTrailService::record([
            'module'                => 'products',
            'action'                => $priceChanged ? 'product.price_changed' : 'product.updated',
            'entity_type'           => 'Product',
            'entity_id'             => $product->id,
            'transaction_reference' => $referenceNo,
            'status'                => 'completed',
            'before_values'         => $beforeValues,
            'after_values'          => $afterValues,
            'reason'                => $priceChanged ? 'Product pricing or cost updated' : 'Product catalog details updated',
        ]);

        return redirect()->route('products.index')->with('success', 'Product details updated successfully.');
    }

    public function destroy(Product $product)
    {
        if (!auth()->user()->isManagerOrOwner()) {
            abort(403, 'Unauthorized action.');
        }

        // Referential Integrity Guard: Cannot archive/delete a cylinder product while customers hold unreturned loaned (Huram) tanks
        if (\Illuminate\Support\Facades\Schema::hasTable('tank_loans') && \App\Models\TankLoan::active()->where('product_id', $product->id)->exists()) {
            return redirect()
                ->back()
                ->withErrors(['product' => 'Cannot archive or delete this product while customers still hold unreturned loaned (Huram) tanks.']);
        }

        $referenceNo = $product->sku ?: ('PRD-' . str_pad((string) $product->id, 4, '0', STR_PAD_LEFT));

        $product->delete();

        AuditTrailService::record([
            'module'                => 'products',
            'action'                => 'product.archived',
            'entity_type'           => 'Product',
            'entity_id'             => $product->id,
            'transaction_reference' => $referenceNo,
            'status'                => 'completed',
            'before_values'         => [
                'name'   => $product->name,
                'status' => 'active',
            ],
            'after_values'          => [
                'name'       => $product->name,
                'status'     => 'archived',
                'deleted_at' => optional($product->deleted_at)->toIso8601String(),
            ],
            'reason'                => 'Product archived (soft-deleted) from active catalog',
        ]);

        return redirect()->route('products.index')->with('success', 'Product deleted successfully.');
    }

    public function restore($id)
    {
        if (!auth()->user()?->isOwner()) {
            abort(403, 'Unauthorized action.');
        }

        $product = Product::onlyTrashed()->findOrFail($id);
        $product->restore();

        $referenceNo = $product->sku ?: ('PRD-' . str_pad((string) $product->id, 4, '0', STR_PAD_LEFT));

        AuditTrailService::record([
            'module'                => 'products',
            'action'                => 'product.restored',
            'entity_type'           => 'Product',
            'entity_id'             => $product->id,
            'transaction_reference' => $referenceNo,
            'status'                => 'completed',
            'before_values'         => [
                'name'   => $product->name,
                'status' => 'archived',
            ],
            'after_values'          => [
                'name'   => $product->name,
                'status' => 'active',
            ],
            'reason'                => 'Product restored to active catalog',
        ]);

        return redirect()->route('products.index', ['status' => 'deleted'])->with('success', 'Product restored successfully.');
    }
}