<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TaxRegimeSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $regimes = [
            [
                'code' => 'FR_STANDARD_20',
                'label' => 'TVA France taux normal 20 %',
                'country_code' => 'FR',
                'category' => 'standard',
                'rate_bps' => 2000,
                'untdid_5305' => 'S',
                'legal_notice' => 'TVA au taux normal de 20 %.',
            ],
            [
                'code' => 'FR_REDUCED_10',
                'label' => 'TVA France taux intermédiaire 10 %',
                'country_code' => 'FR',
                'category' => 'reduced',
                'rate_bps' => 1000,
                'untdid_5305' => 'S',
                'legal_notice' => 'TVA au taux intermédiaire de 10 %.',
            ],
            [
                'code' => 'FR_REDUCED_5_5',
                'label' => 'TVA France taux réduit 5,5 %',
                'country_code' => 'FR',
                'category' => 'reduced',
                'rate_bps' => 550,
                'untdid_5305' => 'S',
                'legal_notice' => 'TVA au taux réduit de 5,5 %.',
            ],
            [
                'code' => 'FR_SUPER_REDUCED_2_1',
                'label' => 'TVA France taux particulier 2,1 %',
                'country_code' => 'FR',
                'category' => 'super_reduced',
                'rate_bps' => 210,
                'untdid_5305' => 'S',
                'legal_notice' => 'TVA au taux particulier de 2,1 %.',
            ],
            [
                'code' => 'FR_FRANCHISE',
                'label' => 'Franchise en base de TVA (art. 293 B CGI)',
                'country_code' => 'FR',
                'category' => 'franchise',
                'rate_bps' => 0,
                'untdid_5305' => 'E',
                'legal_notice' => 'TVA non applicable, art. 293 B du CGI.',
            ],
            [
                'code' => 'EU_REVERSE_CHARGE',
                'label' => 'Autoliquidation TVA UE',
                'country_code' => 'EU',
                'category' => 'reverse_charge',
                'rate_bps' => 0,
                'untdid_5305' => 'AE',
                'legal_notice' => 'Autoliquidation — reverse charge.',
            ],
            [
                'code' => 'EXPORT_ZERO',
                'label' => 'Exportation / hors champ (0 %)',
                'country_code' => 'XX',
                'category' => 'zero',
                'rate_bps' => 0,
                'untdid_5305' => 'Z',
                'legal_notice' => 'Exonération ou hors champ de TVA (taux zéro).',
            ],
        ];

        foreach ($regimes as $regime) {
            DB::table('tax_regimes')->updateOrInsert(
                ['code' => $regime['code']],
                $regime + [
                    'is_active' => true,
                    'valid_from' => null,
                    'valid_to' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }
}
