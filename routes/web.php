<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CashierSalesController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\CreditAccountController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\StockInController;
use App\Http\Controllers\StockOutController;
use App\Http\Controllers\TankLoanController;
use App\Http\Controllers\OrderVoidController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\BranchSwitchController;
use App\Http\Controllers\DiscountSettingController;
use App\Http\Controllers\TankSwapController;

// Public redirect
Route::redirect('/', '/login');

// Authenticated Routes (Requires login)
Route::middleware(['auth'])->group(function () {
    
    // API endpoint for customer search autocomplete
    Route::get('/api/customers/search', [CustomerController::class, 'searchApi'])->name('api.customers.search');
    Route::get('/api/products/search', [ProductController::class, 'searchApi'])->name('api.products.search');
    Route::get('/api/orders/search', [OrderController::class, 'searchApi'])->name('api.orders.search');
    
    // Profile Routes (Required by Breeze's navigation bar to prevent crashes)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Level 1, 2, 3: Basic POS Access, Dashboard, and Cash Payment Collection
    Route::middleware(['role:1,2,3'])->group(function () {
        // Dashboard
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        
        // Cashier Sales History
        Route::get('/my-sales', [CashierSalesController::class, 'index'])->name('cashier.sales');

        // POS Checkout Routes
        Route::get('/pos', [PosController::class, 'create'])->name('pos.create');
        Route::post('/pos/checkout', [PosController::class, 'store'])->name('pos.store');
        Route::get('/pos/{order}/receipt', [PosController::class, 'show'])->name('pos.show');

        // Batch 2: Tank Swapping (Accessible by Cashier, Manager, and Owner)
        Route::get('/tank-swaps', [TankSwapController::class, 'index'])->name('tank-swaps.index');
        Route::post('/tank-swaps', [TankSwapController::class, 'store'])->name('tank-swaps.store');

        // Cashiers retained access to physically receive Utang payments
        Route::get('/credit-accounts/{account}/payments/create', [PaymentController::class, 'create'])->name('payments.create');
        Route::post('/credit-accounts/{account}/payments', [PaymentController::class, 'store'])->name('payments.store');

        // Cashier View-Only Inventory Access (Feature 2)
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show')->whereNumber('product')->withTrashed();
    });

    // Level 2, 3: Operational Controls (Manager & Owner)
    Route::middleware(['role:2,3'])->group(function () {
        // Historical Orders & Voiding (Feature 3)
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::get('/orders/{order}/void', [OrderVoidController::class, 'create'])->name('orders.void');
        Route::post('/orders/{order}/void', [OrderVoidController::class, 'store'])->name('orders.void.store');

        // Operational Resources
        Route::get('/customers/{customer}/soa', [CustomerController::class, 'statement'])->name('customers.soa');
        Route::resources([
            'customers' => CustomerController::class,
            'credit-accounts' => CreditAccountController::class,
        ]);
        Route::post('/customers/{customer}/restore', [CustomerController::class, 'restore'])->name('customers.restore');
        
        // Products (Create, Edit, Delete only - Read is in Level 1 block)
        Route::resource('products', ProductController::class)->except(['index', 'show']);
        Route::post('/products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');

        Route::resource('stock-ins', StockInController::class)->only(['index', 'create', 'store']);
        Route::resource('stock-outs', StockOutController::class)->only(['index', 'create', 'store']);

        // Inter-Branch Stock Transfers (Two-Phase Dispatched -> In Transit -> Received)
        Route::get('/stock-transfers', [StockTransferController::class, 'index'])->name('stock-transfers.index');
        Route::get('/stock-transfers/create', [StockTransferController::class, 'create'])->name('stock-transfers.create');
        Route::post('/stock-transfers', [StockTransferController::class, 'store'])->name('stock-transfers.store');
        Route::get('/stock-transfers/{stockTransfer}', [StockTransferController::class, 'show'])->name('stock-transfers.show');
        Route::post('/stock-transfers/{stockTransfer}/receive', [StockTransferController::class, 'receive'])->name('stock-transfers.receive');
        Route::post('/stock-transfers/{stockTransfer}/cancel', [StockTransferController::class, 'cancel'])->name('stock-transfers.cancel');

        // Customer Loaned Tanks ("Huram" Tanks Module - Phase 4)
        Route::get('/tank-loans', [TankLoanController::class, 'index'])->name('tank-loans.index');
        Route::get('/tank-loans/create', [TankLoanController::class, 'create'])->name('tank-loans.create');
        Route::post('/tank-loans', [TankLoanController::class, 'store'])->name('tank-loans.store');
        Route::get('/tank-loans/customer/{customer}', [TankLoanController::class, 'showCustomer'])->name('tank-loans.customer');
        Route::post('/tank-loans/{tankLoan}/return', [TankLoanController::class, 'returnTank'])->name('tank-loans.return');
        
        // Batch Statements (Feature 5)
        Route::post('/statements/batch', [StatementController::class, 'storeBatch'])->name('statements.batch');
        Route::resource('statements', StatementController::class)->except(['edit']);

        // Reports Module (Feature 1)
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
        Route::get('/reports/sales/export', [ReportController::class, 'exportSales'])->name('reports.sales.export');
        Route::get('/reports/inventory', [ReportController::class, 'inventory'])->name('reports.inventory');
        Route::get('/reports/utang', [ReportController::class, 'utang'])->name('reports.utang');
        Route::get('/reports/discounts', [ReportController::class, 'discounts'])->name('reports.discounts');
        Route::get('/reports/discounts/export', [ReportController::class, 'exportDiscounts'])->name('reports.discounts.export');

        // Audit Trail & Inventory Movement Ledger (Manager & Owner)
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');
        Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');
        Route::get('/inventory-movements', [AuditLogController::class, 'inventoryMovements'])->name('inventory-movements.index');
    });

    // Level 3: Owner Administration
    Route::middleware(['role:3'])->group(function () {
        Route::post('/branch-context', [BranchSwitchController::class, 'switchBranch'])->name('branch.switch');
        Route::resource('users', UserController::class)->except(['show']);

        // Phase 2: Voidable Stock In & Stock Out (Strictly Level 3 Admin Owner Only)
        Route::post('/stock-ins/{stockIn}/void', [StockInController::class, 'void'])->name('stock-ins.void');
        Route::post('/stock-outs/{stockOut}/void', [StockOutController::class, 'void'])->name('stock-outs.void');

        // Batch 1: Walk-In Promo & Discount Settings (Strictly Level 3 Admin Owner Only)
        Route::get('/settings/discounts', [DiscountSettingController::class, 'edit'])->name('settings.discounts.edit');
        Route::put('/settings/discounts', [DiscountSettingController::class, 'update'])->name('settings.discounts.update');

        // Batch 2: Voidable Tank Swaps (Strictly Level 3 Admin Owner Only)
        Route::post('/tank-swaps/{tankSwap}/void', [TankSwapController::class, 'void'])->name('tank-swaps.void');

        // Voidable Inter-Branch Stock Transfers (Strictly Level 3 Admin Owner Only)
        Route::post('/stock-transfers/{stockTransfer}/void', [StockTransferController::class, 'void'])->name('stock-transfers.void');
    });

});

// Include Laravel Breeze Auth routes
require __DIR__.'/auth.php';