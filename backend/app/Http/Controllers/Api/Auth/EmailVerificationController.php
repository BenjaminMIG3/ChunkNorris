<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class EmailVerificationController extends Controller
{
    public function verify(Request $request, int $id, string $hash): JsonResponse|RedirectResponse
    {
        // Navigateur (lien e-mail) → page SPA ; clients JSON / tests → réponse API.
        if (! $request->expectsJson()) {
            $frontend = rtrim((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost:5173')), '/');
            $query = $request->getQueryString();

            return redirect()->away(
                $frontend.'/verify-email/'.$id.'/'.$hash.($query !== null && $query !== '' ? '?'.$query : '')
            );
        }

        $user = User::query()->findOrFail($id);

        if (! hash_equals($hash, sha1($user->getEmailForVerification()))) {
            abort(403, 'Lien de vérification invalide.');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return response()->json([
            'message' => 'Adresse e-mail vérifiée.',
        ]);
    }

    public function notice(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Adresse e-mail déjà vérifiée.',
            ]);
        }

        $user->sendEmailVerificationNotification();

        return response()->json([
            'message' => 'Lien de vérification envoyé.',
        ]);
    }
}
