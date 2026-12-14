<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Billing\FulfillSimulatedPurchase;
use App\Http\Controllers\Controller;
use App\Models\CreditLedgerEntry;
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
            ->orderBy('unit_price_ht_cents')
            ->get(['id', 'code', 'name', 'description', 'type', 'credits', 'unit_price_ht_cents', 'currency']);

        return response()->json(['data' => $products]);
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
