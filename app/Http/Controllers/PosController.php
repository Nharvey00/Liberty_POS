<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CreditAccount;
use App\Models\CreditLedger;
use App\Models\InventoryMovement;
use App\Http\Requests\StoreOrderRequest;
use App\Services\AuditTrailService;
use App\Services\BranchContextService;
use App\Services\BranchInventoryService;
use App\Services\InventoryLedgerService;
use App\Services\PosDiscountCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class PosController extends Controller
{
    public function create(Request $request)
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

        $activeBranch = BranchContextService::operationalBranch(
            $request->filled('branch_id') ? (int) $request->query('branch_id') : null
        );
        $branchId = $activeBranch?->id ?? Branch::defaultBranchId();

        $allProducts = Product::orderBy('name')->get();
        BranchInventoryService::hydrateProducts($allProducts, $branchId);
        $products = $allProducts->filter(fn (Product $p) => (int) $p->stock_quantity > 0)->values();
        $tankProducts = $products->filter(fn (Product $p) => $p->isCylinder())->values();
        $accessoryProducts = $products->filter(fn (Product $p) => $p->isAccessory())->values();

        $customers = Customer::with('productDiscounts.product')->orderBy('first_name')->orderBy('last_name')->get();
        $walkinPromoConfig = AppSetting::walkinPromoConfig();
        $isCashier = !Auth::user()->isManagerOrOwner();
        $branches = BranchContextService::allActiveBranches();

        return view('pos.create', compact(
            'products',
            'tankProducts',
            'accessoryProducts',
            'customers',
            'walkinPromoConfig',
            'isCashier',
            'activeBranch',
            'branches'
        ));
    }

    public function store(StoreOrderRequest $request)
    {
        $userId = Auth::id() ?? 'guest';
        $lock = Cache::lock("checkout_lock_user_{$userId}", 5);

        if (! $lock->get()) {
            abort(429, 'A checkout is already being processed. Please wait.');
        }

        try {
            $validated = $request->validated();
            
            // Defensive guard against empty items payload
            if (empty($validated['items']) || !is_array($validated['items'])) {
                return back()->withErrors('Transaction failed: Cart cannot be empty.');
            }

            // Safely resolve the customer, discount context, transaction date, and operational branch
            $customer = isset($validated['customer_id'])
                ? Customer::with('productDiscounts')->find($validated['customer_id'])
                : null;
            $branchId = BranchContextService::operationalBranchId(
                !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null
            );
            $branch = Branch::find($branchId);
            $isCashier = !Auth::user()->isManagerOrOwner();
            $walkinPromoConfig = AppSetting::walkinPromoConfig();
            $transactionDate = !empty($validated['transaction_date'])
                ? Carbon::parse($validated['transaction_date'])->toDateString()
                : now()->toDateString();

            $order = DB::transaction(function () use ($validated, $customer, $branchId, $branch, $isCashier, $walkinPromoConfig, $transactionDate) {
                AuditTrailService::resetCorrelationId();
                $correlationId = AuditTrailService::correlationId();
                $totalAmount = 0;
                $totalDiscount = 0.0;
                $appliedTypes = [];
                $year = date('Y');
                $auditedItemsSummary = [];

                $requestedDiscountType = PosDiscountCalculator::normalizeType($validated['discount_type'] ?? null);
                $requestedDiscountRate = (isset($validated['discount_rate']) && $validated['discount_rate'] !== '' && $validated['discount_rate'] !== null)
                    ? (float) $validated['discount_rate']
                    : null;

                $order = Order::create([
                    'branch_id'               => $branchId,
                    'customer_id'             => $customer ? $customer->id : null,
                    'user_id'                 => Auth::id(),
                    'total_amount'            => 0,
                    'payment_method'          => $validated['payment_method'],
                    'discount_amount'         => 0,
                    'discount_type'           => null,
                    'discount_reference_name' => null,
                    'discount_reference_id'   => null,
                    'senior_id'               => null,
                    'transaction_date'        => $transactionDate,
                ]);

                $branchPrefix = $branch ? ($branch->code . '-') : '';
                $invoiceNumber = 'INV-' . $year . '-' . $branchPrefix . str_pad($order->id, 5, '0', STR_PAD_LEFT);
                if (Order::where('invoice_number', $invoiceNumber)->where('id', '!=', $order->id)->exists()) {
                    $invoiceNumber .= '-' . strtoupper(\Illuminate\Support\Str::random(4));
                }
                $order->update(['invoice_number' => $invoiceNumber]);

                // Acquire row locks in a deterministic (ascending ID) order to prevent deadlocks
                // between concurrent checkouts that contain the same products in a different order.
                $productIds = collect($validated['items'])->pluck('product_id')->unique()->sort()->values();
                Product::whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get();
                BranchInventoryService::lockManyInOrder($productIds, $branchId);

                foreach ($validated['items'] as $item) {
                    $qty = (int) $item['quantity'];
                    if ($qty < 1) {
                        throw new \Exception("Invalid quantity for product ID {$item['product_id']}.");
                    }

                    $product = Product::lockForUpdate()->findOrFail($item['product_id']);
                    $branchInv = BranchInventoryService::lockForUpdate($product, $branchId);
                    
                    // Fix #2: Prevent negative branch inventory
                    if ((int) $branchInv->stock_quantity < $qty) {
                        throw new \Exception("Insufficient stock for '{$product->name}' at " . ($branch?->name ?? 'this branch') . ". Available: {$branchInv->stock_quantity}, Requested: {$qty}.");
                    }

                    $filledBefore = (int) $branchInv->stock_quantity;
                    $emptyBefore  = (int) $branchInv->empty_quantity;
                    $supportsTankSwap = !$product->isAccessory()
                        || !is_null($product->new_cylinder_price)
                        || $emptyBefore > 0
                        || (bool) preg_match('/\b(cylinder|tank)\b/i', (string) $product->name);
                    $isSwap = $supportsTankSwap && filter_var($item['is_swap'] ?? false, FILTER_VALIDATE_BOOLEAN);

                    $subtotal = 0;
                    $actualConsumedKg = null;
                    $effectiveUnitPrice = (float) $product->price;
                    $emptyDelta = 0;

                    if (!$supportsTankSwap) {
                        $effectiveUnitPrice = (float) $product->price;
                        $subtotal = round($effectiveUnitPrice * $qty, 2);
                    } elseif ($isSwap) {
                        // Refill sale: customer surrendered an empty cylinder
                        if ($customer && in_array($customer->customer_type, ['Coke (Residual)', 'Company', 'Corporate']) && !$product->isAccessory()) {
                            $residual = isset($item['residual_kg']) && is_numeric($item['residual_kg']) ? (float)$item['residual_kg'] : 0;
                            $actualConsumedKg = max(0, $product->standard_capacity_kg - $residual);
                            $pricePerKg = $product->price / $product->standard_capacity_kg;
                            $subtotal = round($actualConsumedKg * $pricePerKg * $qty, 2);
                            $effectiveUnitPrice = round($subtotal / $qty, 2);
                        } else {
                            $effectiveUnitPrice = (float) $product->price;
                            $subtotal = round($effectiveUnitPrice * $qty, 2);
                        }

                        $emptyDelta = $qty;
                    } else {
                        // New cylinder purchase: customer does NOT surrender an empty cylinder
                        $effectiveUnitPrice = !is_null($product->new_cylinder_price) ? (float) $product->new_cylinder_price : (float) $product->price;
                        $subtotal = round($effectiveUnitPrice * $qty, 2);
                    }

                    $updatedInv  = BranchInventoryService::adjustBranchStock($product, $branchId, -$qty, $emptyDelta);
                    $filledAfter = (int) $updatedInv->stock_quantity;
                    $emptyAfter  = (int) $updatedInv->empty_quantity;

                    $totalAmount += $subtotal;

                    $lineDiscountInfo = PosDiscountCalculator::calculateLine(
                        $product,
                        $qty,
                        (float) $subtotal,
                        $customer,
                        $requestedDiscountType,
                        $requestedDiscountRate,
                        $isCashier,
                        $walkinPromoConfig
                    );
                    $lineDiscountAmount = $lineDiscountInfo['discount_amount'];
                    $lineDiscountLabel = $lineDiscountInfo['discount_label'];
                    $totalDiscount += $lineDiscountAmount;
                    if ($lineDiscountAmount > 0 && $lineDiscountInfo['discount_type'] !== null) {
                        $appliedTypes[] = $lineDiscountInfo['discount_type'];
                    }

                    OrderItem::create([
                        'order_id'           => $order->id,
                        'product_id'         => $product->id,
                        'quantity'           => $qty,
                        'unit_price'         => $effectiveUnitPrice,
                        'is_swap'            => $isSwap,
                        'residual_kg'        => (isset($item['residual_kg']) && $item['residual_kg'] !== '' && is_numeric($item['residual_kg'])) ? (float)$item['residual_kg'] : null,
                        'actual_consumed_kg' => $actualConsumedKg !== null ? (float)$actualConsumedKg : null,
                        'subtotal'           => $subtotal,
                        'discount_amount'    => $lineDiscountAmount,
                        'discount_label'     => $lineDiscountLabel,
                    ]);

                    InventoryLedgerService::recordMovement($product, [
                        'branch_id'         => $branchId,
                        'reference_no'      => $invoiceNumber,
                        'movement_type'     => InventoryMovement::TYPE_SALE_OUT,
                        'filled_qty_before' => $filledBefore,
                        'filled_qty_change' => $filledAfter - $filledBefore,
                        'filled_qty_after'  => $filledAfter,
                        'empty_qty_before'  => $emptyBefore,
                        'empty_qty_change'  => $emptyAfter - $emptyBefore,
                        'empty_qty_after'   => $emptyAfter,
                        'unit_cost'         => $product->cost_price,
                        'unit_price'        => $effectiveUnitPrice,
                        'source_type'       => 'Order',
                        'source_id'         => $order->id,
                        'user_id'           => Auth::id(),
                        'reason'            => 'POS Customer Sale (' . ($isSwap ? 'Refill/Swap' : 'Outright') . ')',
                    ]);

                    $auditedItemsSummary[] = [
                        'product_id'      => $product->id,
                        'product_name'    => $product->name,
                        'quantity'        => $qty,
                        'unit_price'      => $effectiveUnitPrice,
                        'is_swap'         => $isSwap,
                        'subtotal'        => $subtotal,
                        'discount_amount' => $lineDiscountAmount,
                        'discount_label'  => $lineDiscountLabel,
                        'stock_before'    => $filledBefore,
                        'stock_after'     => $filledAfter,
                    ];
                }

                // Authoritative order-level discount totals derived strictly from eligible Gasul lines
                $discountAmount = min(round($totalDiscount, 2), round($totalAmount, 2));
                $finalTotal = max(0, round($totalAmount - $discountAmount, 2));

                $uniqueAppliedTypes = array_values(array_unique($appliedTypes));
                $finalDiscountType = $discountAmount > 0 ? ($uniqueAppliedTypes[0] ?? null) : null;

                $refName = null;
                $refId = null;
                if ($finalDiscountType !== null && in_array($finalDiscountType, ['senior', 'pwd'], true)) {
                    if ($customer) {
                        $refName = $customer->default_discount_ref_name ?: ($validated['discount_reference_name'] ?? null);
                        $refId = $customer->default_discount_ref_id ?: ($validated['discount_reference_id'] ?? ($validated['senior_id'] ?? null));
                    } else {
                        $refName = $validated['discount_reference_name'] ?? null;
                        $refId = $validated['discount_reference_id'] ?? ($validated['senior_id'] ?? null);
                    }
                }

                $order->update([
                    'discount_type'           => $finalDiscountType,
                    'discount_amount'         => $discountAmount,
                    'discount_reference_name' => $refName,
                    'discount_reference_id'   => $refId,
                    'senior_id'               => $refId,
                    'total_amount'            => $finalTotal,
                ]);

                if ($order->payment_method === 'Credit') {
                    if (!$customer) {
                        throw new \Exception("A customer must be selected to use credit.");
                    }
                    
                    $creditAccount = CreditAccount::lockForUpdate()->where('customer_id', $customer->id)->first();
                    if (!$creditAccount) {
                        throw new \Exception("Customer does not have an active credit account.");
                    }

                    // Improvement #3: Block charges against suspended or unapproved credit accounts
                    $normalizedStatus = strtolower((string) ($creditAccount->status ?? 'approved'));
                    if (!$creditAccount->is_active || in_array($normalizedStatus, ['pending', 'rejected', 'suspended', 'closed'], true)) {
                        throw new \Exception("This customer's credit account is currently suspended or pending approval. Reactivate or approve it before allowing credit purchases.");
                    }

                    $balanceBefore = (float) $creditAccount->remaining_balance;
                    $balanceAfter  = round($balanceBefore + (float) $order->total_amount, 2);

                    if (!is_null($creditAccount->credit_limit) && (float) $creditAccount->credit_limit > 0 && $balanceAfter > (float) $creditAccount->credit_limit) {
                        $availableCredit = max(0, (float) $creditAccount->credit_limit - $balanceBefore);
                        throw new \Exception("Credit limit exceeded. Available credit: ₱" . number_format($availableCredit, 2) . ", Order total: ₱" . number_format($order->total_amount, 2) . ".");
                    }

                    CreditLedger::create([
                        'credit_account_id' => $creditAccount->id,
                        'branch_id'         => $branchId,
                        'order_id'          => $order->id,
                        'transaction_type'  => 'Charge',
                        'amount'            => $order->total_amount,
                        'user_id'           => Auth::id(),
                        'balance_before'    => $balanceBefore,
                        'balance_after'     => $balanceAfter,
                        'notes'             => 'POS Credit Sale (' . $invoiceNumber . ')',
                    ]);
                }

                AuditTrailService::record([
                    'correlation_id'        => $correlationId,
                    'branch_id'             => $branchId,
                    'module'                => 'sales',
                    'action'                => 'sale.completed',
                    'entity_type'           => 'Order',
                    'entity_id'             => $order->id,
                    'transaction_reference' => $invoiceNumber,
                    'status'                => 'completed',
                    'after_values'          => [
                        'order_id'                => $order->id,
                        'invoice_number'          => $invoiceNumber,
                        'branch_name'             => $branch?->name ?? 'Liberty Branch',
                        'cashier_id'              => Auth::id(),
                        'customer_id'             => $customer?->id,
                        'customer_name'           => $customer?->name ?? 'Walk-in',
                        'payment_method'          => $order->payment_method,
                        'subtotal'                => $totalAmount,
                        'discount_type'           => $order->discount_type,
                        'discount_amount'         => $discountAmount,
                        'discount_reference_name' => $order->discount_reference_name,
                        'discount_reference_id'   => $order->discount_reference_id,
                        'transaction_date'        => $order->transaction_date?->toDateString(),
                        'total_amount'            => $finalTotal,
                        'items'                   => $auditedItemsSummary,
                    ],
                    'reason'                => 'Customer sale completed at POS terminal',
                ]);

                return $order;
            });

            return redirect()->route('pos.show', $order->id)->with('success', 'Transaction completed successfully.');

        } catch (\Illuminate\Database\QueryException $e) {
            \Illuminate\Support\Facades\Log::error('POS transaction database error', ['message' => $e->getMessage()]);
            return back()->withErrors('Transaction failed due to a database error. Please try again.');
        } catch (\Exception $e) {
            return back()->withErrors('Transaction failed: ' . $e->getMessage());
        } finally {
            optional($lock)->release();
        }
    }

    public function show(Order $order)
    {
        if (!Auth::user()->isManagerOrOwner() && $order->user_id !== Auth::id()) {
            abort(403, 'Unauthorized action.');
        }

        $order->load(['items.product', 'customer', 'user', 'branch']);
        return view('pos.show', compact('order'));
    }
}
