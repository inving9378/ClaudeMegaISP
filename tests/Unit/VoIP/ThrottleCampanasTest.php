<?php

namespace Tests\Unit\VoIP;

use Illuminate\Auth\GenericUser;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/**
 * Límites por minuto de Campañas (5-dic). Laravel junta en un solo contador por usuario todos
 * los throttle sin tercer valor: escuchar notas gastaba los intentos de «Probar» del Sandbox.
 * Sin BD: carga routes.php en un router propio y pasa las peticiones por el throttle real.
 */
class ThrottleCampanasTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Container;
        $this->router = new Router(new Dispatcher($app), $app);
        $app->instance('router', $this->router);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);

        require dirname(__DIR__, 3) . '/app/Modules/Addons/CobranzaBlaster/routes.php';
        $this->router->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        parent::tearDown();
    }

    /** Parámetros del throttle de la ruta: [máximo, minutos, prefijo]. */
    private function throttle(string $nombre): array
    {
        $ruta = $this->router->getRoutes()->getByName($nombre);
        $this->assertNotNull($ruta, $nombre);
        $throttle = array_values(preg_grep('/^throttle:/', $ruta->middleware()));
        $this->assertCount(1, $throttle, $nombre);

        return explode(',', substr($throttle[0], strlen('throttle:')));
    }

    private function pasa(ThrottleRequests $middleware, array $parametros): bool
    {
        $peticion = Request::create('/cobranza', 'POST');
        $peticion->setUserResolver(fn () => new GenericUser(['id' => 7]));

        try {
            $middleware->handle($peticion, fn () => new Response('ok'), ...$parametros);
            return true;
        } catch (ThrottleRequestsException) {
            return false;
        }
    }

    public function test_cada_ruta_con_limite_lleva_su_propio_contador(): void
    {
        $escuchar = $this->throttle('cobranza.campanas.escuchar');
        $probar = $this->throttle('cobranza.sandbox.probar');

        $this->assertSame(['20', '1'], array_slice($escuchar, 0, 2));
        $this->assertSame(['10', '1'], array_slice($probar, 0, 2));
        $this->assertNotEmpty($escuchar[2] ?? '', 'escuchar sin prefijo comparte contador');
        $this->assertNotEmpty($probar[2] ?? '', 'probar sin prefijo comparte contador');
        $this->assertNotSame($escuchar[2], $probar[2]);
    }

    public function test_escuchar_notas_no_gasta_los_intentos_de_probar(): void
    {
        $middleware = new ThrottleRequests(new RateLimiter(new Repository(new ArrayStore)));
        $escuchar = $this->throttle('cobranza.campanas.escuchar');
        $probar = $this->throttle('cobranza.sandbox.probar');

        for ($i = 0; $i < 15; $i++) {
            $this->assertTrue($this->pasa($middleware, $escuchar), "escuchar #{$i}");
        }

        for ($i = 0; $i < 10; $i++) {
            $this->assertTrue($this->pasa($middleware, $probar), "probar #{$i} tras escuchar 15 notas");
        }
        $this->assertFalse($this->pasa($middleware, $probar), 'probar sigue topado en 10 por minuto');
    }
}
