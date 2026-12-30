<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('my_money_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dokan_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('api_key', 100);
            $table->text('api_secret'); // encrypted by the model
            $table->string('business');
            $table->date('starts_on');
            $table->json('accounts');
            // Nothing is sent until both are chosen.
            $table->unsignedBigInteger('cash_account_id')->nullable();
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        // What MyMoney has been sent, so only changes are sent and removed entries are removed there too.
        Schema::create('my_money_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('my_money_connection_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 100);
            $table->date('entry_date');
            $table->string('hash', 40)->nullable();
            $table->timestamps();

            $table->unique(['my_money_connection_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('my_money_entries');
        Schema::dropIfExists('my_money_connections');
    }
};
