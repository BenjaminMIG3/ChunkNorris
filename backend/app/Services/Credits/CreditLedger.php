<?php

declare(strict_types=1);

namespace App\Services\Credits;

use App\Models\CreditLedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CreditLedger
{
    public function apply(User $user, int $delta, string $reason, ?int $purchaseId = null, ?int $messageId = null): CreditLedgerEntry
    {
        return DB::transaction(function () use ($user, $delta, $reason, $purchaseId, $messageId) {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $balance = $locked->credit_balance + $delta;
            if ($balance < 0) {
                throw new RuntimeException('Solde crédits insuffisant.');
            }

            $locked->credit_balance = $balance;
            $locked->save();

            return CreditLedgerEntry::query()->create([
                'user_id' => $locked->id,
                'delta' => $delta,
                'reason' => $reason,
                'purchase_id' => $purchaseId,
                'message_id' => $messageId,
                'balance_after' => $balance,
                'created_at' => now(),
            ]);
        });
    }
}
