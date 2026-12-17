<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\CreditAccount;
use App\Models\CreditLedger;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiBranchArchitectureTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $liberty;
    protected Branch $bangkal;
    protected Branch $catalunan;

    protected User $owner;
    protected User $libertyManager;
    protected User $bangkalManager;
    protected User $bangkalCashier;
    protected User $catalunanCashier;

    protected Product $cylinder;
    protected Product $accessory;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['id' => 1], ['role_name' => 'Level 1']);
        Role::firstOrCreate(['id' => 2], ['role_name' => 'Level 2']);
        Role::firstOrCreate(['id' => 3], ['role_name' => 'Level 3']);

        $this->liberty   = Branch::where('code', 'LIB')->firstOrFail();
        $this->bangkal   = Branch::where('code', 'BNG')->firstOrFail();
        $this->catalunan = Branch::where('code', 'CTG')->firstOrFail();

        $this->owner = User::factory()->create([
            'role_id'   => 3,
            'branch_id' => null,
        ]);

        $this->libertyManager = User::factory()->create([
            'role_id'   => 2,
            'branch_id' => $this->liberty->id,
        ]);

        $this->bangkalManager = User::factory()->create([
            'role_id'   => 2,
            'branch_id' => $this->bangkal->id,
        ]);

        $this->bangkalCashier = User::factory()->create([
            'role_id'   => 1,
            'branch_id' => $this->bangkal->id,
        ]);

        $this->catalunanCashier = User::factory()->create([
            'role_id'   => 1,
            'branch_id' => $this->catalunan->id,
        ]);

        // Create products while acting as Liberty Manager so initial stock lands in Liberty Branch
        $this->actingAs($this->libertyManager);

        $this->cylinder = Product::create([
            'name'                 => '11kg Solane Cylinder',
            'sku'                  => 'MB-SOL-11',
            'price'                => 950.00,
            'new_cylinder_price'   => 2200.00,
            'stock_quantity'       => 40,
            'empty_quantity'       => 10,
            'standard_capacity_kg' => 11.00,
        ]);

        $this->accessory = Product::create([
            'name'                 => 'LPG Regulator w/ Hose',
            'sku'                  => 'MB-REG-01',
            'price'                => 450.00,
            'new_cylinder_price'   => null,
            'stock_quantity'       => 25,
            'empty_quantity'       => 0,
            'standard_capacity_kg' => null,
        ]);
    }

    public function test_three_foundational_branches_are_seeded_and_active(): void
    {
        $this->assertEquals(3, Branch::count());
        $this->assertEquals('Liberty Branch', $this->liberty->name);
        $this->assertEquals('Bangkal Branch', $this->bangkal->name);
        $this->assertEquals('Catalunan Grande Branch', $this->catalunan->name);
    }

    public function test_staff_account_creation_enforces_and_persists_assigned_branch(): void
    {
        // Submitting Cashier form with empty branch_id fails validation
        $invalid = $this->actingAs($this->owner)->post(route('users.store'), [
            'first_name'            => 'NoBranch',
            'last_name'             => 'Cashier',
            'email'                 => 'nobranch@libertylpg.com',
            'role_id'               => 1,
            'branch_id'             => '',
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);
        $invalid->assertSessionHasErrors('branch_id');

        // Creating a Cashier assigned to Catalunan Grande Branch succeeds & persists branch_id
        $valid = $this->actingAs($this->owner)->post(route('users.store'), [
            'first_name'            => 'Jenny',
            'last_name'             => 'Ramos',
            'email'                 => 'jenny.ctg@libertylpg.com',
            'role_id'               => 1,
            'branch_id'             => $this->catalunan->id,
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);
        $valid->assertRedirect(route('users.index'));

        $createdStaff = User::where('email', 'jenny.ctg@libertylpg.com')->firstOrFail()->fresh();
        $this->assertEquals($this->catalunan->id, (int) $createdStaff->branch_id);
        $this->assertEquals('Catalunan Grande Branch', $createdStaff->assigned_branch_label);

        // Staff index renders the assigned branch badge
        $indexRes = $this->actingAs($this->owner)->get(route('users.index', ['branch_id' => $this->catalunan->id]));
        $indexRes->assertOk();
        $indexRes->assertSee('Jenny Ramos');
        $indexRes->assertSee('Catalunan Grande Branch (CTG)');
    }

    public function test_branch_inventory_isolates_pos_stock_between_branches(): void
    {
        // Liberty has 40 filled cylinders; Bangkal has 0
        $libInv = BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->firstOrFail();
        $bngInv = BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->firstOrFail();

        $this->assertEquals(40, $libInv->stock_quantity);
        $this->assertEquals(0, $bngInv->stock_quantity);

        // Bangkal Cashier cannot checkout Liberty's stock
        $posFail = $this->actingAs($this->bangkalCashier)->post(route('pos.store'), [
            'payment_method' => 'Cash',
            'items'          => [
                ['product_id' => $this->cylinder->id, 'quantity' => 1, 'is_swap' => true],
            ],
        ]);
        $posFail->assertSessionHasErrors('items.0.quantity');
        $this->assertEquals(0, Order::count());
    }

    public function test_two_phase_inter_branch_stock_transfer_and_pos_sale_at_destination(): void
    {
        // Phase 1: Liberty Manager dispatches 15 filled cylinders + 4 empty shells + 5 regulators to Bangkal
        $dispatchRes = $this->actingAs($this->libertyManager)->post(route('stock-transfers.store'), [
            'from_branch_id' => $this->liberty->id,
            'to_branch_id'   => $this->bangkal->id,
            'driver_name'    => 'Ramon Santos',
            'vehicle_plate'  => 'LAH-8821',
            'notes'          => 'Morning Bangkal replenishment',
            'items'          => [
                [
                    'product_id'           => $this->cylinder->id,
                    'filled_quantity_sent' => 15,
                    'empty_quantity_sent'  => 4,
                ],
                [
                    'product_id'           => $this->accessory->id,
                    'filled_quantity_sent' => 5,
                    'empty_quantity_sent'  => 0,
                ],
            ],
        ]);

        $transfer = StockTransfer::latest('id')->firstOrFail();
        $dispatchRes->assertRedirect(route('stock-transfers.show', $transfer));
        $this->assertEquals(StockTransfer::STATUS_IN_TRANSIT, $transfer->status);
        $this->assertStringStartsWith('TRF-LIB-BNG-', $transfer->transfer_number);

        // Liberty stock immediately deducted; Bangkal stock still 0 while In Transit
        $this->assertEquals(25, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
        $this->assertEquals(6, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('empty_quantity'));
        $this->assertEquals(0, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));

        // Source branch manager CANNOT self-receive at destination branch
        $transferItems = $transfer->items()->get();
        $receivePayload = ['items' => []];
        foreach ($transferItems as $ti) {
            $receivePayload['items'][$ti->id] = [
                'filled_quantity_received' => $ti->filled_quantity_sent,
                'empty_quantity_received'  => $ti->empty_quantity_sent,
            ];
        }

        $forbiddenReceive = $this->actingAs($this->libertyManager)->post(route('stock-transfers.receive', $transfer), $receivePayload);
        $forbiddenReceive->assertStatus(403);

        // Phase 2: Bangkal Manager verifies & receives shipment in full
        $validReceive = $this->actingAs($this->bangkalManager)->post(route('stock-transfers.receive', $transfer), $receivePayload);
        $validReceive->assertRedirect(route('stock-transfers.show', $transfer));

        $transfer->refresh();
        $this->assertEquals(StockTransfer::STATUS_COMPLETED, $transfer->status);
        $this->assertEquals(15, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
        $this->assertEquals(4, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('empty_quantity'));
        $this->assertEquals(5, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->accessory->id)->value('stock_quantity'));

        // Bangkal Cashier can now ring up a swap sale at Bangkal POS
        $saleRes = $this->actingAs($this->bangkalCashier)->post(route('pos.store'), [
            'payment_method' => 'Cash',
            'items'          => [
                ['product_id' => $this->cylinder->id, 'quantity' => 2, 'is_swap' => true],
            ],
        ]);
        $saleRes->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertEquals($this->bangkal->id, (int) $order->branch_id);
        $this->assertStringContainsString('-BNG-', $order->invoice_number);

        // Bangkal stock updated: 15 - 2 = 13 filled, 4 + 2 = 6 empty; Liberty untouched at 25 filled
        $this->assertEquals(13, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
        $this->assertEquals(6, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('empty_quantity'));
        $this->assertEquals(25, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
    }

    public function test_transfer_discrepancy_and_cancellation_workflows(): void
    {
        // Dispatch 10 filled cylinders from Liberty to Catalunan Grande (by Owner)
        $this->actingAs($this->owner)->post(route('stock-transfers.store'), [
            'from_branch_id' => $this->liberty->id,
            'to_branch_id'   => $this->catalunan->id,
            'items'          => [
                ['product_id' => $this->cylinder->id, 'filled_quantity_sent' => 10, 'empty_quantity_sent' => 0],
            ],
        ]);

        $transfer = StockTransfer::latest('id')->firstOrFail();
        $tItem = $transfer->items()->firstOrFail();

        // Receiving 9 of 10 WITHOUT discrepancy_notes is rejected
        $missingNotes = $this->actingAs($this->owner)->post(route('stock-transfers.receive', $transfer), [
            'items' => [
                $tItem->id => ['filled_quantity_received' => 9, 'empty_quantity_received' => 0],
            ],
            'discrepancy_notes' => '',
        ]);
        $missingNotes->assertSessionHasErrors('discrepancy_notes');

        // Receiving 9 of 10 WITH discrepancy_notes records discrepancy status & credits 9 to Catalunan Grande
        $withNotes = $this->actingAs($this->owner)->post(route('stock-transfers.receive', $transfer), [
            'items' => [
                $tItem->id => ['filled_quantity_received' => 9, 'empty_quantity_received' => 0],
            ],
            'discrepancy_notes' => '1 cylinder valve leaked in transit and returned to hub',
        ]);
        $withNotes->assertRedirect(route('stock-transfers.show', $transfer));
        $this->assertEquals(StockTransfer::STATUS_DISCREPANCY, $transfer->fresh()->status);
        $this->assertEquals(9, BranchInventory::where('branch_id', $this->catalunan->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));

        // Dispatch a second transfer of 5 filled cylinders and cancel while In Transit -> restores to Liberty
        $this->actingAs($this->libertyManager)->post(route('stock-transfers.store'), [
            'from_branch_id' => $this->liberty->id,
            'to_branch_id'   => $this->bangkal->id,
            'items'          => [
                ['product_id' => $this->cylinder->id, 'filled_quantity_sent' => 5, 'empty_quantity_sent' => 0],
            ],
        ]);
        $secondTransfer = StockTransfer::latest('id')->firstOrFail();
        $this->assertEquals(25, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));

        $cancelRes = $this->actingAs($this->libertyManager)->post(route('stock-transfers.cancel', $secondTransfer), [
            'cancel_reason' => 'Delivery truck flat tire before leaving compound',
        ]);
        $cancelRes->assertRedirect(route('stock-transfers.show', $secondTransfer));
        $this->assertEquals(StockTransfer::STATUS_CANCELLED, $secondTransfer->fresh()->status);
        $this->assertEquals(30, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
    }

    public function test_universal_customer_credit_across_branches_and_owner_branch_switcher(): void
    {
        // Stock Bangkal with 5 cylinders
        BranchInventory::where('branch_id', $this->bangkal->id)
            ->where('product_id', $this->cylinder->id)
            ->update(['stock_quantity' => 5]);

        $customer = Customer::create([
            'first_name'    => 'Davao',
            'last_name'     => 'Bakeshop',
            'customer_type' => 'Normal',
            'phone'         => '09170001111',
        ]);

        $creditAccount = CreditAccount::create([
            'customer_id'            => $customer->id,
            'credit_limit'           => 10000.00,
            'agreed_monthly_payment' => 2000.00,
            'is_active'              => true,
            'status'                 => 'approved',
        ]);

        // Customer buys 1 refill on Credit at Bangkal Branch (₱950.00)
        $this->actingAs($this->bangkalCashier)->post(route('pos.store'), [
            'customer_id'    => $customer->id,
            'payment_method' => 'Credit',
            'items'          => [
                ['product_id' => $this->cylinder->id, 'quantity' => 1, 'is_swap' => true],
            ],
        ])->assertRedirect();

        $this->assertEquals(950.00, (float) $creditAccount->fresh()->remaining_balance);

        // Customer settles the ₱950.00 Utang at Catalunan Grande Branch
        $this->actingAs($this->catalunanCashier)->post(route('payments.store', $creditAccount), [
            'amount'         => 950.00,
            'payment_method' => 'Cash',
            'notes'          => 'Paid at Catalunan Grande counter',
        ])->assertRedirect();

        $this->assertEquals(0.00, (float) $creditAccount->fresh()->remaining_balance);

        $chargeEntry  = CreditLedger::where('credit_account_id', $creditAccount->id)->where('transaction_type', 'Charge')->firstOrFail();
        $paymentEntry = Payment::where('credit_account_id', $creditAccount->id)->firstOrFail();

        $this->assertEquals($this->bangkal->id, (int) $chargeEntry->branch_id);
        $this->assertEquals($this->catalunan->id, (int) $paymentEntry->branch_id);

        // Owner switches active branch to Bangkal -> sees Bangkal stock (4 remaining)
        $this->actingAs($this->owner)->post(route('branch.switch'), ['branch_id' => $this->bangkal->id])->assertRedirect();
        $prodIndexBng = $this->actingAs($this->owner)->get(route('products.index'));
        $prodIndexBng->assertOk();
        $prodIndexBng->assertSee('Bangkal Branch (BNG)');
        $this->assertEquals(4, $prodIndexBng->viewData('tankProducts')->first()->stock_quantity);

        // Owner switches back to All Branches -> sees consolidated stock (40 Liberty + 4 Bangkal = 44)
        $this->actingAs($this->owner)->post(route('branch.switch'), ['branch_id' => 'all'])->assertRedirect();
        $prodIndexAll = $this->actingAs($this->owner)->get(route('products.index'));
        $prodIndexAll->assertOk();
        $prodIndexAll->assertSee('All Branches (Consolidated Totals)');
        $this->assertEquals(44, $prodIndexAll->viewData('tankProducts')->first()->stock_quantity);
    }

    public function test_stock_transfer_void_in_transit_and_completed_with_permissions_and_safeguards(): void
    {
        // 1. Dispatch 8 filled + 2 empty cylinders from Liberty to Bangkal (leaves Liberty at 32 filled, 8 empty)
        $this->actingAs($this->libertyManager)->post(route('stock-transfers.store'), [
            'from_branch_id' => $this->liberty->id,
            'to_branch_id'   => $this->bangkal->id,
            'items'          => [
                ['product_id' => $this->cylinder->id, 'filled_quantity_sent' => 8, 'empty_quantity_sent' => 2],
            ],
        ])->assertRedirect();

        $inTransitTransfer = StockTransfer::latest('id')->firstOrFail();
        $this->assertEquals(32, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
        $this->assertEquals(8, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('empty_quantity'));

        // UI Check: While in_transit, View, Verify, Abort Transport, and Void sit together and statuses use plain colored text
        $indexRes = $this->actingAs($this->owner)->get(route('stock-transfers.index'));
        $indexRes->assertOk();
        $indexRes->assertSee('View');
        $indexRes->assertSee('Verify');
        $indexRes->assertSee('Abort Transport');
        $indexRes->assertSee('Void');
        $indexRes->assertDontSee('Need to recall or abort this shipment?');

        $showRes = $this->actingAs($this->owner)->get(route('stock-transfers.show', $inTransitTransfer));
        $showRes->assertOk();
        $showRes->assertSee('Verify');
        $showRes->assertSee('Abort Transport');
        $showRes->assertSee('Void');
        $showRes->assertDontSee('Need to recall or abort this shipment?');

        // Managers and Cashiers cannot void (403 Forbidden)
        $this->actingAs($this->libertyManager)->post(route('stock-transfers.void', $inTransitTransfer), [
            'void_reason' => 'Manager attempting to void transfer',
        ])->assertStatus(403);

        $this->actingAs($this->bangkalManager)->post(route('stock-transfers.void', $inTransitTransfer), [
            'void_reason' => 'Destination manager attempting to void',
        ])->assertStatus(403);

        $this->actingAs($this->bangkalCashier)->post(route('stock-transfers.void', $inTransitTransfer), [
            'void_reason' => 'Cashier attempting to void transfer',
        ])->assertStatus(403);

        // Owner void requires reason >= 5 characters
        $this->actingAs($this->owner)->post(route('stock-transfers.void', $inTransitTransfer), [
            'void_reason' => 'abc',
        ])->assertSessionHasErrors('void_reason');

        // Owner voids in_transit transfer -> restores 8 filled + 2 empty to Liberty
        $voidInTransitRes = $this->actingAs($this->owner)->post(route('stock-transfers.void', $inTransitTransfer), [
            'void_reason' => 'Dispatched to wrong branch by mistake',
        ]);
        $voidInTransitRes->assertRedirect(route('stock-transfers.show', $inTransitTransfer));

        $inTransitTransfer = $inTransitTransfer->fresh();
        $this->assertEquals(StockTransfer::STATUS_VOIDED, $inTransitTransfer->status);
        $this->assertEquals($this->owner->id, (int) $inTransitTransfer->voided_by);
        $this->assertNotNull($inTransitTransfer->voided_at);
        $this->assertEquals('Dispatched to wrong branch by mistake', $inTransitTransfer->void_reason);
        $this->assertEquals(40, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
        $this->assertEquals(10, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('empty_quantity'));

        // Voided transfer cannot be voided again, aborted, or received
        $this->actingAs($this->owner)->post(route('stock-transfers.void', $inTransitTransfer), [
            'void_reason' => 'Second void attempt should fail',
        ])->assertSessionHasErrors('void_reason');

        $this->actingAs($this->owner)->post(route('stock-transfers.cancel', $inTransitTransfer), [
            'cancel_reason' => 'Abort after void should fail',
        ])->assertStatus(403);

        $tItemVoided = $inTransitTransfer->items()->firstOrFail();
        $this->actingAs($this->bangkalManager)->post(route('stock-transfers.receive', $inTransitTransfer), [
            'items' => [$tItemVoided->id => ['filled_quantity_received' => 8, 'empty_quantity_received' => 2]],
        ])->assertStatus(403);

        // 2. Dispatch & complete a transfer (10 filled + 3 empty cylinders + 4 accessories from Liberty to Bangkal)
        $this->actingAs($this->libertyManager)->post(route('stock-transfers.store'), [
            'from_branch_id' => $this->liberty->id,
            'to_branch_id'   => $this->bangkal->id,
            'items'          => [
                ['product_id' => $this->cylinder->id,  'filled_quantity_sent' => 10, 'empty_quantity_sent' => 3],
                ['product_id' => $this->accessory->id, 'filled_quantity_sent' => 4,  'empty_quantity_sent' => 0],
            ],
        ])->assertRedirect();

        $completedTransfer = StockTransfer::latest('id')->firstOrFail();
        $receivePayload = ['items' => []];
        foreach ($completedTransfer->items as $ti) {
            $receivePayload['items'][$ti->id] = [
                'filled_quantity_received' => $ti->filled_quantity_sent,
                'empty_quantity_received'  => $ti->empty_quantity_sent,
            ];
        }
        $this->actingAs($this->bangkalManager)->post(route('stock-transfers.receive', $completedTransfer), $receivePayload)->assertRedirect();
        $this->assertEquals(StockTransfer::STATUS_COMPLETED, $completedTransfer->fresh()->status);

        // Completed transfer cannot use Abort Transport
        $this->actingAs($this->libertyManager)->post(route('stock-transfers.cancel', $completedTransfer), [
            'cancel_reason' => 'Cannot abort already completed transfer',
        ])->assertStatus(403);

        // Negative-stock safeguard: if Bangkal sells 4 cylinders (leaving 6 < 10 received), voiding is blocked
        $this->actingAs($this->bangkalCashier)->post(route('pos.store'), [
            'payment_method' => 'Cash',
            'items'          => [
                ['product_id' => $this->cylinder->id, 'quantity' => 4, 'is_swap' => false],
            ],
        ])->assertRedirect();
        $this->assertEquals(6, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));

        $blockedVoid = $this->actingAs($this->owner)->post(route('stock-transfers.void', $completedTransfer), [
            'void_reason' => 'Attempt void when Bangkal already sold units',
        ]);
        $blockedVoid->assertSessionHasErrors('void_reason');
        $this->assertEquals(StockTransfer::STATUS_COMPLETED, $completedTransfer->fresh()->status);
        $this->assertEquals(30, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
        $this->assertEquals(6, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));

        // Replenish Bangkal back to >= 10 filled cylinders, then void the completed transfer -> reverses BOTH branches
        \App\Services\BranchInventoryService::adjustBranchStock($this->cylinder, $this->bangkal->id, 4, 0);
        $this->assertEquals(10, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));

        $voidCompletedRes = $this->actingAs($this->owner)->post(route('stock-transfers.void', $completedTransfer), [
            'void_reason' => 'Encoding error on completed branch transfer',
        ]);
        $voidCompletedRes->assertRedirect(route('stock-transfers.show', $completedTransfer));

        $completedTransfer = $completedTransfer->fresh();
        $this->assertEquals(StockTransfer::STATUS_VOIDED, $completedTransfer->status);
        $this->assertEquals($this->owner->id, (int) $completedTransfer->voided_by);

        // Liberty restored to 40 filled / 10 empty cylinders and 25 accessories; Bangkal back to 0 across all
        $this->assertEquals(40, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
        $this->assertEquals(10, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->cylinder->id)->value('empty_quantity'));
        $this->assertEquals(25, BranchInventory::where('branch_id', $this->liberty->id)->where('product_id', $this->accessory->id)->value('stock_quantity'));

        $this->assertEquals(0, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('stock_quantity'));
        $this->assertEquals(0, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->cylinder->id)->value('empty_quantity'));
        $this->assertEquals(0, BranchInventory::where('branch_id', $this->bangkal->id)->where('product_id', $this->accessory->id)->value('stock_quantity'));

        // Transfer history displays Voided status, voider name, and reason
        $voidShowRes = $this->actingAs($this->owner)->get(route('stock-transfers.show', $completedTransfer));
        $voidShowRes->assertOk();
        $voidShowRes->assertSee('Voided');
        $voidShowRes->assertSee($this->owner->name);
        $voidShowRes->assertSee('Encoding error on completed branch transfer');

        // 3. Discrepancy transfer cannot be voided
        $this->actingAs($this->libertyManager)->post(route('stock-transfers.store'), [
            'from_branch_id' => $this->liberty->id,
            'to_branch_id'   => $this->catalunan->id,
            'items'          => [
                ['product_id' => $this->cylinder->id, 'filled_quantity_sent' => 4, 'empty_quantity_sent' => 0],
            ],
        ])->assertRedirect();
        $discTransfer = StockTransfer::latest('id')->firstOrFail();
        $discItem = $discTransfer->items()->firstOrFail();

        $this->actingAs($this->owner)->post(route('stock-transfers.receive', $discTransfer), [
            'items'             => [$discItem->id => ['filled_quantity_received' => 3, 'empty_quantity_received' => 0]],
            'discrepancy_notes' => '1 cylinder held back for valve check',
        ])->assertRedirect();
        $this->assertEquals(StockTransfer::STATUS_DISCREPANCY, $discTransfer->fresh()->status);

        $this->actingAs($this->owner)->post(route('stock-transfers.void', $discTransfer), [
            'void_reason' => 'Discrepancy transfers must not be voidable',
        ])->assertSessionHasErrors('void_reason');
    }
}
