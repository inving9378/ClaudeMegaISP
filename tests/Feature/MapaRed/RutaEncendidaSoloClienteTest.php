<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\RutaEncendidaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #3153 — la ruta de un cliente resalta solo a ese cliente, y una caja de paso no aporta clientes aunque los
 * tenga ligados por nomenclatura. Datos genéricos. Correr por nombre de archivo.
 */
class RutaEncendidaSoloClienteTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(float $lng, string $dialog = 'junction_box'): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$lng, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => $lng]);
    }

    private function port(string $tipoDev, int $caja, string $tipo, ?int $cliente = null): int
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => $tipoDev, 'type' => $tipoDev, 'layer_id' => $caja]);

        return DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cliente]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja, int $ea = 0, int $eb = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    private function cliente(float $lng): int
    {
        $u = \App\Models\User::forceCreate(['name' => 'Prueba', 'login_user' => $l = 'prueba_3153_'.uniqid(), 'email' => $l.'@sistema.local', 'estado' => 'activo'])->id;
        $client = DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u]);

        return DB::table('client_main_information')->insertGetId(['client_id' => $client, 'name' => 'Cliente prueba', 'geodata' => '0.0001,'.$lng, 'estado' => 'Activo']);
    }

    private function ligar(int $cmi, int $caja): void
    {
        DB::table('nomenclatures')->insert(['client_id' => DB::table('client_main_information')->where('id', $cmi)->value('client_id'), 'mapared_layer_id' => $caja, 'name' => 'N'.$cmi]);
    }

    public function test_ruta_de_cliente_solo_resalta_al_buscado_y_la_caja_de_paso_no_aporta(): void
    {
        $site = $this->caja(0, 'site');
        $paso = $this->caja(5);
        $fin = $this->caja(10);
        $cable = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, 0], [0, 10]]), 'distance' => 1000]);
        foreach ([$site, $paso, $fin] as $c) {
            DB::table('mapared_layers_routes')->insert(['route_id' => $cable, 'layer_id' => $c, 'input' => 1]);
        }
        $fibra = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $cable]);

        [$buscado, $vecino, $dePaso] = [$this->cliente(10.001), $this->cliente(10.002), $this->cliente(5.001)];
        $this->ligar($buscado, $fin);
        $this->ligar($vecino, $fin);
        $this->ligar($dePaso, $paso);

        $pon = $this->port('olt', $site, 'out');
        $odf = $this->port('odf', $site, 'in');
        $puertoCliente = $this->port('client', $fin, 'in', $buscado);
        $this->une(P::class, $pon, P::class, $odf, $site);
        $this->une(P::class, $odf, F::class, $fibra, $site, 0, 1);
        $this->une(F::class, $fibra, P::class, $puertoCliente, $fin, 1, 0);

        Cache::flush();
        $servicio = app(RutaEncendidaService::class);

        $r = $servicio->calcular($puertoCliente);
        $this->assertSame([$buscado], array_column($r['clientes_mapa'], 'id'));
        $this->assertSame(1, $r['total_clientes']);
        $cajas = array_column($r['cajas'], null, 'id');
        $this->assertTrue($cajas[$paso]['por_paso']);
        $this->assertSame([], $cajas[$paso]['cliente_ids']);

        // Desde la OLT: la caja de paso sigue sin aportar.
        $r = $servicio->calcular($pon);
        $cajas = array_column($r['cajas'], null, 'id');
        $this->assertSame(0, $cajas[$paso]['clientes']);
        $this->assertNotContains($dePaso, array_column($r['clientes_mapa'], 'id'));
    }
}
