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

/** Item #2051 — la luz respeta cortes y entradas del hilo (segmentos). Datos genéricos. Correr por nombre de archivo. */
class RutaLuzSegmentosTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(string $dialog, float $lng): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$dialog, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => $lng]);
    }

    /** @param array<int,int[]> $entradas caja → entradas del cable en esa caja */
    private function cable(float $desde, float $hasta, array $entradas): array
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, $desde], [0, $hasta]]), 'distance' => 1000]);
        foreach ($entradas as $caja => $es) {
            foreach ($es as $e) {
                DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => $e]);
            }
        }
        $f = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);

        return [$l, $f];
    }

    private function corta(int $fibra, int $caja): void
    {
        DB::table('mapared_fibers_cut')->insert(['fiber_id' => $fibra, 'layer_id' => $caja, 'state' => 'close', 'current_input' => 1]);
    }

    private function dev(string $tipo, ?int $caja = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $caja]);
    }

    private function port(int $dev, string $tipo, string $n = '1', ?int $cli = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cli]);
    }

    private function cliente(int $caja, int $id): int
    {
        return $this->port($this->dev('client', $caja), 'in', '1', $id);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja, int $ea = 0, int $eb = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    /** PON → ODF → hilo (entrada `$entrada` del cable en el site). */
    private function pon(int $site, int $fibra, int $entrada): int
    {
        $pon = $this->port($this->dev('olt', $site), 'out');
        $odf = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odf, $site);
        $this->une(P::class, $odf, F::class, $fibra, $site, 0, $entrada);

        return $pon;
    }

    private function ruta(int $pon): array
    {
        return app(RutaLuzService::class)->desdePuertoPon($pon);
    }

    private function clientes(array $r): array
    {
        $ids = array_values(array_filter(array_map(fn ($n) => $n['tipo'] === 'puerto_cliente' ? $n['puerto_id'] : null, $r['nodos'])));
        sort($ids);

        return $ids;
    }

    public function test_el_corte_detiene_la_luz_y_el_empalme_sigue_solo_hacia_adelante(): void
    {
        [$site, $mufa, $nap, $lejos] = [$this->caja('site', 0), $this->caja('junction_box', 4), $this->caja('service_box', 6), $this->caja('junction_box', 8)];
        [$capaA, $a] = $this->cable(0, 10, [$site => [1], $mufa => [1, 2], $lejos => [3]]);
        [$capaB, $b] = $this->cable(4, 6, [$mufa => [3], $nap => [1]]);
        $this->corta($a, $mufa);
        $pon = $this->pon($site, $a, 1);
        $this->une(F::class, $a, F::class, $b, $mufa, 1, 3);
        $sp = $this->dev('splitter', $nap);
        $in = $this->port($sp, 'in');
        $this->une(F::class, $b, P::class, $in, $nap, 1);
        $esperados = [];
        foreach ([1, 2] as $k) { // el splitter sí ramifica
            $c = $this->cliente($nap, 880000 + $k);
            $this->une(P::class, $this->port($sp, 'out', (string) $k), P::class, $c, $nap);
            $esperados[] = $c;
        }
        // más allá del corte: otro segmento, esta luz no llega
        $ajeno = $this->cliente($lejos, 880009);
        $this->une(F::class, $a, P::class, $ajeno, $lejos, 3);

        $r = $this->ruta($pon);
        $this->assertSame($esperados, $this->clientes($r));
        $this->assertSame(0, $r['sin_dato']);
        $tramos = array_values(array_filter($r['nodos'], fn ($n) => $n['tipo'] === 'tramo'));
        $this->assertSame([$capaA, $capaB], array_column($tramos, 'cable_id')); // sin regresar al site por B ni por A
        $this->assertEqualsWithDelta(4, max(array_column($tramos[0]['recorte']['coords'], 1)), 0.001);

        $encendida = app(RutaEncendidaService::class)->calcular($pon);
        $this->assertCount(2, $encendida['tramos']);
        $this->assertNotContains($lejos, array_column($encendida['cajas'], 'id'));
        $this->assertSame([$pon], app(RutaLuzService::class)->ponsDesdePuerto($in));
        $this->assertSame([], app(RutaLuzService::class)->ponsDesdePuerto($ajeno));
    }

    public function test_el_hilo_que_pasa_sin_corte_no_se_derrama_en_la_caja_intermedia(): void
    {
        [$site, $paso, $fin] = [$this->caja('site', 0), $this->caja('junction_box', 4), $this->caja('service_box', 8)];
        [, $a] = $this->cable(0, 8, [$site => [1], $paso => [1, 2], $fin => [1]]);
        $pon = $this->pon($site, $a, 1);
        $bueno = $this->cliente($fin, 880011);
        $this->une(F::class, $a, P::class, $bueno, $fin, 1);
        $dudoso = $this->cliente($paso, 880012);
        $this->une(F::class, $a, P::class, $dudoso, $paso, 2);

        $r = $this->ruta($pon);
        $this->assertSame([$bueno], $this->clientes($r));
        $this->assertSame(1, $r['sin_dato']);
        $this->assertContains(SegmentosHilo::SIN_CORTE, array_column($r['nodos'], 'motivo'));
        $this->assertSame(SegmentosHilo::SIN_CORTE, app(RutaEncendidaService::class)->calcular($pon)['avisos'][0]['motivo']);
        $this->assertSame([], app(RutaLuzService::class)->ponsDesdePuerto($dudoso));
    }

    public function test_dos_pon_en_segmentos_distintos_del_mismo_hilo_ven_solo_el_suyo(): void
    {
        [$s1, $mufa, $s2] = [$this->caja('site', 0), $this->caja('junction_box', 4), $this->caja('site', 8)];
        [, $a] = $this->cable(0, 8, [$s1 => [1], $mufa => [1, 2], $s2 => [1]]);
        $this->corta($a, $mufa);
        $pon1 = $this->pon($s1, $a, 1);
        $pon2 = $this->pon($s2, $a, 1);
        $c1 = $this->cliente($mufa, 880021);
        $c2 = $this->cliente($mufa, 880022);
        $this->une(F::class, $a, P::class, $c1, $mufa, 1);
        $this->une(F::class, $a, P::class, $c2, $mufa, 2);

        $this->assertSame([$c1], $this->clientes($this->ruta($pon1)));
        $this->assertSame([$c2], $this->clientes($this->ruta($pon2)));
        $luz = app(RutaLuzService::class);
        $this->assertSame([$pon1], $luz->ponsDesdePuerto($c1));
        $this->assertSame([$pon2], $luz->ponsDesdePuerto($c2));
    }

    public function test_union_sin_entrada_en_una_caja_con_corte_corta_la_rama_con_motivo(): void
    {
        [$site, $mufa] = [$this->caja('site', 0), $this->caja('junction_box', 4)];
        [, $a] = $this->cable(0, 8, [$site => [1], $mufa => [1, 2]]);
        $this->corta($a, $mufa);
        $pon = $this->pon($site, $a, 1);
        $this->une(F::class, $a, P::class, $this->cliente($mufa, 880031), $mufa);

        $r = $this->ruta($pon);
        $this->assertSame([], $this->clientes($r));
        $this->assertSame(1, $r['sin_dato']);
        $this->assertContains(SegmentosHilo::SIN_ENTRADA, array_column($r['nodos'], 'motivo'));
    }
}
