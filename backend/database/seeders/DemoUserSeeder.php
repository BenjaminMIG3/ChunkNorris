<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

final class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'alice@example.com'],
            [
                'name' => 'Alice Martin',
                'password' => 'password',
                'email_verified_at' => now(),
                'role' => UserRole::User,
                'credit_balance' => 100,
                'disabled_at' => null,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'bruno@example.com'],
            [
                'name' => 'Bruno Dupont',
                'password' => 'password',
                'email_verified_at' => now(),
                'role' => UserRole::User,
                'credit_balance' => 50,
                'disabled_at' => null,
            ],
        );
    }
}
