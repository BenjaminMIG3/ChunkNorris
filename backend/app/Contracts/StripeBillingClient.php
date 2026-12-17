<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Models\UserBillingProfile;

interface StripeBillingClient
{
    public function isConfigured(): bool;

    public function ensureCustomer(User $user, UserBillingProfile $profile): string;

    /**
     * @return array{id: string, url: string}
     */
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
    ): array;

    /**
     * @return object{id: string, type: string, data: object}
     */
    public function constructWebhookEvent(string $payload, string $signatureHeader): object;

    /**
     * @return array{id: string, payment_status: string, payment_intent: ?string}
     */
    public function retrieveCheckoutSession(string $sessionId): array;

    public function expireCheckoutSession(string $sessionId): void;
}
