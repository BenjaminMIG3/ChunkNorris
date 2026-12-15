<?php

declare(strict_types=1);

namespace App\Services\Stripe;

use App\Contracts\StripeBillingClient;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Models\UserBillingProfile;
use RuntimeException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;
use UnexpectedValueException;

final class StripeSdkBillingClient implements StripeBillingClient
{
    private ?StripeClient $client = null;

    public function isConfigured(): bool
    {
        $secret = (string) config('chunknorris.stripe.secret', '');

        return $secret !== '';
    }

    public function ensureCustomer(User $user, UserBillingProfile $profile): string
    {
        if (is_string($profile->stripe_customer_id) && $profile->stripe_customer_id !== '') {
            return $profile->stripe_customer_id;
        }

        $customer = $this->client()->customers->create([
            'email' => $profile->email ?: $user->email,
            'name' => $profile->legal_name ?: $user->name,
            'metadata' => [
                'user_id' => (string) $user->id,
            ],
        ]);

        $profile->forceFill(['stripe_customer_id' => $customer->id])->save();

        return $customer->id;
    }

    public function createCheckoutSession(
        User $user,
        Product $product,
        Purchase $purchase,
        int $paymentId,
        int $amountTtcCents,
        string $currency,
        string $customerId,
        string $successUrl,
        string $cancelUrl,
    ): array {
        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'customer' => $customerId,
            'client_reference_id' => (string) $user->id,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($currency),
                    'unit_amount' => $amountTtcCents,
                    'product_data' => array_filter([
                        'name' => $product->name,
                        'description' => is_string($product->description) && $product->description !== ''
                            ? $product->description
                            : null,
                    ]),
                ],
            ]],
            'metadata' => [
                'user_id' => (string) $user->id,
                'purchase_id' => (string) $purchase->id,
                'payment_id' => (string) $paymentId,
                'product_id' => (string) $product->id,
            ],
            'payment_intent_data' => [
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'purchase_id' => (string) $purchase->id,
                    'payment_id' => (string) $paymentId,
                    'product_id' => (string) $product->id,
                ],
            ],
        ]);

        $url = $session->url;
        if (! is_string($url) || $url === '') {
            throw new RuntimeException('Stripe Checkout session URL missing.');
        }

        return [
            'id' => $session->id,
            'url' => $url,
        ];
    }

    public function constructWebhookEvent(string $payload, string $signatureHeader): object
    {
        $secret = (string) config('chunknorris.stripe.webhook_secret', '');
        if ($secret === '') {
            throw new RuntimeException('Stripe webhook secret missing.');
        }

        try {
            return Webhook::constructEvent($payload, $signatureHeader, $secret);
        } catch (UnexpectedValueException|SignatureVerificationException $e) {
            throw new RuntimeException('Invalid Stripe webhook signature.', 0, $e);
        }
    }

    public function retrieveCheckoutSession(string $sessionId): array
    {
        $session = $this->client()->checkout->sessions->retrieve($sessionId);
        $intent = $session->payment_intent ?? null;

        return [
            'id' => (string) $session->id,
            'payment_status' => (string) ($session->payment_status ?? ''),
            'payment_intent' => is_string($intent) ? $intent : null,
        ];
    }

    public function expireCheckoutSession(string $sessionId): void
    {
        $this->client()->checkout->sessions->expire($sessionId);
    }

    private function client(): StripeClient
    {
        if ($this->client instanceof StripeClient) {
            return $this->client;
        }

        if (! $this->isConfigured()) {
            throw new RuntimeException('Stripe is not configured.');
        }

        $this->client = new StripeClient((string) config('chunknorris.stripe.secret'));

        return $this->client;
    }
}
