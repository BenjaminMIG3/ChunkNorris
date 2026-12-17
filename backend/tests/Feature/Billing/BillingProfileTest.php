<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Models\UserBillingProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class BillingProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_billing_profile(): void
    {
        $this->getJson('/api/user/billing-profile')->assertUnauthorized();
        $this->putJson('/api/user/billing-profile', [])->assertUnauthorized();
    }

    public function test_show_returns_defaults_when_profile_missing(): void
    {
        $user = User::factory()->create([
            'name' => 'Alice Martin',
            'email' => 'alice@example.com',
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/user/billing-profile')
            ->assertOk()
            ->assertJsonPath('legal_name', 'Alice Martin')
            ->assertJsonPath('email', 'alice@example.com')
            ->assertJsonPath('country', 'FR')
            ->assertJsonMissingPath('stripe_customer_id');
    }

    public function test_upsert_billing_profile_and_isolation(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->putJson('/api/user/billing-profile', [
            'legal_name' => 'PME Chunk',
            'email' => 'factu@chunk.example',
            'address_line' => '1 rue Test',
            'city' => 'Paris',
            'postal_code' => '75001',
            'country' => 'fr',
            'vat_number' => 'FR12345678901',
        ])->assertOk()
            ->assertJsonPath('legal_name', 'PME Chunk')
            ->assertJsonPath('country', 'FR')
            ->assertJsonPath('vat_number', 'FR12345678901');

        $this->assertDatabaseHas('user_billing_profiles', [
            'user_id' => $owner->id,
            'legal_name' => 'PME Chunk',
            'country' => 'FR',
        ]);

        Sanctum::actingAs($other);
        $this->getJson('/api/user/billing-profile')
            ->assertOk()
            ->assertJsonPath('legal_name', $other->name)
            ->assertJsonMissing(['legal_name' => 'PME Chunk']);

        $this->assertSame(1, UserBillingProfile::query()->where('user_id', $owner->id)->count());
        $this->assertSame(0, UserBillingProfile::query()->where('user_id', $other->id)->count());
    }

    public function test_validation_requires_legal_name_and_email(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/user/billing-profile', [
            'country' => 'FR',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['legal_name', 'email']);
    }
}
