<?php

declare(strict_types=1);

namespace Tests\Unit\Billing;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoiceParty;
use App\Models\Product;
use App\Services\Billing\InvoicePdfRenderer;
use App\Services\Billing\MinimalPdf;
use Tests\TestCase;

final class InvoicePdfRendererTest extends TestCase
{
    public function test_pdf_contains_mandatory_french_invoice_fields(): void
    {
        $invoice = new Invoice([
            'number' => 'DM-2026-0001',
            'status' => 'issued',
            'currency' => 'EUR',
            'amount_ht_cents' => 1000,
            'vat_amount_cents' => 200,
            'amount_ttc_cents' => 1200,
            'payment_method_label' => 'Carte bancaire (Stripe)',
            'payment_terms' => 'Comptant',
            'profile_id' => 'en16931',
            'issued_at' => now(),
        ]);

        $seller = new InvoiceParty([
            'role' => 'seller',
            'legal_name' => 'ChunkNorris SAS',
            'legal_form' => 'SAS',
            'email' => 'billing@example.com',
            'address_line' => '1 rue de la Paix',
            'postal_code' => '75002',
            'city' => 'Paris',
            'country' => 'FR',
            'company_id' => '12345678900012',
            'vat_number' => 'FR12345678900',
            'rcs' => 'Paris B 123 456 789',
            'share_capital' => '10 000 EUR',
        ]);

        $buyer = new InvoiceParty([
            'role' => 'buyer',
            'legal_name' => 'Client PME',
            'email' => 'client@example.com',
            'address_line' => '10 avenue Test',
            'postal_code' => '69001',
            'city' => 'Lyon',
            'country' => 'FR',
            'vat_number' => 'FR00987654321',
        ]);

        $line = new InvoiceLine([
            'position' => 1,
            'label' => 'Pack 50 crédits',
            'quantity' => 1,
            'unit_code' => 'C62',
            'unit_price_ht_cents' => 1000,
            'tax_regime_code' => 'FR_STANDARD_20',
            'tax_category' => 'standard',
            'vat_rate_bps' => 2000,
            'tax_legal_notice' => 'TVA au taux normal de 20 %.',
            'line_ht_cents' => 1000,
            'line_vat_cents' => 200,
            'line_ttc_cents' => 1200,
        ]);

        $product = new Product([
            'name' => 'Pack 50 crédits',
            'description' => 'Lot de crédits IA',
            'credits' => 50,
        ]);

        $pdf = (new InvoicePdfRenderer(new MinimalPdf))->render(
            $invoice,
            $seller,
            $buyer,
            $line,
            $product,
            ['phone' => '01 23 45 67 89', 'ape' => '6201Z', 'website' => 'https://chunknorris.example'],
        );

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('FACTURE', $pdf);
        $this->assertStringContainsString('DM-2026-0001', $pdf);
        $this->assertStringContainsString('ChunkNorris SAS', $pdf);
        $this->assertStringContainsString('SIRET', $pdf);
        $this->assertStringContainsString('12345678900012', $pdf);
        $this->assertStringContainsString('FR12345678900', $pdf);
        $this->assertStringContainsString('Client PME', $pdf);
        $this->assertStringContainsString('Total TTC', $pdf);
        $this->assertStringContainsString('recouvrement de 40 euros', $pdf);
        $this->assertStringContainsString('L441-10', $pdf);
        $this->assertStringContainsString('Pas d\'escompte', $pdf);
        $this->assertGreaterThan(2500, strlen($pdf));
    }
}
