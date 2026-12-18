<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Company\UpsertCompany;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\UpdateCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CompanyController extends Controller
{
    public function show(Request $request): CompanyResource
    {
        /** @var User $user */
        $user = $request->user();

        $company = $user->company()->first()
            ?? Company::query()->first()
            ?? new Company(['country' => 'FR']);

        return new CompanyResource($company);
    }

    public function update(
        UpdateCompanyRequest $request,
        UpsertCompany $upsert,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        /** @var array{
         *     legal_name: string,
         *     email: string,
         *     address_line?: string|null,
         *     city?: string|null,
         *     postal_code?: string|null,
         *     country: string,
         *     vat_number?: string|null
         * } $data */
        $data = $request->safe()->only([
            'legal_name',
            'email',
            'address_line',
            'city',
            'postal_code',
            'country',
            'vat_number',
        ]);

        return (new CompanyResource($upsert->handle($user, $data)))
            ->response()
            ->setStatusCode(200);
    }
}
