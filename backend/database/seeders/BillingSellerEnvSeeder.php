<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Identité vendeur plateforme (mentions légales facture) dans le `.env` racine.
 * Idempotent : relançable à chaque démarrage Docker.
 */
final class BillingSellerEnvSeeder extends Seeder
{
    /**
     * Démo FR réaliste (SAS) — ne pas utiliser en prod réelle sans remplacement.
     *
     * @var array<string, string>
     */
    public const DEFAULTS = [
        'BILLING_INVOICE_PREFIX' => 'CN',
        'BILLING_DEFAULT_TAX_REGIME_CODE' => 'FR_STANDARD_20',
        'BILLING_FACTURX_PROFILE' => 'en16931',
        'BILLING_SELLER_NAME' => '"ChunkNorris SAS"',
        'BILLING_SELLER_ADDRESS' => '"42 avenue de la République"',
        'BILLING_SELLER_CITY' => 'Paris',
        'BILLING_SELLER_POSTAL_CODE' => '75011',
        'BILLING_SELLER_COUNTRY' => 'FR',
        'BILLING_SELLER_SIRET' => '90123456700018',
        'BILLING_SELLER_VAT_NUMBER' => 'FR90901234567',
        'BILLING_SELLER_LEGAL_FORM' => 'SAS',
        'BILLING_SELLER_RCS' => '"Paris B 901 234 567"',
        'BILLING_SELLER_SHARE_CAPITAL' => '"10 000 EUR"',
        'BILLING_SELLER_EMAIL' => 'facturation@chunknorris.local',
        'BILLING_SELLER_PHONE' => '"+33 1 84 80 00 00"',
        'BILLING_SELLER_WEBSITE' => 'https://chunknorris.local',
        'BILLING_SELLER_APE' => '6201Z',
    ];

    public function run(): void
    {
        $path = $this->resolveEnvPath();
        if ($path === null) {
            $this->command?->warn('BillingSellerEnvSeeder : aucun .env trouvé, ignoré.');

            return;
        }

        $force = ! in_array((string) config('app.env'), ['production', 'prod'], true);
        $contents = file_get_contents($path);
        if ($contents === false) {
            return;
        }

        $updated = $this->applyDefaults($contents, $force);
        if ($updated === 0) {
            $this->command?->info('BillingSellerEnvSeeder : déjà à jour.');

            return;
        }

        file_put_contents($path, $contents);
        $this->command?->info("BillingSellerEnvSeeder : {$updated} clé(s) vendeur mises à jour.");
    }

    /** @return non-negative-int */
    public function applyDefaults(string &$contents, bool $force): int
    {
        $updated = 0;
        foreach (self::DEFAULTS as $key => $value) {
            if ($this->upsert($contents, $key, $value, $force)) {
                $updated++;
            }
        }

        return $updated;
    }

    public function resolveEnvPath(): ?string
    {
        $override = getenv('BILLING_SELLER_ENV_PATH');
        if (is_string($override) && $override !== '' && is_file($override)) {
            return $override;
        }

        $candidates = [
            base_path('../.env'),
            base_path('.env'),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function upsert(string &$contents, string $key, string $value, bool $force): bool
    {
        $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';
        $line = $key.'='.$value;

        if (preg_match($pattern, $contents, $match) === 1) {
            $current = $match[0];
            $equals = strpos($current, '=');
            $existing = $equals === false ? '' : trim(substr($current, $equals + 1));
            $empty = $existing === '' || str_starts_with(ltrim($current), '#');

            if (! $force && ! $empty) {
                return false;
            }
            if ($current === $line) {
                return false;
            }

            $contents = preg_replace($pattern, $line, $contents, 1) ?? $contents;

            return true;
        }

        $contents = rtrim($contents)."\n".$line."\n";

        return true;
    }
}
