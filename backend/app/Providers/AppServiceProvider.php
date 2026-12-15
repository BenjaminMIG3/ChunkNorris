<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ChatRagClient;
use App\Contracts\DocumentIngestClient;
use App\Contracts\StripeBillingClient;
use App\Services\Ai\FakeChatRagClient;
use App\Services\Ai\FakeDocumentIngestClient;
use App\Services\Stripe\StripeSdkBillingClient;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DocumentIngestClient::class, FakeDocumentIngestClient::class);
        $this->app->bind(ChatRagClient::class, FakeChatRagClient::class);
        $this->app->singleton(StripeBillingClient::class, StripeSdkBillingClient::class);
    }

    public function boot(): void
    {
        JsonResource::withoutWrapping();

        Password::defaults(static fn () => Password::min(8));

        Event::listen(Registered::class, SendEmailVerificationNotification::class);

        RateLimiter::for('auth', static function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        VerifyEmail::createUrlUsing(static function (object $notifiable): string {
            // Signature calculée sur l’URL API ; le lien e-mail ouvre la SPA qui rappelle l’API.
            $apiUrl = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes(60),
                [
                    'id' => $notifiable->getKey(),
                    'hash' => sha1($notifiable->getEmailForVerification()),
                ]
            );

            $parts = parse_url($apiUrl);
            $path = (string) preg_replace('#^/api/email/verify/#', '/verify-email/', $parts['path'] ?? '');
            $frontend = rtrim((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost:5173')), '/');

            return $frontend.$path.(isset($parts['query']) ? '?'.$parts['query'] : '');
        });

        ResetPassword::createUrlUsing(static function (object $notifiable, string $token): string {
            $frontend = rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/');

            return $frontend.'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);
        });
    }
}
