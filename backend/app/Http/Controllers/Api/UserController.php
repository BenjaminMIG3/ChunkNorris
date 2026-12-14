<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Auth\ChangeUserPassword;
use App\Actions\Auth\UpdateUserProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UserController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(UpdateProfileRequest $request, UpdateUserProfile $updateUserProfile): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        $updated = $updateUserProfile->handle(
            $user,
            $request->safe()->only(['name', 'email']),
        );

        return new UserResource($updated);
    }

    public function updatePassword(ChangePasswordRequest $request, ChangeUserPassword $changeUserPassword): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $changeUserPassword->handle(
            $user,
            $request->string('current_password')->toString(),
            $request->string('password')->toString(),
        );

        return response()->json([
            'message' => 'Mot de passe mis à jour.',
        ]);
    }
}
