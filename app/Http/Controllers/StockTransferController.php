<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Services\AuditTrailService;
use App\Services\BranchContextService;
use App\Services\BranchInventoryService;
use App\Services\InventoryLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockTransferController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        if (!$user?->isManagerOrOwner()) {
            abort(403, 'Unauthorized action.');
        }

        $activeBranchId = BranchContextService::activeBranchId($user);
        $statusFilter   = $request->query('status', 'all');
        $search         = $request->query('search');

        $baseQuery = StockTransfer::with([
            'fromBranch',
            'toBranch',
            'initiator',
            'receiver',
            'canceller',
            'voider',
            'items.product',
        ]);

        // Scope transfers to active/assigned branch (shows both outgoing FROM and incoming TO that branch)
        if ($activeBranchId !== null) {
            $baseQuery->where(function ($q) use ($activeBranchId) {
                $q->where('from_branch_id', $activeBranchId)
                  ->orWhere('to_branch_id', $activeBranchId);
            });
        }

        $inTransitCount = (clone $baseQuery)->where('status', StockTransfer::STATUS_IN_TRANSIT)->count();
        $incomingToReceiveCount = $activeBranchId !== null
            ? StockTransfer::where('to_branch_id', $activeBranchId)->where('status', StockTransfer::STATUS_IN_TRANSIT)->count()
            : $inTransitCount;
        $completedCount = (clone $baseQuery)->where('status', StockTransfer::STATUS_COMPLETED)->count();
        $discrepancyCount = (clone $baseQuery)->where('status', StockTransfer::STATUS_DISCREPANCY)->count();

        $query = clone $baseQuery;

        if ($statusFilter && $statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($search) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('transfer_number', $like, "%{$search}%")
                  ->orWhere('driver_name', $like, "%{$search}%")
                  ->orWhere('vehicle_plate', $like, "%{$search}%")
                  ->orWhere('notes', $like, "%{$search}%")
                  ->orWhere('discrepancy_notes', $like, "%{$search}%")
                  ->orWhere('void_reason', $like, "%{$search}%")
                  ->orWhereHas('fromBranch', function ($bq) use ($search, $like) {
                      $bq->where(function ($sub) use ($search, $like) {
                          $sub->where('name', $like, "%{$search}%")
                              ->orWhere('code', $like, "%{$search}%");
                      });
                  })
                  ->orWhereHas('toBranch', function ($bq) use ($search, $like) {
                      $bq->where(function ($sub) use ($search, $like) {
                          $sub->where('name', $like, "%{$search}%")
                              ->orWhere('code', $like, "%{$search}%");
                      });
                  })
                  ->orWhereHas('items.product', function ($pq) use ($search, $like) {
                      $pq->withTrashed()->where('name', $like, "%{$search}%");
                  });
            });
        }

        $transfers = $query
            ->orderByRaw("CASE WHEN status = 'in_transit' THEN 0 ELSE 1 END")
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $activeBranch = $activeBranchId ? Branch::find($activeBranchId) : null;

        return view('stock_transfers.index', compact(
            'transfers',
            'statusFilter',
            'search',
            'inTransitCount',
            'incomingToReceiveCount',
            'completedCount',
            'discrepancyCount',
            'activeBranch'
        ));
    }

    public function create(Request $request)
    {
        $user = Auth::user();
        if (!$user?->isManagerOrOwner()) {
            abort(403, 'Unauthorized action.');
        }

        $branches = BranchContextService::allActiveBranches();
        $sourceBranchId = $user->isOwner()
            ? BranchContextService::operationalBranchId($request->integer('from_branch_id') ?: null, $user)
            : (int) ($user->branch_id ?: Branch::defaultBranchId());

        $sourceBranch = Branch::findOrFail($sourceBranchId);
        $destinationBranches = $branches->reject(fn ($b) => (int) $b->id === (int) $sourceBranch->id)->values();

        // Load all active products with per-branch stock map so Owner switching source branch updates live stock counts in UI
        $products = Product::with('branchInventories')->orderBy('name')->get();
        BranchInventoryService::hydrateProducts($products, $sourceBranch->id);

        $branchStockMatrix = [];
        foreach ($branches as $branch) {
            $branchStockMatrix[$branch->id] = [];
            foreach ($products as $prod) {
                $inv = $prod->branchInventories->firstWhere('branch_id', $branch->id);
                $branchStockMatrix[$branch->id][$prod->id] = [
                    'filled' => (int) ($inv?->stock_quantity ?? 0),
                    'empty'  => $prod->isAccessory() ? 0 : (int) ($inv?->empty_quantity ?? 0),
                ];
            }
        }

        return view('stock_transfers.create', compact(
            'branches',
            'sourceBranch',
            'destinationBranches',
            'products',
            'branchStockMatrix'
        ));
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        if (!$user?->isManagerOrOwner()) {
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validate([
            'from_branch_id'               => 'nullable|exists:branches,id',
            'to_branch_id'                 => 'required|exists:branches,id',
            'driver_name'                  => 'nullable|string|max:120',
            'vehicle_plate'                => 'nullable|string|max:30',
            'notes'                        => 'nullable|string|max:500',
            'items'                        => 'required|array|min:1',
            'items.*.product_id'           => 'required|exists:products,id',
            'items.*.filled_quantity_sent' => 'nullable|integer|min:0',
            'items.*.empty_quantity_sent'  => 'nullable|integer|min:0',
        ]);

        // Enforce strict branch scoping for Level 2 Managers
        $fromBranchId = $user->isOwner()
            ? (int) ($validated['from_branch_id'] ?? BranchContextService::operationalBranchId(null, $user))
            : (int) ($user->branch_id ?: Branch::defaultBranchId());

        $toBranchId = (int) $validated['to_branch_id'];

        if ($fromBranchId === $toBranchId) {
            throw ValidationException::withMessages([
                'to_branch_id' => 'Destination branch must be different from the source branch.',
            ]);
        }

        $fromBranch = Branch::findOrFail($fromBranchId);
        $toBranch   = Branch::findOrFail($toBranchId);

        // Consolidate duplicate product rows & filter empty lines
        $aggregated = [];
        foreach ($validated['items'] as $idx => $item) {
            $pid    = (int) $item['product_id'];
            $filled = (int) ($item['filled_quantity_sent'] ?? 0);
            $empty  = (int) ($item['empty_quantity_sent'] ?? 0);

            if ($filled <= 0 && $empty <= 0) {
                continue;
            }

            if (!isset($aggregated[$pid])) {
                $aggregated[$pid] = ['product_id' => $pid, 'filled' => 0, 'empty' => 0, 'index' => $idx];
            }
            $aggregated[$pid]['filled'] += $filled;
            $aggregated[$pid]['empty']  += $empty;
        }

        if (empty($aggregated)) {
            throw ValidationException::withMessages([
                'items' => 'Please enter at least one filled cylinder, empty shell, or item quantity to transfer.',
            ]);
        }

        $transfer = DB::transaction(function () use ($user, $fromBranch, $toBranch, $validated, $aggregated) {
            AuditTrailService::resetCorrelationId();
            $correlationId = AuditTrailService::correlationId();

            $productIds = array_keys($aggregated);
            BranchInventoryService::lockManyInOrder($productIds, $fromBranch->id);

            $transfer = StockTransfer::create([
                'transfer_number' => 'TRF-TMP-' . Str::upper(Str::random(8)),
                'from_branch_id'  => $fromBranch->id,
                'to_branch_id'    => $toBranch->id,
                'status'          => StockTransfer::STATUS_IN_TRANSIT,
                'initiated_by'    => $user->id,
                'driver_name'     => !empty($validated['driver_name']) ? trim($validated['driver_name']) : null,
                'vehicle_plate'   => !empty($validated['vehicle_plate']) ? strtoupper(trim($validated['vehicle_plate'])) : null,
                'dispatched_at'   => now(),
                'notes'           => $validated['notes'] ?? null,
            ]);

            $year = date('Y');
            $transferNumber = sprintf('TRF-%s-%s-%s-%04d', $fromBranch->code, $toBranch->code, $year, $transfer->id);
            if (StockTransfer::where('transfer_number', $transferNumber)->where('id', '!=', $transfer->id)->exists()) {
                $transferNumber .= '-' . strtoupper(Str::random(4));
            }
            $transfer->update(['transfer_number' => $transferNumber]);

            $auditedItems = [];

            foreach ($aggregated as $row) {
                $product = Product::findOrFail($row['product_id']);
                $filledSent = (int) $row['filled'];
                $emptySent  = $product->isAccessory() ? 0 : (int) $row['empty'];

                if ($filledSent <= 0 && $emptySent <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$row['index']}.filled_quantity_sent" => "Accessory item '{$product->name}' requires a positive stock quantity to transfer.",
                    ]);
                }

                $sourceInv = BranchInventoryService::lockForUpdate($product, $fromBranch->id);
                $filledBefore = (int) $sourceInv->stock_quantity;
                $emptyBefore  = (int) $sourceInv->empty_quantity;

                if ($filledSent > $filledBefore) {
                    throw ValidationException::withMessages([
                        "items.{$row['index']}.filled_quantity_sent" => "Insufficient stock for '{$product->name}' at {$fromBranch->name}. Available: {$filledBefore}, Requested: {$filledSent}.",
                    ]);
                }

                if ($emptySent > $emptyBefore) {
                    throw ValidationException::withMessages([
                        "items.{$row['index']}.empty_quantity_sent" => "Insufficient empty shells for '{$product->name}' at {$fromBranch->name}. Available: {$emptyBefore}, Requested: {$emptySent}.",
                    ]);
                }

                $updatedInv  = BranchInventoryService::adjustBranchStock($product, $fromBranch->id, -$filledSent, -$emptySent);
                $filledAfter = (int) $updatedInv->stock_quantity;
                $emptyAfter  = (int) $updatedInv->empty_quantity;

                StockTransferItem::create([
                    'stock_transfer_id'        => $transfer->id,
                    'product_id'               => $product->id,
                    'filled_quantity_sent'     => $filledSent,
                    'empty_quantity_sent'      => $emptySent,
                    'filled_quantity_received' => 0,
                    'empty_quantity_received'  => 0,
                ]);

                InventoryLedgerService::recordMovement($product, [
                    'branch_id'         => $fromBranch->id,
                    'reference_no'      => $transferNumber,
                    'movement_type'     => InventoryMovement::TYPE_TRANSFER_OUT,
                    'filled_qty_before' => $filledBefore,
                    'filled_qty_change' => -$filledSent,
                    'filled_qty_after'  => $filledAfter,
                    'empty_qty_before'  => $emptyBefore,
                    'empty_qty_change'  => -$emptySent,
                    'empty_qty_after'   => $emptyAfter,
                    'unit_cost'         => $product->cost_price,
                    'unit_price'        => $product->price,
                    'source_type'       => 'StockTransfer',
                    'source_id'         => $transfer->id,
                    'user_id'           => $user->id,
                    'approved_by'       => $user->id,
                    'reason'            => "Dispatched to {$toBranch->name}" . (!empty($validated['notes']) ? " — {$validated['notes']}" : ''),
                ]);

                $auditedItems[] = [
                    'product_name'  => $product->name,
                    'filled_sent'   => $filledSent,
                    'empty_sent'    => $emptySent,
                    'stock_before'  => $filledBefore,
                    'stock_after'   => $filledAfter,
                ];
            }

            AuditTrailService::record([
                'correlation_id'        => $correlationId,
                'branch_id'             => $fromBranch->id,
                'module'                => 'transfers',
                'action'                => 'transfer.dispatched',
                'entity_type'           => 'StockTransfer',
                'entity_id'             => $transfer->id,
                'transaction_reference' => $transferNumber,
                'status'                => 'completed',
                'approval_status'       => 'approved',
                'approver_user_id'      => $user->id,
                'approved_at'           => now(),
                'after_values'          => [
                    'from_branch'   => $fromBranch->name,
                    'to_branch'     => $toBranch->name,
                    'driver_name'   => $transfer->driver_name ?? '—',
                    'vehicle_plate' => $transfer->vehicle_plate ?? '—',
                    'items'         => $auditedItems,
                ],
                'reason'                => $validated['notes'] ?? "Inter-branch stock transfer dispatched from {$fromBranch->name} to {$toBranch->name}",
            ]);

            return $transfer;
        });

        return redirect()
            ->route('stock-transfers.show', $transfer)
            ->with('success', "Stock transfer {$transfer->transfer_number} dispatched to {$toBranch->name} and placed In Transit.");
    }

    public function show(StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if (!$user?->isManagerOrOwner()) {
            abort(403, 'Unauthorized action.');
        }

        // Managers can view transfers involving their own branch
        if (!$user->isOwner()) {
            $myBranchId = (int) ($user->branch_id ?: Branch::defaultBranchId());
            if ((int) $stockTransfer->from_branch_id !== $myBranchId && (int) $stockTransfer->to_branch_id !== $myBranchId) {
                abort(403, 'You do not have permission to view transfers outside your assigned branch.');
            }
        }

        $stockTransfer->load([
            'fromBranch',
            'toBranch',
            'initiator',
            'receiver',
            'canceller',
            'voider',
            'items.product',
        ]);

        return view('stock_transfers.show', compact('stockTransfer'));
    }

    public function receive(Request $request, StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if (!$stockTransfer->canBeReceivedBy($user)) {
            abort(403, 'Only the destination branch manager or an Owner can acknowledge and receive this transfer.');
        }

        $validated = $request->validate([
            'items'                           => 'required|array',
            'items.*.filled_quantity_received' => 'required|integer|min:0',
            'items.*.empty_quantity_received'  => 'nullable|integer|min:0',
            'discrepancy_notes'               => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($user, $stockTransfer, $validated) {
            AuditTrailService::resetCorrelationId();
            $correlationId = AuditTrailService::correlationId();

            $lockedTransfer = StockTransfer::with(['fromBranch', 'toBranch', 'items.product'])
                ->lockForUpdate()
                ->findOrFail($stockTransfer->id);

            if (!$lockedTransfer->isInTransit()) {
                throw ValidationException::withMessages([
                    'discrepancy_notes' => 'This transfer has already been processed.',
                ]);
            }

            $hasDiscrepancy = false;
            $receivedPayload = [];

            foreach ($lockedTransfer->items as $transferItem) {
                $itemInput = $validated['items'][$transferItem->id] ?? null;
                if ($itemInput === null) {
                    throw ValidationException::withMessages([
                        'items' => "Missing verification counts for '{$transferItem->product?->name}'.",
                    ]);
                }

                $filledRecv = (int) ($itemInput['filled_quantity_received'] ?? 0);
                $emptyRecv  = $transferItem->product?->isAccessory() ? 0 : (int) ($itemInput['empty_quantity_received'] ?? 0);

                if ($filledRecv > (int) $transferItem->filled_quantity_sent) {
                    throw ValidationException::withMessages([
                        "items.{$transferItem->id}.filled_quantity_received" => "Received quantity ({$filledRecv}) for '{$transferItem->product?->name}' cannot exceed sent quantity ({$transferItem->filled_quantity_sent}).",
                    ]);
                }

                if ($emptyRecv > (int) $transferItem->empty_quantity_sent) {
                    throw ValidationException::withMessages([
                        "items.{$transferItem->id}.empty_quantity_received" => "Received empty shells ({$emptyRecv}) for '{$transferItem->product?->name}' cannot exceed sent empty shells ({$transferItem->empty_quantity_sent}).",
                    ]);
                }

                if ($filledRecv !== (int) $transferItem->filled_quantity_sent || $emptyRecv !== (int) $transferItem->empty_quantity_sent) {
                    $hasDiscrepancy = true;
                }

                $receivedPayload[$transferItem->id] = [
                    'filled' => $filledRecv,
                    'empty'  => $emptyRecv,
                ];
            }

            if ($hasDiscrepancy && empty(trim((string) ($validated['discrepancy_notes'] ?? '')))) {
                throw ValidationException::withMessages([
                    'discrepancy_notes' => 'Discrepancy notes are required when received quantities differ from dispatched quantities.',
                ]);
            }

            $productIds = $lockedTransfer->items->pluck('product_id')->all();
            BranchInventoryService::lockManyInOrder($productIds, $lockedTransfer->to_branch_id);

            $auditedItems = [];

            foreach ($lockedTransfer->items as $transferItem) {
                $product    = Product::withTrashed()->findOrFail($transferItem->product_id);
                $filledRecv = $receivedPayload[$transferItem->id]['filled'];
                $emptyRecv  = $receivedPayload[$transferItem->id]['empty'];

                $destInv      = BranchInventoryService::lockForUpdate($product, $lockedTransfer->to_branch_id);
                $filledBefore = (int) $destInv->stock_quantity;
                $emptyBefore  = (int) $destInv->empty_quantity;

                $updatedInv  = BranchInventoryService::adjustBranchStock($product, $lockedTransfer->to_branch_id, $filledRecv, $emptyRecv);
                $filledAfter = (int) $updatedInv->stock_quantity;
                $emptyAfter  = (int) $updatedInv->empty_quantity;

                $transferItem->update([
                    'filled_quantity_received' => $filledRecv,
                    'empty_quantity_received'  => $emptyRecv,
                ]);

                InventoryLedgerService::recordMovement($product, [
                    'branch_id'         => $lockedTransfer->to_branch_id,
                    'reference_no'      => $lockedTransfer->transfer_number,
                    'movement_type'     => InventoryMovement::TYPE_TRANSFER_IN,
                    'filled_qty_before' => $filledBefore,
                    'filled_qty_change' => $filledRecv,
                    'filled_qty_after'  => $filledAfter,
                    'empty_qty_before'  => $emptyBefore,
                    'empty_qty_change'  => $emptyRecv,
                    'empty_qty_after'   => $emptyAfter,
                    'unit_cost'         => $product->cost_price,
                    'unit_price'        => $product->price,
                    'source_type'       => 'StockTransfer',
                    'source_id'         => $lockedTransfer->id,
                    'user_id'           => $user->id,
                    'approved_by'       => $user->id,
                    'reason'            => "Received from {$lockedTransfer->fromBranch?->name}" . (!empty($validated['discrepancy_notes']) ? " — Discrepancy: {$validated['discrepancy_notes']}" : ''),
                ]);

                $auditedItems[] = [
                    'product_name'    => $product->name,
                    'filled_sent'     => (int) $transferItem->filled_quantity_sent,
                    'filled_received' => $filledRecv,
                    'empty_sent'      => (int) $transferItem->empty_quantity_sent,
                    'empty_received'  => $emptyRecv,
                    'stock_after'     => $filledAfter,
                ];
            }

            $finalStatus = $hasDiscrepancy
                ? StockTransfer::STATUS_DISCREPANCY
                : StockTransfer::STATUS_COMPLETED;

            $lockedTransfer->update([
                'status'            => $finalStatus,
                'received_by'       => $user->id,
                'received_at'       => now(),
                'discrepancy_notes' => !empty($validated['discrepancy_notes']) ? trim($validated['discrepancy_notes']) : null,
            ]);

            AuditTrailService::record([
                'correlation_id'        => $correlationId,
                'branch_id'             => $lockedTransfer->to_branch_id,
                'module'                => 'transfers',
                'action'                => $hasDiscrepancy ? 'transfer.discrepancy' : 'transfer.received',
                'entity_type'           => 'StockTransfer',
                'entity_id'             => $lockedTransfer->id,
                'transaction_reference' => $lockedTransfer->transfer_number,
                'status'                => 'completed',
                'approval_status'       => 'approved',
                'approver_user_id'      => $user->id,
                'approved_at'           => now(),
                'after_values'          => [
                    'from_branch'       => $lockedTransfer->fromBranch?->name,
                    'to_branch'         => $lockedTransfer->toBranch?->name,
                    'discrepancy_notes' => $lockedTransfer->discrepancy_notes ?? 'None',
                    'items'             => $auditedItems,
                ],
                'reason'                => $hasDiscrepancy
                    ? "Stock transfer received with discrepancy: {$lockedTransfer->discrepancy_notes}"
                    : "Stock transfer verified and received in full at {$lockedTransfer->toBranch?->name}",
            ]);
        });

        $stockTransfer->refresh();
        $msg = $stockTransfer->status === StockTransfer::STATUS_DISCREPANCY
            ? "Transfer {$stockTransfer->transfer_number} received with recorded discrepancy and added to {$stockTransfer->toBranch?->name} inventory."
            : "Transfer {$stockTransfer->transfer_number} verified and received into {$stockTransfer->toBranch?->name} inventory.";

        return redirect()->route('stock-transfers.show', $stockTransfer)->with('success', $msg);
    }

    public function cancel(Request $request, StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if (!$stockTransfer->canBeCancelledBy($user)) {
            abort(403, 'Only the dispatching branch manager or an Owner can cancel an in-transit transfer.');
        }

        $validated = $request->validate([
            'cancel_reason' => 'required|string|min:5|max:500',
        ]);

        DB::transaction(function () use ($user, $stockTransfer, $validated) {
            AuditTrailService::resetCorrelationId();
            $correlationId = AuditTrailService::correlationId();

            $lockedTransfer = StockTransfer::with(['fromBranch', 'toBranch', 'items.product'])
                ->lockForUpdate()
                ->findOrFail($stockTransfer->id);

            if (!$lockedTransfer->isInTransit()) {
                throw ValidationException::withMessages([
                    'cancel_reason' => 'Only transfers that are still In Transit can be cancelled.',
                ]);
            }

            $productIds = $lockedTransfer->items->pluck('product_id')->all();
            BranchInventoryService::lockManyInOrder($productIds, $lockedTransfer->from_branch_id);

            foreach ($lockedTransfer->items as $transferItem) {
                $product    = Product::withTrashed()->findOrFail($transferItem->product_id);
                $filledSent = (int) $transferItem->filled_quantity_sent;
                $emptySent  = $product->isAccessory() ? 0 : (int) $transferItem->empty_quantity_sent;

                $sourceInv    = BranchInventoryService::lockForUpdate($product, $lockedTransfer->from_branch_id);
                $filledBefore = (int) $sourceInv->stock_quantity;
                $emptyBefore  = (int) $sourceInv->empty_quantity;

                $updatedInv  = BranchInventoryService::adjustBranchStock($product, $lockedTransfer->from_branch_id, $filledSent, $emptySent);
                $filledAfter = (int) $updatedInv->stock_quantity;
                $emptyAfter  = (int) $updatedInv->empty_quantity;

                InventoryLedgerService::recordMovement($product, [
                    'branch_id'         => $lockedTransfer->from_branch_id,
                    'reference_no'      => 'CANCEL-' . $lockedTransfer->transfer_number,
                    'movement_type'     => InventoryMovement::TYPE_TRANSFER_CANCELLED,
                    'filled_qty_before' => $filledBefore,
                    'filled_qty_change' => $filledSent,
                    'filled_qty_after'  => $filledAfter,
                    'empty_qty_before'  => $emptyBefore,
                    'empty_qty_change'  => $emptySent,
                    'empty_qty_after'   => $emptyAfter,
                    'unit_cost'         => $product->cost_price,
                    'unit_price'        => $product->price,
                    'source_type'       => 'StockTransfer',
                    'source_id'         => $lockedTransfer->id,
                    'user_id'           => $user->id,
                    'approved_by'       => $user->id,
                    'reason'            => 'Cancelled Transfer Restock: ' . trim($validated['cancel_reason']),
                ]);
            }

            $lockedTransfer->update([
                'status'            => StockTransfer::STATUS_CANCELLED,
                'cancelled_by'      => $user->id,
                'cancelled_at'      => now(),
                'discrepancy_notes' => 'Cancelled: ' . trim($validated['cancel_reason']),
            ]);

            AuditTrailService::record([
                'correlation_id'        => $correlationId,
                'branch_id'             => $lockedTransfer->from_branch_id,
                'module'                => 'transfers',
                'action'                => 'transfer.cancelled',
                'entity_type'           => 'StockTransfer',
                'entity_id'             => $lockedTransfer->id,
                'transaction_reference' => $lockedTransfer->transfer_number,
                'status'                => 'voided',
                'approval_status'       => 'approved',
                'approver_user_id'      => $user->id,
                'approved_at'           => now(),
                'after_values'          => [
                    'from_branch' => $lockedTransfer->fromBranch?->name,
                    'to_branch'   => $lockedTransfer->toBranch?->name,
                    'status'      => 'Cancelled',
                ],
                'reason'                => trim($validated['cancel_reason']),
            ]);
        });

        $redirectRoute = $request->input('redirect_to') === 'index'
            ? redirect()->route('stock-transfers.index')
            : redirect()->route('stock-transfers.show', $stockTransfer);

        return $redirectRoute
            ->with('success', "Transfer {$stockTransfer->transfer_number} aborted and dispatched stock restored to {$stockTransfer->fromBranch?->name}.");
    }

    public function void(Request $request, StockTransfer $stockTransfer)
    {
        $user = Auth::user();
        if (!$user?->isOwner()) {
            abort(403, 'Unauthorized action. Only the Admin Owner (Level 3) can void stock transfers.');
        }

        $validated = $request->validate([
            'void_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $voidReason = trim($validated['void_reason']);

        DB::transaction(function () use ($user, $stockTransfer, $voidReason) {
            AuditTrailService::resetCorrelationId();
            $correlationId = AuditTrailService::correlationId();

            $lockedTransfer = StockTransfer::with(['fromBranch', 'toBranch', 'items.product'])
                ->lockForUpdate()
                ->findOrFail($stockTransfer->id);

            if ($lockedTransfer->isVoided()) {
                throw ValidationException::withMessages([
                    'void_reason' => 'This stock transfer has already been voided.',
                ]);
            }

            if (!in_array($lockedTransfer->status, [StockTransfer::STATUS_IN_TRANSIT, StockTransfer::STATUS_COMPLETED], true)) {
                throw ValidationException::withMessages([
                    'void_reason' => "Cannot void a transfer with status '{$lockedTransfer->status_label}'. Only In Transit or Completed transfers can be voided.",
                ]);
            }

            $wasCompleted = $lockedTransfer->isCompleted();
            $previousStatus = $lockedTransfer->status;
            $productIds = $lockedTransfer->items->pluck('product_id')->unique()->sort()->values()->all();

            if (!empty($productIds)) {
                Product::withTrashed()->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get();
            }

            // Lock branch inventory rows in deterministic branch_id -> product_id order to prevent deadlocks
            $branchIdsToLock = $wasCompleted
                ? collect([$lockedTransfer->from_branch_id, $lockedTransfer->to_branch_id])->unique()->sort()->values()->all()
                : [(int) $lockedTransfer->from_branch_id];

            foreach ($branchIdsToLock as $lockBranchId) {
                BranchInventoryService::lockManyInOrder($productIds, (int) $lockBranchId);
            }

            // Pre-check receiving branch inventory before mutating anything on completed transfers
            if ($wasCompleted) {
                foreach ($lockedTransfer->items as $transferItem) {
                    $product = Product::withTrashed()->findOrFail($transferItem->product_id);
                    $filledToDeduct = (int) $transferItem->filled_quantity_received;
                    $emptyToDeduct  = $product->isAccessory() ? 0 : (int) $transferItem->empty_quantity_received;

                    $destInv = BranchInventoryService::lockForUpdate($product, $lockedTransfer->to_branch_id);

                    if ($filledToDeduct > 0 && (int) $destInv->stock_quantity < $filledToDeduct) {
                        throw ValidationException::withMessages([
                            'void_reason' => "Cannot void transfer {$lockedTransfer->transfer_number}: {$lockedTransfer->toBranch?->name} currently has only {$destInv->stock_quantity} unit(s) of '{$product->name}', which is less than the {$filledToDeduct} unit(s) received.",
                        ]);
                    }

                    if ($emptyToDeduct > 0 && (int) $destInv->empty_quantity < $emptyToDeduct) {
                        throw ValidationException::withMessages([
                            'void_reason' => "Cannot void transfer {$lockedTransfer->transfer_number}: {$lockedTransfer->toBranch?->name} currently has only {$destInv->empty_quantity} empty shell(s) of '{$product->name}', which is less than the {$emptyToDeduct} empty shell(s) received.",
                        ]);
                    }
                }
            }

            $voidRef = 'VOID-' . $lockedTransfer->transfer_number;
            $auditedItems = [];

            foreach ($lockedTransfer->items as $transferItem) {
                $product = Product::withTrashed()->findOrFail($transferItem->product_id);
                $filledSent = (int) $transferItem->filled_quantity_sent;
                $emptySent  = $product->isAccessory() ? 0 : (int) $transferItem->empty_quantity_sent;

                $destAuditSummary = null;

                // 1. If transfer was already completed, reverse the received stock from the destination branch
                if ($wasCompleted) {
                    $filledRecv = (int) $transferItem->filled_quantity_received;
                    $emptyRecv  = $product->isAccessory() ? 0 : (int) $transferItem->empty_quantity_received;

                    $destInv          = BranchInventoryService::lockForUpdate($product, $lockedTransfer->to_branch_id);
                    $destFilledBefore = (int) $destInv->stock_quantity;
                    $destEmptyBefore  = (int) $destInv->empty_quantity;

                    $updatedDestInv  = BranchInventoryService::adjustBranchStock($product, $lockedTransfer->to_branch_id, -$filledRecv, -$emptyRecv);
                    $destFilledAfter = (int) $updatedDestInv->stock_quantity;
                    $destEmptyAfter  = (int) $updatedDestInv->empty_quantity;

                    InventoryLedgerService::recordMovement($product, [
                        'branch_id'         => $lockedTransfer->to_branch_id,
                        'reference_no'      => $voidRef,
                        'movement_type'     => InventoryMovement::TYPE_TRANSFER_VOID,
                        'filled_qty_before' => $destFilledBefore,
                        'filled_qty_change' => -$filledRecv,
                        'filled_qty_after'  => $destFilledAfter,
                        'empty_qty_before'  => $destEmptyBefore,
                        'empty_qty_change'  => -$emptyRecv,
                        'empty_qty_after'   => $destEmptyAfter,
                        'unit_cost'         => $product->cost_price,
                        'unit_price'        => $product->price,
                        'source_type'       => 'StockTransfer',
                        'source_id'         => $lockedTransfer->id,
                        'user_id'           => $user->id,
                        'approved_by'       => $user->id,
                        'reason'            => "Voided Transfer {$lockedTransfer->transfer_number} (Deducted from {$lockedTransfer->toBranch?->name}): {$voidReason}",
                    ]);

                    $destAuditSummary = "{$lockedTransfer->toBranch?->code}: {$destFilledBefore} -> {$destFilledAfter} Filled";
                }

                // 2. Always return the dispatched stock back to the sending branch
                $sourceInv       = BranchInventoryService::lockForUpdate($product, $lockedTransfer->from_branch_id);
                $srcFilledBefore = (int) $sourceInv->stock_quantity;
                $srcEmptyBefore  = (int) $sourceInv->empty_quantity;

                $updatedSrcInv  = BranchInventoryService::adjustBranchStock($product, $lockedTransfer->from_branch_id, $filledSent, $emptySent);
                $srcFilledAfter = (int) $updatedSrcInv->stock_quantity;
                $srcEmptyAfter  = (int) $updatedSrcInv->empty_quantity;

                InventoryLedgerService::recordMovement($product, [
                    'branch_id'         => $lockedTransfer->from_branch_id,
                    'reference_no'      => $voidRef,
                    'movement_type'     => InventoryMovement::TYPE_TRANSFER_VOID,
                    'filled_qty_before' => $srcFilledBefore,
                    'filled_qty_change' => $filledSent,
                    'filled_qty_after'  => $srcFilledAfter,
                    'empty_qty_before'  => $srcEmptyBefore,
                    'empty_qty_change'  => $emptySent,
                    'empty_qty_after'   => $srcEmptyAfter,
                    'unit_cost'         => $product->cost_price,
                    'unit_price'        => $product->price,
                    'source_type'       => 'StockTransfer',
                    'source_id'         => $lockedTransfer->id,
                    'user_id'           => $user->id,
                    'approved_by'       => $user->id,
                    'reason'            => "Voided Transfer {$lockedTransfer->transfer_number} (Restored to {$lockedTransfer->fromBranch?->name}): {$voidReason}",
                ]);

                $itemSummary = [
                    'product_name' => $product->name,
                    'filled_sent'  => $filledSent,
                    'empty_sent'   => $emptySent,
                    'stock_before' => $srcFilledBefore,
                    'stock_after'  => $srcFilledAfter,
                ];
                if ($destAuditSummary !== null) {
                    $itemSummary['to_branch'] = $destAuditSummary;
                }
                $auditedItems[] = $itemSummary;
            }

            $lockedTransfer->update([
                'status'      => StockTransfer::STATUS_VOIDED,
                'voided_by'   => $user->id,
                'voided_at'   => now(),
                'void_reason' => $voidReason,
            ]);

            AuditTrailService::record([
                'correlation_id'        => $correlationId,
                'branch_id'             => $lockedTransfer->from_branch_id,
                'module'                => 'transfers',
                'action'                => 'transfer.voided',
                'entity_type'           => 'StockTransfer',
                'entity_id'             => $lockedTransfer->id,
                'transaction_reference' => $lockedTransfer->transfer_number,
                'status'                => 'voided',
                'approval_status'       => 'approved',
                'approver_user_id'      => $user->id,
                'approved_at'           => now(),
                'before_values'         => [
                    'from_branch' => $lockedTransfer->fromBranch?->name,
                    'to_branch'   => $lockedTransfer->toBranch?->name,
                    'status'      => ucfirst(str_replace('_', ' ', $previousStatus)),
                ],
                'after_values'          => [
                    'from_branch' => $lockedTransfer->fromBranch?->name,
                    'to_branch'   => $lockedTransfer->toBranch?->name,
                    'status'      => 'Voided',
                    'void_reason' => $voidReason,
                    'items'       => $auditedItems,
                ],
                'reason'                => $voidReason,
            ]);
        });

        $redirectRoute = $request->input('redirect_to') === 'index'
            ? redirect()->route('stock-transfers.index')
            : redirect()->route('stock-transfers.show', $stockTransfer);

        return $redirectRoute
            ->with('success', "Transfer {$stockTransfer->transfer_number} has been voided and branch inventory balances reversed.");
    }
}
