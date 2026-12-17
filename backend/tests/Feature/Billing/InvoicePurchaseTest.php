<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\User;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class InvoicePurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_simulated_purchase_creates_payment_invoice_and_files(): void
    {
        Storage::fake('local');
        $this->seed(ProductCatalogSeeder::class);
        $user = User::factory()->create(['credit_balance' => 0]);
        Sanctum::actingAs($user);

        $productId = collect($this->getJson('/api/credits/products')->json('data'))
            ->firstWhere('code', 'PACK_50')['id'];

        $purchase = $this->postJson('/api/credits/purchase-simulated', [
            'product_id' => $productId,
        ])->assertCreated()
            ->assertJsonStructure(['purchase_id', 'payment_id', 'invoice' => ['id', 'number']]);

        $invoiceId = $purchase->json('invoice.id');

        $this->getJson('/api/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.id', $invoiceId)
            ->assertJsonPath('data.0.status_label', 'Émise')
            ->assertJsonStructure(['data' => [['label', 'description', 'credits', 'payment_method_label']]]);

        $this->getJson('/api/invoices?status=issued')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/invoices?status=credited')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/invoices?q=Pack')->assertOk()->assertJsonCount(1, 'data');

        $pdf = $this->get('/api/invoices/'.$invoiceId.'/pdf')->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $pdf->streamedContent());
        $this->assertStringContainsString('FACTURE', $pdf->streamedContent());
        $this->assertStringContainsString('Total TTC', $pdf->streamedContent());

        $xml = $this->get('/api/invoices/'.$invoiceId.'/xml')->assertOk();
        $xmlBody = $xml->streamedContent();
        $this->assertStringContainsString('<Type>380</Type>', $xmlBody);
        $this->assertStringContainsString('<LegalNotices>', $xmlBody);
        $this->assertStringContainsString('<RecoveryFixedFeeEuros>40</RecoveryFixedFeeEuros>', $xmlBody);
    }

    public function test_admin_cannot_delete_user_with_invoices(): void
    {
        Storage::fake('local');
        $this->seed(ProductCatalogSeeder::class);
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['credit_balance' => 0]);

        Sanctum::actingAs($user);
        $productId = collect($this->getJson('/api/credits/products')->json('data'))
            ->firstWhere('code', 'PACK_50')['id'];
        $this->postJson('/api/credits/purchase-simulated', ['product_id' => $productId])->assertCreated();

        Sanctum::actingAs($admin);
        $this->deleteJson('/api/admin/users/'.$user->id)
            ->assertStatus(422);

        $this->getJson('/api/admin/stats')
            ->assertOk()
            ->assertJsonStructure(['users_total', 'ai_usage_rows', 'audit_recent']);
    }
}
