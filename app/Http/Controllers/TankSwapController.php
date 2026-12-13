<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTankSwapRequest;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\TankSwap;
use App\Services\AuditTrailService;
use App\Services\InventoryLedgerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TankSwapController extends Controller
{
    public function index(Request $request)
    {
        $products = Product::orderBy('name')
            ->get()
            ->reject(fn (Product $p) => $p->isAccessory())
            ->values();

        $customers = Customer::orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $today = Carbon::today();
        $swapsTodayCount = TankSwap::valid()->whereSwapDate($today)->count();
        $unitsSwappedToday = (int) TankSwap::valid()->whereSwapDate($today)->sum('quantity');
        $totalActiveSwaps = TankSwap::valid()->count();
        $totalUnitsSwapped = (int) TankSwap::valid()->sum('quantity');

        $search = trim((string) $request->query('search', ''));
        $status = strtolower(trim((string) $request->query('status', 'all')));
        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');

        $query = TankSwap::with([
            'incomingProduct',
            'outgoingProduct',
            'customer',
            'user',
            'voidedByUser',
        ]);

        if ($status === 'active') {
            $query->valid();
        } elseif ($status === 'voided') {
            $query->voided();
        }

        if ($fromDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $fromDate)) {
            $query->whereSwapDateFrom($fromDate);
        }

        if ($toDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $toDate)) {
            $query->whereSwapDateTo($toDate);
        }

        if ($search !== '') {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('reference_no', $like, "%{$search}%")
                  ->orWhere('customer_name', $like, "%{$search}%")
                  ->orWhere('notes', $like, "%{$search}%")
                  ->orWhereHas('incomingProduct', function ($pq) use ($search, $like) {
                      $pq->withTrashed()->where('name', $like, "%{$search}%");
                  })
                  ->orWhereHas('outgoingProduct', function ($pq) use ($search, $like) {
                      $pq->withTrashed()->where('name', $like, "%{$search}%");
                  })
                  ->orWhereHas('customer', function ($cq) use ($search) {
                      $cq->withTrashed()->search($search);
                  })
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->withTrashed()->search($search);
                  });
            });
        }

        $swaps = $query->orderByDesc('swap_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('tank_swaps.index', compact(
            'products',
            'customers',
            'swaps',
            'swapsTodayCount',
            'unitsSwappedToday',
            'totalActiveSwaps',
            'totalUnitsSwapped',
            'search',
            'status',
            'fromDate',
            'toDate'
        ));
    }

    public function store(StoreTankSwapRequest $request)
    {
        $validated = $request->validated();
        $inId = (int) $validated['incoming_product_id'];
        $outId = (int) $validated['outgoing_product_id'];
        $inCond = $validated['incoming_condition'];
        $outCond = $validated['outgoing_condition'];
        $qty = (int) $validated['quantity'];
        $swapDate = !empty($validated['swap_date'])
            ? Carbon::parse($validated['swap_date'])->toDateString()
            : now()->toDateString();

        $tankSwap = DB::transaction(function () use ($validated, $inId, $outId, $inCond, $outCond, $qty, $swapDate) {
            AuditTrailService::resetCorrelationId();
            $correlationId = AuditTrailService::correlationId();
            $userId = Auth::id();

            $ids = collect([$inId, $outId])->unique()->sort()->values();
            $lockedProducts = Product::whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var Product $incoming */
            $incoming = $lockedProducts->get($inId);
            /** @var Product $outgoing */
            $outgoing = $lockedProducts->get($outId);

            if (!$incoming || !$outgoing) {
                throw ValidationException::withMessages([
                    'incoming_product_id' => 'Selected tank product could not be found.',
                ]);
            }

            if ($incoming->isAccessory() || $outgoing->isAccessory()) {
                throw ValidationException::withMessages([
                    'incoming_product_id' => 'Only LPG cylinder tanks can be swapped.',
                ]);
            }

            if ($outCond === 'filled' && (int) $outgoing->stock_quantity < $qty) {
                throw ValidationException::withMessages([
                    'quantity' => "Insufficient filled stock for '{$outgoing->name}'. Available: {$outgoing->stock_quantity}, Requested: {$qty}.",
                ]);
            }

            if ($outCond === 'empty_shell' && (int) $outgoing->empty_quantity < $qty) {
                throw ValidationException::withMessages([
                    'quantity' => "Insufficient empty shell stock for '{$outgoing->name}'. Available: {$outgoing->empty_quantity}, Requested: {$qty}.",
                ]);
            }

            $inFilledBefore = (int) $incoming->stock_quantity;
            $inEmptyBefore = (int) $incoming->empty_quantity;

            if ($inId !== $outId) {
                $outFilledBefore = (int) $outgoing->stock_quantity;
                $outEmptyBefore = (int) $outgoing->empty_quantity;

                $inFilledAfter = $inCond === 'filled' ? $inFilledBefore + $qty : $inFilledBefore;
                $inEmptyAfter = $inCond === 'empty_shell' ? $inEmptyBefore + $qty : $inEmptyBefore;

                $outFilledAfter = $outCond === 'filled' ? $outFilledBefore - $qty : $outFilledBefore;
                $outEmptyAfter = $outCond === 'empty_shell' ? $outEmptyBefore - $qty : $outEmptyBefore;

                $incoming->update([
                    'stock_quantity' => $inFilledAfter,
                    'empty_quantity' => $inEmptyAfter,
                    'updated_by'     => $userId,
                ]);

                $outgoing->update([
                    'stock_quantity' => $outFilledAfter,
                    'empty_quantity' => $outEmptyAfter,
                    'updated_by'     => $userId,
                ]);
            } else {
                // Same-product cross-bucket swap: chain IN snapshot -> OUT snapshot cleanly
                $inFilledAfter = $inCond === 'filled' ? $inFilledBefore + $qty : $inFilledBefore;
                $inEmptyAfter = $inCond === 'empty_shell' ? $inEmptyBefore + $qty : $inEmptyBefore;

                $outFilledBefore = $inFilledAfter;
                $outEmptyBefore = $inEmptyAfter;

                $outFilledAfter = $outCond === 'filled' ? $outFilledBefore - $qty : $outFilledBefore;
                $outEmptyAfter = $outCond === 'empty_shell' ? $outEmptyBefore - $qty : $outEmptyBefore;

                $incoming->update([
                    'stock_quantity' => $outFilledAfter,
                    'empty_quantity' => $outEmptyAfter,
                    'updated_by'     => $userId,
                ]);
            }

            $customerId = !empty($validated['customer_id']) ? (int) $validated['customer_id'] : null;
            $customerName = !empty($validated['customer_name']) ? trim((string) $validated['customer_name']) : null;
            $notes = !empty($validated['notes']) ? trim((string) $validated['notes']) : null;

            $tankSwap = TankSwap::create([
                'swap_date'              => $swapDate,
                'incoming_product_id'    => $incoming->id,
                'incoming_condition'     => $inCond,
                'outgoing_product_id'    => $outgoing->id,
                'outgoing_condition'     => $outCond,
                'quantity'               => $qty,
                'customer_id'            => $customerId,
                'customer_name'          => $customerName,
                'incoming_filled_before' => $inFilledBefore,
                'incoming_filled_after'  => $inFilledAfter,
                'incoming_empty_before'  => $inEmptyBefore,
                'incoming_empty_after'   => $inEmptyAfter,
                'outgoing_filled_before' => $outFilledBefore,
                'outgoing_filled_after'  => $outFilledAfter,
                'outgoing_empty_before'  => $outEmptyBefore,
                'outgoing_empty_after'   => $outEmptyAfter,
                'notes'                  => $notes,
                'user_id'                => $userId,
                'is_voided'              => false,
            ]);

            $referenceNo = 'SWP-' . date('Ymd') . '-' . str_pad((string) $tankSwap->id, 4, '0', STR_PAD_LEFT);
            $tankSwap->update(['reference_no' => $referenceNo]);

            $inLabel = $inCond === 'filled' ? 'Filled' : 'Empty Shell';
            $outLabel = $outCond === 'filled' ? 'Filled' : 'Empty Shell';

            InventoryLedgerService::recordMovement($incoming, [
                'reference_no'      => $referenceNo,
                'movement_type'     => InventoryMovement::TYPE_TANK_SWAP_IN,
                'filled_qty_before' => $inFilledBefore,
                'filled_qty_change' => $inFilledAfter - $inFilledBefore,
                'filled_qty_after'  => $inFilledAfter,
                'empty_qty_before'  => $inEmptyBefore,
                'empty_qty_change'  => $inEmptyAfter - $inEmptyBefore,
                'empty_qty_after'   => $inEmptyAfter,
                'source_type'       => 'TankSwap',
                'source_id'         => $tankSwap->id,
                'user_id'           => $userId,
                'approved_by'       => $userId,
                'reason'            => "Tank Swap IN (Ref: {$referenceNo}): Received +{$qty} {$inLabel} {$incoming->name}, Released -{$qty} {$outLabel} {$outgoing->name}",
            ]);

            InventoryLedgerService::recordMovement($outgoing, [
                'reference_no'      => $referenceNo,
                'movement_type'     => InventoryMovement::TYPE_TANK_SWAP_OUT,
                'filled_qty_before' => $outFilledBefore,
                'filled_qty_change' => $outFilledAfter - $outFilledBefore,
                'filled_qty_after'  => $outFilledAfter,
                'empty_qty_before'  => $outEmptyBefore,
                'empty_qty_change'  => $outEmptyAfter - $outEmptyBefore,
                'empty_qty_after'   => $outEmptyAfter,
                'source_type'       => 'TankSwap',
                'source_id'         => $tankSwap->id,
                'user_id'           => $userId,
                'approved_by'       => $userId,
                'reason'            => "Tank Swap OUT (Ref: {$referenceNo}): Released -{$qty} {$outLabel} {$outgoing->name}, Received +{$qty} {$inLabel} {$incoming->name}",
            ]);

            AuditTrailService::record([
                'correlation_id'        => $correlationId,
                'module'                => 'inventory',
                'action'                => 'tank_swap.created',
                'entity_type'           => 'TankSwap',
                'entity_id'             => $tankSwap->id,
                'transaction_reference' => $referenceNo,
                'status'                => 'completed',
                'before_values'         => [
                    'incoming_product' => "{$incoming->name} (Filled: {$inFilledBefore}, Empty: {$inEmptyBefore})",
                    'outgoing_product' => "{$outgoing->name} (Filled: {$outFilledBefore}, Empty: {$outEmptyBefore})",
                ],
                'after_values'          => [
                    'swap_date'          => $swapDate,
                    'quantity'           => $qty,
                    'incoming_condition' => $inLabel,
                    'incoming_product'   => "{$incoming->name} (Filled: {$inFilledAfter}, Empty: {$inEmptyAfter})",
                    'outgoing_condition' => $outLabel,
                    'outgoing_product'   => "{$outgoing->name} (Filled: {$outFilledAfter}, Empty: {$outEmptyAfter})",
                ],
                'reason'                => $notes ?: 'Tank-to-tank inventory swap',
            ]);

            return $tankSwap;
        });

        $inLabel = $tankSwap->incoming_condition === 'filled' ? 'Filled' : 'Empty Shell';
        $outLabel = $tankSwap->outgoing_condition === 'filled' ? 'Filled' : 'Empty Shell';

        return redirect()
            ->route('tank-swaps.index')
            ->with('success', "Tank Swap {$tankSwap->reference_no} recorded: +{$qty} {$inLabel} ({$tankSwap->incomingProduct?->name}) and -{$qty} {$outLabel} ({$tankSwap->outgoingProduct?->name}).");
    }

    public function void(Request $request, TankSwap $tankSwap)
    {
        if (!Auth::user()?->isOwner()) {
            abort(403, 'Unauthorized action. Only the Admin Owner (Level 3) can void tank swap records.');
        }

        $validated = $request->validate([
            'void_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        DB::transaction(function () use ($tankSwap, $validated) {
            AuditTrailService::resetCorrelationId();
            $correlationId = AuditTrailService::correlationId();
            $userId = Auth::id();

            $lockedSwap = TankSwap::lockForUpdate()->findOrFail($tankSwap->id);

            if ($lockedSwap->is_voided) {
                throw ValidationException::withMessages([
                    'void_reason' => 'This tank swap has already been voided.',
                ]);
            }

            $inId = (int) $lockedSwap->incoming_product_id;
            $outId = (int) $lockedSwap->outgoing_product_id;
            $inCond = $lockedSwap->incoming_condition;
            $outCond = $lockedSwap->outgoing_condition;
            $qty = (int) $lockedSwap->quantity;

            $ids = collect([$inId, $outId])->unique()->sort()->values();
            $lockedProducts = Product::withTrashed()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var Product $incoming */
            $incoming = $lockedProducts->get($inId);
            /** @var Product $outgoing */
            $outgoing = $lockedProducts->get($outId);

            if (!$incoming || !$outgoing) {
                throw ValidationException::withMessages([
                    'void_reason' => 'Associated tank products could not be found for void reversal.',
                ]);
            }

            $inLabel = $inCond === 'filled' ? 'Filled' : 'Empty Shell';
            $outLabel = $outCond === 'filled' ? 'Filled' : 'Empty Shell';

            // Negative-stock safeguard on reversing the original incoming bucket
            $currentInBucket = $inCond === 'filled' ? (int) $incoming->stock_quantity : (int) $incoming->empty_quantity;
            if ($currentInBucket < $qty) {
                throw ValidationException::withMessages([
                    'void_reason' => "Cannot void swap {$lockedSwap->reference_no}: reversing {$qty} {$inLabel} tank(s) from '{$incoming->name}' would cause current stock ({$currentInBucket}) to drop below 0 because those swapped-in tanks have already been sold or moved.",
                ]);
            }

            $inFilledBefore = (int) $incoming->stock_quantity;
            $inEmptyBefore = (int) $incoming->empty_quantity;

            if ($inId !== $outId) {
                $outFilledBefore = (int) $outgoing->stock_quantity;
                $outEmptyBefore = (int) $outgoing->empty_quantity;

                $inFilledAfter = $inCond === 'filled' ? $inFilledBefore - $qty : $inFilledBefore;
                $inEmptyAfter = $inCond === 'empty_shell' ? $inEmptyBefore - $qty : $inEmptyBefore;

                $outFilledAfter = $outCond === 'filled' ? $outFilledBefore + $qty : $outFilledBefore;
                $outEmptyAfter = $outCond === 'empty_shell' ? $outEmptyBefore + $qty : $outEmptyBefore;

                $incoming->update([
                    'stock_quantity' => $inFilledAfter,
                    'empty_quantity' => $inEmptyAfter,
                    'updated_by'     => $userId,
                ]);

                $outgoing->update([
                    'stock_quantity' => $outFilledAfter,
                    'empty_quantity' => $outEmptyAfter,
                    'updated_by'     => $userId,
                ]);
            } else {
                // Same-product cross-bucket reversal: reverse IN leg -> reverse OUT leg
                $inFilledAfter = $inCond === 'filled' ? $inFilledBefore - $qty : $inFilledBefore;
                $inEmptyAfter = $inCond === 'empty_shell' ? $inEmptyBefore - $qty : $inEmptyBefore;

                $outFilledBefore = $inFilledAfter;
                $outEmptyBefore = $inEmptyAfter;

                $outFilledAfter = $outCond === 'filled' ? $outFilledBefore + $qty : $outFilledBefore;
                $outEmptyAfter = $outCond === 'empty_shell' ? $outEmptyBefore + $qty : $outEmptyBefore;

                $incoming->update([
                    'stock_quantity' => $outFilledAfter,
                    'empty_quantity' => $outEmptyAfter,
                    'updated_by'     => $userId,
                ]);
            }

            $lockedSwap->update([
                'is_voided'   => true,
                'voided_at'   => now(),
                'voided_by'   => $userId,
                'void_reason' => $validated['void_reason'],
            ]);

            $voidRef = 'VOID-' . ($lockedSwap->reference_no ?: ('SWP-' . $lockedSwap->id));

            InventoryLedgerService::recordMovement($incoming, [
                'reference_no'      => $voidRef,
                'movement_type'     => InventoryMovement::TYPE_TANK_SWAP_VOID,
                'filled_qty_before' => $inFilledBefore,
                'filled_qty_change' => $inFilledAfter - $inFilledBefore,
                'filled_qty_after'  => $inFilledAfter,
                'empty_qty_before'  => $inEmptyBefore,
                'empty_qty_change'  => $inEmptyAfter - $inEmptyBefore,
                'empty_qty_after'   => $inEmptyAfter,
                'source_type'       => 'TankSwap',
                'source_id'         => $lockedSwap->id,
                'user_id'           => $userId,
                'approved_by'       => $userId,
                'reason'            => "Voided Tank Swap {$lockedSwap->reference_no} (Reversed -{$qty} {$inLabel}): {$validated['void_reason']}",
            ]);

            InventoryLedgerService::recordMovement($outgoing, [
                'reference_no'      => $voidRef,
                'movement_type'     => InventoryMovement::TYPE_TANK_SWAP_VOID,
                'filled_qty_before' => $outFilledBefore,
                'filled_qty_change' => $outFilledAfter - $outFilledBefore,
                'filled_qty_after'  => $outFilledAfter,
                'empty_qty_before'  => $outEmptyBefore,
                'empty_qty_change'  => $outEmptyAfter - $outEmptyBefore,
                'empty_qty_after'   => $outEmptyAfter,
                'source_type'       => 'TankSwap',
                'source_id'         => $lockedSwap->id,
                'user_id'           => $userId,
                'approved_by'       => $userId,
                'reason'            => "Voided Tank Swap {$lockedSwap->reference_no} (Restored +{$qty} {$outLabel}): {$validated['void_reason']}",
            ]);

            AuditTrailService::record([
                'correlation_id'        => $correlationId,
                'module'                => 'inventory',
                'action'                => 'tank_swap.voided',
                'entity_type'           => 'TankSwap',
                'entity_id'             => $lockedSwap->id,
                'transaction_reference' => $voidRef,
                'status'                => 'voided',
                'approval_status'       => 'approved',
                'approver_user_id'      => $userId,
                'approved_at'           => now(),
                'before_values'         => [
                    'incoming_product' => "{$incoming->name} (Filled: {$inFilledBefore}, Empty: {$inEmptyBefore})",
                    'outgoing_product' => "{$outgoing->name} (Filled: {$outFilledBefore}, Empty: {$outEmptyBefore})",
                ],
                'after_values'          => [
                    'incoming_product' => "{$incoming->name} (Filled: {$inFilledAfter}, Empty: {$inEmptyAfter})",
                    'outgoing_product' => "{$outgoing->name} (Filled: {$outFilledAfter}, Empty: {$outEmptyAfter})",
                ],
                'reason'                => $validated['void_reason'],
            ]);
        });

        return redirect()
            ->route('tank-swaps.index')
            ->with('success', "Tank Swap {$tankSwap->reference_no} has been voided and inventory balances restored.");
    }
}
