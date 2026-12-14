<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('user')->after('password');
            $table->timestamp('disabled_at')->nullable()->after('role');
            $table->unsignedInteger('credit_balance')->default(0)->after('disabled_at');

            $table->index('role');
            $table->index('disabled_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropIndex(['disabled_at']);
            $table->dropColumn(['role', 'disabled_at', 'credit_balance']);
        });
    }
};
