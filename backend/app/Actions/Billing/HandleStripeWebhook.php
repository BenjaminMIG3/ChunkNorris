<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Contracts\StripeBillingClient;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class HandleStripeWebhook
{
    public function __construct(
        private readonly StripeBillingClient $stripe,
        private readonly FulfillCapturedPurchase $fulfillCaptured,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(string $payload, string $signatureHeader): void
    {
        try {
            $event = $this->stripe->constructWebhookEvent($payload, $signatureHeader);
        } catch (RuntimeException) {
            throw new HttpException(400, 'Webhook Stripe invalide.');
        }

        $eventId = (string) ($event->id ?? '');
        $eventType = (string) ($event->type ?? '');
        if ($eventId === '' || $eventType === '') {
            throw new HttpException(400, 'Webhook Stripe invalide.');
        }

        try {
            PaymentWebhookEvent::query()->create([
                'provider' => 'stripe',
                'event_id' => $eventId,
                'event_type' => $eventType,
                'payment_id' => null,
                'processed_at' => now(),
                'created_at' => now(),
            ]);
        } catch (QueryException) {
            return;
        }

        $session = $event->data->object ?? null;
        if (! is_object($session)) {
            return;
        }

        $sessionId = isset($session->id) ? (string) $session->id : '';
        if ($sessionId === '') {
            return;
        }

        match ($eventType) {
            'checkout.session.completed' => $this->onCheckoutCompleted($eventId, $session, $sessionId),
            'checkout.session.expired' => $this->onCheckoutExpired($eventId, $sessionId),
            default => null,
        };
    }

    private function onCheckoutCompleted(string $eventId, object $session, string $sessionId): void
    {
        $paymentStatus = isset($session->payment_status) ? (string) $session->payment_status : '';
        if ($paymentStatus !== 'paid') {
            Log::info('Stripe checkout completed without paid status', [
                'event_id' => $eventId,
                'session_id' => $sessionId,
                'payment_status' => $paymentStatus,
            ]);

            return;
        }

        $payment = $this->findPayment($session, $sessionId);
        if ($payment === null) {
            Log::warning('Stripe checkout payment not found', [
                'event_id' => $eventId,
                'session_id' => $sessionId,
            ]);

            return;
        }

        $providerPaymentId = null;
        if (isset($session->payment_intent) && is_string($session->payment_intent)) {
            $providerPaymentId = $session->payment_intent;
        }

        DB::transaction(function () use ($payment, $providerPaymentId, $eventId): void {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($providerPaymentId !== null) {
                $locked->forceFill(['provider_payment_id' => $providerPaymentId])->save();
            }

            PaymentWebhookEvent::query()
                ->where('event_id', $eventId)
                ->update(['payment_id' => $locked->id]);
        });

        $result = $this->fulfillCaptured->handle($payment->fresh());
        if ($result === null) {
            return;
        }

        $purchase = $result['purchase'];
        $user = User::query()->find($purchase->user_id);
        $this->auditLogger->record($user, 'credits.purchase_stripe', null, [
            'purchase_id' => $purchase->id,
            'payment_id' => $result['payment']->id,
            'invoice_id' => $result['invoice']->id,
            'product_id' => $purchase->product_id,
            'event_id' => $eventId,
        ]);
    }

    private function onCheckoutExpired(string $eventId, string $sessionId): void
    {
        $payment = Payment::query()
            ->where('provider', 'stripe')
            ->where('provider_session_id', $sessionId)
            ->first();

        if ($payment === null) {
            return;
        }

        DB::transaction(function () use ($payment, $eventId): void {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                return;
            }

            $locked->forceFill([
                'status' => 'failed',
                'failure_code' => 'checkout_expired',
            ])->save();

            Purchase::query()
                ->whereKey($locked->purchase_id)
                ->where('status', 'pending')
                ->update(['status' => 'failed']);

            PaymentWebhookEvent::query()
                ->where('event_id', $eventId)
                ->update(['payment_id' => $locked->id]);
        });
    }

    private function findPayment(object $session, string $sessionId): ?Payment
    {
        $bySession = Payment::query()
            ->where('provider', 'stripe')
            ->where('provider_session_id', $sessionId)
            ->first();

        if ($bySession !== null) {
            return $bySession;
        }

        $paymentId = null;
        if (isset($session->metadata) && is_object($session->metadata) && isset($session->metadata->payment_id)) {
            $paymentId = (int) $session->metadata->payment_id;
        }

        if ($paymentId === null || $paymentId < 1) {
            return null;
        }

        return Payment::query()
            ->where('provider', 'stripe')
            ->whereKey($paymentId)
            ->first();
    }
}
