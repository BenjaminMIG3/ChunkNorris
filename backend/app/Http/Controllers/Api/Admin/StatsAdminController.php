<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsage;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class StatsAdminController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $cost = (float) AiUsage::query()->sum('estimated_cost_cents');

        return response()->json([
            'users_total' => User::query()->count(),
            'users_disabled' => User::query()->whereNotNull('disabled_at')->count(),
            'documents_total' => Document::query()->count(),
            'ai_usage_rows' => AiUsage::query()->count(),
            'ai_estimated_cost_cents' => round($cost, 4),
            'ai_by_operation' => AiUsage::query()
                ->select('operation', DB::raw('count(*) as total'), DB::raw('sum(estimated_cost_cents) as cost_cents'))
                ->groupBy('operation')
                ->get(),
            'audit_recent' => AuditLog::query()->orderByDesc('id')->limit(20)->get(),
        ]);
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
