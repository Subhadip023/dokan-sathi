<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff salary & commission.
 *
 * - users: how each staff member is paid. Defaults to "none", so existing staff are unaffected.
 * - sales.sold_by: who recorded the sale, needed for commission. NULL for old sales.
 * - staff_payments: salary / commission / advance / bonus actually paid. Each payment owns an
 *   overhead_costs row so the P&L includes staff cost; deleting that overhead deletes the payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('salary_type', 20)->default('none')->after('role');        // none | monthly | daily
            $table->decimal('salary_amount', 10, 2)->default(0)->after('salary_type'); // per month or per day
            $table->string('commission_type', 20)->default('none')->after('salary_amount'); // none | profit | sales
            $table->decimal('commission_rate', 5, 2)->default(0)->after('commission_type'); // percent
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('sold_by')->nullable()->after('customer_id')->constrained('users')->nullOnDelete();
        });

        Schema::create('staff_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dokan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);           // salary | commission | advance | bonus
            $table->char('period', 7);            // month the payment is for, "2026-12"
            $table->date('payment_date');
            $table->decimal('amount', 10, 2);
            $table->string('note')->nullable();
            $table->foreignId('overhead_cost_id')->nullable()->constrained('overhead_costs')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['dokan_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_payments');

        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sold_by');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['salary_type', 'salary_amount', 'commission_type', 'commission_rate']);
        });
    }
};
