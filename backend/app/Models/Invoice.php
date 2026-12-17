<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'purchase_id',
    'payment_id',
    'number',
    'status',
    'currency',
    'amount_ht_cents',
    'vat_amount_cents',
    'amount_ttc_cents',
    'payment_method_label',
    'payment_means_code',
    'payment_terms',
    'profile_id',
    'pdf_path',
    'xml_path',
    'ubl_path',
    'issued_at',
    'created_at',
])]
class Invoice extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_ht_cents' => 'integer',
            'vat_amount_cents' => 'integer',
            'amount_ttc_cents' => 'integer',
            'issued_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return HasMany<InvoiceParty, $this> */
    public function parties(): HasMany
    {
        return $this->hasMany(InvoiceParty::class);
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }
}
