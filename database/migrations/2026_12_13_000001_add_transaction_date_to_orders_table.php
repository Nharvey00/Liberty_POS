<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'transaction_date')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->date('transaction_date')->nullable()->after('created_at');
                $table->index('transaction_date');
            });
        }

        // Portably backfill existing orders where transaction_date is null using created_at
        DB::table('orders')
            ->whereNull('transaction_date')
            ->orderBy('id')
            ->select(['id', 'created_at'])
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $date = $row->created_at
                        ? Carbon::parse($row->created_at)->toDateString()
                        : now()->toDateString();

                    DB::table('orders')
                        ->where('id', $row->id)
                        ->update(['transaction_date' => $date]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('orders', 'transaction_date')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropIndex(['transaction_date']);
                $table->dropColumn('transaction_date');
            });
        }
    }
};
