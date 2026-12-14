<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'invoice_id',
    'role',
    'legal_name',
    'email',
    'address_line',
    'city',
    'postal_code',
    'country',
    'company_id',
    'vat_number',
    'legal_form',
    'rcs',
    'share_capital',
])]
class InvoiceParty extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
