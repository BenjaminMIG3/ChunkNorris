<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$backend = dirname(__DIR__, 2).'/backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('local') || config('database.default') !== 'mariadb'
    || !in_array(DB::connection()->getConfig('host'), ['localhost', '127.0.0.1'], true)
    || DB::connection()->getDatabaseName() !== 'chunknorris'
    || config('app.url') !== 'http://localhost:8000') {
    exit("Configuration locale ChunkNorris requise.\n");
}

function client(): Illuminate\Http\Client\PendingRequest
{
    return Http::baseUrl('http://localhost:8000/api')->withoutRedirecting()
        ->withOptions(['proxy' => ''])->acceptJson()->timeout(10);
}

function verifyLogin(string $email, string $password, string $role): bool
{
    $login = client()->post('login', compact('email', 'password'));
    $token = $login->json('token');
    if (!$login->ok() || !$token) {
        echo "$email : connexion refusée (HTTP {$login->status()}).\n";
        return false;
    }
    try {
        $me = client()->withToken($token)->get('user');
        $stats = client()->withToken($token)->get('admin/stats');
        $ok = $me->ok() && $me->json('email') === $email && $me->json('role') === $role
            && $stats->status() === ($role === 'admin' ? 200 : 403);
        echo "$email : profil HTTP {$me->status()}, administration HTTP {$stats->status()}.\n";
        if ($ok) {
            echo "Connexion vérifiée ($role) : $email / $password\n";
        }
        return $ok;
    } finally {
        if (client()->withToken($token)->post('logout')->status() !== 204) {
            echo "Révocation du jeton de test non confirmée.\n";
        }
    }
}

try {
    if (client()->get('health')->json('status') !== 'ok') {
        throw new RuntimeException();
    }
    $emails = ['alice@example.com', 'bruno@example.com'];
    DB::transaction(function () use ($emails): void {
        if (DB::table('users')->whereIn('email', $emails)->lockForUpdate()->get()->isEmpty()) {
            if (Artisan::call('db:seed', ['--class' => DemoUserSeeder::class]) !== 0) {
                throw new RuntimeException();
            }
        }
    });
    foreach (User::whereIn('email', $emails)->where('role', 'user')->get() as $user) {
        verifyLogin($user->email, 'password', 'user');
    }

    $email = 'admin.demo@example.test';
    if (User::where('email', $email)->exists()) {
        echo "Compte $email existant, inchangé.\n";
        $password = getenv('CHUNKNORRIS_DEMO_PASSWORD');
        if ($password) {
            verifyLogin($email, $password, 'admin');
        }
    } elseif (in_array('--create-admin', $argv, true)) {
        $password = bin2hex(random_bytes(12));
        User::factory()->admin()->create(['email' => $email, 'password' => $password, 'name' => 'Admin Démo']);
        echo "Compte local créé. Conservez ces identifiants : $email / $password\n";
        if (!verifyLogin($email, $password, 'admin')) {
            exit(1);
        }
    } else {
        echo "Aucun administrateur de démonstration prédéfini.\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Contrôle interrompu : vérifiez Laravel sur localhost:8000 et MariaDB (".$error::class.").\n");
    exit(1);
}
