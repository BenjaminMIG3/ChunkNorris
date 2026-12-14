<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoiceParty;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Models\UserBillingProfile;
use App\Services\Billing\MinimalPdf;
use App\Services\Credits\CreditLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class FulfillSimulatedPurchase
{
    public function __construct(
        private readonly CreditLedger $creditLedger,
        private readonly MinimalPdf $minimalPdf,
    ) {}

    /**
     * @return array{purchase: Purchase, payment: Payment, invoice: Invoice}
     */
    public function handle(User $user, Product $product): array
    {
        return DB::transaction(function () use ($user, $product) {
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
                'status' => 'captured',
            ]);

            $payment = Payment::query()->create([
                'purchase_id' => $purchase->id,
                'provider' => 'simulated',
                'provider_payment_id' => 'sim_'.Str::uuid()->toString(),
                'idempotency_key' => 'sim-'.$purchase->id.'-'.Str::uuid()->toString(),
                'status' => 'captured',
                'amount_ttc_cents' => $ttc,
                'currency' => $product->currency,
                'paid_at' => now(),
            ]);

            $year = (int) now()->format('Y');
            $seq = DB::table('invoice_sequences')->where('year', $year)->lockForUpdate()->first();
            if ($seq === null) {
                DB::table('invoice_sequences')->insert(['year' => $year, 'last_value' => 0]);
                $last = 0;
            } else {
                $last = (int) $seq->last_value;
            }
            $next = $last + 1;
            DB::table('invoice_sequences')->where('year', $year)->update(['last_value' => $next]);

            $prefix = (string) config('chunknorris.billing.invoice_prefix', 'CN');
            $number = sprintf('%s-%d-%04d', $prefix, $year, $next);
            $profile = (string) config('chunknorris.billing.facturx_profile', 'en16931');

            $invoice = Invoice::query()->create([
                'purchase_id' => $purchase->id,
                'payment_id' => $payment->id,
                'number' => $number,
                'status' => 'issued',
                'currency' => $product->currency,
                'amount_ht_cents' => $product->unit_price_ht_cents,
                'vat_amount_cents' => $vat,
                'amount_ttc_cents' => $ttc,
                'payment_method_label' => 'Paiement simulé',
                'payment_means_code' => 'ZZZ',
                'payment_terms' => 'Comptant',
                'profile_id' => $profile,
                'issued_at' => now(),
                'created_at' => now(),
            ]);

            $seller = config('chunknorris.billing.seller');
            InvoiceParty::query()->create([
                'invoice_id' => $invoice->id,
                'role' => 'seller',
                'legal_name' => (string) ($seller['name'] ?? 'ChunkNorris'),
                'email' => $seller['email'] ?? null,
                'address_line' => $seller['address'] ?? null,
                'city' => $seller['city'] ?? null,
                'postal_code' => $seller['postal_code'] ?? null,
                'country' => $seller['country'] ?? 'FR',
                'company_id' => $seller['siret'] ?? null,
                'vat_number' => $seller['vat_number'] ?? null,
                'legal_form' => $seller['legal_form'] ?? null,
                'rcs' => $seller['rcs'] ?? null,
                'share_capital' => $seller['share_capital'] ?? null,
            ]);

            $billing = UserBillingProfile::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'legal_name' => $user->name,
                    'email' => $user->email,
                    'country' => 'FR',
                ],
            );

            InvoiceParty::query()->create([
                'invoice_id' => $invoice->id,
                'role' => 'buyer',
                'legal_name' => $billing->legal_name,
                'email' => $billing->email,
                'address_line' => $billing->address_line,
                'city' => $billing->city,
                'postal_code' => $billing->postal_code,
                'country' => $billing->country,
                'vat_number' => $billing->vat_number,
            ]);

            InvoiceLine::query()->create([
                'invoice_id' => $invoice->id,
                'position' => 1,
                'label' => $product->name,
                'quantity' => 1,
                'unit_code' => 'C62',
                'unit_price_ht_cents' => $product->unit_price_ht_cents,
                'tax_regime_code' => (string) config('chunknorris.billing.default_tax_regime_code', 'FR_STANDARD_20'),
                'tax_category' => 'standard',
                'vat_rate_bps' => 2000,
                'tax_untdid_5305' => 'S',
                'tax_legal_notice' => 'TVA au taux normal de 20 %.',
                'line_ht_cents' => $product->unit_price_ht_cents,
                'line_vat_cents' => $vat,
                'line_ttc_cents' => $ttc,
            ]);

            $dir = 'invoices/'.$user->id;
            $pdfPath = $dir.'/'.$number.'.pdf';
            $xmlPath = $dir.'/'.$number.'.xml';

            $pdfBody = sprintf(
                'Invoice %s - %s - HT %d - TVA %d - TTC %d %s',
                $number,
                $product->name,
                $product->unit_price_ht_cents,
                $vat,
                $ttc,
                $product->currency,
            );
            Storage::disk('local')->put($pdfPath, $this->minimalPdf->render('ChunkNorris Invoice '.$number, $pdfBody));

            $xml = $this->buildSimpleXml($invoice, $product, $billing, $seller, $vat, $ttc);
            Storage::disk('local')->put($xmlPath, $xml);

            $invoice->forceFill([
                'pdf_path' => $pdfPath,
                'xml_path' => $xmlPath,
            ])->save();

            $this->creditLedger->apply($user, $product->credits, 'purchase', $purchase->id);

            return [
                'purchase' => $purchase,
                'payment' => $payment,
                'invoice' => $invoice->fresh(),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $seller
     */
    private function buildSimpleXml(
        Invoice $invoice,
        Product $product,
        UserBillingProfile $buyer,
        array $seller,
        int $vat,
        int $ttc,
    ): string {
        $esc = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".
            '<Invoice profile="'.$esc((string) config('chunknorris.billing.facturx_profile', 'en16931')).'">'."\n".
            '  <Number>'.$esc($invoice->number).'</Number>'."\n".
            '  <IssuedAt>'.$esc($invoice->issued_at?->toIso8601String()).'</IssuedAt>'."\n".
            '  <Currency>'.$esc($invoice->currency).'</Currency>'."\n".
            '  <Seller><Name>'.$esc((string) ($seller['name'] ?? 'ChunkNorris')).'</Name></Seller>'."\n".
            '  <Buyer><Name>'.$esc($buyer->legal_name).'</Name><Email>'.$esc($buyer->email).'</Email></Buyer>'."\n".
            '  <Line><Label>'.$esc($product->name).'</Label><HtCents>'.$product->unit_price_ht_cents.'</HtCents></Line>'."\n".
            '  <Totals><Ht>'.$product->unit_price_ht_cents.'</Ht><Vat>'.$vat.'</Vat><Ttc>'.$ttc.'</Ttc></Totals>'."\n".
            '</Invoice>'."\n";
    }
}
