<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

final class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function record(?User $user, string $action, ?Request $request = null, ?array $meta = null): void
    {
        AuditLog::query()->create([
            'user_id' => $user?->id,
            'action' => $action,
            'ip_address' => $request?->ip(),
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
