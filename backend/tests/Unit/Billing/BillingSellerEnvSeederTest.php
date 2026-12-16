<?php

declare(strict_types=1);

namespace Tests\Unit\Billing;

use Database\Seeders\BillingSellerEnvSeeder;
use Tests\TestCase;

final class BillingSellerEnvSeederTest extends TestCase
{
    public function test_apply_defaults_fills_and_is_idempotent(): void
    {
        $seeder = new BillingSellerEnvSeeder;
        $contents = "APP_ENV=local\nBILLING_SELLER_NAME=\nBILLING_SELLER_CITY=\n";

        $first = $seeder->applyDefaults($contents, true);
        $this->assertGreaterThan(0, $first);
        $this->assertStringContainsString('BILLING_SELLER_NAME="ChunkNorris SAS"', $contents);
        $this->assertStringContainsString('BILLING_SELLER_SIRET=90123456700018', $contents);
        $this->assertStringContainsString('BILLING_SELLER_APE=6201Z', $contents);

        $second = $seeder->applyDefaults($contents, true);
        $this->assertSame(0, $second);
    }

    public function test_production_mode_does_not_overwrite_custom_values(): void
    {
        $seeder = new BillingSellerEnvSeeder;
        $contents = "BILLING_SELLER_NAME=\"Ma Societe SARL\"\nBILLING_SELLER_CITY=\n";

        $updated = $seeder->applyDefaults($contents, false);
        $this->assertGreaterThan(0, $updated);
        $this->assertStringContainsString('BILLING_SELLER_NAME="Ma Societe SARL"', $contents);
        $this->assertStringContainsString('BILLING_SELLER_CITY=Paris', $contents);
    }
}
