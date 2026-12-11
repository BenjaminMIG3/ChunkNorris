<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_regimes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('label');
            $table->char('country_code', 2);
            $table->string('category', 32);
            $table->unsignedInteger('rate_bps')->default(0);
            $table->string('untdid_5305', 8)->nullable();
            $table->text('legal_notice');
            $table->boolean('is_active')->default(true);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'country_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_regimes');
    }
};
