<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations for Multi-Branch support:
     * - branches (Liberty, Bangkal, Catalunan Grande)
     * - branch_inventory (per-branch filled & empty cylinder stock)
     * - stock_transfers & stock_transfer_items (two-phase in-transit inter-branch transfers)
     * - branch_id foreign keys across staff and operational tables
     */
    public function up(): void
    {
        // 1. Master Branches Table
        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('code', 10)->unique();
                $table->text('address')->nullable();
                $table->string('contact_number', 30)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // Seed foundational 3 branches safely (idempotent across SQLite & PostgreSQL)
        $now = now();
        $defaultBranches = [
            [
                'id'             => 1,
                'name'           => 'Liberty Branch',
                'code'           => 'LIB',
                'address'        => 'Liberty Main Hub, Davao City',
                'contact_number' => '0917-100-0001',
            ],
            [
                'id'             => 2,
                'name'           => 'Bangkal Branch',
                'code'           => 'BNG',
                'address'        => 'McArthur Highway, Bangkal, Davao City',
                'contact_number' => '0917-100-0002',
            ],
            [
                'id'             => 3,
                'name'           => 'Catalunan Grande Branch',
                'code'           => 'CTG',
                'address'        => 'Catalunan Grande Road, Talomo, Davao City',
                'contact_number' => '0917-100-0003',
            ],
        ];

        foreach ($defaultBranches as $branch) {
            $exists = DB::table('branches')
                ->where('id', $branch['id'])
                ->orWhere('code', $branch['code'])
                ->exists();

            if (!$exists) {
                DB::table('branches')->insert([
                    'id'             => $branch['id'],
                    'name'           => $branch['name'],
                    'code'           => $branch['code'],
                    'address'        => $branch['address'],
                    'contact_number' => $branch['contact_number'],
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ]);
            }
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('branches', 'id'), COALESCE((SELECT MAX(id) FROM branches), 1), true)");
        }

        // 2. Per-Branch Physical Inventory Table
        if (!Schema::hasTable('branch_inventory')) {
            Schema::create('branch_inventory', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->integer('stock_quantity')->default(0);
                $table->integer('empty_quantity')->default(0);
                $table->integer('reorder_level')->default(5);
                $table->timestamps();

                $table->unique(['branch_id', 'product_id'], 'uq_branch_product');
                $table->index(['branch_id', 'product_id'], 'idx_branch_inventory_lookup');
            });
        }

        // 3. Inter-Branch Stock Transfers & Line Items
        if (!Schema::hasTable('stock_transfers')) {
            Schema::create('stock_transfers', function (Blueprint $table) {
                $table->id();
                $table->string('transfer_number', 100)->unique();
                $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
                $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
                $table->string('status', 30)->default('in_transit')->index();
                $table->foreignId('initiated_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('driver_name', 120)->nullable();
                $table->string('vehicle_plate', 30)->nullable();
                $table->timestamp('dispatched_at')->nullable();
                $table->timestamp('received_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->text('notes')->nullable();
                $table->text('discrepancy_notes')->nullable();
                $table->timestamps();

                $table->index(['from_branch_id', 'status']);
                $table->index(['to_branch_id', 'status']);
            });
        }

        if (!Schema::hasTable('stock_transfer_items')) {
            Schema::create('stock_transfer_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
                $table->integer('filled_quantity_sent')->default(0);
                $table->integer('empty_quantity_sent')->default(0);
                $table->integer('filled_quantity_received')->default(0);
                $table->integer('empty_quantity_received')->default(0);
                $table->timestamps();
            });
        }

        // 4. Add branch_id to Staff Accounts & Operational Tables
        $branchScopedTables = [
            'users'               => 'role_id',
            'orders'              => 'id',
            'stock_ins'           => 'id',
            'stock_outs'          => 'id',
            'inventory_movements' => 'movement_uuid',
            'tank_loans'          => 'id',
            'tank_loan_returns'   => 'tank_loan_id',
            'payments'            => 'credit_account_id',
            'credit_ledgers'      => 'credit_account_id',
            'audit_logs'          => 'correlation_id',
        ];

        foreach ($branchScopedTables as $tableName => $afterCol) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($afterCol) {
                    $table->foreignId('branch_id')
                        ->nullable()
                        ->after($afterCol)
                        ->constrained('branches')
                        ->nullOnDelete();
                });
            }
        }

        // 5. Backfill Historical Single-Store Data to Liberty Branch (ID = 1)
        $libertyBranchId = (int) (DB::table('branches')->where('code', 'LIB')->value('id') ?? 1);
        $allBranchIds = DB::table('branches')->orderBy('id')->pluck('id')->all();

        // Cashiers and Managers without a branch default to Liberty Branch; Owners stay NULL (All-Branch access)
        if (Schema::hasTable('users')) {
            DB::table('users')
                ->whereNull('branch_id')
                ->where(function ($q) {
                    $q->whereNull('role_id')->orWhere('role_id', '!=', 3);
                })
                ->update(['branch_id' => $libertyBranchId]);
        }

        foreach (['orders', 'stock_ins', 'stock_outs', 'inventory_movements', 'tank_loans', 'tank_loan_returns', 'payments', 'credit_ledgers'] as $opTable) {
            if (Schema::hasTable($opTable)) {
                DB::table($opTable)->whereNull('branch_id')->update(['branch_id' => $libertyBranchId]);
            }
        }

        // Backfill branch_inventory for any existing products
        if (Schema::hasTable('products') && Schema::hasTable('branch_inventory')) {
            $products = DB::table('products')->select('id', 'stock_quantity', 'empty_quantity', 'reorder_level')->get();

            foreach ($products as $product) {
                foreach ($allBranchIds as $bId) {
                    $alreadyExists = DB::table('branch_inventory')
                        ->where('branch_id', $bId)
                        ->where('product_id', $product->id)
                        ->exists();

                    if (!$alreadyExists) {
                        $isPrimary = ((int) $bId === $libertyBranchId);
                        DB::table('branch_inventory')->insert([
                            'branch_id'      => $bId,
                            'product_id'     => $product->id,
                            'stock_quantity' => $isPrimary ? (int) $product->stock_quantity : 0,
                            'empty_quantity' => $isPrimary ? (int) $product->empty_quantity : 0,
                            'reorder_level'  => (int) ($product->reorder_level ?? 5),
                            'created_at'     => $now,
                            'updated_at'     => $now,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $branchScopedTables = [
            'audit_logs',
            'credit_ledgers',
            'payments',
            'tank_loan_returns',
            'tank_loans',
            'inventory_movements',
            'stock_outs',
            'stock_ins',
            'orders',
            'users',
        ];

        foreach ($branchScopedTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'branch_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignIdIfExists('branch_id');
                });
            }
        }

        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('branch_inventory');
        Schema::dropIfExists('branches');
    }
};
