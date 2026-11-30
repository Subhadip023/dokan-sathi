<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Products can be deactivated instead of deleted. Every existing product stays active.
 * 2. Deleting a product no longer deletes its stock adjustments. Those rows feed the P&L
 *    "damaged stock loss", so removing them silently changed past profit. The foreign key
 *    now refuses the delete; the app only deletes products that have no history.
 *
 * Nothing existing is modified: one column is added and one foreign key's delete rule changes.
 */
return new class extends Migration
{
    // SQLite rebuilds the table to change a foreign key; see the units migration for why
    // this needs foreign-key checks off, which only works outside a transaction.
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // No extra index: dokan_id is already indexed and is_active has two values. (A
            // composite index would also be adopted by MySQL for the dokan_id foreign key,
            // which then blocks rolling this migration back.)
            $table->boolean('is_active')->default(true)->after('unit');
        });

        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('stock_adjustments', function (Blueprint $table) {
                $table->dropForeign(['product_id']);
                $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            });
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            Schema::table('stock_adjustments', function (Blueprint $table) {
                $table->dropForeign(['product_id']);
                $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            });
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
