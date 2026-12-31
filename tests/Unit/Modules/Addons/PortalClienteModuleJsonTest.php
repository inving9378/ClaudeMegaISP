<?php

namespace Tests\Unit\Modules\Addons;

use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\TestCase; // PHPUnit puro: arranca la app solo para leer rutas, sin BD ni migraciones.

/**
 * #3901: module.json del Portal Cliente debe declarar las rutas de la app de clientes
 * (/portal/app/*, /portal/api/app/*) y las de promociones del personal.
 */
class PortalClienteModuleJsonTest extends TestCase
{
    private function declarados(): array
    {
        $json = json_decode(file_get_contents(__DIR__ . '/../../../../app/Modules/Addons/PortalCliente/module.json'), true);
        $this->assertIsArray($json, 'module.json no es JSON válido');

        $out = [];
        foreach ($json['api_endpoints'] as $e) {
            $this->assertNotEmpty($e['description']);
            $this->assertNotEmpty($e['scope']);
            $out[] = $e['method'] . ' ' . $e['path'];
        }
        return $out;
    }

    public function test_declara_las_rutas_de_la_app_y_de_promociones(): void
    {
        $app = require __DIR__ . '/../../../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        $declarados = $this->declarados();
        $this->assertSame($declarados, array_values(array_unique($declarados)), 'rutas repetidas en module.json');

        $faltan = [];
        foreach ($app['router']->getRoutes() as $ruta) {
            $uri = '/' . ltrim($ruta->uri(), '/');
            if (! preg_match('#^/(portal/app/|portal/api/app/|configuracion/portal-cliente/promociones)#', $uri)) {
                continue;
            }
            foreach (array_diff($ruta->methods(), ['HEAD']) as $m) {
                if (! in_array("$m $uri", $declarados, true)) {
                    $faltan[] = "$m $uri";
                }
            }
        }
        $this->assertSame([], $faltan, 'Rutas sin declarar en module.json');
    }
}
