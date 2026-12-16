<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Customer;
use App\Models\CreditAccount;
use App\Models\StockIn;
use App\Models\StockOut;
use App\Models\User;
use App\Services\BranchContextService;
use App\Services\BranchInventoryService;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public const BIR_VAT_RATE = 0.12;
    public const BIR_VAT_DIVISOR = 1.12;

    public function index()
    {
        $activeBranch = BranchContextService::activeBranch();
        return view('reports.index', compact('activeBranch'));
    }

    public function sales(Request $request)
    {
        $fromDate = $request->input('from_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', Carbon::now()->endOfMonth()->format('Y-m-d'));
        $paymentMethod = $request->input('payment_method');
        $customerSearch = $request->input('customer_search');
        $cashierId = $request->input('cashier_id');
        $activeBranchId = BranchContextService::activeBranchId();
        $activeBranch = BranchContextService::activeBranch();

        $query = Order::with([
            'branch',
            'customer' => fn($q) => $q->withTrashed(),
            'items.product' => fn($q) => $q->withTrashed(),
            'user' => fn($q) => $q->withTrashed(),
        ])
            ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
            ->whereTransactionDateBetween($fromDate, $toDate);

        if ($paymentMethod && $paymentMethod !== 'all') {
            $query->whereRaw('LOWER(payment_method) = ?', [strtolower($paymentMethod)]);
        }

        if ($customerSearch) {
            $query->whereHas('customer', function($q) use ($customerSearch) {
                $q->search($customerSearch);
            });
        }

        if ($cashierId) {
            $query->where('user_id', $cashierId);
        }

        $orders = $query->latest()->paginate(15)->withQueryString();
        
        // Sums and counts strictly exclude voided orders (locked 12% BIR VAT)
        $totalsQuery = (clone $query)->excludeVoided();
        $totalSales = round((float) $totalsQuery->sum('total_amount'), 2);
        $totalDiscounts = round((float) $totalsQuery->sum('discount_amount'), 2);
        $totalGrossSales = round($totalSales + $totalDiscounts, 2);
        $totalVatableSale = round($totalSales / self::BIR_VAT_DIVISOR, 2);
        $totalVat = round($totalSales - $totalVatableSale, 2);
        $orderCount = (int) $totalsQuery->count();

        $birVatSample = [
            'rate_percent'     => 12,
            'sample_total'     => 1120.00,
            'sample_net_sales' => 1000.00,
            'sample_vat'       => 120.00,
        ];

        $cashiers = User::whereIn('role_id', [1, 2, 3])
            ->when($activeBranchId !== null, function ($q) use ($activeBranchId) {
                $q->where(function ($sub) use ($activeBranchId) {
                    $sub->where('branch_id', $activeBranchId)->orWhere('role_id', 3);
                });
            })
            ->get();

        return view('reports.sales', compact(
            'orders', 'fromDate', 'toDate', 'paymentMethod', 'customerSearch',
            'cashierId', 'totalGrossSales', 'totalSales', 'totalVat', 'totalVatableSale',
            'totalDiscounts', 'orderCount', 'birVatSample', 'cashiers', 'activeBranch'
        ));
    }

    public function inventory(Request $request)
    {
        $fromDate = $request->input('from_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', Carbon::now()->endOfMonth()->format('Y-m-d'));
        $productSearch = $request->input('product_search');
        $activeBranchId = BranchContextService::activeBranchId();
        $activeBranch = BranchContextService::activeBranch();

        $query = Product::withTrashed();

        if ($productSearch) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('name', $like, "%{$productSearch}%");
        }

        $productCollection = $query->get();
        BranchInventoryService::hydrateProducts($productCollection, $activeBranchId);

        $products = $productCollection->map(function($product) use ($fromDate, $toDate, $activeBranchId) {
            $sold = DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->where('order_items.product_id', $product->id)
                ->where('orders.status', 'completed')
                ->when($activeBranchId !== null, fn ($q) => $q->where('orders.branch_id', $activeBranchId))
                ->whereBetween('orders.created_at', [Carbon::parse($fromDate)->startOfDay(), Carbon::parse($toDate)->endOfDay()])
                ->sum('order_items.quantity');
                
            // Supplier deliveries only: voided Stock In records, automatic order-void restocks,
            // and customer Huram tank returns are excluded so supplier delivery totals remain accurate.
            $stockInsQuery = StockIn::valid()
                ->where('product_id', $product->id)
                ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
                ->where(function ($q) {
                    $q->whereNull('reference_no')
                      ->orWhere(function ($sub) {
                          $sub->where('reference_no', 'not like', 'VOID-%')
                              ->where('reference_no', 'not like', 'HURAM-RET-%');
                      });
                });

            if (\Illuminate\Support\Facades\Schema::hasTable('tank_loan_returns')) {
                $stockInsQuery->whereDoesntHave('tankLoanReturn');
            }

            $stockIns = $stockInsQuery
                ->whereBetween('created_at', [Carbon::parse($fromDate)->startOfDay(), Carbon::parse($toDate)->endOfDay()])
                ->sum('quantity_received');

            $stockOuts = StockOut::valid()
                ->where('product_id', $product->id)
                ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
                ->whereBetween('created_at', [Carbon::parse($fromDate)->startOfDay(), Carbon::parse($toDate)->endOfDay()])
                ->sum('quantity_removed');

            $product->period_sold = $sold;
            $product->period_in = $stockIns;
            $product->period_out = $stockOuts;
            return $product;
        });

        return view('reports.inventory', compact('products', 'fromDate', 'toDate', 'productSearch', 'activeBranch'));
    }

    public function utang(Request $request)
    {
        $customerSearch = $request->input('customer_search');
        $customerType = $request->input('customer_type');
        $status = $request->input('status');

        $query = CreditAccount::with('customer', 'ledgers');

        if ($customerSearch) {
            $query->whereHas('customer', function($q) use ($customerSearch) {
                $q->search($customerSearch);
            });
        }

        if ($customerType && $customerType !== 'all') {
            $query->whereHas('customer', function($q) use ($customerType) {
                if ($customerType === 'Coke (Residual)') {
                    $q->whereIn('customer_type', ['Coke (Residual)', 'Company', 'Corporate']);
                } else {
                    $q->where('customer_type', $customerType);
                }
            });
        }

        if ($status !== null && $status !== 'all') {
            $query->active($status == 'active');
        }

        $accounts = $query->get()->map(function($account) {
            // A void reversal is a 'Payment' ledger row linked to an order (real payments link to a payment record).
            // Net each voided sale against its reversal so neither inflates the charged/paid totals.
            $voidedOrderIds = $account->ledgers
                ->filter(fn($l) => strcasecmp($l->transaction_type, 'Payment') === 0 && !is_null($l->order_id))
                ->pluck('order_id')
                ->all();

            $totalCharged = $account->ledgers
                ->filter(fn($l) => strcasecmp($l->transaction_type, 'Charge') === 0 && !in_array($l->order_id, $voidedOrderIds))
                ->sum('amount');
            $totalPaid = $account->ledgers
                ->filter(fn($l) => strcasecmp($l->transaction_type, 'Payment') === 0 && is_null($l->order_id))
                ->sum('amount');
            $balance = $totalCharged - $totalPaid;
            
            $lastActivity = $account->ledgers->max('created_at');

            $account->total_charged = $totalCharged;
            $account->total_paid = $totalPaid;
            $account->balance = $balance;
            $account->last_activity = $lastActivity;
            
            return $account;
        })->filter(function($account) {
            return $account->balance > 0 || $account->total_charged > 0;
        });

        $grandTotalCharged = $accounts->sum('total_charged');
        $grandTotalPaid = $accounts->sum('total_paid');
        $grandTotalBalance = $accounts->sum('balance');

        return view('reports.utang', compact(
            'accounts', 'customerSearch', 'customerType', 'status',
            'grandTotalCharged', 'grandTotalPaid', 'grandTotalBalance'
        ));
    }

    public function discounts(Request $request)
    {
        $monthYear = $request->input('month_year', Carbon::now()->format('Y-m'));
        $date = Carbon::parse($monthYear . '-01');
        $activeBranchId = BranchContextService::activeBranchId();
        $activeBranch = BranchContextService::activeBranch();
        
        $orders = Order::valid()
            ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
            ->with([
                'customer' => fn($q) => $q->withTrashed(),
                'user' => fn($q) => $q->withTrashed(),
                'items.product' => fn($q) => $q->withTrashed(),
            ])
            ->select([
                'id',
                'customer_id',
                'user_id',
                'invoice_number',
                'payment_method',
                'discount_type',
                'discount_amount',
                'discount_reference_name',
                'discount_reference_id',
                'senior_id',
                'total_amount',
                'status',
                'transaction_date',
                'created_at',
            ])
            ->whereTransactionDateBetween($date->copy()->startOfMonth(), $date->copy()->endOfMonth())
            ->get();

        $discountedOrders = $orders->where('discount_amount', '>', 0);
        $loanedOrders = $orders->filter(fn($o) => strcasecmp($o->payment_method, 'Credit') === 0);

        $groupedOrders = $discountedOrders->groupBy(function ($order) {
            if ($order->customer_id) {
                return 'customer_' . $order->customer_id;
            }
            if (!empty($order->discount_reference_id)) {
                return 'walkin_' . $order->discount_reference_id;
            }
            return 'walkin_order_' . $order->id;
        });

        $customersData = [];
        
        foreach ($groupedOrders as $customerOrders) {
            $firstOrder = $customerOrders->first();
            $customer = $firstOrder->customer;
            $customerId = $firstOrder->customer_id;

            $timesDiscounted = $customerOrders->count();
            $totalDiscount = (float) $customerOrders->sum('discount_amount');
            $discountTypes = $customerOrders->pluck('discount_type')->filter()->unique()->map(fn($t) => ucfirst($t))->implode(', ');
            
            $timesLoaned = $customerId ? $loanedOrders->where('customer_id', $customerId)->count() : 0;

            $refName = $customerOrders->pluck('discount_reference_name')->filter()->unique()->implode(', ') 
                ?: ($customer ? trim($customer->first_name . ' ' . $customer->last_name) : '—');
            $refId = $customerOrders->pluck('discount_reference_id')->filter()->unique()->implode(', ') 
                ?: ($customerOrders->pluck('senior_id')->filter()->unique()->implode(', ') ?: '—');

            $customerName = $customer 
                ? trim($customer->first_name . ' ' . $customer->last_name) 
                : ($customerOrders->pluck('discount_reference_name')->filter()->first() ?: 'Walk-in Customer');

            $customerType = $customer ? $customer->customer_type : 'Walk-in';

            $customersData[] = (object) [
                'customer_name' => $customerName,
                'customer_type' => $customerType,
                'discount_reference_name' => $refName !== '—' ? $refName : ($customerName !== 'Walk-in Customer' ? $customerName : '—'),
                'discount_reference_id' => $refId,
                'senior_id' => $refId,
                'times_discounted' => $timesDiscounted,
                'times_loaned' => $timesLoaned,
                'total_discount' => $totalDiscount,
                'discount_types' => $discountTypes ?: 'None',
            ];
        }

        $totalTimesDiscounted = collect($customersData)->sum('times_discounted');
        $totalTimesLoaned = collect($customersData)->sum('times_loaned');
        $grandTotalDiscount = collect($customersData)->sum('total_discount');

        return view('reports.discounts', compact(
            'customersData', 'monthYear',
            'totalTimesDiscounted', 'totalTimesLoaned', 'grandTotalDiscount'
        ));
    }

    public function exportDiscounts(Request $request): StreamedResponse
    {
        $monthYear = $request->input('month_year', Carbon::now()->format('Y-m'));
        $date = Carbon::parse($monthYear . '-01');
        $activeBranchId = BranchContextService::activeBranchId();

        $orders = Order::valid()
            ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
            ->with([
                'customer' => fn($q) => $q->withTrashed(),
                'user' => fn($q) => $q->withTrashed(),
                'items.product' => fn($q) => $q->withTrashed(),
            ])
            ->select([
                'id',
                'customer_id',
                'user_id',
                'invoice_number',
                'payment_method',
                'discount_type',
                'discount_amount',
                'discount_reference_name',
                'discount_reference_id',
                'senior_id',
                'total_amount',
                'status',
                'transaction_date',
                'created_at',
            ])
            ->whereTransactionDateBetween($date->copy()->startOfMonth(), $date->copy()->endOfMonth())
            ->get();

        $discountedOrders = $orders->where('discount_amount', '>', 0);
        $loanedOrders = $orders->filter(fn($o) => strcasecmp($o->payment_method, 'Credit') === 0);

        $groupedOrders = $discountedOrders->groupBy(function ($order) {
            if ($order->customer_id) {
                return 'customer_' . $order->customer_id;
            }
            if (!empty($order->discount_reference_id)) {
                return 'walkin_' . $order->discount_reference_id;
            }
            return 'walkin_order_' . $order->id;
        });

        $filename = 'discounts_report_' . $monthYear . '_' . Carbon::now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return new StreamedResponse(function () use ($groupedOrders, $loanedOrders) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Customer Name',
                'Customer Type',
                'Reference Name',
                'ID Number',
                'Times Discounted',
                'Times Loaned',
                'Total Discount (PHP)',
                'Discount Types'
            ]);

            foreach ($groupedOrders as $customerOrders) {
                $firstOrder = $customerOrders->first();
                $customer = $firstOrder->customer;
                $customerId = $firstOrder->customer_id;

                $timesDiscounted = $customerOrders->count();
                $totalDiscount = (float) $customerOrders->sum('discount_amount');
                $discountTypes = $customerOrders->pluck('discount_type')->filter()->unique()->map(fn($t) => ucfirst($t))->implode(', ');
                $timesLoaned = $customerId ? $loanedOrders->where('customer_id', $customerId)->count() : 0;

                $refName = $customerOrders->pluck('discount_reference_name')->filter()->unique()->implode(', ') 
                    ?: ($customer ? trim($customer->first_name . ' ' . $customer->last_name) : '—');
                $refId = $customerOrders->pluck('discount_reference_id')->filter()->unique()->implode(', ') 
                    ?: ($customerOrders->pluck('senior_id')->filter()->unique()->implode(', ') ?: '—');

                $customerName = $customer 
                    ? trim($customer->first_name . ' ' . $customer->last_name) 
                    : ($customerOrders->pluck('discount_reference_name')->filter()->first() ?: 'Walk-in Customer');

                $customerType = $customer ? $customer->customer_type : 'Walk-in';

                fputcsv($handle, [
                    $customerName,
                    ucfirst($customerType),
                    $refName,
                    $refId,
                    $timesDiscounted,
                    $timesLoaned,
                    number_format($totalDiscount, 2, '.', ''),
                    $discountTypes ?: 'None'
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Native streamed CSV export compatible with Microsoft Excel.
     */
    public function exportSales(Request $request): StreamedResponse
    {
        $fromDate = $request->input('from_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', Carbon::now()->format('Y-m-d'));
        $paymentMethod = $request->input('payment_method');
        $customerSearch = $request->input('customer_search');
        $cashierId = $request->input('cashier_id');
        $activeBranchId = BranchContextService::activeBranchId();

        $query = Order::valid()
            ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
            ->with([
                'customer' => fn($q) => $q->withTrashed(),
                'items.product' => fn($q) => $q->withTrashed(),
                'user' => fn($q) => $q->withTrashed(),
            ])
            ->whereTransactionDateBetween($fromDate, $toDate);

        if ($paymentMethod && $paymentMethod !== 'all') {
            $query->whereRaw('LOWER(payment_method) = ?', [strtolower($paymentMethod)]);
        }

        if ($customerSearch) {
            $query->whereHas('customer', function($q) use ($customerSearch) {
                $q->search($customerSearch);
            });
        }

        if ($cashierId) {
            $query->where('user_id', $cashierId);
        }

        $filename = 'sales_report_' . Carbon::now()->format('Y_m_d_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return new StreamedResponse(function () use ($query) {
            $handle = fopen('php://output', 'w');

            // Write UTF-8 Byte Order Mark (BOM) so Excel opens seamlessly without encoding errors
            fwrite($handle, "\xEF\xBB\xBF");

            // Column Headers
            fputcsv($handle, [
                'Date Bought',
                'Date Created',
                'Invoice #',
                'Customer',
                'Cashier',
                'Payment Method',
                'Gross Sales (PHP)',
                'Discount (PHP)',
                'Net Sales / VATable (PHP)',
                '12% BIR VAT (PHP)',
                'Total Payable VAT-Inc. (PHP)',
            ]);

            $sumGross = 0.0;
            $sumDiscounts = 0.0;
            $sumNetVatable = 0.0;
            $sumVat = 0.0;
            $sumPayable = 0.0;

            // Chunk through database rows to ensure flat memory usage
            $query->latest('id')->chunk(250, function ($orders) use ($handle, &$sumGross, &$sumDiscounts, &$sumNetVatable, &$sumVat, &$sumPayable) {
                foreach ($orders as $order) {
                    $rowPayable = round((float) $order->total_amount, 2);
                    $rowDiscount = round((float) ($order->discount_amount ?? 0), 2);
                    $rowGross = round($rowPayable + $rowDiscount, 2);
                    $rowNetVatable = round($rowPayable / self::BIR_VAT_DIVISOR, 2);
                    $rowVat = round($rowPayable - $rowNetVatable, 2);

                    $sumGross += $rowGross;
                    $sumDiscounts += $rowDiscount;
                    $sumNetVatable += $rowNetVatable;
                    $sumVat += $rowVat;
                    $sumPayable += $rowPayable;

                    $customerName = $order->customer
                        ? trim($order->customer->first_name . ' ' . $order->customer->last_name)
                        : 'Walk-in Customer';
                    if ($order->customer && $order->customer->business_name) {
                        $customerName .= " ({$order->customer->business_name})";
                    }

                    fputcsv($handle, [
                        ($order->transaction_date ?? $order->created_at)->format('M d, Y'),
                        $order->created_at->format('M d, Y h:i A'),
                        $order->invoice_number,
                        $customerName,
                        $order->user?->name ?? 'N/A',
                        ucfirst($order->payment_method),
                        number_format($rowGross, 2, '.', ''),
                        number_format($rowDiscount, 2, '.', ''),
                        number_format($rowNetVatable, 2, '.', ''),
                        number_format($rowVat, 2, '.', ''),
                        number_format($rowPayable, 2, '.', ''),
                    ]);
                }
            });

            // Blank separator + Period Totals + Locked 12% BIR VAT Sample
            fputcsv($handle, []);
            fputcsv($handle, [
                'PERIOD TOTALS',
                '',
                '',
                '',
                '',
                '',
                number_format(round($sumGross, 2), 2, '.', ''),
                number_format(round($sumDiscounts, 2), 2, '.', ''),
                number_format(round($sumNetVatable, 2), 2, '.', ''),
                number_format(round($sumVat, 2), 2, '.', ''),
                number_format(round($sumPayable, 2), 2, '.', ''),
            ]);
            fputcsv($handle, [
                'BIR 12% VAT SAMPLE (LOCKED)',
                'Total = Net Sales x 1.12',
                '',
                '',
                '',
                '',
                '1120.00',
                '0.00',
                '1000.00',
                '120.00',
                '1120.00',
            ]);

            fclose($handle);
        }, 200, $headers);
    }
}
