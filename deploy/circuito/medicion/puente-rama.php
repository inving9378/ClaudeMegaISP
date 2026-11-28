<?php

// Puente de medición: atiende UNA petición de la API del Mapa de red con el código de ESTE worktree (rama sin
// mezclar), mientras la página y la sesión siguen saliendo del 80. Lo usa ducto-lienzo.cjs con PUENTE=1.
// Solo CLI y solo DEV. Entrada por stdin: {"metodo","uri","cuerpo"}; salida: {"status","body"}.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$raiz = dirname(__DIR__, 3);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$p = json_decode(stream_get_contents(STDIN), true);

$app->instance('middleware.disable', true);
$app->booted(function () use ($app) {
    if (! $app->environment('local')) {
        fwrite(STDERR, "Solo DEV\n");
        exit(1);
    }
    $app['auth']->setUser(App\Models\User::where('login_user', 'prueba_admin')->firstOrFail());
});

$request = Illuminate\Http\Request::create($p['uri'], $p['metodo'], [], [], [], [
    'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
], $p['cuerpo'] ?? null);
$request->setUserResolver(fn () => $app['auth']->user());
$response = $kernel->handle($request);
echo json_encode(['status' => $response->getStatusCode(), 'body' => $response->getContent()]);
