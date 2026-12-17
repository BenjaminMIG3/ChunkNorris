<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Billing\CancelStripeCheckout;
use App\Actions\Billing\ConfirmStripeCheckout;
use App\Actions\Billing\CreateStripeCheckout;
use App\Actions\Billing\FulfillSimulatedPurchase;
use App\Http\Controllers\Controller;
use App\Models\CreditLedgerEntry;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CreditController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->fresh();

        $ledger = CreditLedgerEntry::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'delta', 'reason', 'balance_after', 'created_at']);

        return response()->json([
            'credit_balance' => $user->credit_balance,
            'ledger' => $ledger,
        ]);
    }

    public function products(): JsonResponse
    {
        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('credits')
            ->orderBy('unit_price_ht_cents')
            ->get(['id', 'code', 'name', 'description', 'type', 'credits', 'unit_price_ht_cents', 'currency'])
            ->map(static function (Product $product): array {
                $ht = $product->unit_price_ht_cents;
                $vat = (int) round($ht * 0.20);
                $ttc = $ht + $vat;
                $perCredit = $product->credits > 0
                    ? (int) round($ht / $product->credits)
                    : $ht;

                return [
                    'id' => $product->id,
                    'code' => $product->code,
                    'name' => $product->name,
                    'description' => $product->description,
                    'type' => $product->type,
                    'credits' => $product->credits,
                    'unit_price_ht_cents' => $ht,
                    'vat_amount_cents' => $vat,
                    'amount_ttc_cents' => $ttc,
                    'price_per_credit_ht_cents' => $perCredit,
                    'currency' => $product->currency,
                ];
            })
            ->values();

        return response()->json(['data' => $products]);
    }

    public function checkout(
        Request $request,
        CreateStripeCheckout $checkout,
    ): JsonResponse {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
        ]);

        /** @var User $user */
        $user = $request->user();

        /** @var Product $product */
        $product = Product::query()->whereKey($data['product_id'])->where('is_active', true)->firstOrFail();

        $result = $checkout->handle($user, $product);

        return response()->json([
            'checkout_url' => $result['checkout_url'],
            'purchase_id' => $result['purchase_id'],
            'payment_id' => $result['payment_id'],
            'session_id' => $result['session_id'],
        ], 201);
    }

    public function cancelCheckout(
        Request $request,
        Payment $payment,
        CancelStripeCheckout $cancel,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $result = $cancel->handle($user, $payment, $request);

        return response()->json([
            'message' => 'Paiement annulé.',
            'payment_id' => $result['payment_id'],
            'purchase_id' => $result['purchase_id'],
            'status' => $result['status'],
        ]);
    }

    public function confirmCheckout(
        Request $request,
        Payment $payment,
        ConfirmStripeCheckout $confirm,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $result = $confirm->handle($user, $payment, $request);

        return response()->json($result);
    }

    public function purchaseSimulated(
        Request $request,
        FulfillSimulatedPurchase $fulfill,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
        ]);

        /** @var User $user */
        $user = $request->user();

        /** @var Product $product */
        $product = Product::query()->whereKey($data['product_id'])->where('is_active', true)->firstOrFail();

        $result = $fulfill->handle($user, $product);

        $auditLogger->record($user, 'credits.purchase_simulated', $request, [
            'purchase_id' => $result['purchase']->id,
            'payment_id' => $result['payment']->id,
            'invoice_id' => $result['invoice']->id,
            'product_id' => $product->id,
        ]);

        return response()->json([
            'message' => 'Achat simulé enregistré.',
            'credit_balance' => $user->fresh()->credit_balance,
            'purchase_id' => $result['purchase']->id,
            'payment_id' => $result['payment']->id,
            'invoice' => [
                'id' => $result['invoice']->id,
                'number' => $result['invoice']->number,
                'amount_ttc_cents' => $result['invoice']->amount_ttc_cents,
            ],
        ], 201);
    }
}
