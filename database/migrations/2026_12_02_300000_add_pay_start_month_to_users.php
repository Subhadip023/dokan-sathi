<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Pay from" month: unpaid salary/commission is carried forward from this month onwards.
 * Without it, a monthly salary would be owed for every month since the account was created.
 * Staff who already have pay set up start from the current month.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('pay_start_month', 7)->nullable()->after('commission_rate'); // "2026-12"
        });

        DB::table('users')
            ->where(fn ($q) => $q->where('salary_type', '!=', 'none')->orWhere('commission_type', '!=', 'none'))
            ->update(['pay_start_month' => now()->format('Y-m')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('pay_start_month');
        });
    }
};
