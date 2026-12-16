<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Services\BranchContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function searchApi(Request $request)
    {
        $search = $request->query('query');
        
        if (!$search || strlen($search) < 2) {
            return response()->json([]);
        }

        $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $activeBranchId = BranchContextService::activeBranchId();
        
        $orders = Order::select('id', 'invoice_number', 'customer_id', 'branch_id')
            ->with(['customer' => function ($q) {
                $q->select('id', 'first_name', 'last_name', 'business_name');
            }])
            ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId))
            ->where(function ($q) use ($search, $like) {
                $cleanSearch = preg_replace('/[^0-9]/', '', $search);
                if (!empty($cleanSearch)) {
                    $q->where('id', (int)$cleanSearch);
                }
                $q->orWhere('invoice_number', $like, "%{$search}%")
                  ->orWhereHas('customer', function ($cq) use ($search) {
                      $cq->withTrashed()->search($search);
                  });
            })
            ->when(!Auth::user()->isManagerOrOwner(), fn ($q) => $q->where('user_id', Auth::id()))
            ->take(10)
            ->get()
            ->map(function ($o) {
                $customerName = 'Walk-in';
                if ($o->customer) {
                    $customerName = trim($o->customer->first_name . ' ' . $o->customer->last_name);
                    if ($o->customer->business_name) {
                        $customerName .= " ({$o->customer->business_name})";
                    }
                }
                
                $identifier = "OR-" . str_pad($o->id, 6, '0', STR_PAD_LEFT);
                if ($o->invoice_number) {
                    $identifier .= " | INV: {$o->invoice_number}";
                }
                
                return [
                    'id' => $o->id, 
                    'name' => "{$identifier} - {$customerName}"
                ];
            });
            
        return response()->json($orders);
    }

    public function index(Request $request)
    {
        $status = $request->query('status');
        $search = $request->query('search');
        $activeBranchId = BranchContextService::activeBranchId();
        $activeBranch = BranchContextService::activeBranch();
        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');

        $baseBranchQuery = Order::query()
            ->when($activeBranchId !== null, fn ($q) => $q->where('branch_id', $activeBranchId));

        $query = (clone $baseBranchQuery)
            ->with(['branch', 'customer', 'items.product', 'user', 'voidedByUser'])
            ->latest();

        if ($status === 'voided') {
            $query->where('status', 'voided');
        } elseif ($status === 'completed') {
            $query->where('status', 'completed');
        }

        if ($fromDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $fromDate)) {
            $query->whereRaw(Order::effectiveDateSql('orders') . ' >= ?', [$fromDate]);
        }

        if ($toDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $toDate)) {
            $query->whereRaw(Order::effectiveDateSql('orders') . ' <= ?', [$toDate]);
        }

        if ($search) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $cleanSearch = preg_replace('/[^0-9]/', '', $search);
                if (!empty($cleanSearch)) {
                    $q->where('id', (int)$cleanSearch);
                }
                $q->orWhere('invoice_number', $like, "%{$search}%")
                  ->orWhereHas('customer', function ($cq) use ($search) {
                      $cq->withTrashed()->search($search);
                  });
            });
        }

        $orders = $query->paginate(15)->withQueryString();
        $totalCount = (clone $baseBranchQuery)->count();
        $completedCount = (clone $baseBranchQuery)->where('status', 'completed')->count();
        $voidedCount = (clone $baseBranchQuery)->where('status', 'voided')->count();

        return view('orders.index', compact('orders', 'status', 'search', 'fromDate', 'toDate', 'totalCount', 'completedCount', 'voidedCount', 'activeBranch'));
    }

    public function show(Order $order)
    {
        if (!Auth::user()->isOwner() && $order->branch_id && (int) $order->branch_id !== BranchContextService::operationalBranchId()) {
            abort(403, 'Unauthorized action for an order from another branch.');
        }

        $order->load([
            'branch',
            'items.product' => fn ($q) => $q->withTrashed(),
            'customer'      => fn ($q) => $q->withTrashed(),
            'user'          => fn ($q) => $q->withTrashed(),
            'voidedByUser'  => fn ($q) => $q->withTrashed(),
        ]);

        $auditLogs = AuditLog::where('entity_type', 'Order')
            ->where('entity_id', (string) $order->id)
            ->orderBy('created_at', 'asc')
            ->get();

        $inventoryMovements = InventoryMovement::with([
            'product' => fn ($q) => $q->withTrashed(),
            'user'    => fn ($q) => $q->withTrashed(),
        ])
            ->where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->orderBy('id', 'asc')
            ->get();

        return view('orders.show', compact('order', 'auditLogs', 'inventoryMovements'));
    }
}