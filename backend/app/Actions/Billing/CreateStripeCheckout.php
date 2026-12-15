<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Contracts\StripeBillingClient;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Models\UserBillingProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CreateStripeCheckout
{
    public function __construct(
        private readonly StripeBillingClient $stripe,
    ) {}

    /**
     * @return array{checkout_url: string, purchase_id: int, payment_id: int, session_id: string}
     */
    public function handle(User $user, Product $product): array
    {
        if (! $this->stripe->isConfigured()) {
            throw new HttpException(503, 'Paiement temporairement indisponible.');
        }

        $vat = (int) round($product->unit_price_ht_cents * 0.20);
        $ttc = $product->unit_price_ht_cents + $vat;

        // Stripe Checkout (EUR) refuse les sessions < 0,50 € TTC.
        if ($ttc < 50) {
            throw new HttpException(
                422,
                'Montant trop faible pour Stripe (minimum 0,50 € TTC). Choisissez un pack ou l’achat simulé.',
            );
        }

        $billing = UserBillingProfile::query()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'legal_name' => $user->name,
                'email' => $user->email,
                'country' => 'FR',
            ],
        );

        $customerId = $this->stripe->ensureCustomer($user, $billing);

        [$purchase, $payment] = DB::transaction(function () use ($user, $product, $vat, $ttc) {
            $purchase = Purchase::query()->create([
                'user_id' => $user->id,
                'product_id' => $product->id,
                'tax_regime_id' => $product->tax_regime_id,
                'credits_granted' => $product->credits,
                'currency' => $product->currency,
                'amount_ht_cents' => $product->unit_price_ht_cents,
                'vat_amount_cents' => $vat,
                'amount_ttc_cents' => $ttc,
                'status' => 'pending',
            ]);

            $payment = Payment::query()->create([
                'purchase_id' => $purchase->id,
                'provider' => 'stripe',
                'idempotency_key' => 'stripe-'.$purchase->id.'-'.Str::uuid()->toString(),
                'status' => 'pending',
                'amount_ttc_cents' => $ttc,
                'currency' => $product->currency,
            ]);

            return [$purchase, $payment];
        });

        $frontend = rtrim((string) (
            config('chunknorris.frontend_url')
            ?: config('app.url')
            ?: 'http://localhost:5173'
        ), '/');
        $successPath = (string) config('chunknorris.stripe.success_path', '/credits?checkout=success');
        $cancelPath = (string) config('chunknorris.stripe.cancel_path', '/credits?checkout=cancel');
        if (! str_starts_with($successPath, '/')) {
            $successPath = '/'.$successPath;
        }
        if (! str_starts_with($cancelPath, '/')) {
            $cancelPath = '/'.$cancelPath;
        }

        try {
            $session = $this->stripe->createCheckoutSession(
                $user,
                $product,
                $purchase,
                $payment->id,
                $ttc,
                $product->currency,
                $customerId,
                $frontend.$successPath,
                $frontend.$cancelPath,
            );
        } catch (ApiErrorException $e) {
            $payment->forceFill([
                'status' => 'failed',
                'failure_code' => $e->getStripeCode() ?: 'stripe_api',
            ])->save();
            $purchase->forceFill(['status' => 'failed'])->save();

            $msg = $e->getStripeCode() === 'amount_too_small'
                ? 'Montant trop faible pour Stripe (minimum 0,50 € TTC). Choisissez un pack.'
                : 'Paiement Stripe impossible pour le moment. Réessayez ou utilisez l’achat simulé.';

            throw new HttpException(422, $msg, $e);
        }

        $payment->forceFill(['provider_session_id' => $session['id']])->save();

        return [
            'checkout_url' => $session['url'],
            'purchase_id' => $purchase->id,
            'payment_id' => $payment->id,
            'session_id' => $session['id'],
        ];
    }
}
