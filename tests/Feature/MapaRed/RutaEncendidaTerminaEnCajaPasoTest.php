<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\RutaEncendidaService;
use App\Modules\Addons\MapaRed\Services\RutaLuzService;
use App\Modules\Addons\MapaRed\Support\SegmentosHilo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #2769 (caso b de #2645) — regresión: una ruta encendida que TERMINA en una caja de paso (el hilo se fusiona
 * consigo mismo E1↔E2 sin corte) no emite nodo «sin dato» ni aviso; un hueco REAL (unión ajena sin corte) sí sale,
 * con el nombre de la caja. Datos genéricos, sin ids ni nombres reales. Correr por nombre de archivo, BD *_test.
 */
class RutaEncendidaTerminaEnCajaPasoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(string $dialog, float $lng, string $nombre): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => $nombre, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => $lng]);
    }

    /** @param array<int,int[]> $entradas */
    private function cable(array $entradas): int
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, 0], [0, 8]]), 'distance' => 1000]);
        foreach ($entradas as $caja => $es) {
            foreach ($es as $e) {
                DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => $e]);
            }
        }

        return DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);
    }

    private function port(string $tipo, int $caja, string $io, ?int $cli = null): int
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $caja]);

        return DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => $io, 'device_id' => $dev, 'client_id' => $cli]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja, int $ea = 0, int $eb = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    /** Site → cable → caja de paso donde el hilo termina, fusionado consigo mismo E1↔E2 sin corte. */
    private function rutaQueTerminaEnPaso(): array
    {
        $site = $this->caja('site', 0, 'Site prueba');
        $paso = $this->caja('junction_box', 8, 'Caja de paso prueba');
        $h = $this->cable([$site => [1], $paso => [1, 2]]);
        $pon = $this->port('olt', $site, 'out');
        $odf = $this->port('odf', $site, 'in');
        $this->une(P::class, $pon, P::class, $odf, $site);
        $this->une(P::class, $odf, F::class, $h, $site, 0, 1);
        $this->une(F::class, $h, F::class, $h, $paso, 1, 2);

        return [$pon, $paso, $h];
    }

    public function test_ruta_que_termina_en_caja_de_paso_no_emite_sin_dato_ni_aviso(): void
    {
        [$pon, $paso] = $this->rutaQueTerminaEnPaso();

        $r = app(RutaLuzService::class)->desdePuertoPon($pon);
        $this->assertSame(0, $r['sin_dato']);
        $this->assertSame([], array_values(array_filter($r['nodos'], fn ($n) => ! empty($n['sin_dato']))));
        $this->assertNotContains(SegmentosHilo::SIN_CORTE, array_column($r['nodos'], 'motivo'));

        $e = app(RutaEncendidaService::class)->calcular($pon);
        $this->assertSame([], $e['avisos'] ?? []);
        $this->assertCount(1, $e['tramos']);
    }

    public function test_un_hueco_real_sigue_saliendo_sin_dato_con_el_nombre_de_la_caja(): void
    {
        $site = $this->caja('site', 0, 'Site prueba');
        $paso = $this->caja('junction_box', 4, 'Caja hueco prueba');
        $fin = $this->caja('service_box', 8, 'Caja final prueba');
        $h = $this->cable([$site => [1], $paso => [1, 2], $fin => [1]]);
        $pon = $this->port('olt', $site, 'out');
        $odf = $this->port('odf', $site, 'in');
        $this->une(P::class, $pon, P::class, $odf, $site);
        $this->une(P::class, $odf, F::class, $h, $site, 0, 1);
        // unión AJENA (cliente) colgada en la caja intermedia sin corte registrado: hueco real
        $this->une(F::class, $h, P::class, $this->port('client', $paso, 'in', 880101), $paso, 2);

        $r = app(RutaLuzService::class)->desdePuertoPon($pon);
        $this->assertSame(1, $r['sin_dato']);
        $aviso = app(RutaEncendidaService::class)->calcular($pon)['avisos'][0];
        $this->assertSame(SegmentosHilo::SIN_CORTE, $aviso['motivo']);
        $this->assertSame('Caja hueco prueba', $aviso['detalle'][0]['caja']);
        $this->assertSame($paso, $aviso['detalle'][0]['caja_id']);
    }
}
