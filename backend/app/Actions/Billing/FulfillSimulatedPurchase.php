<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class FulfillSimulatedPurchase
{
    public function __construct(
        private readonly FulfillCapturedPurchase $fulfillCaptured,
    ) {}

    /**
     * @return array{purchase: Purchase, payment: Payment, invoice: Invoice}
     */
    public function handle(User $user, Product $product): array
    {
        $payment = DB::transaction(function () use ($user, $product) {
            $vat = (int) round($product->unit_price_ht_cents * 0.20);
            $ttc = $product->unit_price_ht_cents + $vat;

            $purchase = Purchase::query()->create([
                'user_id' => $user->id,
                'product_id' => $product->id,
                'tax_regime_id' => $product->tax_regime_id,
                'credits_granted' => $product->credits,
                'currency' => $product->currency,
                'amount_ht_cents' => $product->unit_price_ht_cents,
                'vat_amount_cents' => $vat,
                'amount_ttc_cents' => $ttc,
                'status' => 'pending',
            ]);

            return Payment::query()->create([
                'purchase_id' => $purchase->id,
                'provider' => 'simulated',
                'provider_payment_id' => 'sim_'.Str::uuid()->toString(),
                'idempotency_key' => 'sim-'.$purchase->id.'-'.Str::uuid()->toString(),
                'status' => 'pending',
                'amount_ttc_cents' => $ttc,
                'currency' => $product->currency,
                'paid_at' => now(),
            ]);
        });

        $result = $this->fulfillCaptured->handle($payment);
        if ($result === null) {
            throw new RuntimeException('Simulated purchase fulfillment skipped unexpectedly.');
        }

        return $result;
    }
}
