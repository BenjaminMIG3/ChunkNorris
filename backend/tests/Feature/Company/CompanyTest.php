<?php

declare(strict_types=1);

namespace Tests\Feature\Company;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_company(): void
    {
        $this->getJson('/api/company')->assertUnauthorized();
        $this->putJson('/api/company', [])->assertUnauthorized();
    }

    public function test_show_returns_defaults_when_no_company_exists(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/company')
            ->assertOk()
            ->assertJsonPath('id', null)
            ->assertJsonPath('legal_name', '')
            ->assertJsonPath('email', '')
            ->assertJsonPath('country', 'FR');
    }

    public function test_non_ceo_cannot_update_company(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $payload = [
            'legal_name' => 'Acme SAS',
            'email' => 'contact@acme.test',
            'country' => 'FR',
        ];

        Sanctum::actingAs($user);
        $this->putJson('/api/company', $payload)->assertForbidden();

        Sanctum::actingAs($admin);
        $this->putJson('/api/company', $payload)->assertForbidden();
    }

    public function test_ceo_can_upsert_shared_company_and_users_can_view_it(): void
    {
        $ceo = User::factory()->ceo()->create();
        $employee = User::factory()->create();

        Sanctum::actingAs($ceo);
        $this->putJson('/api/company', [
            'legal_name' => 'ChunkNorris SAS',
            'email' => 'contact@chunknorris.test',
            'address_line' => '10 rue de la Paix',
            'city' => 'Lyon',
            'postal_code' => '69001',
            'country' => 'fr',
            'vat_number' => 'FR12345678901',
        ])->assertOk()
            ->assertJsonPath('legal_name', 'ChunkNorris SAS')
            ->assertJsonPath('country', 'FR')
            ->assertJsonPath('vat_number', 'FR12345678901');

        $company = Company::query()->first();
        $this->assertNotNull($company);
        $this->assertSame($company->id, $ceo->fresh()?->company_id);

        Sanctum::actingAs($employee);
        $this->getJson('/api/company')
            ->assertOk()
            ->assertJsonPath('id', $company->id)
            ->assertJsonPath('legal_name', 'ChunkNorris SAS')
            ->assertJsonPath('email', 'contact@chunknorris.test');

        Sanctum::actingAs($ceo);
        $this->putJson('/api/company', [
            'legal_name' => 'ChunkNorris Updated',
            'email' => 'ceo@chunknorris.test',
            'country' => 'FR',
        ])->assertOk()
            ->assertJsonPath('id', $company->id)
            ->assertJsonPath('legal_name', 'ChunkNorris Updated');

        $this->assertSame(1, Company::query()->count());
    }

    public function test_ceo_validation_requires_legal_name_and_email(): void
    {
        Sanctum::actingAs(User::factory()->ceo()->create());

        $this->putJson('/api/company', [
            'country' => 'FRA',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['legal_name', 'email', 'country']);
    }
}
