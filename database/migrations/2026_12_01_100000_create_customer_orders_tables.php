<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer orders (bookings): a customer asks for items now and you deliver later.
 * Booking does not touch stock. Delivering turns the order into a normal sale invoice.
 *
 * Supplier purchase orders stay in the existing `orders` table, untouched.
 * The only change to an existing table is a nullable `sales.customer_order_id`
 * linking a delivered order to its invoice; existing sales keep NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dokan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('coustomers');
            $table->string('order_number', 30);
            $table->date('order_date');
            $table->date('delivery_date')->nullable(); // promised date
            $table->string('status', 20)->default('pending'); // pending, delivered, cancelled
            $table->decimal('advance_paid', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['dokan_id', 'order_number']);
            $table->index(['dokan_id', 'status']);
        });

        Schema::create('customer_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_order_id')->constrained()->cascadeOnDelete();
            // Restrict: a product on a booking can't be deleted (deactivate it instead).
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty', 15, 3);
            $table->string('unit', 10)->default('pcs');
            $table->decimal('rate', 10, 2); // agreed price per packet / per unit
            $table->decimal('discount', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('customer_order_id')->nullable()->after('customer_id')
                ->constrained('customer_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_order_id');
        });
        Schema::dropIfExists('customer_order_items');
        Schema::dropIfExists('customer_orders');
    }
};
