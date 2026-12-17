<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_login_me_logout_happy_path(): void
    {
        Notification::fake();

        $register = $this->postJson('/api/register', [
            'name' => 'Alice Martin',
            'email' => 'alice@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $register->assertCreated()
            ->assertJsonPath('user.email', 'alice@example.com')
            ->assertJsonPath('user.email_verified_at', null);

        Notification::assertSentTo(
            User::query()->where('email', 'alice@example.com')->first(),
            VerifyEmail::class,
        );

        $this->postJson('/api/login', [
            'email' => 'alice@example.com',
            'password' => 'password123',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Veuillez vérifier votre adresse e-mail.');

        $user = User::query()->where('email', 'alice@example.com')->firstOrFail();
        $user->markEmailAsVerified();

        $login = $this->postJson('/api/login', [
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]);

        $login->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'email', 'role']])
            ->assertJsonPath('token_type', 'Bearer');

        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'alice@example.com');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_register_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'alice@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Autre',
            'email' => 'alice@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'alice@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_login_rejects_disabled_account(): void
    {
        User::factory()->disabled()->create([
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'alice@example.com',
            'password' => 'password123',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Compte désactivé.');
    }

    public function test_invalid_token_is_unauthorized(): void
    {
        $this->withToken('not-a-real-token')
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_email_verification_signed_url(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->id,
                'hash' => sha1($user->email),
            ]
        );

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('message', 'Adresse e-mail vérifiée.');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_email_verification_browser_redirects_to_spa(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->id,
                'hash' => sha1($user->email),
            ]
        );

        $frontend = rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/');

        $response = $this->get($url, ['Accept' => 'text/html']);
        $response->assertRedirect();
        $this->assertStringContainsString(
            $frontend.'/verify-email/'.$user->id.'/',
            (string) $response->headers->get('Location'),
        );
    }

    public function test_resend_verification_notification(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('message', 'Lien de vérification envoyé.');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_profile_update_and_password_change(): void
    {
        $user = User::factory()->create([
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]);

        Sanctum::actingAs($user);

        $this->patchJson('/api/user', [
            'name' => 'Alice Martin',
        ])->assertOk()
            ->assertJsonPath('name', 'Alice Martin');

        $this->putJson('/api/user/password', [
            'current_password' => 'password123',
            'password' => 'new-password-99',
            'password_confirmation' => 'new-password-99',
        ])->assertOk();

        $this->postJson('/api/login', [
            'email' => 'alice@example.com',
            'password' => 'new-password-99',
        ])->assertOk();
    }

    public function test_forgot_and_reset_password(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'alice@example.com',
            'password' => 'password123',
        ]);

        $this->postJson('/api/forgot-password', [
            'email' => 'alice@example.com',
        ])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::broker()->createToken($user);

        $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'alice@example.com',
            'password' => 'reset-password-99',
            'password_confirmation' => 'reset-password-99',
        ])->assertOk()
            ->assertJsonPath('message', 'Mot de passe réinitialisé.');

        $this->postJson('/api/login', [
            'email' => 'alice@example.com',
            'password' => 'reset-password-99',
        ])->assertOk();
    }

    public function test_forgot_password_does_not_reveal_unknown_email(): void
    {
        $this->postJson('/api/forgot-password', [
            'email' => 'inconnu@example.com',
        ])->assertOk()
            ->assertJsonPath(
                'message',
                'Si un compte existe, un e-mail de réinitialisation a été envoyé.',
            );
    }
}
