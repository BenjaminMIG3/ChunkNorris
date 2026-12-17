<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Billing\HandleStripeWebhook;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, HandleStripeWebhook $handler): JsonResponse
    {
        $payload = $request->getContent();
        $signature = (string) $request->header('Stripe-Signature', '');

        $handler->handle($payload, $signature);

        return response()->json(['received' => true]);
    }
}
