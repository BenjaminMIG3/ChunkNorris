<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class UserRoleAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_update_user_role(): void
    {
        $target = User::factory()->create();
        $user = User::factory()->create();
        $ceo = User::factory()->ceo()->create();

        $this->patchJson("/api/admin/users/{$target->id}/role", ['role' => 'ceo'])
            ->assertUnauthorized();

        Sanctum::actingAs($user);
        $this->patchJson("/api/admin/users/{$target->id}/role", ['role' => 'ceo'])
            ->assertForbidden();

        Sanctum::actingAs($ceo);
        $this->patchJson("/api/admin/users/{$target->id}/role", ['role' => 'ceo'])
            ->assertForbidden();
    }

    public function test_admin_can_promote_user_to_ceo_and_demote_back(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        Sanctum::actingAs($admin);

        $this->patchJson("/api/admin/users/{$target->id}/role", ['role' => 'ceo'])
            ->assertOk()
            ->assertJsonPath('user.role', 'ceo');

        $this->assertSame(UserRole::Ceo, $target->fresh()?->role);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'admin.user.role_update',
        ]);

        $this->patchJson("/api/admin/users/{$target->id}/role", ['role' => 'user'])
            ->assertOk()
            ->assertJsonPath('user.role', 'user');

        $this->assertSame(UserRole::User, $target->fresh()?->role);
    }

    public function test_admin_cannot_change_own_role_or_assign_invalid_role(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        Sanctum::actingAs($admin);

        $this->patchJson("/api/admin/users/{$admin->id}/role", ['role' => 'user'])
            ->assertStatus(422);

        $this->patchJson("/api/admin/users/{$target->id}/role", ['role' => 'superadmin'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role']);
    }
}
