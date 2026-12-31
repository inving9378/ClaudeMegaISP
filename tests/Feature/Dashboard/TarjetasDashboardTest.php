<?php

namespace Tests\Feature\Dashboard;

use App\Models\Router;
use App\Modules\Core\Dashboard\Controllers\HomeController;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TarjetasDashboardTest extends TestCase
{
    private function crearRouter(string $titulo, ?string $estado): void
    {
        $r = Router::create(['title' => $titulo]);
        DB::table('routers')->where('id', $r->id)->update(['mikrotik_last_status' => $estado]);
    }

    private function tarjeta(): array
    {
        return (new HomeController())->getHomeStatisticsForTarjetsByStatus()['Devices'];
    }

    public function test_sin_dispositivos_caidos_da_cero(): void
    {
        DB::table('routers')->delete();
        $this->crearRouter('router-prueba-a', 'up');
        $this->crearRouter('router-prueba-b', null);

        $t = $this->tarjeta();
        $this->assertSame(0, $t['total']);
        $this->assertEquals(0, $t['porcent']);
    }

    public function test_dos_dispositivos_sin_respuesta(): void
    {
        DB::table('routers')->delete();
        $this->crearRouter('router-prueba-a', 'down');
        $this->crearRouter('router-prueba-b', 'down');
        $this->crearRouter('router-prueba-c', 'up');
        $this->crearRouter('router-prueba-d', 'up');

        $t = $this->tarjeta();
        $this->assertSame(2, $t['total']);
        $this->assertEquals(50, $t['porcent']);
    }
}
