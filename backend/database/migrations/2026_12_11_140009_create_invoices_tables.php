<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_value')->default(0);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->string('number')->unique();
            $table->string('status', 32)->default('issued');
            $table->char('currency', 3);
            $table->unsignedInteger('amount_ht_cents');
            $table->unsignedInteger('vat_amount_cents');
            $table->unsignedInteger('amount_ttc_cents');
            $table->string('payment_method_label');
            $table->string('payment_means_code', 16)->nullable();
            $table->string('payment_terms')->nullable();
            $table->string('profile_id');
            $table->string('pdf_path')->nullable();
            $table->string('xml_path')->nullable();
            $table->string('ubl_path')->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index('issued_at');
        });

        Schema::create('invoice_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->string('legal_name');
            $table->string('email')->nullable();
            $table->string('address_line')->nullable();
            $table->string('city')->nullable();
            $table->string('postal_code', 32)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('company_id', 64)->nullable();
            $table->string('vat_number', 64)->nullable();
            $table->string('legal_form')->nullable();
            $table->string('rcs')->nullable();
            $table->string('share_capital')->nullable();

            $table->unique(['invoice_id', 'role']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('label');
            $table->unsignedInteger('quantity')->default(1);
            $table->string('unit_code', 16)->default('C62');
            $table->unsignedInteger('unit_price_ht_cents');
            $table->string('tax_regime_code');
            $table->string('tax_category', 32);
            $table->unsignedInteger('vat_rate_bps');
            $table->string('tax_untdid_5305', 8)->nullable();
            $table->text('tax_legal_notice')->nullable();
            $table->unsignedInteger('line_ht_cents');
            $table->unsignedInteger('line_vat_cents');
            $table->unsignedInteger('line_ttc_cents');

            $table->unique(['invoice_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoice_parties');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
    }
};
