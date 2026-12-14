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
        private readonly ReverseCapturedPurchase $reverseCaptured,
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

        $object = $event->data->object ?? null;
        if (! is_object($object)) {
            return;
        }

        match ($eventType) {
            'checkout.session.completed' => $this->onCheckoutCompleted($eventId, $object),
            'checkout.session.expired' => $this->onCheckoutExpired($eventId, $object),
            'payment_intent.payment_failed' => $this->onPaymentIntentFailed($eventId, $object),
            'charge.refunded' => $this->onChargeRefunded($eventId, $object),
            'charge.dispute.created' => $this->onDisputeCreated($eventId, $object),
            default => null,
        };
    }

    private function onCheckoutCompleted(string $eventId, object $session): void
    {
        $sessionId = isset($session->id) ? (string) $session->id : '';
        if ($sessionId === '') {
            return;
        }

        $paymentStatus = isset($session->payment_status) ? (string) $session->payment_status : '';
        if ($paymentStatus !== 'paid') {
            Log::info('Stripe checkout completed without paid status', [
                'event_id' => $eventId,
                'session_id' => $sessionId,
                'payment_status' => $paymentStatus,
            ]);

            return;
        }

        $payment = $this->findPaymentBySession($session, $sessionId);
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

        $this->linkWebhookPayment($eventId, $payment->id, $providerPaymentId);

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

    private function onCheckoutExpired(string $eventId, object $session): void
    {
        $sessionId = isset($session->id) ? (string) $session->id : '';
        if ($sessionId === '') {
            return;
        }

        $payment = Payment::query()
            ->where('provider', 'stripe')
            ->where('provider_session_id', $sessionId)
            ->first();

        if ($payment === null) {
            return;
        }

        $this->markPendingFailed($eventId, $payment, 'checkout_expired');
    }

    private function onPaymentIntentFailed(string $eventId, object $intent): void
    {
        $payment = $this->findPaymentByIntent($intent);
        if ($payment === null) {
            Log::warning('Stripe payment_intent.payment_failed unmatched', [
                'event_id' => $eventId,
                'intent_id' => $intent->id ?? null,
            ]);

            return;
        }

        $code = 'payment_failed';
        if (isset($intent->last_payment_error) && is_object($intent->last_payment_error)) {
            $errCode = $intent->last_payment_error->code ?? null;
            if (is_string($errCode) && $errCode !== '') {
                $code = $errCode;
            }
        }

        $intentId = isset($intent->id) && is_string($intent->id) ? $intent->id : null;
        $this->markPendingFailed($eventId, $payment, $code, $intentId);
    }

    private function onChargeRefunded(string $eventId, object $charge): void
    {
        $payment = $this->findPaymentByCharge($charge);
        if ($payment === null) {
            Log::warning('Stripe charge.refunded unmatched', ['event_id' => $eventId]);

            return;
        }

        $this->linkWebhookPayment($eventId, $payment->id);

        try {
            $result = $this->reverseCaptured->handle($payment, 'refund');
        } catch (RuntimeException $e) {
            Log::info('Stripe refund skipped', [
                'event_id' => $eventId,
                'payment_id' => $payment->id,
                'message' => $e->getMessage(),
            ]);

            return;
        }

        if ($result === null) {
            return;
        }

        $user = User::query()->find($result['purchase']->user_id);
        $this->auditLogger->record($user, 'credits.refund_stripe', null, [
            'purchase_id' => $result['purchase']->id,
            'payment_id' => $result['payment']->id,
            'invoice_id' => $result['invoice']->id,
            'credits_reversed' => $result['credits_reversed'],
            'event_id' => $eventId,
        ]);
    }

    private function onDisputeCreated(string $eventId, object $dispute): void
    {
        $charge = $dispute->charge ?? null;
        $payment = null;

        if (is_string($charge) && $charge !== '') {
            $payment = Payment::query()
                ->where('provider', 'stripe')
                ->where('provider_payment_id', $charge)
                ->first();
        }

        if ($payment === null && is_object($charge)) {
            $payment = $this->findPaymentByCharge($charge);
        }

        // Dispute object often embeds payment_intent
        if ($payment === null && isset($dispute->payment_intent) && is_string($dispute->payment_intent)) {
            $payment = Payment::query()
                ->where('provider', 'stripe')
                ->where('provider_payment_id', $dispute->payment_intent)
                ->first();
        }

        if ($payment === null) {
            Log::warning('Stripe dispute unmatched', ['event_id' => $eventId]);

            return;
        }

        $this->linkWebhookPayment($eventId, $payment->id);

        try {
            $result = $this->reverseCaptured->handle($payment, 'chargeback');
        } catch (RuntimeException $e) {
            Log::info('Stripe chargeback skipped', [
                'event_id' => $eventId,
                'payment_id' => $payment->id,
                'message' => $e->getMessage(),
            ]);

            return;
        }

        if ($result === null) {
            return;
        }

        $user = User::query()->find($result['purchase']->user_id);
        $this->auditLogger->record($user, 'credits.chargeback_stripe', null, [
            'purchase_id' => $result['purchase']->id,
            'payment_id' => $result['payment']->id,
            'invoice_id' => $result['invoice']->id,
            'credits_reversed' => $result['credits_reversed'],
            'event_id' => $eventId,
        ]);
    }

    private function markPendingFailed(
        string $eventId,
        Payment $payment,
        string $failureCode,
        ?string $providerPaymentId = null,
    ): void {
        DB::transaction(function () use ($payment, $eventId, $failureCode, $providerPaymentId): void {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                PaymentWebhookEvent::query()
                    ->where('event_id', $eventId)
                    ->update(['payment_id' => $locked->id]);

                return;
            }

            $updates = [
                'status' => 'failed',
                'failure_code' => $failureCode,
            ];
            if ($providerPaymentId !== null && $providerPaymentId !== '') {
                $updates['provider_payment_id'] = $providerPaymentId;
            }

            $locked->forceFill($updates)->save();

            Purchase::query()
                ->whereKey($locked->purchase_id)
                ->where('status', 'pending')
                ->update(['status' => 'failed']);

            PaymentWebhookEvent::query()
                ->where('event_id', $eventId)
                ->update(['payment_id' => $locked->id]);
        });
    }

    private function linkWebhookPayment(string $eventId, int $paymentId, ?string $providerPaymentId = null): void
    {
        DB::transaction(function () use ($eventId, $paymentId, $providerPaymentId): void {
            if ($providerPaymentId !== null && $providerPaymentId !== '') {
                Payment::query()->whereKey($paymentId)->update([
                    'provider_payment_id' => $providerPaymentId,
                ]);
            }

            PaymentWebhookEvent::query()
                ->where('event_id', $eventId)
                ->update(['payment_id' => $paymentId]);
        });
    }

    private function findPaymentBySession(object $session, string $sessionId): ?Payment
    {
        $bySession = Payment::query()
            ->where('provider', 'stripe')
            ->where('provider_session_id', $sessionId)
            ->first();

        if ($bySession !== null) {
            return $bySession;
        }

        return $this->findByMetadataPaymentId($session);
    }

    private function findPaymentByIntent(object $intent): ?Payment
    {
        $intentId = isset($intent->id) ? (string) $intent->id : '';
        if ($intentId !== '') {
            $byPi = Payment::query()
                ->where('provider', 'stripe')
                ->where('provider_payment_id', $intentId)
                ->first();
            if ($byPi !== null) {
                return $byPi;
            }
        }

        return $this->findByMetadataPaymentId($intent);
    }

    private function findPaymentByCharge(object $charge): ?Payment
    {
        if (isset($charge->payment_intent) && is_string($charge->payment_intent) && $charge->payment_intent !== '') {
            $byPi = Payment::query()
                ->where('provider', 'stripe')
                ->where('provider_payment_id', $charge->payment_intent)
                ->first();
            if ($byPi !== null) {
                return $byPi;
            }
        }

        $chargeId = isset($charge->id) ? (string) $charge->id : '';
        if ($chargeId !== '') {
            $byCharge = Payment::query()
                ->where('provider', 'stripe')
                ->where('provider_payment_id', $chargeId)
                ->first();
            if ($byCharge !== null) {
                return $byCharge;
            }
        }

        return $this->findByMetadataPaymentId($charge);
    }

    private function findByMetadataPaymentId(object $object): ?Payment
    {
        $paymentId = null;
        if (isset($object->metadata) && is_object($object->metadata) && isset($object->metadata->payment_id)) {
            $paymentId = (int) $object->metadata->payment_id;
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
