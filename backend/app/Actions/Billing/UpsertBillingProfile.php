<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\User;
use App\Models\UserBillingProfile;

final class UpsertBillingProfile
{
    /**
     * @param  array{
     *     legal_name: string,
     *     email: string,
     *     address_line?: string|null,
     *     city?: string|null,
     *     postal_code?: string|null,
     *     country: string,
     *     vat_number?: string|null
     * }  $data
     */
    public function handle(User $user, array $data): UserBillingProfile
    {
        $payload = [
            'legal_name' => $data['legal_name'],
            'email' => $data['email'],
            'address_line' => $data['address_line'] ?? null,
            'city' => $data['city'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'country' => strtoupper($data['country']),
            'vat_number' => $data['vat_number'] ?? null,
        ];

        /** @var UserBillingProfile $profile */
        $profile = UserBillingProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            $payload,
        );

        return $profile;
    }
}
