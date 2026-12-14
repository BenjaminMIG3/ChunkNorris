<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Credits\CreditLedger;
use Illuminate\Auth\Events\Registered;

final class RegisterUser
{
    public function __construct(private readonly CreditLedger $creditLedger) {}

    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function handle(array $data): User
    {
        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => UserRole::User,
            'credit_balance' => 0,
        ]);

        $bonus = (int) config('chunknorris.signup_bonus_credits', 20);
        if ($bonus > 0) {
            $this->creditLedger->apply($user, $bonus, 'signup_bonus');
        }

        event(new Registered($user));

        return $user->refresh();
    }
}
