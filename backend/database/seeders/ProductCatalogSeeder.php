<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class ProductCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TaxRegimeSeeder::class);

        $taxId = DB::table('tax_regimes')->where('code', 'FR_STANDARD_20')->value('id');
        if ($taxId === null) {
            return;
        }

        Product::query()->updateOrCreate(
            ['code' => 'PACK_50'],
            [
                'name' => 'Pack 50 crédits',
                'description' => 'Achat simulé — 50 crédits',
                'type' => 'credits_pack',
                'credits' => 50,
                'unit_price_ht_cents' => 900,
                'tax_regime_id' => $taxId,
                'currency' => 'EUR',
                'is_active' => true,
            ],
        );
    }
}
