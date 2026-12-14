<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'product_id',
    'tax_regime_id',
    'credits_granted',
    'currency',
    'amount_ht_cents',
    'vat_amount_cents',
    'amount_ttc_cents',
    'status',
    'subscription_ends_at',
])]
class Purchase extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credits_granted' => 'integer',
            'amount_ht_cents' => 'integer',
            'vat_amount_cents' => 'integer',
            'amount_ttc_cents' => 'integer',
            'subscription_ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
