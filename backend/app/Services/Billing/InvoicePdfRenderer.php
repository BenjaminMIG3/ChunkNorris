<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoiceParty;
use App\Models\Product;

/**
 * Mise en page facture FR (art. L441-9 / L441-10 Code de commerce + CGI).
 */
final class InvoicePdfRenderer
{
    public function __construct(
        private readonly MinimalPdf $pdf,
    ) {}

    /**
     * @param  array<string, mixed>  $sellerConfig
     */
    public function render(
        Invoice $invoice,
        InvoiceParty $seller,
        InvoiceParty $buyer,
        InvoiceLine $line,
        Product $product,
        array $sellerConfig = [],
    ): string {
        $issued = $invoice->issued_at?->timezone(config('app.timezone'))->format('d/m/Y') ?? '—';
        $currency = strtoupper($invoice->currency);
        $vatRate = number_format($line->vat_rate_bps / 100, 2, ',', ' ').' %';

        $lines = [];
        $lines[] = ['text' => 'FACTURE', 'size' => 20, 'bold' => true, 'gap' => 8];
        $lines[] = ['text' => 'Document original — profil '.$invoice->profile_id, 'size' => 8, 'gap' => 18];

        $lines[] = ['text' => 'N° '.$invoice->number, 'size' => 12, 'bold' => true, 'gap' => 14];
        $lines[] = ['text' => 'Date d\'émission : '.$issued, 'size' => 10, 'gap' => 12];
        $lines[] = ['text' => 'Date de livraison / prestation : '.$issued, 'size' => 10, 'gap' => 12];
        $lines[] = ['text' => 'Devise : '.$currency, 'size' => 10, 'gap' => 20];

        $lines[] = ['text' => 'ÉMETTEUR', 'size' => 11, 'bold' => true, 'gap' => 14];
        foreach ($this->partyBlock($seller, $sellerConfig, true) as $row) {
            $lines[] = $row;
        }
        $lines[] = ['text' => '', 'gap' => 10];

        $lines[] = ['text' => 'CLIENT (destinataire)', 'size' => 11, 'bold' => true, 'gap' => 14];
        foreach ($this->partyBlock($buyer, [], false) as $row) {
            $lines[] = $row;
        }
        $lines[] = ['text' => '', 'gap' => 16];

        $lines[] = ['text' => 'DÉTAIL DES PRESTATIONS', 'size' => 11, 'bold' => true, 'gap' => 14];
        $lines[] = [
            'text' => $this->pad('Désignation', 42).$this->pad('Qté', 6, true).$this->pad('P.U. HT', 12, true).$this->pad('TVA', 10, true).$this->pad('Total HT', 12, true),
            'size' => 8,
            'bold' => true,
            'gap' => 12,
        ];
        $lines[] = ['text' => str_repeat('-', 92), 'size' => 8, 'gap' => 11];

        $designation = $line->label;
        if ($product->credits > 0) {
            $designation .= ' ('.$product->credits.' crédits)';
        }
        if (is_string($product->description) && $product->description !== '') {
            $designation .= ' — '.$this->truncate($product->description, 48);
        }

        $lines[] = [
            'text' => $this->pad($this->truncate($designation, 40), 42)
                .$this->pad((string) $line->quantity, 6, true)
                .$this->pad($this->money($line->unit_price_ht_cents, $currency), 12, true)
                .$this->pad($vatRate, 10, true)
                .$this->pad($this->money($line->line_ht_cents, $currency), 12, true),
            'size' => 9,
            'gap' => 12,
        ];

        if (is_string($line->tax_legal_notice) && $line->tax_legal_notice !== '') {
            $lines[] = ['text' => 'Régime fiscal : '.$line->tax_legal_notice, 'size' => 8, 'gap' => 18];
        } else {
            $lines[] = ['text' => '', 'gap' => 14];
        }

        $lines[] = ['text' => 'TOTAUX', 'size' => 11, 'bold' => true, 'gap' => 14];
        $lines[] = ['text' => $this->pad('Total HT', 50).$this->money($invoice->amount_ht_cents, $currency), 'size' => 10, 'gap' => 12];
        $lines[] = [
            'text' => $this->pad('TVA ('.$vatRate.')', 50).$this->money($invoice->vat_amount_cents, $currency),
            'size' => 10,
            'gap' => 12,
        ];
        $lines[] = [
            'text' => $this->pad('Total TTC', 50).$this->money($invoice->amount_ttc_cents, $currency),
            'size' => 12,
            'bold' => true,
            'gap' => 20,
        ];

        $lines[] = ['text' => 'PAIEMENT', 'size' => 11, 'bold' => true, 'gap' => 14];
        $lines[] = ['text' => 'Conditions : '.($invoice->payment_terms ?: 'Comptant'), 'size' => 10, 'gap' => 12];
        $lines[] = ['text' => 'Mode de paiement : '.$invoice->payment_method_label, 'size' => 10, 'gap' => 12];
        $lines[] = ['text' => 'Échéance : payable à réception (paiement comptant).', 'size' => 10, 'gap' => 12];
        $lines[] = ['text' => 'Statut document : '.$this->statusLabel($invoice->status), 'size' => 10, 'gap' => 18];

        $lines[] = ['text' => 'MENTIONS LÉGALES', 'size' => 11, 'bold' => true, 'gap' => 14];
        foreach ($this->wrap($this->legalNotices($seller), 95) as $noticeLine) {
            $lines[] = ['text' => $noticeLine, 'size' => 7.5, 'gap' => 9];
        }

        return $this->pdf->render('Facture '.$invoice->number, $lines);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return list<array{text: string, size?: float, bold?: bool, gap?: float}>
     */
    private function partyBlock(InvoiceParty $party, array $extra, bool $isSeller): array
    {
        $rows = [];
        $identity = $party->legal_name;
        if ($isSeller && filled($party->legal_form)) {
            $identity .= ' — '.$party->legal_form;
        }
        $rows[] = ['text' => $identity, 'size' => 10, 'bold' => true, 'gap' => 12];

        $address = trim(implode(', ', array_filter([
            $party->address_line,
            trim(($party->postal_code ?? '').' '.($party->city ?? '')),
            $party->country,
        ], static fn (?string $v): bool => filled($v))));
        if ($address !== '') {
            $rows[] = ['text' => $address, 'size' => 9, 'gap' => 11];
        }

        if (filled($party->email)) {
            $rows[] = ['text' => 'E-mail : '.$party->email, 'size' => 9, 'gap' => 11];
        }

        $phone = $extra['phone'] ?? null;
        if (is_string($phone) && $phone !== '') {
            $rows[] = ['text' => 'Téléphone : '.$phone, 'size' => 9, 'gap' => 11];
        }

        $website = $extra['website'] ?? null;
        if (is_string($website) && $website !== '') {
            $rows[] = ['text' => 'Site : '.$website, 'size' => 9, 'gap' => 11];
        }

        if (filled($party->company_id)) {
            $rows[] = ['text' => 'SIRET : '.$party->company_id, 'size' => 9, 'gap' => 11];
        }

        $ape = $extra['ape'] ?? null;
        if (is_string($ape) && $ape !== '') {
            $rows[] = ['text' => 'Code APE / NAF : '.$ape, 'size' => 9, 'gap' => 11];
        }

        if (filled($party->vat_number)) {
            $rows[] = ['text' => 'N° TVA intracommunautaire : '.$party->vat_number, 'size' => 9, 'gap' => 11];
        }

        if ($isSeller && filled($party->rcs)) {
            $rows[] = ['text' => 'RCS : '.$party->rcs, 'size' => 9, 'gap' => 11];
        }

        if ($isSeller && filled($party->share_capital)) {
            $rows[] = ['text' => 'Capital social : '.$party->share_capital, 'size' => 9, 'gap' => 11];
        }

        return $rows;
    }

    private function legalNotices(InvoiceParty $seller): string
    {
        $parts = [];

        $parts[] = 'Facture établie conformément aux articles L441-9 et L441-10 du Code de commerce '
            .'et aux dispositions du Code général des impôts relatives à la facturation.';

        $parts[] = 'Pas d\'escompte pour paiement anticipé.';

        $parts[] = 'En cas de retard de paiement, seront exigibles de plein droit, conformément à l\'article L441-10 '
            .'du Code de commerce : des pénalités de retard calculées sur la base de trois fois le taux d\'intérêt '
            .'légal en vigueur, ainsi qu\'une indemnité forfaitaire pour frais de recouvrement de 40 euros '
            .'(art. D441-5 du Code de commerce).';

        if (filled($seller->company_id) || filled($seller->rcs) || filled($seller->share_capital)) {
            $bits = array_filter([
                filled($seller->legal_form) ? (string) $seller->legal_form : null,
                filled($seller->legal_name) ? (string) $seller->legal_name : null,
                filled($seller->company_id) ? 'SIRET '.$seller->company_id : null,
                filled($seller->rcs) ? 'RCS '.$seller->rcs : null,
                filled($seller->share_capital) ? 'capital '.$seller->share_capital : null,
                filled($seller->vat_number) ? 'TVA '.$seller->vat_number : null,
            ]);
            $parts[] = 'Identité du vendeur : '.implode(', ', $bits).'.';
        }

        $parts[] = 'Conservez ce document : il constitue la preuve de la transaction et peut être exigé '
            .'par l\'administration fiscale.';

        return implode(' ', $parts);
    }

    private function money(int $cents, string $currency): string
    {
        return number_format($cents / 100, 2, ',', ' ').' '.$currency;
    }

    private function pad(string $value, int $width, bool $right = false): string
    {
        $len = mb_strlen($value);
        if ($len >= $width) {
            return mb_substr($value, 0, $width);
        }

        $spaces = str_repeat(' ', $width - $len);

        return $right ? $spaces.$value : $value.$spaces;
    }

    private function truncate(string $value, int $max): string
    {
        if (mb_strlen($value) <= $max) {
            return $value;
        }

        return mb_substr($value, 0, max(0, $max - 1)).'…';
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, int $width): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $rows = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if (mb_strlen($candidate) > $width && $current !== '') {
                $rows[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $rows[] = $current;
        }

        return $rows;
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'issued' => 'Émise',
            'paid' => 'Payée',
            'credited' => 'Avoir / créditée',
            'cancelled' => 'Annulée',
            default => $status,
        };
    }
}
