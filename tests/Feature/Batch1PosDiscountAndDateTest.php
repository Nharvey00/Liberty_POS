<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerProductDiscount;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Batch1PosDiscountAndDateTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;
    protected User $manager;
    protected User $owner;

    protected Product $gasul11;
    protected Product $gasul50;
    protected Product $solane11;
    protected Product $regulator;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['id' => 1], ['role_name' => 'Level 1']);
        Role::firstOrCreate(['id' => 2], ['role_name' => 'Level 2']);
        Role::firstOrCreate(['id' => 3], ['role_name' => 'Level 3']);

        $this->cashier = User::factory()->create(['first_name' => 'Test', 'last_name' => 'Cashier', 'role_id' => 1]);
        $this->manager = User::factory()->create(['first_name' => 'Test', 'last_name' => 'Manager', 'role_id' => 2]);
        $this->owner   = User::factory()->create(['first_name' => 'Test', 'last_name' => 'Owner', 'role_id' => 3]);

        $this->gasul11 = Product::create([
            'name'                 => 'Gasul 11kg Snap-On',
            'sku'                  => 'GSL-11-SNAP',
            'price'                => 1000.00,
            'new_cylinder_price'   => 2400.00,
            'cost_price'           => 850.00,
            'stock_quantity'       => 30,
            'empty_quantity'       => 10,
            'standard_capacity_kg' => 11.00,
        ]);

        $this->gasul50 = Product::create([
            'name'                 => 'Gasul 50kg Commercial',
            'sku'                  => 'GASUL-50-COM',
            'price'                => 4000.00,
            'new_cylinder_price'   => 7000.00,
            'cost_price'           => 3500.00,
            'stock_quantity'       => 20,
            'empty_quantity'       => 5,
            'standard_capacity_kg' => 50.00,
        ]);

        $this->solane11 = Product::create([
            'name'                 => 'Solane 11kg POL',
            'sku'                  => 'SOL-11-POL',
            'price'                => 950.00,
            'new_cylinder_price'   => 2200.00,
            'cost_price'           => 800.00,
            'stock_quantity'       => 25,
            'empty_quantity'       => 8,
            'standard_capacity_kg' => 11.00,
        ]);

        $this->regulator = Product::create([
            'name'                 => 'Gasul-Compatible Regulator',
            'sku'                  => 'GSL-ACC-REG',
            'price'                => 350.00,
            'cost_price'           => 200.00,
            'stock_quantity'       => 40,
            'empty_quantity'       => 0,
            'standard_capacity_kg' => null,
        ]);
    }

    public function test_pos_splits_tanks_and_accessories_and_exposes_gasul_eligibility(): void
    {
        // Note: $this->regulator has 'Gasul' in name and 'GSL' in SKU, yet is an accessory => MUST NOT be discount eligible
        $this->assertTrue($this->gasul11->isCylinder());
        $this->assertTrue($this->gasul11->isGasul());
        $this->assertTrue($this->gasul11->isDiscountEligible());

        $this->assertTrue($this->solane11->isCylinder());
        $this->assertFalse($this->solane11->isGasul());
        $this->assertFalse($this->solane11->isDiscountEligible());

        $this->assertTrue($this->regulator->isAccessory());
        $this->assertFalse($this->regulator->isDiscountEligible());

        $response = $this->actingAs($this->cashier)->get(route('pos.create'));
        $response->assertOk();

        $response->assertViewHas('tankProducts', function ($tanks) {
            return $tanks->contains('id', $this->gasul11->id)
                && $tanks->contains('id', $this->gasul50->id)
                && $tanks->contains('id', $this->solane11->id)
                && !$tanks->contains('id', $this->regulator->id);
        });

        $response->assertViewHas('accessoryProducts', function ($accessories) {
            return $accessories->contains('id', $this->regulator->id)
                && !$accessories->contains('id', $this->gasul11->id);
        });

        $response->assertSee('LPG Tanks (3)');
        $response->assertSee('Accessories (1)');
    }

    public function test_backdated_transaction_date_persists_separately_and_aligns_history_and_kpis(): void
    {
        $backdate = Carbon::today()->subDays(5)->toDateString();
        $futureDate = Carbon::today()->addDay()->toDateString();

        $customer = Customer::create([
            'first_name'    => 'Mario',
            'last_name'     => 'Santos',
            'customer_type' => 'Household',
        ]);

        // 1. Future date is rejected
        $futureRes = $this->actingAs($this->cashier)->post(route('pos.store'), [
            'customer_id'      => $customer->id,
            'payment_method'   => 'Cash',
            'transaction_date' => $futureDate,
            'items'            => [
                ['product_id' => $this->gasul11->id, 'quantity' => 1, 'is_swap' => true],
            ],
        ]);
        $futureRes->assertSessionHasErrors('transaction_date');

        // 2. Backdated transaction succeeds and keeps created_at as today
        $res = $this->actingAs($this->cashier)->post(route('pos.store'), [
            'customer_id'      => $customer->id,
            'payment_method'   => 'Cash',
            'transaction_date' => $backdate,
            'items'            => [
                ['product_id' => $this->gasul11->id, 'quantity' => 1, 'is_swap' => true],
            ],
        ]);
        $res->assertSessionHasNoErrors();
        $res->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertEquals($backdate, $order->transaction_date->toDateString());
        $this->assertEquals(Carbon::today()->toDateString(), $order->created_at->toDateString());

        $expectedDateBought = Carbon::parse($backdate)->format('M d, Y');
        $expectedCreatedPrefix = 'Created: ' . $order->created_at->format('M d, Y');

        // Dual dates shown on Manager Sales History, Cashier My Sales, Receipts, and Customer Show
        $this->actingAs($this->manager)->get(route('orders.index'))
            ->assertOk()
            ->assertSee($expectedDateBought)
            ->assertSee($expectedCreatedPrefix);

        $this->actingAs($this->cashier)->get(route('cashier.sales'))
            ->assertOk()
            ->assertSee($expectedDateBought)
            ->assertSee($expectedCreatedPrefix)
            ->assertViewHas('todaySales', fn ($val) => (float) $val === 0.0);

        $this->actingAs($this->cashier)->get(route('pos.show', $order))
            ->assertOk()
            ->assertSee('Date Bought')
            ->assertSee($expectedDateBought)
            ->assertSee('Date Created');

        $this->actingAs($this->manager)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Date Bought')
            ->assertSee($expectedDateBought)
            ->assertSee('Date Created');

        $this->actingAs($this->manager)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee($expectedDateBought)
            ->assertSee($expectedCreatedPrefix);

        // Dashboard Today's Sales excludes the backdated order, while today's order includes it
        $this->actingAs($this->manager)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('todaySalesAmount', fn ($v) => (float) $v === 0.0)
            ->assertViewHas('todayTransactions', fn ($v) => (int) $v === 0);

        // Sales Report filtered strictly to the backdate includes the backdated order
        $this->actingAs($this->manager)->get(route('reports.sales', [
            'from_date' => $backdate,
            'to_date'   => $backdate,
        ]))
            ->assertOk()
            ->assertSee($order->invoice_number)
            ->assertViewHas('totalSales', fn ($v) => (float) $v === 1000.00);

        // Sales Report filtered strictly to today excludes the backdated order
        $todayStr = Carbon::today()->toDateString();
        $this->actingAs($this->manager)->get(route('reports.sales', [
            'from_date' => $todayStr,
            'to_date'   => $todayStr,
        ]))
            ->assertOk()
            ->assertDontSee($order->invoice_number)
            ->assertViewHas('totalSales', fn ($v) => (float) $v === 0.0);
    }

    public function test_registered_customer_multi_product_per_unit_gasul_only_discounts(): void
    {
        // Customer creation rejects non-Gasul products in product_discounts
        $badCustomerRes = $this->actingAs($this->manager)->post(route('customers.store'), [
            'first_name'        => 'Invalid',
            'last_name'         => 'Client',
            'customer_type'     => 'Industrial',
            'product_discounts' => [
                [
                    'product_id'     => $this->solane11->id,
                    'discount_mode'  => 'fixed',
                    'discount_value' => 50,
                ],
            ],
        ]);
        $badCustomerRes->assertSessionHasErrors('product_discounts.0.product_id');

        // Create valid customer with multi-product Gasul rules + fallback default
        $goodCustomerRes = $this->actingAs($this->manager)->post(route('customers.store'), [
            'first_name'                  => 'Multi',
            'last_name'                   => 'GasulClient',
            'customer_type'               => 'Industrial',
            'default_discount_type'       => 'industrial',
            'default_discount_percentage' => 30.00, // fallback ₱30/unit for unlisted Gasul
            'product_discounts'           => [
                [
                    'product_id'     => $this->gasul11->id,
                    'discount_mode'  => 'fixed',
                    'discount_value' => 50.00, // ₱50 per unit
                    'discount_type'  => 'industrial',
                ],
                [
                    'product_id'     => $this->gasul50->id,
                    'discount_mode'  => 'percentage',
                    'discount_value' => 10.00, // 10%
                    'discount_type'  => 'promo',
                ],
            ],
        ]);
        $goodCustomerRes->assertRedirect(route('customers.index'));

        $customer = Customer::where('first_name', 'Multi')->firstOrFail();
        $this->assertCount(2, $customer->productDiscounts);

        // Cart:
        // - 3x Gasul 11kg (swap @ 1000 = 3000 gross; fixed 50/unit * 3 = 150 discount)
        // - 2x Gasul 50kg (swap @ 4000 = 8000 gross; 10% = 800 discount)
        // - 2x Solane 11kg (swap @ 950 = 1900 gross; non-Gasul => 0 discount)
        // - 1x Regulator (350 gross; accessory => 0 discount)
        // Gross = 13250, Total Discount = 950, Final Total = 12300
        $res = $this->actingAs($this->cashier)->post(route('pos.store'), [
            'customer_id'    => $customer->id,
            'payment_method' => 'Cash',
            // Tampered client inputs MUST be ignored for registered customers!
            'discount_type'  => 'none',
            'discount_amount'=> 0,
            'items'          => [
                ['product_id' => $this->gasul11->id, 'quantity' => 3, 'is_swap' => true],
                ['product_id' => $this->gasul50->id, 'quantity' => 2, 'is_swap' => true],
                ['product_id' => $this->solane11->id, 'quantity' => 2, 'is_swap' => true],
                ['product_id' => $this->regulator->id, 'quantity' => 1, 'is_swap' => false],
            ],
        ]);
        $res->assertSessionHasNoErrors();

        $order = Order::with('items')->latest('id')->firstOrFail();
        $this->assertEquals(950.00, (float) $order->discount_amount);
        $this->assertEquals(12300.00, (float) $order->total_amount);

        $itemGasul11 = $order->items->firstWhere('product_id', $this->gasul11->id);
        $itemGasul50 = $order->items->firstWhere('product_id', $this->gasul50->id);
        $itemSolane  = $order->items->firstWhere('product_id', $this->solane11->id);
        $itemReg     = $order->items->firstWhere('product_id', $this->regulator->id);

        // Gross subtotal preserved on order_items.subtotal; line discount stored separately
        $this->assertEquals(3000.00, (float) $itemGasul11->subtotal);
        $this->assertEquals(150.00, (float) $itemGasul11->discount_amount);

        $this->assertEquals(8000.00, (float) $itemGasul50->subtotal);
        $this->assertEquals(800.00, (float) $itemGasul50->discount_amount);

        $this->assertEquals(1900.00, (float) $itemSolane->subtotal);
        $this->assertEquals(0.00, (float) $itemSolane->discount_amount);

        $this->assertEquals(350.00, (float) $itemReg->subtotal);
        $this->assertEquals(0.00, (float) $itemReg->discount_amount);
    }

    public function test_tampering_registered_customer_discount_by_cashier_is_ignored_server_side(): void
    {
        $customer = Customer::create([
            'first_name'                  => 'Locked',
            'last_name'                   => 'Account',
            'customer_type'               => 'Tertiary',
            'default_discount_type'       => 'tertiary',
            'default_discount_percentage' => 40.00,
        ]);

        // Cashier tries to tamper discount_type='senior', discount_rate=50, discount_amount=900
        $res = $this->actingAs($this->cashier)->post(route('pos.store'), [
            'customer_id'             => $customer->id,
            'payment_method'          => 'Cash',
            'discount_type'           => 'senior',
            'discount_rate'           => 50,
            'discount_amount'         => 900.00,
            'discount_reference_name' => 'Fake Senior',
            'discount_reference_id'   => 'FAKE-1',
            'items'                   => [
                ['product_id' => $this->gasul11->id, 'quantity' => 2, 'is_swap' => true],
            ],
        ]);
        $res->assertSessionHasNoErrors();

        $order = Order::latest('id')->firstOrFail();
        // Server enforces customer's tertiary ₱40/unit * 2 = ₱80.00
        $this->assertEquals('tertiary', $order->discount_type);
        $this->assertEquals(80.00, (float) $order->discount_amount);
        $this->assertEquals(1920.00, (float) $order->total_amount);
        $this->assertNull($order->discount_reference_name);
        $this->assertNull($order->discount_reference_id);
    }

    public function test_walkin_customer_discount_restrictions_and_admin_promo_enforcement(): void
    {
        // 1. Walk-in rejects regular / tertiary / industrial / custom
        foreach (['regular', 'tertiary', 'industrial', 'custom'] as $forbiddenType) {
            $res = $this->actingAs($this->cashier)->post(route('pos.store'), [
                'customer_id'    => null,
                'payment_method' => 'Cash',
                'discount_type'  => $forbiddenType,
                'discount_amount'=> 50.00,
                'items'          => [
                    ['product_id' => $this->gasul11->id, 'quantity' => 1, 'is_swap' => true],
                ],
            ]);
            $res->assertSessionHasErrors('discount_type');
        }

        // 2. Walk-in Senior Citizen requires ID and enforces statutory 20% ONLY on Gasul (ignores Cashier rate tamper + Solane + Regulator)
        $missingId = $this->actingAs($this->cashier)->post(route('pos.store'), [
            'customer_id'    => null,
            'payment_method' => 'Cash',
            'discount_type'  => 'senior',
            'items'          => [
                ['product_id' => $this->gasul11->id, 'quantity' => 1, 'is_swap' => true],
            ],
        ]);
        $missingId->assertSessionHasErrors(['discount_reference_name', 'discount_reference_id']);

        $validSenior = $this->actingAs($this->cashier)->post(route('pos.store'), [
            'customer_id'             => null,
            'payment_method'          => 'Cash',
            'discount_type'           => 'senior',
            'discount_rate'           => 50, // Cashier tries 50% -> server enforces 20%
            'discount_amount'         => 999,
            'discount_reference_name' => 'Pedro Reyes',
            'discount_reference_id'   => 'OSCA-5544',
            'items'                   => [
                ['product_id' => $this->gasul11->id, 'quantity' => 1, 'is_swap' => true],   // 1000 => 200 discount
                ['product_id' => $this->solane11->id, 'quantity' => 1, 'is_swap' => true],  // 950  => 0 discount
                ['product_id' => $this->regulator->id, 'quantity' => 1, 'is_swap' => false],// 350  => 0 discount
            ],
        ]);
        $validSenior->assertSessionHasNoErrors();
        $seniorOrder = Order::latest('id')->firstOrFail();
        $this->assertEquals(200.00, (float) $seniorOrder->discount_amount);
        $this->assertEquals(2100.00, (float) $seniorOrder->total_amount);

        // 3. Walk-in Promo (Fixed ₱25/unit default from migration) ignores tampered amount and applies per Gasul unit only
        $promoFixedRes = $this->actingAs($this->cashier)->post(route('pos.store'), [
            'customer_id'     => null,
            'payment_method'  => 'Cash',
            'discount_type'   => 'promo',
            'discount_amount' => 500.00, // Tampered -> ignored!
            'items'           => [
                ['product_id' => $this->gasul11->id, 'quantity' => 2, 'is_swap' => true],  // 2 * 25 = 50
                ['product_id' => $this->solane11->id, 'quantity' => 2, 'is_swap' => true], // 0
            ],
        ]);
        $promoFixedRes->assertSessionHasNoErrors();
        $promoFixedOrder = Order::latest('id')->firstOrFail();
        $this->assertEquals('promo', $promoFixedOrder->discount_type);
        $this->assertEquals(50.00, (float) $promoFixedOrder->discount_amount);
        $this->assertEquals(3850.00, (float) $promoFixedOrder->total_amount);

        // 4. Switch Admin Promo to 10% and test again
        AppSetting::setValue('walkin_promo_enabled', '1', $this->owner->id);
        AppSetting::setValue('walkin_promo_mode', 'percentage', $this->owner->id);
        AppSetting::setValue('walkin_promo_value', '10.00', $this->owner->id);

        $promoPctRes = $this->actingAs($this->cashier)->post(route('pos.store'), [
            'customer_id'     => null,
            'payment_method'  => 'Cash',
            'discount_type'   => 'promo',
            'discount_amount' => 10.00,
            'items'           => [
                ['product_id' => $this->gasul11->id, 'quantity' => 1, 'is_swap' => true],   // 10% of 1000 = 100
                ['product_id' => $this->regulator->id, 'quantity' => 1, 'is_swap' => false],// 0
            ],
        ]);
        $promoPctRes->assertSessionHasNoErrors();
        $promoPctOrder = Order::latest('id')->firstOrFail();
        $this->assertEquals(100.00, (float) $promoPctOrder->discount_amount);
        $this->assertEquals(1250.00, (float) $promoPctOrder->total_amount);

        // 5. Disabled Walk-in Promo rejects checkout with promo
        AppSetting::setValue('walkin_promo_enabled', '0', $this->owner->id);
        $disabledPromo = $this->actingAs($this->cashier)->post(route('pos.store'), [
            'customer_id'    => null,
            'payment_method' => 'Cash',
            'discount_type'  => 'promo',
            'items'          => [
                ['product_id' => $this->gasul11->id, 'quantity' => 1, 'is_swap' => true],
            ],
        ]);
        $disabledPromo->assertSessionHasErrors('discount_type');
    }

    public function test_promo_settings_routes_are_owner_only_and_write_audit_log(): void
    {
        // Cashier & Manager receive 403 Forbidden
        $this->actingAs($this->cashier)->get(route('settings.discounts.edit'))->assertForbidden();
        $this->actingAs($this->cashier)->put(route('settings.discounts.update'), [])->assertForbidden();

        $this->actingAs($this->manager)->get(route('settings.discounts.edit'))->assertForbidden();
        $this->actingAs($this->manager)->put(route('settings.discounts.update'), [])->assertForbidden();

        // Owner can view and update
        $this->actingAs($this->owner)->get(route('settings.discounts.edit'))
            ->assertOk()
            ->assertSee('Walk-In Customer Promo Preset');

        $updateRes = $this->actingAs($this->owner)->put(route('settings.discounts.update'), [
            'walkin_promo_enabled' => '1',
            'walkin_promo_mode'    => 'percentage',
            'walkin_promo_value'   => '15.00',
        ]);
        $updateRes->assertRedirect(route('settings.discounts.edit'));
        $updateRes->assertSessionHasNoErrors();

        $config = AppSetting::walkinPromoConfig();
        $this->assertTrue($config['enabled']);
        $this->assertEquals('percentage', $config['mode']);
        $this->assertEquals(15.0, $config['value']);

        $audit = AuditLog::where('action', 'settings.promo_updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertEquals('admin', $audit->module);
        $this->assertEquals($this->owner->id, $audit->actor_user_id);
        $this->assertEquals(15, $audit->after_values['value']);
    }
}
