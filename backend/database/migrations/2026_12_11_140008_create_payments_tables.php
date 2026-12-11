<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $table->string('provider', 32);
            $table->string('provider_payment_id')->nullable();
            $table->string('provider_session_id')->nullable();
            $table->string('idempotency_key')->unique();
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('amount_ttc_cents');
            $table->char('currency', 3);
            $table->string('failure_code', 64)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['purchase_id', 'status']);
            $table->index('provider_payment_id');
            $table->index('provider_session_id');
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('event_id')->unique();
            $table->string('event_type');
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('processed_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['provider', 'event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payments');
    }
};
