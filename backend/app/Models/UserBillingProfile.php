<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'legal_name',
    'email',
    'address_line',
    'city',
    'postal_code',
    'country',
    'vat_number',
    'stripe_customer_id',
])]
class UserBillingProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
