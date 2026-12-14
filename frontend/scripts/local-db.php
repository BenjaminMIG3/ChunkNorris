<?php

declare(strict_types=1);

use Database\Seeders\DemoUserSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$backend = dirname(__DIR__, 2).'/backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('local') || config('database.default') !== 'mariadb'
    || !in_array(DB::connection()->getConfig('host'), ['localhost', '127.0.0.1'], true)
    || DB::connection()->getDatabaseName() !== 'chunknorris') {
    fwrite(STDERR, "Arrêt : base MariaDB locale chunknorris attendue.\n");
    exit(1);
}

try {
    DB::selectOne('SELECT 1');
    echo "MariaDB accessible.\n";
    if (in_array('--demo', $argv, true)) {
        DB::transaction(function (): void {
            // Les seeders utilisent updateOrCreate et updateOrInsert.
            // Ne jamais les appliquer sur des données déjà présentes.
            $existing = DB::table('users')->whereIn('email', ['alice@example.com', 'bruno@example.com'])
                ->lockForUpdate()->get();
            if ($existing->isEmpty()) {
                if (Artisan::call('db:seed', ['--class' => DemoUserSeeder::class]) !== 0) {
                    throw new RuntimeException('DemoUserSeeder');
                }
                echo "Comptes Alice et Bruno ajoutés dans la transaction.\n";
            } else {
                echo "Compte de démonstration existant, aucun identifiant modifié.\n";
            }

            if (DB::table('products')->lockForUpdate()->get()->isEmpty()
                && DB::table('tax_regimes')->lockForUpdate()->get()->isEmpty()) {
                if (Artisan::call('db:seed', ['--class' => ProductCatalogSeeder::class]) !== 0) {
                    throw new RuntimeException('ProductCatalogSeeder');
                }
            }
        });
    }
    echo 'Comptes de démonstration vérifiés : '.DB::table('users')
        ->whereIn('email', ['alice@example.com', 'bruno@example.com'])
        ->whereNotNull('email_verified_at')->whereNull('disabled_at')->count()."\n";
    echo 'Administrateurs actifs : '.DB::table('users')->where('role', 'admin')
        ->whereNull('disabled_at')->count()."\n";
    echo 'Packs actifs : '.DB::table('products')->where('is_active', 1)->count()."\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Vérification MariaDB impossible. Vérifiez le service, la configuration et les migrations.\n");
    exit(1);
}
