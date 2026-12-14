<?php

declare(strict_types=1);

namespace App\Services\Stripe;

use App\Contracts\StripeBillingClient;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Models\UserBillingProfile;
use RuntimeException;
use stdClass;

final class FakeStripeBillingClient implements StripeBillingClient
{
    public bool $configured = true;

    public string $nextSessionId = 'cs_test_fake';

    public string $nextCheckoutUrl = 'https://checkout.stripe.test/pay/cs_test_fake';

    public string $nextCustomerId = 'cus_test_fake';

    /** @var list<object> */
    public array $webhookQueue = [];

    public bool $rejectWebhookSignature = false;

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function ensureCustomer(User $user, UserBillingProfile $profile): string
    {
        if (is_string($profile->stripe_customer_id) && $profile->stripe_customer_id !== '') {
            return $profile->stripe_customer_id;
        }

        $profile->forceFill(['stripe_customer_id' => $this->nextCustomerId])->save();

        return $this->nextCustomerId;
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
        return [
            'id' => $this->nextSessionId,
            'url' => $this->nextCheckoutUrl,
        ];
    }

    public function constructWebhookEvent(string $payload, string $signatureHeader): object
    {
        if ($this->rejectWebhookSignature) {
            throw new RuntimeException('Invalid Stripe webhook signature.');
        }

        if ($this->webhookQueue === []) {
            throw new RuntimeException('No fake webhook event queued.');
        }

        return array_shift($this->webhookQueue);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    public function queueCheckoutCompleted(array $session, string $eventId = 'evt_test_1'): void
    {
        $event = new stdClass;
        $event->id = $eventId;
        $event->type = 'checkout.session.completed';
        $event->data = new stdClass;
        $event->data->object = (object) $session;
        $this->webhookQueue[] = $event;
    }

    /**
     * @param  array<string, mixed>  $session
     */
    public function queueCheckoutExpired(array $session, string $eventId = 'evt_test_expired'): void
    {
        $event = new stdClass;
        $event->id = $eventId;
        $event->type = 'checkout.session.expired';
        $event->data = new stdClass;
        $event->data->object = (object) $session;
        $this->webhookQueue[] = $event;
    }
}
