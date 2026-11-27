<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A family groups the sizes/variants of one item (e.g. "Maggi Noodles" -> 70g, 140g, 280g).
        // Each size stays a normal product with its own stock and prices, so sales, orders and
        // stock adjustments keep pointing at products.
        Schema::create('product_families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dokan_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->unique(['dokan_id', 'name']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('product_family_id')->nullable()->after('dokan_id')
                ->constrained('product_families')->nullOnDelete();
            $table->string('variant_label', 50)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_family_id');
            $table->dropColumn('variant_label');
        });

        Schema::dropIfExists('product_families');
    }
};
