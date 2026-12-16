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
use App\Services\Billing\InvoicePdfRenderer;
use App\Services\Credits\CreditLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class FulfillCapturedPurchase
{
    public function __construct(
        private readonly CreditLedger $creditLedger,
        private readonly InvoicePdfRenderer $invoicePdfRenderer,
    ) {}

    /**
     * @return array{purchase: Purchase, payment: Payment, invoice: Invoice}|null
     */
    public function handle(Payment $payment): ?array
    {
        return DB::transaction(function () use ($payment) {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'captured') {
                return null;
            }

            if ($locked->status !== 'pending') {
                throw new RuntimeException('Payment cannot be fulfilled in status '.$locked->status);
            }

            /** @var Purchase $purchase */
            $purchase = Purchase::query()->whereKey($locked->purchase_id)->lockForUpdate()->firstOrFail();
            /** @var Product $product */
            $product = Product::query()->whereKey($purchase->product_id)->firstOrFail();
            /** @var User $user */
            $user = User::query()->whereKey($purchase->user_id)->lockForUpdate()->firstOrFail();

            $locked->forceFill([
                'status' => 'captured',
                'paid_at' => $locked->paid_at ?? now(),
            ])->save();

            $purchase->forceFill(['status' => 'captured'])->save();

            [$methodLabel, $meansCode] = $this->paymentLabels($locked->provider);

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
                'payment_id' => $locked->id,
                'number' => $number,
                'status' => 'issued',
                'currency' => $purchase->currency,
                'amount_ht_cents' => $purchase->amount_ht_cents,
                'vat_amount_cents' => $purchase->vat_amount_cents,
                'amount_ttc_cents' => $purchase->amount_ttc_cents,
                'payment_method_label' => $methodLabel,
                'payment_means_code' => $meansCode,
                'payment_terms' => 'Comptant',
                'profile_id' => $profile,
                'issued_at' => now(),
                'created_at' => now(),
            ]);

            $seller = config('chunknorris.billing.seller');
            $seller = is_array($seller) ? $seller : [];

            $sellerParty = InvoiceParty::query()->create([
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

            $buyerParty = InvoiceParty::query()->create([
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

            $invoiceLine = InvoiceLine::query()->create([
                'invoice_id' => $invoice->id,
                'position' => 1,
                'label' => $product->name,
                'quantity' => 1,
                'unit_code' => 'C62',
                'unit_price_ht_cents' => $purchase->amount_ht_cents,
                'tax_regime_code' => (string) config('chunknorris.billing.default_tax_regime_code', 'FR_STANDARD_20'),
                'tax_category' => 'standard',
                'vat_rate_bps' => 2000,
                'tax_untdid_5305' => 'S',
                'tax_legal_notice' => 'TVA au taux normal de 20 %.',
                'line_ht_cents' => $purchase->amount_ht_cents,
                'line_vat_cents' => $purchase->vat_amount_cents,
                'line_ttc_cents' => $purchase->amount_ttc_cents,
            ]);

            $dir = 'invoices/'.$user->id;
            $pdfPath = $dir.'/'.$number.'.pdf';
            $xmlPath = $dir.'/'.$number.'.xml';

            $pdfBytes = $this->invoicePdfRenderer->render(
                $invoice,
                $sellerParty,
                $buyerParty,
                $invoiceLine,
                $product,
                $seller,
            );
            Storage::disk('local')->put($pdfPath, $pdfBytes);

            $xml = $this->buildSimpleXml(
                $invoice,
                $product,
                $billing,
                $seller,
                $purchase,
                $invoiceLine,
                $methodLabel,
            );
            Storage::disk('local')->put($xmlPath, $xml);

            $invoice->forceFill([
                'pdf_path' => $pdfPath,
                'xml_path' => $xmlPath,
            ])->save();

            $this->creditLedger->apply($user, $product->credits, 'purchase', $purchase->id);

            return [
                'purchase' => $purchase->fresh(),
                'payment' => $locked->fresh(),
                'invoice' => $invoice->fresh(),
            ];
        });
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function paymentLabels(string $provider): array
    {
        return match ($provider) {
            'stripe' => ['Carte bancaire (Stripe)', '48'],
            default => ['Paiement simulé', 'ZZZ'],
        };
    }

    /**
     * @param  array<string, mixed>  $seller
     */
    private function buildSimpleXml(
        Invoice $invoice,
        Product $product,
        UserBillingProfile $buyer,
        array $seller,
        Purchase $purchase,
        InvoiceLine $line,
        string $paymentMethodLabel,
    ): string {
        $esc = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $vatRate = number_format($line->vat_rate_bps / 100, 2, '.', '');

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".
            '<Invoice profile="'.$esc((string) config('chunknorris.billing.facturx_profile', 'en16931')).'">'."\n".
            '  <Type>380</Type>'."\n".
            '  <Number>'.$esc($invoice->number).'</Number>'."\n".
            '  <IssuedAt>'.$esc($invoice->issued_at?->toIso8601String()).'</IssuedAt>'."\n".
            '  <ServiceDate>'.$esc($invoice->issued_at?->toDateString()).'</ServiceDate>'."\n".
            '  <Currency>'.$esc($invoice->currency).'</Currency>'."\n".
            '  <PaymentTerms>'.$esc((string) $invoice->payment_terms).'</PaymentTerms>'."\n".
            '  <PaymentMethod>'.$esc($paymentMethodLabel).'</PaymentMethod>'."\n".
            '  <Seller>'."\n".
            '    <Name>'.$esc((string) ($seller['name'] ?? 'ChunkNorris')).'</Name>'."\n".
            '    <LegalForm>'.$esc(isset($seller['legal_form']) ? (string) $seller['legal_form'] : null).'</LegalForm>'."\n".
            '    <Address>'.$esc(isset($seller['address']) ? (string) $seller['address'] : null).'</Address>'."\n".
            '    <PostalCode>'.$esc(isset($seller['postal_code']) ? (string) $seller['postal_code'] : null).'</PostalCode>'."\n".
            '    <City>'.$esc(isset($seller['city']) ? (string) $seller['city'] : null).'</City>'."\n".
            '    <Country>'.$esc((string) ($seller['country'] ?? 'FR')).'</Country>'."\n".
            '    <Email>'.$esc(isset($seller['email']) ? (string) $seller['email'] : null).'</Email>'."\n".
            '    <Phone>'.$esc(isset($seller['phone']) ? (string) $seller['phone'] : null).'</Phone>'."\n".
            '    <Siret>'.$esc(isset($seller['siret']) ? (string) $seller['siret'] : null).'</Siret>'."\n".
            '    <VatNumber>'.$esc(isset($seller['vat_number']) ? (string) $seller['vat_number'] : null).'</VatNumber>'."\n".
            '    <Rcs>'.$esc(isset($seller['rcs']) ? (string) $seller['rcs'] : null).'</Rcs>'."\n".
            '    <ShareCapital>'.$esc(isset($seller['share_capital']) ? (string) $seller['share_capital'] : null).'</ShareCapital>'."\n".
            '    <Ape>'.$esc(isset($seller['ape']) ? (string) $seller['ape'] : null).'</Ape>'."\n".
            '  </Seller>'."\n".
            '  <Buyer>'."\n".
            '    <Name>'.$esc($buyer->legal_name).'</Name>'."\n".
            '    <Email>'.$esc($buyer->email).'</Email>'."\n".
            '    <Address>'.$esc($buyer->address_line).'</Address>'."\n".
            '    <PostalCode>'.$esc($buyer->postal_code).'</PostalCode>'."\n".
            '    <City>'.$esc($buyer->city).'</City>'."\n".
            '    <Country>'.$esc($buyer->country).'</Country>'."\n".
            '    <VatNumber>'.$esc($buyer->vat_number).'</VatNumber>'."\n".
            '  </Buyer>'."\n".
            '  <Line>'."\n".
            '    <Position>'.$line->position.'</Position>'."\n".
            '    <Label>'.$esc($product->name).'</Label>'."\n".
            '    <Credits>'.$product->credits.'</Credits>'."\n".
            '    <Quantity>'.$line->quantity.'</Quantity>'."\n".
            '    <UnitCode>'.$esc($line->unit_code).'</UnitCode>'."\n".
            '    <UnitPriceHtCents>'.$line->unit_price_ht_cents.'</UnitPriceHtCents>'."\n".
            '    <VatRate>'.$esc($vatRate).'</VatRate>'."\n".
            '    <TaxCategory>'.$esc($line->tax_category).'</TaxCategory>'."\n".
            '    <TaxNotice>'.$esc($line->tax_legal_notice).'</TaxNotice>'."\n".
            '    <HtCents>'.$line->line_ht_cents.'</HtCents>'."\n".
            '    <VatCents>'.$line->line_vat_cents.'</VatCents>'."\n".
            '    <TtcCents>'.$line->line_ttc_cents.'</TtcCents>'."\n".
            '  </Line>'."\n".
            '  <Totals>'."\n".
            '    <Ht>'.$purchase->amount_ht_cents.'</Ht>'."\n".
            '    <Vat>'.$purchase->vat_amount_cents.'</Vat>'."\n".
            '    <Ttc>'.$purchase->amount_ttc_cents.'</Ttc>'."\n".
            '  </Totals>'."\n".
            '  <LegalNotices>'."\n".
            '    <NoEarlyPaymentDiscount>true</NoEarlyPaymentDiscount>'."\n".
            '    <LatePaymentPenalty>three_times_legal_interest_rate</LatePaymentPenalty>'."\n".
            '    <RecoveryFixedFeeEuros>40</RecoveryFixedFeeEuros>'."\n".
            '  </LegalNotices>'."\n".
            '</Invoice>'."\n";
    }
}
