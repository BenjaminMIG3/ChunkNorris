<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('tax_regime_id')->constrained('tax_regimes')->restrictOnDelete();
            $table->unsignedInteger('credits_granted');
            $table->char('currency', 3);
            $table->unsignedInteger('amount_ht_cents');
            $table->unsignedInteger('vat_amount_cents');
            $table->unsignedInteger('amount_ttc_cents');
            $table->string('status', 32)->default('pending');
            $table->timestamp('subscription_ends_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
