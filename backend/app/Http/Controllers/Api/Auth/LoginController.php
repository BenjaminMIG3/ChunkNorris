<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Auth\LoginUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;

final class LoginController extends Controller
{
    public function __invoke(LoginRequest $request, LoginUser $loginUser, AuditLogger $auditLogger): JsonResponse
    {
        $result = $loginUser->handle(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        );

        $auditLogger->record($result['user'], 'auth.login', $request);

        return response()->json([
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'user' => new UserResource($result['user']),
        ]);
    }
}
