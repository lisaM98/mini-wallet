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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->onDelete('cascade');
            $table->enum('type', ['credit','debit']);
            $table->decimal('amount', 20, 6); // amount in transaction currency
            $table->string('currency', 3); // currency of amount
            $table->decimal('amount_converted', 20, 6)->nullable(); // amount in wallet's base currency
            $table->decimal('balance_after', 20, 6); // balance after transaction in wallet currency
            $table->json('meta')->nullable(); // e.g. from_wallet_id, to_user_id, note
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
