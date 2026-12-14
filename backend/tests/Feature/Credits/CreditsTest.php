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

    public function test_catalog_lists_unit_and_packs_with_pricing(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        Sanctum::actingAs(User::factory()->create());

        $data = $this->getJson('/api/credits/products')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'code', 'type', 'credits', 'unit_price_ht_cents', 'vat_amount_cents', 'amount_ttc_cents', 'price_per_credit_ht_cents', 'currency']]])
            ->json('data');

        $this->assertGreaterThanOrEqual(6, count($data));
        $codes = array_column($data, 'code');
        $this->assertContains('UNIT_1', $codes);
        $this->assertContains('PACK_50', $codes);
        $this->assertContains('PACK_1000', $codes);

        $unit = collect($data)->firstWhere('code', 'UNIT_1');
        $pack1000 = collect($data)->firstWhere('code', 'PACK_1000');
        $this->assertSame('credits_unit', $unit['type']);
        $this->assertSame(25, $unit['unit_price_ht_cents']);
        $this->assertSame(30, $unit['amount_ttc_cents']);
        $this->assertLessThan($unit['price_per_credit_ht_cents'], $pack1000['price_per_credit_ht_cents']);
    }

    public function test_simulated_purchase_increases_balance(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $user = User::factory()->create(['credit_balance' => 0]);
        Sanctum::actingAs($user);

        $productId = collect($this->getJson('/api/credits/products')->assertOk()->json('data'))
            ->firstWhere('code', 'PACK_50')['id'];

        $this->postJson('/api/credits/purchase-simulated', [
            'product_id' => $productId,
        ])->assertCreated()
            ->assertJsonPath('credit_balance', 50);

        $this->getJson('/api/credits')
            ->assertOk()
            ->assertJsonPath('credit_balance', 50);
    }

    public function test_simulated_unit_purchase_grants_one_credit(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $user = User::factory()->create(['credit_balance' => 0]);
        Sanctum::actingAs($user);

        $productId = collect($this->getJson('/api/credits/products')->assertOk()->json('data'))
            ->firstWhere('code', 'UNIT_1')['id'];

        $this->postJson('/api/credits/purchase-simulated', [
            'product_id' => $productId,
        ])->assertCreated()
            ->assertJsonPath('credit_balance', 1)
            ->assertJsonPath('invoice.amount_ttc_cents', 30);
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

    public function test_admin_cannot_disable_self(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/users/'.$admin->id.'/disable')
            ->assertStatus(422);
    }

    public function test_admin_can_delete_user_without_invoices(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        Sanctum::actingAs($admin);

        $this->deleteJson('/api/admin/users/'.$target->id)->assertNoContent();
        $this->assertDatabaseMissing('users', ['id' => $target->id]);
    }

    public function test_non_admin_cannot_list_users(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => UserRole::User]));
        $this->getJson('/api/admin/users')->assertForbidden();
    }
}
