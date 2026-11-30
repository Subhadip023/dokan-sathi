<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets invoices show the list price and the customer's discount separately
 * (e.g. ₹120 list, "Wholesale discount (10%)" −₹12) instead of only the lower rate.
 *
 * Both columns are nullable and only filled for new sales. Existing sales keep NULL and their
 * invoices print exactly as before. `rate` stays the price actually charged, so totals,
 * profit and reports are unaffected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // Product's selling price at the time of sale (snapshot, like rate and cost_rate).
            $table->decimal('list_rate', 10, 2)->nullable()->after('rate');
            // Why rate is below list_rate, e.g. "Wholesale discount (10%)". Snapshot so renaming
            // a customer group later doesn't rewrite old invoices.
            $table->string('price_discount_label', 100)->nullable()->after('list_rate');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['list_rate', 'price_discount_label']);
        });
    }
};
