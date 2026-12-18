<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Http\Resources\UserResource;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class UserAdminController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->ensureAdmin($request);

        $users = User::query()->orderByDesc('id')->paginate(30);

        return UserResource::collection($users);
    }

    public function updateRole(
        UpdateUserRoleRequest $request,
        User $user,
        AuditLogger $auditLogger,
    ): JsonResponse {
        /** @var User $admin */
        $admin = $request->user();
        if ($admin->id === $user->id) {
            throw new HttpException(422, 'Impossible de modifier votre propre rôle.');
        }

        $role = UserRole::from((string) $request->validated('role'));
        $user->role = $role;
        $user->save();

        $auditLogger->record($admin, 'admin.user.role_update', $request, [
            'target_user_id' => $user->id,
            'role' => $role->value,
        ]);

        return response()->json([
            'message' => 'Rôle utilisateur mis à jour.',
            'user' => new UserResource($user),
        ]);
    }

    public function disable(Request $request, User $user, AuditLogger $auditLogger): JsonResponse
    {
        $this->ensureAdmin($request);

        /** @var User $admin */
        $admin = $request->user();
        if ($admin->id === $user->id) {
            throw new HttpException(422, 'Impossible de désactiver votre propre compte.');
        }

        $user->disabled_at = now();
        $user->save();
        $user->tokens()->delete();

        $auditLogger->record($admin, 'admin.user.disable', $request, [
            'target_user_id' => $user->id,
        ]);

        return response()->json([
            'message' => 'Utilisateur désactivé.',
            'user' => new UserResource($user),
        ]);
    }

    public function destroy(Request $request, User $user, AuditLogger $auditLogger): Response
    {
        $this->ensureAdmin($request);

        /** @var User $admin */
        $admin = $request->user();
        if ($admin->id === $user->id) {
            throw new HttpException(422, 'Impossible de supprimer votre propre compte.');
        }

        $hasInvoices = Invoice::query()
            ->whereHas('purchase', static fn ($q) => $q->where('user_id', $user->id))
            ->exists();

        if ($hasInvoices) {
            throw new HttpException(422, 'Suppression impossible : l’utilisateur a des factures.');
        }

        $userId = $user->id;
        $user->tokens()->delete();
        $user->delete();

        $auditLogger->record($admin, 'admin.user.delete', $request, [
            'target_user_id' => $userId,
        ]);

        return response()->noContent();
    }

    private function ensureAdmin(Request $request): void
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user === null || ! $user->isAdmin()) {
            throw new HttpException(403, 'Accès administrateur requis.');
        }
    }
}
