<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Contracts\StripeBillingClient;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Repli UX si le webhook Stripe n’arrive pas : vérifie la session chez Stripe
 * et crédite + facture si payment_status=paid.
 */
final class ConfirmStripeCheckout
{
    public function __construct(
        private readonly StripeBillingClient $stripe,
        private readonly FulfillCapturedPurchase $fulfillCaptured,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{
     *   status: string,
     *   payment_id: int,
     *   purchase_id: int,
     *   credit_balance: int,
     *   invoice: array{id: int, number: string, amount_ttc_cents: int}|null
     * }
     */
    public function handle(User $user, Payment $payment, ?Request $request = null): array
    {
        $payment->loadMissing('purchase');
        $purchase = $payment->purchase;
        if (! $purchase instanceof Purchase || $purchase->user_id !== $user->id) {
            throw new HttpException(403, 'Accès refusé.');
        }

        if ($payment->provider !== 'stripe') {
            throw new HttpException(422, 'Paiement non Stripe.');
        }

        if ($payment->status === 'captured') {
            return $this->response(
                $user->fresh(),
                $payment,
                $purchase,
                Invoice::query()->where('payment_id', $payment->id)->first(),
            );
        }

        if ($payment->status !== 'pending') {
            throw new HttpException(422, 'Paiement non confirmable.');
        }

        $sessionId = is_string($payment->provider_session_id) ? $payment->provider_session_id : '';
        if ($sessionId === '' || ! $this->stripe->isConfigured()) {
            throw new HttpException(422, 'Session Stripe introuvable.');
        }

        $session = $this->stripe->retrieveCheckoutSession($sessionId);
        $paymentStatus = (string) ($session['payment_status'] ?? '');

        if ($paymentStatus !== 'paid') {
            return $this->response($user, $payment, $purchase, null);
        }

        $providerPaymentId = $session['payment_intent'] ?? null;
        if (is_string($providerPaymentId) && $providerPaymentId !== '') {
            $payment->forceFill(['provider_payment_id' => $providerPaymentId])->save();
        }

        $result = $this->fulfillCaptured->handle($payment->fresh());
        if ($result === null) {
            $payment = $payment->fresh();
            $purchase = $purchase->fresh();

            return $this->response(
                $user->fresh(),
                $payment,
                $purchase,
                Invoice::query()->where('payment_id', $payment->id)->first(),
            );
        }

        $this->auditLogger->record($user, 'credits.purchase_stripe', $request, [
            'purchase_id' => $result['purchase']->id,
            'payment_id' => $result['payment']->id,
            'invoice_id' => $result['invoice']->id,
            'product_id' => $result['purchase']->product_id,
            'source' => 'confirm',
        ]);

        return $this->response($user->fresh(), $result['payment'], $result['purchase'], $result['invoice']);
    }

    /**
     * @return array{
     *   status: string,
     *   payment_id: int,
     *   purchase_id: int,
     *   credit_balance: int,
     *   invoice: array{id: int, number: string, amount_ttc_cents: int}|null
     * }
     */
    private function response(User $user, Payment $payment, Purchase $purchase, ?Invoice $invoice): array
    {
        return [
            'status' => (string) $payment->status,
            'payment_id' => $payment->id,
            'purchase_id' => $purchase->id,
            'credit_balance' => (int) $user->credit_balance,
            'invoice' => $invoice === null ? null : [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'amount_ttc_cents' => $invoice->amount_ttc_cents,
            ],
        ];
    }
}
