<?php

declare(strict_types=1);

namespace Tests\Feature\Credits;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CreditsTest extends TestCase
{
    use RefreshDatabase;

    public function test_simulated_purchase_increases_balance(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $user = User::factory()->create(['credit_balance' => 0]);
        Sanctum::actingAs($user);

        $productId = $this->getJson('/api/credits/products')->assertOk()->json('data.0.id');

        $this->postJson('/api/credits/purchase-simulated', [
            'product_id' => $productId,
        ])->assertCreated()
            ->assertJsonPath('credit_balance', 50);

        $this->getJson('/api/credits')
            ->assertOk()
            ->assertJsonPath('credit_balance', 50);
    }

    public function test_admin_can_disable_user(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/users/'.$target->id.'/disable')
            ->assertOk();

        $this->assertNotNull($target->fresh()->disabled_at);
    }

    public function test_non_admin_cannot_list_users(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::User]));
        $this->getJson('/api/admin/users')->assertForbidden();
    }
}
