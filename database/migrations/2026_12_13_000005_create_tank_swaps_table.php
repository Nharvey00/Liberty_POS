<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('tank_swaps')) {
            Schema::create('tank_swaps', function (Blueprint $table) {
                $table->id();
                $table->string('reference_no', 100)->nullable()->index();
                $table->date('swap_date')->index();

                $table->foreignId('incoming_product_id')->constrained('products')->restrictOnDelete();
                $table->string('incoming_condition', 20); // 'filled' | 'empty_shell'
                $table->foreignId('outgoing_product_id')->constrained('products')->restrictOnDelete();
                $table->string('outgoing_condition', 20); // 'filled' | 'empty_shell'
                $table->unsignedInteger('quantity');

                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('customer_name', 150)->nullable();

                // Before/after inventory snapshots for complete auditability
                $table->integer('incoming_filled_before')->nullable();
                $table->integer('incoming_filled_after')->nullable();
                $table->integer('incoming_empty_before')->nullable();
                $table->integer('incoming_empty_after')->nullable();

                $table->integer('outgoing_filled_before')->nullable();
                $table->integer('outgoing_filled_after')->nullable();
                $table->integer('outgoing_empty_before')->nullable();
                $table->integer('outgoing_empty_after')->nullable();

                $table->text('notes')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

                $table->boolean('is_voided')->default(false);
                $table->timestamp('voided_at')->nullable();
                $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('void_reason')->nullable();

                $table->timestamps();

                $table->index(['swap_date', 'id']);
                $table->index(['is_voided', 'swap_date']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tank_swaps');
    }
};
