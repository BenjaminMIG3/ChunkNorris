<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Contracts\StripeBillingClient;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class CancelStripeCheckout
{
    public function __construct(
        private readonly StripeBillingClient $stripe,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{payment_id: int, purchase_id: int, status: string}
     */
    public function handle(User $user, Payment $payment, ?Request $request = null): array
    {
        if ($payment->provider !== 'stripe') {
            throw new HttpException(422, 'Paiement non annulable.');
        }

        $purchase = Purchase::query()->whereKey($payment->purchase_id)->firstOrFail();
        if ($purchase->user_id !== $user->id) {
            throw new HttpException(403, 'Accès refusé.');
        }

        if ($payment->status !== 'pending' || $purchase->status !== 'pending') {
            throw new HttpException(422, 'Seul un paiement en attente peut être annulé.');
        }

        $sessionId = $payment->provider_session_id;
        if (is_string($sessionId) && $sessionId !== '') {
            try {
                $this->stripe->expireCheckoutSession($sessionId);
            } catch (Throwable $e) {
                // Session déjà expirée / payée côté Stripe : on aligne quand même le pending local
                Log::info('Stripe expire session ignored', [
                    'session_id' => $sessionId,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        DB::transaction(function () use ($payment): void {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                return;
            }

            $locked->forceFill([
                'status' => 'failed',
                'failure_code' => 'user_cancelled',
            ])->save();

            Purchase::query()
                ->whereKey($locked->purchase_id)
                ->where('status', 'pending')
                ->update(['status' => 'failed']);
        });

        $fresh = $payment->fresh();
        $this->auditLogger->record($user, 'credits.checkout_cancelled', $request, [
            'payment_id' => $fresh?->id,
            'purchase_id' => $fresh?->purchase_id,
        ]);

        return [
            'payment_id' => (int) $fresh?->id,
            'purchase_id' => (int) $fresh?->purchase_id,
            'status' => (string) $fresh?->status,
        ];
    }
}
