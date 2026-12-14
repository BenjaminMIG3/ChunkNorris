<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catalogue crédits PME (HT, TVA 20 % à la facturation).
 * 1 crédit = 1 requête chat. Remise volume sur les packs vs l’unité.
 */
final class ProductCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TaxRegimeSeeder::class);

        $taxId = DB::table('tax_regimes')->where('code', 'FR_STANDARD_20')->value('id');
        if ($taxId === null) {
            return;
        }

        /**
         * Prix HT en centimes. €/crédit décroissant :
         * unité 0,25 € → packs jusqu’à ~0,10 €.
         *
         * @var list<array{code: string, name: string, description: string, type: string, credits: int, unit_price_ht_cents: int}>
         */
        $catalog = [
            [
                'code' => 'UNIT_1',
                'name' => '1 crédit',
                'description' => 'Achat à l’unité — idéal pour tester une requête.',
                'type' => 'credits_unit',
                'credits' => 1,
                'unit_price_ht_cents' => 25,
            ],
            [
                'code' => 'PACK_25',
                'name' => 'Pack 25 crédits',
                'description' => 'Petit pack — ~0,18 € HT / crédit (−28 % vs unité).',
                'type' => 'credits_pack',
                'credits' => 25,
                'unit_price_ht_cents' => 450,
            ],
            [
                'code' => 'PACK_50',
                'name' => 'Pack 50 crédits',
                'description' => 'Pack standard — ~0,16 € HT / crédit (−36 % vs unité).',
                'type' => 'credits_pack',
                'credits' => 50,
                'unit_price_ht_cents' => 800,
            ],
            [
                'code' => 'PACK_100',
                'name' => 'Pack 100 crédits',
                'description' => 'Pack équipe — ~0,14 € HT / crédit (−44 % vs unité).',
                'type' => 'credits_pack',
                'credits' => 100,
                'unit_price_ht_cents' => 1400,
            ],
            [
                'code' => 'PACK_300',
                'name' => 'Pack 300 crédits',
                'description' => 'Usage intensif — ~0,12 € HT / crédit (−52 % vs unité).',
                'type' => 'credits_pack',
                'credits' => 300,
                'unit_price_ht_cents' => 3600,
            ],
            [
                'code' => 'PACK_1000',
                'name' => 'Pack 1000 crédits',
                'description' => 'Volume PME — ~0,10 € HT / crédit (−60 % vs unité).',
                'type' => 'credits_pack',
                'credits' => 1000,
                'unit_price_ht_cents' => 9900,
            ],
        ];

        foreach ($catalog as $row) {
            Product::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'type' => $row['type'],
                    'credits' => $row['credits'],
                    'unit_price_ht_cents' => $row['unit_price_ht_cents'],
                    'tax_regime_id' => $taxId,
                    'currency' => 'EUR',
                    'is_active' => true,
                ],
            );
        }
    }
}
