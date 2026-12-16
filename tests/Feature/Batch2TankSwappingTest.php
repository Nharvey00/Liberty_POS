<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Role;
use App\Models\TankSwap;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Batch2TankSwappingTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;
    protected User $manager;
    protected User $owner;

    protected Product $twistTank;
    protected Product $transceneTank;
    protected Product $accessory;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['id' => 1], ['role_name' => 'Level 1']);
        Role::firstOrCreate(['id' => 2], ['role_name' => 'Level 2']);
        Role::firstOrCreate(['id' => 3], ['role_name' => 'Level 3']);

        $this->cashier = User::factory()->create(['first_name' => 'Test', 'last_name' => 'Cashier', 'role_id' => 1]);
        $this->manager = User::factory()->create(['first_name' => 'Test', 'last_name' => 'Manager', 'role_id' => 2]);
        $this->owner   = User::factory()->create(['first_name' => 'Test', 'last_name' => 'Owner', 'role_id' => 3]);

        $this->twistTank = Product::create([
            'name'                 => 'Gasul 11kg Twist Snap-On',
            'sku'                  => 'GSL-11-TWIST',
            'price'                => 1000.00,
            'cost_price'           => 850.00,
            'stock_quantity'       => 12,
            'empty_quantity'       => 5,
            'standard_capacity_kg' => 11.00,
        ]);

        $this->transceneTank = Product::create([
            'name'                 => 'Gasul 11kg Transcene POL',
            'sku'                  => 'GSL-11-POL',
            'price'                => 1000.00,
            'cost_price'           => 850.00,
            'stock_quantity'       => 10,
            'empty_quantity'       => 6,
            'standard_capacity_kg' => 11.00,
        ]);

        $this->accessory = Product::create([
            'name'                 => 'LPG Rubber Hose',
            'sku'                  => 'ACC-HOSE-01',
            'price'                => 250.00,
            'cost_price'           => 150.00,
            'stock_quantity'       => 20,
            'empty_quantity'       => 0,
            'standard_capacity_kg' => null,
        ]);
    }

    public function test_cashier_manager_and_owner_can_access_tank_swaps_and_record_swaps(): void
    {
        foreach ([$this->cashier, $this->manager, $this->owner] as $user) {
            $res = $this->actingAs($user)->get(route('tank-swaps.index'));
            $res->assertOk();
            $res->assertSee('Tank Swapping');
            $res->assertSee('Record New Tank Swap');
            $res->assertSee('Swapping History');
        }

        // Cashier records a swap
        $postRes = $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'empty_shell',
            'outgoing_product_id' => $this->transceneTank->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 1,
            'customer_name'       => 'Walk-in Buyer',
            'notes'               => 'Cashier swap test',
        ]);
        $postRes->assertRedirect(route('tank-swaps.index'));
        $postRes->assertSessionHasNoErrors();

        $this->assertEquals(1, TankSwap::count());
    }

    public function test_cross_sku_swap_updates_both_buckets_and_writes_paired_movements_and_audit(): void
    {
        $customer = Customer::create([
            'first_name'    => 'Elena',
            'last_name'     => 'Cruz',
            'customer_type' => 'Household',
        ]);

        $res = $this->actingAs($this->manager)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'empty_shell',
            'outgoing_product_id' => $this->transceneTank->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 2,
            'customer_id'         => $customer->id,
            'notes'               => 'Swapped 2 empty Twist for 2 filled Transcene',
        ]);
        $res->assertRedirect(route('tank-swaps.index'));
        $res->assertSessionHasNoErrors();

        $this->twistTank->refresh();
        $this->transceneTank->refresh();

        // Twist empty: 5 -> 7 (filled unchanged at 12)
        $this->assertEquals(12, $this->twistTank->stock_quantity);
        $this->assertEquals(7, $this->twistTank->empty_quantity);

        // Transcene filled: 10 -> 8 (empty unchanged at 6)
        $this->assertEquals(8, $this->transceneTank->stock_quantity);
        $this->assertEquals(6, $this->transceneTank->empty_quantity);

        $swap = TankSwap::latest('id')->firstOrFail();
        $this->assertStringStartsWith('SWP-', $swap->reference_no);
        $this->assertFalse($swap->is_voided);
        $this->assertEquals(5, $swap->incoming_empty_before);
        $this->assertEquals(7, $swap->incoming_empty_after);
        $this->assertEquals(10, $swap->outgoing_filled_before);
        $this->assertEquals(8, $swap->outgoing_filled_after);

        // Paired InventoryMovement entries
        $inMove = InventoryMovement::where('source_type', 'TankSwap')
            ->where('source_id', $swap->id)
            ->where('movement_type', InventoryMovement::TYPE_TANK_SWAP_IN)
            ->first();
        $outMove = InventoryMovement::where('source_type', 'TankSwap')
            ->where('source_id', $swap->id)
            ->where('movement_type', InventoryMovement::TYPE_TANK_SWAP_OUT)
            ->first();

        $this->assertNotNull($inMove);
        $this->assertNotNull($outMove);
        $this->assertEquals($swap->reference_no, $inMove->reference_no);
        $this->assertEquals($swap->reference_no, $outMove->reference_no);
        $this->assertEquals(2, $inMove->empty_qty_change);
        $this->assertEquals(0, $inMove->filled_qty_change);
        $this->assertEquals(-2, $outMove->filled_qty_change);
        $this->assertEquals(0, $outMove->empty_qty_change);

        // AuditLog entry
        $audit = AuditLog::where('action', 'tank_swap.created')
            ->where('entity_type', 'TankSwap')
            ->where('entity_id', (string) $swap->id)
            ->first();
        $this->assertNotNull($audit);
        $this->assertEquals('inventory', $audit->module);
        $this->assertEquals($swap->reference_no, $audit->transaction_reference);

        // Inventory Ledger 'swaps' tab shows the swap movements
        $ledgerRes = $this->actingAs($this->manager)->get(route('inventory-movements.index', ['group' => 'swaps']));
        $ledgerRes->assertOk();
        $ledgerRes->assertSee($swap->reference_no);
    }

    public function test_flexible_condition_combinations_including_same_product_cross_bucket(): void
    {
        // 1. Empty -> Empty across two SKUs
        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'empty_shell',
            'outgoing_product_id' => $this->transceneTank->id,
            'outgoing_condition'  => 'empty_shell',
            'quantity'            => 2,
        ])->assertSessionHasNoErrors();

        $this->twistTank->refresh();
        $this->transceneTank->refresh();
        $this->assertEquals(7, $this->twistTank->empty_quantity);
        $this->assertEquals(4, $this->transceneTank->empty_quantity);

        // 2. Filled -> Filled across two SKUs
        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'filled',
            'outgoing_product_id' => $this->transceneTank->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 3,
        ])->assertSessionHasNoErrors();

        $this->twistTank->refresh();
        $this->transceneTank->refresh();
        $this->assertEquals(15, $this->twistTank->stock_quantity);
        $this->assertEquals(7, $this->transceneTank->stock_quantity);

        // 3. Same-product cross-bucket (Twist: +2 Empty Shell IN, -2 Filled OUT)
        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'empty_shell',
            'outgoing_product_id' => $this->twistTank->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 2,
        ])->assertSessionHasNoErrors();

        $this->twistTank->refresh();
        // Twist started this step at Filled 15, Empty 7 -> Filled 13, Empty 9
        $this->assertEquals(13, $this->twistTank->stock_quantity);
        $this->assertEquals(9, $this->twistTank->empty_quantity);

        $sameSkuSwap = TankSwap::latest('id')->firstOrFail();
        $this->assertEquals(7, $sameSkuSwap->incoming_empty_before);
        $this->assertEquals(9, $sameSkuSwap->incoming_empty_after);
        $this->assertEquals(15, $sameSkuSwap->outgoing_filled_before);
        $this->assertEquals(13, $sameSkuSwap->outgoing_filled_after);
    }

    public function test_validation_guards_reject_accessories_no_op_future_date_and_oversell(): void
    {
        // 1. Accessory rejected (incoming and outgoing)
        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->accessory->id,
            'incoming_condition'  => 'filled',
            'outgoing_product_id' => $this->transceneTank->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 1,
        ])->assertSessionHasErrors('incoming_product_id');

        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'empty_shell',
            'outgoing_product_id' => $this->accessory->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 1,
        ])->assertSessionHasErrors('outgoing_product_id');

        // 2. Same-product + same-condition no-op swap rejected
        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'filled',
            'outgoing_product_id' => $this->twistTank->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 1,
        ])->assertSessionHasErrors('outgoing_product_id');

        // 3. Future swap_date rejected
        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'empty_shell',
            'outgoing_product_id' => $this->transceneTank->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 1,
            'swap_date'           => Carbon::today()->addDay()->toDateString(),
        ])->assertSessionHasErrors('swap_date');

        // 4. Exceeding available outgoing filled stock rejected
        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'empty_shell',
            'outgoing_product_id' => $this->transceneTank->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 99, // Only 10 available
        ])->assertSessionHasErrors('quantity');

        // 5. Exceeding available outgoing empty shell stock rejected
        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'empty_shell',
            'outgoing_product_id' => $this->transceneTank->id,
            'outgoing_condition'  => 'empty_shell',
            'quantity'            => 20, // Only 6 available
        ])->assertSessionHasErrors('quantity');

        // Verify DB remained untouched
        $this->assertEquals(0, TankSwap::count());
        $this->assertEquals(12, $this->twistTank->fresh()->stock_quantity);
        $this->assertEquals(5, $this->twistTank->fresh()->empty_quantity);
        $this->assertEquals(10, $this->transceneTank->fresh()->stock_quantity);
        $this->assertEquals(6, $this->transceneTank->fresh()->empty_quantity);
    }

    public function test_owner_only_voiding_with_negative_stock_safeguard_and_double_void_protection(): void
    {
        // Create swap: Twist +3 empty (5 -> 8), Transcene -3 filled (10 -> 7)
        $this->actingAs($this->cashier)->post(route('tank-swaps.store'), [
            'incoming_product_id' => $this->twistTank->id,
            'incoming_condition'  => 'empty_shell',
            'outgoing_product_id' => $this->transceneTank->id,
            'outgoing_condition'  => 'filled',
            'quantity'            => 3,
        ])->assertSessionHasNoErrors();

        $swap = TankSwap::latest('id')->firstOrFail();

        // Cashier and Manager receive 403 Forbidden
        $this->actingAs($this->cashier)->post(route('tank-swaps.void', $swap), [
            'void_reason' => 'Cashier attempting void',
        ])->assertForbidden();

        $this->actingAs($this->manager)->post(route('tank-swaps.void', $swap), [
            'void_reason' => 'Manager attempting void',
        ])->assertForbidden();

        // Negative-stock safeguard: if incoming empty shells dropped below 3, voiding is blocked
        $this->twistTank->update(['empty_quantity' => 2]);
        $blockedVoid = $this->actingAs($this->owner)->post(route('tank-swaps.void', $swap), [
            'void_reason' => 'Should fail because shells already moved',
        ]);
        $blockedVoid->assertSessionHasErrors('void_reason');
        $this->assertFalse($swap->fresh()->is_voided);
        $this->assertEquals(2, $this->twistTank->fresh()->empty_quantity);

        // Restore incoming empty shells back to 8 so voiding is safe
        $this->twistTank->update(['empty_quantity' => 8]);

        // Owner voids swap cleanly
        $voidRes = $this->actingAs($this->owner)->post(route('tank-swaps.void', $swap), [
            'void_reason' => 'Wrong tank brand selected during swap',
        ]);
        $voidRes->assertRedirect(route('tank-swaps.index'));
        $voidRes->assertSessionHasNoErrors();

        $swap->refresh();
        $this->assertTrue($swap->is_voided);
        $this->assertEquals($this->owner->id, $swap->voided_by);
        $this->assertEquals('Wrong tank brand selected during swap', $swap->void_reason);

        // Stock buckets fully restored
        $this->assertEquals(5, $this->twistTank->fresh()->empty_quantity);
        $this->assertEquals(10, $this->transceneTank->fresh()->stock_quantity);

        // Void movements & AuditLog created
        $voidMoves = InventoryMovement::where('source_type', 'TankSwap')
            ->where('source_id', $swap->id)
            ->where('movement_type', InventoryMovement::TYPE_TANK_SWAP_VOID)
            ->get();
        $this->assertCount(2, $voidMoves);

        $voidAudit = AuditLog::where('action', 'tank_swap.voided')
            ->where('entity_type', 'TankSwap')
            ->where('entity_id', (string) $swap->id)
            ->first();
        $this->assertNotNull($voidAudit);
        $this->assertEquals('voided', $voidAudit->status);

        // Double-voiding blocked
        $doubleVoid = $this->actingAs($this->owner)->post(route('tank-swaps.void', $swap), [
            'void_reason' => 'Attempting to double void',
        ]);
        $doubleVoid->assertSessionHasErrors('void_reason');
    }

    public function test_audit_trail_admin_category_includes_promo_settings_events(): void
    {
        $this->actingAs($this->owner)->put(route('settings.discounts.update'), [
            'walkin_promo_enabled' => '1',
            'walkin_promo_mode'    => 'fixed',
            'walkin_promo_value'   => '30.00',
        ])->assertRedirect(route('settings.discounts.edit'));

        $auditRes = $this->actingAs($this->owner)->get(route('audit-logs.index', ['category' => 'admin']));
        $auditRes->assertOk();
        $auditRes->assertSee('Walk-In Promo Settings Updated');
        $auditRes->assertSee('WALKIN-PROMO');
    }
}
