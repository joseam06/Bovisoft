<?php

// Isolated fictitious UI fixture. No .env, real mail or production services.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = sys_get_temp_dir().'/bovisoft-collaboration-browser-'.substr(sha1(dirname(__DIR__, 2)), 0, 12).'.sqlite';
if (PHP_SAPI === 'cli') {
    if (($argv[1] ?? '') !== 'prepare' || ! getenv('BOVISOFT_BROWSER_TEST_PASSWORD')) {
        throw new RuntimeException('Usa prepare y una contraseña ficticia en BOVISOFT_BROWSER_TEST_PASSWORD.');
    }
    if (! file_exists($database)) touch($database);
    $app = Tests\Support\FincasApplication::create($database, browser: true);
    if (Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]) !== 0) throw new RuntimeException('Migración de fixture fallida');
    foreach (['owner', 'google-pending'] as $type) {
        if (App\Models\User::where('email', $type.'@example.test')->exists()) continue;
        $user = new App\Models\User(['name' => 'Prueba ficticia '.$type, 'email' => $type.'@example.test', 'password' => getenv('BOVISOFT_BROWSER_TEST_PASSWORD')]);
        $user->forceFill(['email_verified_at' => now(), 'account_role' => $type === 'owner' ? 'propietario' : null,
            'google_id' => $type === 'owner' ? null : 'test-google-role-'.bin2hex(random_bytes(8))])->save();
    }
    echo "Fixture ficticio de colaboración preparado. Correo de pruebas, sin envíos reales.\n";
    exit;
}
if (PHP_SAPI !== 'cli-server' || ! file_exists($database)) { http_response_code(503); exit; }
$public = realpath(dirname(__DIR__, 2).'/public');
$asset = realpath($public.rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/'));
if ($asset && str_starts_with($asset, $public.DIRECTORY_SEPARATOR) && is_file($asset)) return false;
$app = Tests\Support\FincasApplication::create($database, browser: true);
Illuminate\Support\Facades\Notification::fake();
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
