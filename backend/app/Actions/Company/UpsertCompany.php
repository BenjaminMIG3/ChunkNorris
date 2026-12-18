<?php

declare(strict_types=1);

namespace App\Actions\Company;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpsertCompany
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
    public function handle(User $user, array $data): Company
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

        return DB::transaction(function () use ($user, $payload): Company {
            $company = $user->company()->first() ?? Company::query()->first();

            if ($company instanceof Company) {
                $company->update($payload);
            } else {
                $company = Company::query()->create($payload);
            }

            if ($user->company_id !== $company->id) {
                $user->forceFill(['company_id' => $company->id])->save();
            }

            return $company;
        });
    }
}
