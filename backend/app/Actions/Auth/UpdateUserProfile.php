<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;

final class UpdateUserProfile
{
    /**
     * @param  array{name?: string, email?: string}  $data
     */
    public function handle(User $user, array $data): User
    {
        $emailChanged = isset($data['email']) && $data['email'] !== $user->email;

        if (isset($data['name'])) {
            $user->name = $data['name'];
        }

        if ($emailChanged) {
            $user->email = $data['email'];
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return $user->refresh();
    }
}
