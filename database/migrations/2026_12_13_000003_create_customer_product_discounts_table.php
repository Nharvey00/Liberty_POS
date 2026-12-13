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
        if (!Schema::hasTable('customer_product_discounts')) {
            Schema::create('customer_product_discounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->string('discount_mode', 20)->default('fixed'); // 'fixed' | 'percentage'
                $table->decimal('discount_value', 10, 2)->default(0.00);
                $table->string('discount_type', 30)->nullable();
                $table->timestamps();

                $table->unique(['customer_id', 'product_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_product_discounts');
    }
};
