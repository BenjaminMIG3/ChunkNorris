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

    /** @var list<string> */
    public array $expiredSessions = [];

    public bool $expireThrows = false;

    /** @var array<string, array{id: string, payment_status: string, payment_intent: ?string}> */
    public array $sessions = [];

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

    public function retrieveCheckoutSession(string $sessionId): array
    {
        if (isset($this->sessions[$sessionId])) {
            return $this->sessions[$sessionId];
        }

        return [
            'id' => $sessionId,
            'payment_status' => 'unpaid',
            'payment_intent' => null,
        ];
    }

    public function expireCheckoutSession(string $sessionId): void
    {
        if ($this->expireThrows) {
            throw new RuntimeException('Session already expired.');
        }

        $this->expiredSessions[] = $sessionId;
    }

    public function markSessionPaid(string $sessionId, string $paymentIntent = 'pi_test_confirm'): void
    {
        $this->sessions[$sessionId] = [
            'id' => $sessionId,
            'payment_status' => 'paid',
            'payment_intent' => $paymentIntent,
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     */
    public function queueCheckoutCompleted(array $session, string $eventId = 'evt_test_1'): void
    {
        $this->queueEvent('checkout.session.completed', $session, $eventId);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    public function queueCheckoutExpired(array $session, string $eventId = 'evt_test_expired'): void
    {
        $this->queueEvent('checkout.session.expired', $session, $eventId);
    }

    /**
     * @param  array<string, mixed>  $intent
     */
    public function queuePaymentIntentFailed(array $intent, string $eventId = 'evt_pi_failed'): void
    {
        $this->queueEvent('payment_intent.payment_failed', $intent, $eventId);
    }

    /**
     * @param  array<string, mixed>  $charge
     */
    public function queueChargeRefunded(array $charge, string $eventId = 'evt_refund'): void
    {
        $this->queueEvent('charge.refunded', $charge, $eventId);
    }

    /**
     * @param  array<string, mixed>  $dispute
     */
    public function queueDisputeCreated(array $dispute, string $eventId = 'evt_dispute'): void
    {
        $this->queueEvent('charge.dispute.created', $dispute, $eventId);
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function queueEvent(string $type, array $object, string $eventId): void
    {
        $event = new stdClass;
        $event->id = $eventId;
        $event->type = $type;
        $event->data = new stdClass;
        $event->data->object = $this->toObject($object);
        $this->webhookQueue[] = $event;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function toObject(array $data): object
    {
        $out = new stdClass;
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $out->{$key} = $this->toObject($value);
            } else {
                $out->{$key} = $value;
            }
        }

        return $out;
    }
}
