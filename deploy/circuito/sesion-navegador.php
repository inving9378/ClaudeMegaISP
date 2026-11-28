<?php
/**
 * Abre una sesión de navegador de pruebas SIN tocar permisos (item #1880).
 *
 * Uso:  php deploy/circuito/sesion-navegador.php <login_user> [--dir=/ruta/sessions]
 *
 * Crea la sesión con el manejador de sesión de Laravel (no con touch/chmod): la carpeta
 * storage/framework/sessions del principal tiene setgid www-data, así que el archivo nace
 * legible por php-fpm. Imprime nombre y valor de la cookie para inyectarla en el navegador.
 *
 * ⛔ NO hagas chmod/chown sobre la carpeta ni el archivo de sesión. Si algo falla, avisa; no "arregles" permisos.
 * Las pruebas phpunit no necesitan esto: usan SESSION_DRIVER=array.
 */

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Contracts\Console\Kernel;

$login = $argv[1] ?? null;
if (! $login || str_starts_with($login, '--')) {
    fwrite(STDERR, "Uso: php deploy/circuito/sesion-navegador.php <login_user> [--dir=/ruta/sessions]\n");
    exit(1);
}
$dir = '/var/www/megaisp/storage/framework/sessions';
foreach (array_slice($argv, 2) as $a) {
    if (str_starts_with($a, '--dir=')) {
        $dir = substr($a, 6);
    }
}

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! is_dir($dir) || ! is_writable($dir)) {
    fwrite(STDERR, "La carpeta de sesiones $dir no existe o no es escribible. NO hagas chmod; avisa en el item.\n");
    exit(2);
}

$user = \App\Models\User::where('login_user', $login)->first();
if (! $user) {
    fwrite(STDERR, "No existe el usuario con login_user=$login en esta base.\n");
    exit(3);
}

config(['session.files' => $dir, 'session.driver' => 'file']);
$app['session']->forgetDrivers();
$store = $app['session']->driver();
$store->setId($store->getId());
$store->start();
$guard = \Illuminate\Support\Facades\Auth::guard('web');
$store->put($guard->getName(), $user->getAuthIdentifier());
$store->put('password_hash_web', $user->getAuthPassword());
$store->regenerateToken();
// php-fpm también tiene que ESCRIBIR el archivo al final de cada petición: nace 0664 (grupo www-data).
umask(0002);
$store->save();

$nombre = config('session.cookie');
$valor = $app['encrypter']->encrypt(CookieValuePrefix::create($nombre, $app['encrypter']->getKey()) . $store->getId(), (bool) \Illuminate\Cookie\Middleware\EncryptCookies::serialized($nombre));

echo "cookie_nombre=$nombre\n";
echo "cookie_valor=" . rawurlencode($valor) . "\n";
echo "archivo=$dir/" . $store->getId() . "\n";
echo "Inyecta la cookie en el navegador. NO hagas chmod/chown: el archivo ya nace legible y escribible por php-fpm.\n";
