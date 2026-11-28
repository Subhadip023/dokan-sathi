<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets products be sold loose by weight or volume (e.g. 2.5 kg of rice).
 *
 * Safe for existing data:
 *  - Every new `unit` column defaults to 'pcs', so all existing products, sales,
 *    purchase-order items and stock adjustments keep meaning exactly what they meant.
 *  - Quantity columns are only widened from whole numbers to DECIMAL(15,3), which holds
 *    every existing integer value unchanged (5 becomes 5.000). Signedness, nullability
 *    and defaults are restated so nothing else about the columns changes.
 *
 * Back up the production database before running this, as with any schema change.
 */
return new class extends Migration
{
    /**
     * SQLite changes a column by rebuilding the table, which fails while foreign keys point
     * at it (sales -> products). Foreign-key checks can only be switched off outside a
     * transaction, so this migration runs without one. MySQL alters columns in place.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => $this->widen());
    }

    private function widen(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('unit', 10)->default('pcs')->after('variant_label');
            $table->decimal('purchased_packets', 15, 3)->unsigned()->change();
        });

        Schema::table('sales', function (Blueprint $table) {
            // Snapshot of the product's unit at the time of sale, like packet_size and rate.
            $table->string('unit', 10)->default('pcs')->after('qty');
            $table->decimal('qty', 15, 3)->unsigned()->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('unit', 10)->default('pcs')->after('quantity');
            $table->decimal('quantity', 15, 3)->change();
        });

        Schema::table('stock_adjustments', function (Blueprint $table) {
            $table->string('unit', 10)->default('pcs')->after('quantity');
            $table->decimal('quantity', 15, 3)->change();
        });
    }

    /**
     * Only safe to run while no fractional quantities exist yet; otherwise they would be
     * truncated. The check below refuses to roll back instead of silently losing data.
     */
    public function down(): void
    {
        foreach ([
            'products' => 'purchased_packets',
            'sales' => 'qty',
            'order_items' => 'quantity',
            'stock_adjustments' => 'quantity',
        ] as $tableName => $column) {
            $hasFractions = \Illuminate\Support\Facades\DB::table($tableName)
                ->whereRaw("ROUND({$column}, 0) <> {$column}")
                ->exists();

            if ($hasFractions) {
                throw new RuntimeException(
                    "Cannot roll back: {$tableName}.{$column} has fractional quantities that would be lost."
                );
            }
        }

        Schema::withoutForeignKeyConstraints(fn () => $this->narrow());
    }

    private function narrow(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('purchased_packets')->change();
            $table->dropColumn('unit');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedInteger('qty')->change();
            $table->dropColumn('unit');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->integer('quantity')->change();
            $table->dropColumn('unit');
        });

        Schema::table('stock_adjustments', function (Blueprint $table) {
            $table->integer('quantity')->change();
            $table->dropColumn('unit');
        });
    }
};
