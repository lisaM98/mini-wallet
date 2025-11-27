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
    Schema::create('exchange_rates', function (Blueprint $table) {
        $table->id();
        $table->string('base', 3); // e.g., USD
        $table->string('target', 3); // e.g., INR
        $table->decimal('rate', 30, 12);
        $table->timestamp('updated_at')->nullable();
    });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
