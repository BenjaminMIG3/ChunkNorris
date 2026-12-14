<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'invoice_id',
    'position',
    'label',
    'quantity',
    'unit_code',
    'unit_price_ht_cents',
    'tax_regime_code',
    'tax_category',
    'vat_rate_bps',
    'tax_untdid_5305',
    'tax_legal_notice',
    'line_ht_cents',
    'line_vat_cents',
    'line_ttc_cents',
])]
class InvoiceLine extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
