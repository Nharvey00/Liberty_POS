<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add void tracking columns to stock_transfers.
     */
    public function up(): void
    {
        if (!Schema::hasTable('stock_transfers')) {
            return;
        }

        Schema::table('stock_transfers', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_transfers', 'voided_by')) {
                $table->foreignId('voided_by')
                    ->nullable()
                    ->after('cancelled_by')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('stock_transfers', 'voided_at')) {
                $table->timestamp('voided_at')
                    ->nullable()
                    ->after('cancelled_at');
            }

            if (!Schema::hasColumn('stock_transfers', 'void_reason')) {
                $table->text('void_reason')
                    ->nullable()
                    ->after('discrepancy_notes');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('stock_transfers')) {
            return;
        }

        Schema::table('stock_transfers', function (Blueprint $table) {
            if (Schema::hasColumn('stock_transfers', 'voided_by')) {
                $table->dropConstrainedForeignId('voided_by');
            }

            $dropCols = array_filter(
                ['voided_at', 'void_reason'],
                fn (string $col) => Schema::hasColumn('stock_transfers', $col)
            );

            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
