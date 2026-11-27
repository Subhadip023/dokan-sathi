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
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dokan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('type', ['damage', 'expired', 'shop_use', 'lost', 'return_restock']);
            $table->integer('quantity');
            $table->unsignedInteger('packet_size')->default(1);
            $table->decimal('cost_rate', 10, 2)->default(0);
            $table->decimal('selling_rate', 10, 2)->default(0);
            $table->decimal('total_cost', 12, 2)->default(0);
            $table->date('adjustment_date');
            $table->text('note')->nullable();
            $table->foreignId('overhead_cost_id')->nullable()->constrained('overhead_costs')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
