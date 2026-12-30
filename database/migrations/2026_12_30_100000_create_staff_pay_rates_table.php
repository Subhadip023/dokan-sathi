<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pay history: which salary & commission applied from which month, so a raise never changes
 * what was owed for earlier months. The users columns stay the current pay. No backfill:
 * someone without rows has only ever had their current pay (StaffPayService::changePay saves
 * the old pay on the first change).
 *
 * commission_scope: "own" = sales credited to the person, "all" = every sale of the shop
 * (store owner only). Existing owners keep "own" until they change it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('commission_scope', 10)->default('own')->after('commission_rate');
        });

        Schema::create('staff_pay_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('from_month', 7); // "2026-12"
            $table->string('salary_type', 20);
            $table->decimal('salary_amount', 10, 2);
            $table->string('commission_type', 20);
            $table->decimal('commission_rate', 5, 2);
            $table->string('commission_scope', 10);
            $table->timestamps();

            $table->unique(['user_id', 'from_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_pay_rates');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('commission_scope'));
    }
};
