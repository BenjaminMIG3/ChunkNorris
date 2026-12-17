<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Billing\UpsertBillingProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\UpdateBillingProfileRequest;
use App\Http\Resources\BillingProfileResource;
use App\Models\User;
use App\Models\UserBillingProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class BillingProfileController extends Controller
{
    public function show(Request $request): BillingProfileResource
    {
        /** @var User $user */
        $user = $request->user();

        $profile = UserBillingProfile::query()->firstOrNew(
            ['user_id' => $user->id],
            [
                'legal_name' => $user->name,
                'email' => $user->email,
                'country' => 'FR',
            ],
        );

        return new BillingProfileResource($profile);
    }

    public function update(
        UpdateBillingProfileRequest $request,
        UpsertBillingProfile $upsert,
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

        return (new BillingProfileResource($upsert->handle($user, $data)))
            ->response()
            ->setStatusCode(200);
    }
}
