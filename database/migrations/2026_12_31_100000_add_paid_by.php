<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records how money moved: "cash" or "bank" (bank transfer or UPI).
 *
 * A sale can be paid in parts on different days, so each payment is its own row. Its total always
 * equals what the sale has collected (Sale::collected). NULL paid_by means "not recorded", which is
 * true for everything from before this change, or "no money was paid" (e.g. stock used in the shop).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('paid_by', 10)->nullable();
            $table->date('paid_on');
            $table->timestamps();

            $table->index('paid_on');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('paid_by', 10)->nullable()->after('total_amount');
            $table->date('paid_on')->nullable()->after('paid_by');
        });
        Schema::table('overhead_costs', fn (Blueprint $table) => $table->string('paid_by', 10)->nullable()->after('amount'));
        Schema::table('customer_orders', fn (Blueprint $table) => $table->string('advance_paid_by', 10)->nullable()->after('advance_paid'));

        // Money already collected, so paying the rest of an old due adds only the rest.
        DB::table('sales')->orderBy('id')->chunkById(500, function ($sales) {
            $rows = [];
            foreach ($sales as $sale) {
                $total = max(0, round($sale->qty * $sale->rate - $sale->discount, 2));
                $collected = match ($sale->payment_status) {
                    'credit' => 0,
                    'partially_paid' => min($total, (float) $sale->paid_amount),
                    default => $total,
                };
                if ($collected > 0) {
                    $rows[] = [
                        'sale_id' => $sale->id,
                        'amount' => $collected,
                        'paid_on' => substr($sale->sale_date, 0, 10),
                        'created_at' => $sale->created_at,
                        'updated_at' => $sale->created_at,
                    ];
                }
            }
            DB::table('sale_payments')->insert($rows);
        });
    }

    public function down(): void
    {
        Schema::table('customer_orders', fn (Blueprint $table) => $table->dropColumn('advance_paid_by'));
        Schema::table('overhead_costs', fn (Blueprint $table) => $table->dropColumn('paid_by'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['paid_by', 'paid_on']));
        Schema::dropIfExists('sale_payments');
    }
};
