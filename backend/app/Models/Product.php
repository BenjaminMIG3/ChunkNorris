<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'code',
    'name',
    'description',
    'type',
    'credits',
    'unit_price_ht_cents',
    'tax_regime_id',
    'currency',
    'duration_days',
    'stripe_price_id',
    'is_active',
])]
class Product extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'unit_price_ht_cents' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
