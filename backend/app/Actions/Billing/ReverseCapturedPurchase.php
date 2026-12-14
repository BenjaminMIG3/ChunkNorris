<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\User;
use App\Services\Credits\CreditLedger;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Annule un paiement déjà capturé : reverse ledger (sans solde négatif) + facture créditée.
 */
final class ReverseCapturedPurchase
{
    public function __construct(
        private readonly CreditLedger $creditLedger,
    ) {}

    /**
     * @return array{purchase: Purchase, payment: Payment, invoice: Invoice, credits_reversed: int}|null
     */
    public function handle(Payment $payment, string $reason): ?array
    {
        if (! in_array($reason, ['refund', 'chargeback'], true)) {
            throw new RuntimeException('Invalid reverse reason.');
        }

        return DB::transaction(function () use ($payment, $reason) {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['refunded', 'disputed'], true)) {
                return null;
            }

            if ($locked->status !== 'captured') {
                throw new RuntimeException('Payment cannot be reversed in status '.$locked->status);
            }

            /** @var Purchase $purchase */
            $purchase = Purchase::query()->whereKey($locked->purchase_id)->lockForUpdate()->firstOrFail();
            /** @var User $user */
            $user = User::query()->whereKey($purchase->user_id)->lockForUpdate()->firstOrFail();

            $toReverse = min($purchase->credits_granted, max(0, $user->credit_balance));
            if ($toReverse > 0) {
                $this->creditLedger->apply($user, -$toReverse, $reason, $purchase->id);
            }

            $paymentStatus = $reason === 'chargeback' ? 'disputed' : 'refunded';
            $locked->forceFill([
                'status' => $paymentStatus,
                'failure_code' => $reason,
            ])->save();

            $purchase->forceFill(['status' => $paymentStatus])->save();

            /** @var Invoice|null $invoice */
            $invoice = Invoice::query()->where('payment_id', $locked->id)->lockForUpdate()->first();
            if ($invoice !== null) {
                $invoice->forceFill(['status' => 'credited'])->save();
            }

            if ($invoice === null) {
                throw new RuntimeException('Invoice missing for captured payment.');
            }

            return [
                'purchase' => $purchase->fresh(),
                'payment' => $locked->fresh(),
                'invoice' => $invoice->fresh(),
                'credits_reversed' => $toReverse,
            ];
        });
    }
}
