<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerProductDiscount;
use App\Models\Order;
use App\Models\Product;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Services\AuditTrailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class CustomerController extends Controller
{
    /**
     * Display a listing of customers with eager-loaded credit balances and active tank loans.
     */
    public function index(Request $request)
    {
        $search = $request->query('search');
        $relations = ['creditAccount'];
        if (Schema::hasTable('tank_loans')) {
            $relations[] = 'activeTankLoans';
        }

        $query = Customer::with($relations)
            ->orderBy('first_name')
            ->orderBy('last_name');

        $statusFilter = strtolower(trim((string) $request->query('status', '')));
        if (in_array($statusFilter, ['deleted', 'trashed', 'archived'], true)) {
            if (!auth()->check() || !auth()->user()->isOwner()) {
                abort(403, 'Only the Admin Owner can view deleted customer records.');
            }
            $query->onlyTrashed();
        }

        if ($search) {
            $query->search($search);
        }

        $customers = $query->paginate(15)->withQueryString();

        return view('customers.index', compact('customers', 'search'));
    }

    /**
     * Show the form for creating a new customer.
     */
    public function create()
    {
        $gasulProducts = $this->eligibleGasulProducts();

        return view('customers.create', compact('gasulProducts'));
    }

    /**
     * Store a newly created customer in the database.
     */
    public function store(StoreCustomerRequest $request)
    {
        $validated = $request->validated();
        $productDiscounts = $validated['product_discounts'] ?? [];
        unset($validated['product_discounts']);

        $customer = DB::transaction(function () use ($validated, $productDiscounts) {
            $customer = Customer::create($validated);

            foreach ($productDiscounts as $row) {
                CustomerProductDiscount::create([
                    'customer_id'    => $customer->id,
                    'product_id'     => (int) $row['product_id'],
                    'discount_mode'  => strtolower((string) ($row['discount_mode'] ?? 'fixed')),
                    'discount_value' => round((float) ($row['discount_value'] ?? 0), 2),
                    'discount_type'  => !empty($row['discount_type']) ? strtolower((string) $row['discount_type']) : null,
                ]);
            }

            return $customer;
        });

        $customer->load('productDiscounts.product');

        AuditTrailService::record([
            'module'                => 'customers',
            'action'                => 'customer.created',
            'entity_type'           => 'Customer',
            'entity_id'             => $customer->id,
            'transaction_reference' => 'CUS-' . str_pad((string) $customer->id, 5, '0', STR_PAD_LEFT),
            'status'                => 'completed',
            'after_values'          => [
                'name'                        => $customer->name,
                'business_name'               => $customer->business_name,
                'customer_type'               => $customer->customer_type,
                'phone'                       => $customer->phone,
                'default_discount_type'       => $customer->default_discount_type,
                'default_discount_percentage' => $customer->default_discount_percentage,
                'product_discounts'           => $customer->productDiscounts->map(fn ($pd) => [
                    'product' => $pd->product?->name ?? ('Product #' . $pd->product_id),
                    'mode'    => $pd->discount_mode,
                    'value'   => (float) $pd->discount_value,
                    'type'    => $pd->discount_type,
                ])->all(),
            ],
            'reason'                => 'New customer profile created',
        ]);

        return redirect()
            ->route('customers.index')
            ->with('success', 'Customer record created successfully.');
    }

    /**
     * Display the specified customer profile, daily volume matrix, monthly summary breakdown, and itemized purchase audit log.
     */
    public function show(Customer $customer, Request $request)
    {
        $validator = Validator::make($request->only(['month']), [
            'month' => ['nullable', 'date'],
        ], [
            'month.date' => 'Month filter must be a valid date.',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $validator->errors()->first(),
                    'errors'  => $validator->errors(),
                ], 422);
            }

            return redirect()
                ->route('customers.show', $customer)
                ->withErrors($validator);
        }

        $currentMonth = $request->input('month') ?: now()->format('Y-m');
        $startOfMonth = Carbon::parse($currentMonth)->startOfMonth();
        $endOfMonth = Carbon::parse($currentMonth)->endOfMonth();

        $relations = [
            'orders' => function ($query) use ($startOfMonth, $endOfMonth) {
                $query->whereTransactionDateBetween($startOfMonth, $endOfMonth)
                      ->with(['items.product', 'user'])
                      ->orderByRaw(Order::effectiveDateSql('orders') . ' DESC')
                      ->orderBy('created_at', 'desc');
            },
            'creditAccount',
            'productDiscounts.product',
        ];

        if (Schema::hasTable('tank_loans')) {
            $relations[] = 'activeTankLoans.product';
        }

        $customer->load($relations);

        $daysInMonth = $endOfMonth->daysInMonth;
        $dailyVolumes = array_fill(1, $daysInMonth, 0);

        foreach ($customer->orders as $order) {
            if ($order->isVoided()) {
                continue;
            }
            $day = ($order->transaction_date ?? $order->created_at)->day;
            $qty = $order->items->sum('quantity');
            $dailyVolumes[$day] += ($qty > 0 ? (int)$qty : 1);
        }

        // Phase 3A: Monthly Summary Breakdown (Strictly excluding voided POS sales)
        $validOrders = Order::valid()
            ->where('customer_id', $customer->id)
            ->with('items')
            ->orderByRaw(Order::effectiveDateSql('orders') . ' DESC')
            ->orderBy('created_at', 'desc')
            ->get();

        $monthlyBreakdown = $validOrders
            ->groupBy(fn ($order) => ($order->transaction_date ?? $order->created_at)->format('Y-m'))
            ->map(function ($monthOrders, $monthKey) {
                $totalQty = 0;
                $grossAmount = 0.0;
                $totalDiscount = 0.0;
                $netSpend = 0.0;

                foreach ($monthOrders as $order) {
                    $qty = (int) $order->items->sum('quantity');
                    $totalQty += $qty;
                    $net = (float) $order->total_amount;
                    $disc = (float) ($order->discount_amount ?? 0);
                    $grossAmount += ($net + $disc);
                    $totalDiscount += $disc;
                    $netSpend += $net;
                }

                return [
                    'month_key' => $monthKey,
                    'month_label' => Carbon::createFromFormat('Y-m', $monthKey)->format('F Y'),
                    'orders_count' => $monthOrders->count(),
                    'total_qty' => $totalQty,
                    'gross_amount' => round($grossAmount, 2),
                    'total_discount' => round($totalDiscount, 2),
                    'net_spend' => round($netSpend, 2),
                ];
            })
            ->values();

        $lifetimeSummary = [
            'orders_count' => $monthlyBreakdown->sum('orders_count'),
            'total_qty' => $monthlyBreakdown->sum('total_qty'),
            'gross_amount' => round($monthlyBreakdown->sum('gross_amount'), 2),
            'total_discount' => round($monthlyBreakdown->sum('total_discount'), 2),
            'net_spend' => round($monthlyBreakdown->sum('net_spend'), 2),
        ];

        // Phase 3B: Itemized Purchase Audit Log (Filterable)
        $auditMonth = $request->input('audit_month', 'all');
        $auditPaymentMethod = $request->input('payment_method', 'all');

        $auditQuery = Order::where('customer_id', $customer->id)
            ->with([
                'items.product' => fn ($q) => $q->withTrashed(),
                'user'          => fn ($q) => $q->withTrashed(),
                'voidedByUser'  => fn ($q) => $q->withTrashed(),
            ])
            ->orderByRaw(Order::effectiveDateSql('orders') . ' DESC')
            ->orderBy('created_at', 'desc');

        if ($auditMonth !== 'all' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $auditMonth)) {
            $mStart = Carbon::parse($auditMonth)->startOfMonth();
            $mEnd = Carbon::parse($auditMonth)->endOfMonth();
            $auditQuery->whereTransactionDateBetween($mStart, $mEnd);
        }

        if ($auditPaymentMethod !== 'all' && $auditPaymentMethod !== '') {
            $auditQuery->where('payment_method', $auditPaymentMethod);
        }

        $auditOrders = $auditQuery->get();

        $customerStatements = $customer->creditAccount
            ? $customer->creditAccount->statements()->orderByDesc('billing_period_end')->orderByDesc('id')->get()
            : collect();
        $creditRemainingBalance = $customer->creditAccount
            ? (float) $customer->creditAccount->remaining_balance
            : 0.0;
        $soaFromDate = Carbon::now()->startOfMonth()->toDateString();
        $soaToDate = Carbon::now()->toDateString();

        return view('customers.show', compact(
            'customer',
            'dailyVolumes',
            'currentMonth',
            'daysInMonth',
            'monthlyBreakdown',
            'lifetimeSummary',
            'auditOrders',
            'auditMonth',
            'auditPaymentMethod',
            'customerStatements',
            'creditRemainingBalance',
            'soaFromDate',
            'soaToDate'
        ));
    }

    /**
     * Display a printable period Statement of Account (SOA) for any customer (Cash & Credit).
     */
    public function statement(Customer $customer, Request $request)
    {
        $fromInput = $request->input('from_date');
        $toInput = $request->input('to_date');

        $rules = [
            'from_date' => ['nullable', 'date'],
            'to_date'   => (filled($fromInput) && strtotime((string) $fromInput) !== false)
                ? ['nullable', 'date', 'after_or_equal:from_date']
                : ['nullable', 'date'],
        ];

        $validator = Validator::make([
            'from_date' => $fromInput,
            'to_date'   => $toInput,
        ], $rules, [
            'from_date.date'         => 'From Date must be a valid date.',
            'to_date.date'           => 'To Date must be a valid date.',
            'to_date.after_or_equal' => 'To Date must be on or after From Date.',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $validator->errors()->first(),
                    'errors'  => $validator->errors(),
                ], 422);
            }

            return redirect()
                ->route('customers.show', $customer)
                ->withErrors($validator);
        }

        $fromDate = filled($fromInput)
            ? Carbon::parse($fromInput)->toDateString()
            : Carbon::now()->startOfMonth()->toDateString();
        $toDate = filled($toInput)
            ? Carbon::parse($toInput)->toDateString()
            : Carbon::now()->toDateString();

        $customer->load('creditAccount');

        $orders = Order::valid()
            ->where('customer_id', $customer->id)
            ->whereTransactionDateBetween($fromDate, $toDate)
            ->with([
                'items.product' => fn ($q) => $q->withTrashed(),
                'user'          => fn ($q) => $q->withTrashed(),
            ])
            ->orderByRaw(Order::effectiveDateSql('orders') . ' ASC')
            ->orderBy('id', 'asc')
            ->get();

        $totalPayable = round((float) $orders->sum('total_amount'), 2);
        $totalDiscounts = round((float) $orders->sum('discount_amount'), 2);
        $grossSales = round($totalPayable + $totalDiscounts, 2);
        $netVatableSales = round($totalPayable / ReportController::BIR_VAT_DIVISOR, 2);
        $vatAmount = round($totalPayable - $netVatableSales, 2);
        $cashPaidTotal = round((float) $orders->filter(fn ($o) => strcasecmp((string) $o->payment_method, 'Cash') === 0)->sum('total_amount'), 2);
        $creditChargedTotal = round((float) $orders->filter(fn ($o) => strcasecmp((string) $o->payment_method, 'Credit') === 0)->sum('total_amount'), 2);
        $creditRemainingBalance = $customer->creditAccount ? (float) $customer->creditAccount->remaining_balance : 0.0;

        return view('customers.statement', compact(
            'customer',
            'orders',
            'fromDate',
            'toDate',
            'grossSales',
            'totalDiscounts',
            'totalPayable',
            'netVatableSales',
            'vatAmount',
            'cashPaidTotal',
            'creditChargedTotal',
            'creditRemainingBalance'
        ));
    }

    /**
     * Show the form for editing the specified customer.
     */
    public function edit(Customer $customer)
    {
        $customer->load('productDiscounts.product');
        $gasulProducts = $this->eligibleGasulProducts();

        return view('customers.edit', compact('customer', 'gasulProducts'));
    }

    /**
     * Update the specified customer in the database.
     */
    public function update(UpdateCustomerRequest $request, Customer $customer)
    {
        $customer->load('productDiscounts.product');

        $beforeValues = [
            'name'                        => $customer->name,
            'business_name'               => $customer->business_name,
            'customer_type'               => $customer->customer_type,
            'phone'                       => $customer->phone,
            'default_discount_type'       => $customer->default_discount_type,
            'default_discount_percentage' => $customer->default_discount_percentage,
            'product_discounts'           => $customer->productDiscounts->map(fn ($pd) => [
                'product' => $pd->product?->name ?? ('Product #' . $pd->product_id),
                'mode'    => $pd->discount_mode,
                'value'   => (float) $pd->discount_value,
                'type'    => $pd->discount_type,
            ])->all(),
        ];

        $validated = $request->validated();
        $productDiscounts = $validated['product_discounts'] ?? [];
        $shouldSyncProductDiscounts = $request->has('product_discounts') || $request->boolean('sync_product_discounts');
        unset($validated['product_discounts']);

        DB::transaction(function () use ($customer, $validated, $productDiscounts, $shouldSyncProductDiscounts) {
            $customer->update($validated);

            if ($shouldSyncProductDiscounts) {
                $customer->productDiscounts()->delete();
                foreach ($productDiscounts as $row) {
                    CustomerProductDiscount::create([
                        'customer_id'    => $customer->id,
                        'product_id'     => (int) $row['product_id'],
                        'discount_mode'  => strtolower((string) ($row['discount_mode'] ?? 'fixed')),
                        'discount_value' => round((float) ($row['discount_value'] ?? 0), 2),
                        'discount_type'  => !empty($row['discount_type']) ? strtolower((string) $row['discount_type']) : null,
                    ]);
                }
            }
        });

        $customer->refresh();
        $customer->load('productDiscounts.product');

        AuditTrailService::record([
            'module'                => 'customers',
            'action'                => 'customer.updated',
            'entity_type'           => 'Customer',
            'entity_id'             => $customer->id,
            'transaction_reference' => 'CUS-' . str_pad((string) $customer->id, 5, '0', STR_PAD_LEFT),
            'status'                => 'completed',
            'before_values'         => $beforeValues,
            'after_values'          => [
                'name'                        => $customer->name,
                'business_name'               => $customer->business_name,
                'customer_type'               => $customer->customer_type,
                'phone'                       => $customer->phone,
                'default_discount_type'       => $customer->default_discount_type,
                'default_discount_percentage' => $customer->default_discount_percentage,
                'product_discounts'           => $customer->productDiscounts->map(fn ($pd) => [
                    'product' => $pd->product?->name ?? ('Product #' . $pd->product_id),
                    'mode'    => $pd->discount_mode,
                    'value'   => (float) $pd->discount_value,
                    'type'    => $pd->discount_type,
                ])->all(),
            ],
            'reason'                => 'Customer profile details updated',
        ]);

        return redirect()
            ->route('customers.index')
            ->with('success', 'Customer record updated successfully.');
    }

    /**
     * Retrieve active Gasul cylinder products eligible for customer discounts.
     */
    private function eligibleGasulProducts()
    {
        return Product::orderBy('name')
            ->get()
            ->filter(fn (Product $p) => $p->isDiscountEligible())
            ->values();
    }

    /**
     * Remove the specified customer from the database.
     * Guard: Cannot delete customer if they have an active credit balance or existing transaction history.
     */
    public function destroy(Customer $customer)
    {
        if (!auth()->user()->isManagerOrOwner()) {
            abort(403, 'Unauthorized action.');
        }

        // Referential Integrity Guard 1: Cannot delete customer with an unpaid credit (utang) balance
        $customer->loadMissing('creditAccount');
        if ($customer->creditAccount) {
            $ledgerBalance = round((float) $customer->creditAccount->remaining_balance, 2);
            $rawBalance = round((float) ($customer->creditAccount->getRawOriginal('remaining_balance') ?? 0), 2);
            if ($ledgerBalance > 0 || ($ledgerBalance == 0.0 && $rawBalance > 0)) {
                return redirect()
                    ->back()
                    ->withErrors(['customer' => 'Cannot delete customer with an unpaid credit (utang) balance. Please settle the outstanding balance first.']);
            }
        }

        // Referential Integrity Guard 2: Cannot delete customer with active unreturned loaned (Huram) tanks
        if (Schema::hasTable('tank_loans') && $customer->activeTankLoans()->exists()) {
            return redirect()
                ->back()
                ->withErrors(['customer' => 'Cannot delete customer with active unreturned loaned (Huram) tanks. Please record the tank returns first.']);
        }

        $customerName = $customer->name;
        $customer->delete();

        AuditTrailService::record([
            'module'                => 'customers',
            'action'                => 'customer.archived',
            'entity_type'           => 'Customer',
            'entity_id'             => $customer->id,
            'transaction_reference' => 'CUS-' . str_pad((string) $customer->id, 5, '0', STR_PAD_LEFT),
            'status'                => 'completed',
            'before_values'         => ['name' => $customerName, 'status' => 'active'],
            'after_values'          => ['name' => $customerName, 'status' => 'archived'],
            'reason'                => 'Customer profile archived (soft-deleted)',
        ]);

        return redirect()
            ->route('customers.index')
            ->with('success', 'Customer record deleted successfully.');
    }

    /**
     * Restore a soft-deleted customer record (Strictly Level 3 Admin Owner Only).
     */
    public function restore($id)
    {
        if (!auth()->user()?->isOwner()) {
            abort(403, 'Unauthorized action.');
        }

        $customer = Customer::onlyTrashed()->findOrFail($id);
        $customer->restore();

        AuditTrailService::record([
            'module'                => 'customers',
            'action'                => 'customer.updated',
            'entity_type'           => 'Customer',
            'entity_id'             => $customer->id,
            'transaction_reference' => 'CUS-' . str_pad((string) $customer->id, 5, '0', STR_PAD_LEFT),
            'status'                => 'completed',
            'before_values'         => ['name' => $customer->name, 'status' => 'archived'],
            'after_values'          => ['name' => $customer->name, 'status' => 'active'],
            'reason'                => 'Customer profile restored by Admin Owner',
        ]);

        return redirect()
            ->route('customers.index', ['status' => 'deleted'])
            ->with('success', 'Customer record restored successfully.');
    }

    /**
     * API Endpoint for customer autocomplete/search.
     */
    public function searchApi(Request $request)
    {
        $search = $request->query('query');
        
        if (!$search || strlen($search) < 2) {
            return response()->json([]);
        }

        $customers = Customer::select('id', 'first_name', 'last_name', 'business_name')
            ->search($search)
            ->take(10)
            ->get()
            ->map(function ($c) {
                $name = trim($c->first_name . ' ' . $c->last_name);
                if ($c->business_name) {
                    $name .= " ({$c->business_name})";
                }
                return ['id' => $c->id, 'name' => $name, 'value' => $name];
            });

        return response()->json($customers);
    }
}