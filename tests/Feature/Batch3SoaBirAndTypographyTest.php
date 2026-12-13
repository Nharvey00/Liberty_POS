<?php

namespace Tests\Feature;

use App\Models\CreditAccount;
use App\Models\CreditLedger;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\StatementOfAccount;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Batch3SoaBirAndTypographyTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;
    protected User $manager;
    protected User $owner;
    protected Product $gasul11;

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
            'cost_price'           => 850.00,
            'stock_quantity'       => 50,
            'empty_quantity'       => 10,
            'standard_capacity_kg' => 11.00,
        ]);
    }

    public function test_customer_profile_embeds_credit_soa_section_and_generates_soa(): void
    {
        $customer = Customer::create([
            'first_name'    => 'Carlos',
            'last_name'     => 'Mendoza',
            'business_name' => 'Mendoza Eatery',
            'customer_type' => 'Commercial',
        ]);

        $account = CreditAccount::create([
            'customer_id'  => $customer->id,
            'credit_limit' => 10000.00,
            'is_active'    => true,
            'status'       => 'approved',
        ]);

        $order = Order::create([
            'customer_id'      => $customer->id,
            'user_id'          => $this->cashier->id,
            'invoice_number'   => 'INV-SOA-001',
            'payment_method'   => 'Credit',
            'total_amount'     => 2240.00,
            'discount_amount'  => 0.00,
            'status'           => 'completed',
            'transaction_date' => Carbon::today()->toDateString(),
        ]);

        CreditLedger::create([
            'credit_account_id' => $account->id,
            'order_id'          => $order->id,
            'transaction_type'  => 'Charge',
            'amount'            => 2240.00,
            'user_id'           => $this->cashier->id,
            'balance_before'    => 0.00,
            'balance_after'     => 2240.00,
        ]);

        $existingSoa = StatementOfAccount::create([
            'credit_account_id'    => $account->id,
            'billing_period_start' => Carbon::today()->subDays(10)->toDateString(),
            'billing_period_end'   => Carbon::today()->subDays(5)->toDateString(),
            'total_due'            => 500.00,
            'is_paid'              => true,
        ]);

        // 1. Customer profile shows embedded SOA section + existing SOA + View / Print SOA link
        $profileRes = $this->actingAs($this->manager)->get(route('customers.show', $customer));
        $profileRes->assertOk();
        $profileRes->assertSee('Statement of Account (SOA)');
        $profileRes->assertSee('#' . $existingSoa->id);
        $profileRes->assertSee('+ Generate SOA');
        $profileRes->assertSee('View / Print Period SOA');

        // 2. Generating a new SOA from the customer page succeeds and redirects to statements.show
        $start = Carbon::today()->startOfMonth()->toDateString();
        $end = Carbon::today()->toDateString();
        $genRes = $this->actingAs($this->manager)->post(route('statements.store'), [
            'credit_account_id'    => $account->id,
            'billing_period_start' => $start,
            'billing_period_end'   => $end,
        ]);

        $newSoa = StatementOfAccount::latest('id')->firstOrFail();
        $genRes->assertRedirect(route('statements.show', $newSoa));
        $this->assertEquals(2240.00, (float) $newSoa->total_due);

        // 3. statements.show renders Back to Customer Profile link
        $showSoaRes = $this->actingAs($this->manager)->get(route('statements.show', $newSoa));
        $showSoaRes->assertOk();
        $showSoaRes->assertSee(route('customers.show', $customer));
        $showSoaRes->assertSee('Customer Profile');
    }

    public function test_printable_customer_period_soa_works_for_cash_and_credit_customers(): void
    {
        $cashCustomer = Customer::create([
            'first_name'    => 'Lina',
            'last_name'     => 'Ramos',
            'customer_type' => 'Household',
        ]);

        $inPeriodDate = Carbon::today()->subDays(2)->toDateString();
        $outsidePeriodDate = Carbon::today()->subMonths(2)->toDateString();

        // Valid order inside period: Gross 1170, Discount 50, Payable 1120 (Net 1000, VAT 120)
        $validOrder = Order::create([
            'customer_id'      => $cashCustomer->id,
            'user_id'          => $this->cashier->id,
            'invoice_number'   => 'INV-CASH-SOA-1',
            'payment_method'   => 'Cash',
            'discount_amount'  => 50.00,
            'total_amount'     => 1120.00,
            'status'           => 'completed',
            'transaction_date' => $inPeriodDate,
        ]);
        OrderItem::create([
            'order_id'   => $validOrder->id,
            'product_id' => $this->gasul11->id,
            'quantity'   => 1,
            'unit_price' => 1170.00,
            'is_swap'    => true,
            'subtotal'   => 1170.00,
        ]);

        // Voided order inside period -> MUST BE EXCLUDED
        Order::create([
            'customer_id'      => $cashCustomer->id,
            'user_id'          => $this->cashier->id,
            'invoice_number'   => 'INV-CASH-VOID',
            'payment_method'   => 'Cash',
            'discount_amount'  => 0.00,
            'total_amount'     => 5000.00,
            'status'           => 'voided',
            'transaction_date' => $inPeriodDate,
        ]);

        // Valid order outside period -> MUST BE EXCLUDED
        Order::create([
            'customer_id'      => $cashCustomer->id,
            'user_id'          => $this->cashier->id,
            'invoice_number'   => 'INV-CASH-OLD',
            'payment_method'   => 'Cash',
            'discount_amount'  => 0.00,
            'total_amount'     => 900.00,
            'status'           => 'completed',
            'transaction_date' => $outsidePeriodDate,
        ]);

        // Cash-only customer profile displays Cash & Purchase SOA option
        $this->actingAs($this->manager)->get(route('customers.show', $cashCustomer))
            ->assertOk()
            ->assertSee('No Utang / Credit Account on file')
            ->assertSee('View / Print Period SOA');

        // Printable Customer Period SOA filters by transaction_date and computes locked 12% VAT
        $soaRes = $this->actingAs($this->manager)->get(route('customers.soa', [
            'customer'  => $cashCustomer,
            'from_date' => Carbon::today()->subDays(5)->toDateString(),
            'to_date'   => Carbon::today()->toDateString(),
        ]));

        $soaRes->assertOk();
        $soaRes->assertSee('INV-CASH-SOA-1');
        $soaRes->assertDontSee('INV-CASH-VOID');
        $soaRes->assertDontSee('INV-CASH-OLD');
        $soaRes->assertViewHas('grossSales', 1170.0);
        $soaRes->assertViewHas('totalDiscounts', 50.0);
        $soaRes->assertViewHas('totalPayable', 1120.0);
        $soaRes->assertViewHas('netVatableSales', 1000.0);
        $soaRes->assertViewHas('vatAmount', 120.0);
    }

    public function test_sales_report_locks_12_percent_bir_vat_and_streams_updated_csv(): void
    {
        $today = Carbon::today()->toDateString();

        // Valid order: Payable 1120, Discount 100 -> Gross 1220, Net VATable 1000, 12% VAT 120
        Order::create([
            'customer_id'      => null,
            'user_id'          => $this->cashier->id,
            'invoice_number'   => 'INV-BIR-001',
            'payment_method'   => 'Cash',
            'discount_amount'  => 100.00,
            'total_amount'     => 1120.00,
            'status'           => 'completed',
            'transaction_date' => $today,
        ]);

        // Voided order -> excluded from totals and CSV export
        Order::create([
            'customer_id'      => null,
            'user_id'          => $this->cashier->id,
            'invoice_number'   => 'INV-BIR-VOID',
            'payment_method'   => 'Cash',
            'discount_amount'  => 50.00,
            'total_amount'     => 3360.00,
            'status'           => 'voided',
            'transaction_date' => $today,
        ]);

        // Tampered vat_rate/tax_rate query params MUST be ignored; 12% BIR VAT remains locked
        $reportRes = $this->actingAs($this->manager)->get(route('reports.sales', [
            'from_date' => $today,
            'to_date'   => $today,
            'vat_rate'  => 0,
            'tax_rate'  => 5,
        ]));

        $reportRes->assertOk();
        $reportRes->assertViewHas('totalGrossSales', 1220.0);
        $reportRes->assertViewHas('totalDiscounts', 100.0);
        $reportRes->assertViewHas('totalSales', 1120.0);
        $reportRes->assertViewHas('totalVatableSale', 1000.0);
        $reportRes->assertViewHas('totalVat', 120.0);

        $reportRes->assertSee('BIR 12% VAT Breakdown (System Locked — Cannot Be Altered)');
        $reportRes->assertSee('12% BIR Tax Sample Computation');
        $reportRes->assertSee('1,120.00');
        $reportRes->assertSee('1,000.00');
        $reportRes->assertSee('120.00');
        $reportRes->assertSee('12% Fixed — Non-Editable');

        // Sales CSV export contains new columns, period totals, and BIR 12% sample (and excludes voided)
        $exportRes = $this->actingAs($this->manager)->get(route('reports.sales.export', [
            'from_date' => $today,
            'to_date'   => $today,
        ]));
        $exportRes->assertOk();
        $csv = $exportRes->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Gross Sales (PHP)', $csv);
        $this->assertStringContainsString('Discount (PHP)', $csv);
        $this->assertStringContainsString('Net Sales / VATable (PHP)', $csv);
        $this->assertStringContainsString('12% BIR VAT (PHP)', $csv);
        $this->assertStringContainsString('Total Payable VAT-Inc. (PHP)', $csv);
        $this->assertStringContainsString('INV-BIR-001', $csv);
        $this->assertStringContainsString('1220.00', $csv);
        $this->assertStringContainsString('100.00', $csv);
        $this->assertStringContainsString('1000.00', $csv);
        $this->assertStringContainsString('120.00', $csv);
        $this->assertStringContainsString('PERIOD TOTALS', $csv);
        $this->assertStringContainsString('BIR 12% VAT SAMPLE (LOCKED)', $csv);
        $this->assertStringNotContainsString('INV-BIR-VOID', $csv);
    }

    public function test_visual_typography_hierarchy_across_sales_history_and_reports(): void
    {
        $today = Carbon::today()->toDateString();
        Order::create([
            'customer_id'      => null,
            'user_id'          => $this->cashier->id,
            'invoice_number'   => 'INV-TYPO-1',
            'payment_method'   => 'Cash',
            'discount_amount'  => 0.00,
            'total_amount'     => 1000.00,
            'status'           => 'completed',
            'transaction_date' => $today,
        ]);

        // Manager Sales History
        $ordersRes = $this->actingAs($this->manager)->get(route('orders.index'));
        $ordersRes->assertOk();
        $ordersRes->assertSee('Sales History');
        $ordersRes->assertSee('font-bold text-[#1C2430]', false);
        $ordersRes->assertSee('font-normal text-[#5B6472]', false);

        // Cashier My Sales History
        $cashierRes = $this->actingAs($this->cashier)->get(route('cashier.sales'));
        $cashierRes->assertOk();
        $cashierRes->assertSee('My Sales History');
        $cashierRes->assertSee('font-bold text-[#1C2430]', false);
        $cashierRes->assertSee('font-normal text-[#5B6472]', false);

        // Sales Report
        $reportRes = $this->actingAs($this->manager)->get(route('reports.sales'));
        $reportRes->assertOk();
        $reportRes->assertSee('Sales Transactions Breakdown');
        $reportRes->assertSee('font-bold', false);
        $reportRes->assertSee('font-normal text-[#5B6472]', false);
    }
}
