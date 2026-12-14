<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Contracts\StripeBillingClient;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use App\Services\Stripe\FakeStripeBillingClient;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class StripeCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private FakeStripeBillingClient $stripe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stripe = new FakeStripeBillingClient;
        $this->app->instance(StripeBillingClient::class, $this->stripe);
    }

    public function test_checkout_returns_session_without_crediting(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $user = User::factory()->create(['credit_balance' => 0]);
        Sanctum::actingAs($user);

        $productId = collect($this->getJson('/api/credits/products')->json('data'))
            ->firstWhere('code', 'PACK_50')['id'];

        $this->postJson('/api/credits/checkout', ['product_id' => $productId])
            ->assertCreated()
            ->assertJsonPath('checkout_url', 'https://checkout.stripe.test/pay/cs_test_fake')
            ->assertJsonPath('session_id', 'cs_test_fake')
            ->assertJsonStructure(['purchase_id', 'payment_id']);

        $this->assertSame(0, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('payments', [
            'provider' => 'stripe',
            'provider_session_id' => 'cs_test_fake',
            'status' => 'pending',
        ]);
    }

    public function test_checkout_unavailable_when_stripe_not_configured(): void
    {
        $this->stripe->configured = false;
        $this->seed(ProductCatalogSeeder::class);
        $user = User::factory()->create(['credit_balance' => 0]);
        Sanctum::actingAs($user);

        $productId = collect($this->getJson('/api/credits/products')->json('data'))
            ->firstWhere('code', 'PACK_50')['id'];

        $this->postJson('/api/credits/checkout', ['product_id' => $productId])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Paiement temporairement indisponible.');
    }

    public function test_webhook_fulfills_checkout_and_is_idempotent(): void
    {
        Storage::fake('local');
        $this->seed(ProductCatalogSeeder::class);
        $user = User::factory()->create(['credit_balance' => 0]);
        Sanctum::actingAs($user);

        $productId = collect($this->getJson('/api/credits/products')->json('data'))
            ->firstWhere('code', 'PACK_50')['id'];
        $checkout = $this->postJson('/api/credits/checkout', ['product_id' => $productId])->assertCreated();

        $paymentId = (int) $checkout->json('payment_id');
        $sessionId = (string) $checkout->json('session_id');

        $this->stripe->queueCheckoutCompleted([
            'id' => $sessionId,
            'payment_status' => 'paid',
            'payment_intent' => 'pi_test_123',
            'metadata' => (object) ['payment_id' => (string) $paymentId],
        ], 'evt_test_paid');

        $this->postJson('/api/webhooks/stripe', [], [
            'Stripe-Signature' => 't=1,v1=fake',
        ])->assertOk()->assertJsonPath('received', true);

        $this->assertSame(50, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('payments', [
            'id' => $paymentId,
            'status' => 'captured',
            'provider_payment_id' => 'pi_test_123',
        ]);
        $this->assertDatabaseHas('payment_webhook_events', [
            'event_id' => 'evt_test_paid',
            'payment_id' => $paymentId,
        ]);

        $this->stripe->queueCheckoutCompleted([
            'id' => $sessionId,
            'payment_status' => 'paid',
            'payment_intent' => 'pi_test_123',
            'metadata' => (object) ['payment_id' => (string) $paymentId],
        ], 'evt_test_paid');

        $this->postJson('/api/webhooks/stripe', [], [
            'Stripe-Signature' => 't=1,v1=fake',
        ])->assertOk();

        $this->assertSame(50, $user->fresh()->credit_balance);
        $this->assertSame(1, PaymentWebhookEvent::query()->where('event_id', 'evt_test_paid')->count());
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $this->stripe->rejectWebhookSignature = true;

        $this->postJson('/api/webhooks/stripe', [], [
            'Stripe-Signature' => 'bad',
        ])->assertStatus(400);
    }

    public function test_webhook_completed_unpaid_does_not_credit(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $user = User::factory()->create(['credit_balance' => 0]);
        Sanctum::actingAs($user);

        $productId = collect($this->getJson('/api/credits/products')->json('data'))
            ->firstWhere('code', 'PACK_50')['id'];
        $checkout = $this->postJson('/api/credits/checkout', ['product_id' => $productId])->assertCreated();
        $sessionId = (string) $checkout->json('session_id');
        $paymentId = (int) $checkout->json('payment_id');

        $this->stripe->queueCheckoutCompleted([
            'id' => $sessionId,
            'payment_status' => 'unpaid',
            'payment_intent' => 'pi_unpaid',
            'metadata' => (object) ['payment_id' => (string) $paymentId],
        ], 'evt_unpaid');

        $this->postJson('/api/webhooks/stripe', [], [
            'Stripe-Signature' => 't=1,v1=fake',
        ])->assertOk();

        $this->assertSame(0, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('payments', [
            'id' => $paymentId,
            'status' => 'pending',
        ]);
    }

    public function test_webhook_marks_expired_checkout_as_failed(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $user = User::factory()->create(['credit_balance' => 0]);
        Sanctum::actingAs($user);

        $productId = collect($this->getJson('/api/credits/products')->json('data'))
            ->firstWhere('code', 'PACK_50')['id'];
        $checkout = $this->postJson('/api/credits/checkout', ['product_id' => $productId])->assertCreated();
        $paymentId = (int) $checkout->json('payment_id');
        $sessionId = (string) $checkout->json('session_id');

        $this->stripe->queueCheckoutExpired(['id' => $sessionId], 'evt_test_expired');

        $this->postJson('/api/webhooks/stripe', [], [
            'Stripe-Signature' => 't=1,v1=fake',
        ])->assertOk();

        $this->assertSame(0, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('payments', [
            'id' => $paymentId,
            'status' => 'failed',
            'failure_code' => 'checkout_expired',
        ]);
        $this->assertInstanceOf(Payment::class, Payment::query()->find($paymentId));
    }
}
