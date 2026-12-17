<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\UserBillingProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserBillingProfile
 */
class BillingProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'legal_name' => $this->legal_name,
            'email' => $this->email,
            'address_line' => $this->address_line,
            'city' => $this->city,
            'postal_code' => $this->postal_code,
            'country' => $this->country,
            'vat_number' => $this->vat_number,
        ];
    }
}
