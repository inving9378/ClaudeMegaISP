<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaCalculoService;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaService;
use App\Modules\Addons\MapaRed\Services\PresupuestoCajaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #3003 — la ficha de potencia cuenta TODAS las cajas de empalme de la ruta site → caja: la de la fusión registrada,
 * las «de paso» (el cable pasa y el hilo sigue unido consigo mismo) y la de la entrada a un splitter; sin duplicar y
 * sin contar las que están fuera de la ruta. Red sintética (sin datos reales); valores del catálogo; solo megaisp_test.
 */
class EmpalmesRutaCajaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        config(['mapared.optica' => []]);
    }

    private function caja(string $dialog, float $lng, float $lat = 0): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$dialog, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => $lat, 'lng' => $lng]);
    }

    /** Cable recto sobre el ecuador de $desde a $hasta (lng) con su hilo; $entradas = caja => [entradas]. */
    private function cable(array $entradas, float $desde, float $hasta, float $metros = 1000): int
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'troncal prueba', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, $desde], [0, $hasta]]), 'distance' => $metros]);
        foreach ($entradas as $caja => $es) {
            foreach ((array) $es as $e) {
                DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => $e]);
            }
        }

        return DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);
    }

    private function dev(string $tipo, int $caja): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo.' prueba', 'type' => $tipo, 'layer_id' => $caja]);
    }

    private function port(int $dev, string $tipo, string $n = '1'): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $dev]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja, int $ea = 0, int $eb = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    /** Site con OLT (7 dBm capturados) y ODF; devuelve [site, puerto del ODF]. */
    private function site(): array
    {
        $site = $this->caja('site', 0);
        $pon = $this->port($this->dev('olt', $site), 'out');
        DB::table('mapared_devices_ports')->where('id', $pon)->update(['potencia_inicial_dbm' => 7.0]);
        $odf = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odf, $site);

        return [$site, $odf];
    }

    /** Caja de servicio con splitter 1:8 y un cliente en su primera salida; devuelve [caja, entrada del splitter, puerto del cliente]. */
    private function nap(float $lng): array
    {
        $nap = $this->caja('service_box', $lng);
        $sp = $this->dev('splitter', $nap);
        $in = $this->port($sp, 'in');
        $outs = array_map(fn ($n) => $this->port($sp, 'out', (string) $n), range(1, 8));
        $cli = $this->port($this->dev('client', $nap), 'in');
        DB::table('mapared_devices_ports')->where('id', $cli)->update(['client_id' => 990001]);
        $this->une(P::class, $outs[0], P::class, $cli, $nap);

        return [$nap, $in, $cli];
    }

    private function calculo(int $nap): array
    {
        return app(PotenciaCajaCalculoService::class)->calcular($nap);
    }

    private function empalmesEntrada(int $nap): array
    {
        $r = app(PresupuestoCajaService::class)->entrada($nap);
        $this->assertSame('calculada', $r['estado'], (string) $r['motivo']);

        return array_column($r['perdidas'], null, 'tipo')['empalmes'];
    }

    public function test_sin_cajas_de_empalme_no_cuenta_ninguno(): void
    {
        [$site, $odf] = $this->site();
        [$nap, $in] = $this->nap(1);
        $this->caja('junction_box', 0.5, 0.00001); // pegada al trazo pero no ligada al cable
        $a = $this->cable([$site => 1, $nap => 2], 0, 1);
        $this->une(P::class, $odf, F::class, $a, $site, 0, 1);
        $this->une(F::class, $a, P::class, $in, $nap, 2);

        $r = $this->calculo($nap);
        $this->assertSame(0, $r['desglose']['detalle']['empalmes']);
        $this->assertArrayNotHasKey('empalmes', $r['desglose']['filas']);
        // 7.0 − latiguillo .30 − organizador .30 − pigtail .10 − 1 km × .25 − splitter 1:8 10.5
        $this->assertEqualsWithDelta(-4.45, $r['esperada_dbm'], 0.001);
        $this->assertSame(1, $this->empalmesEntrada($nap)['cantidad']); // solo la fusión del pigtail del ODF
    }

    public function test_una_caja_con_fusion_registrada_cuenta_uno(): void
    {
        [$site, $odf] = $this->site();
        $mufa = $this->caja('junction_box', 1);
        [$nap, $in] = $this->nap(2);
        $a = $this->cable([$site => 1, $mufa => 2], 0, 1);
        $b = $this->cable([$mufa => 1, $nap => 2], 1, 2);
        $this->une(P::class, $odf, F::class, $a, $site, 0, 1);
        $this->une(F::class, $a, F::class, $b, $mufa, 2, 1);
        $this->une(F::class, $a, F::class, $b, $mufa, 2, 1); // la misma fusión capturada dos veces no duplica
        $this->une(F::class, $b, P::class, $in, $nap, 2);

        $r = $this->calculo($nap);
        $this->assertSame(1, $r['desglose']['detalle']['empalmes']);
        $this->assertEqualsWithDelta(0.1, $r['desglose']['filas']['empalmes'], 0.001);
        $this->assertEqualsWithDelta(-4.80, $r['esperada_dbm'], 0.001); // 7 − .3 − .3 − .1 − .25 − .1 − .25 − 10.5
        $this->assertSame(2, $this->empalmesEntrada($nap)['cantidad']); // mufa + pigtail
    }

    /**
     * site ═ a ═ [A1 de paso] ═ a ═ [mufa: fusión a→b] ═ b ═ [A2 de paso] ═ b ═ [deriva: b entra al splitter 1:8, corte] ═ b … [lejana] … [final]
     *                                                                                    └ c ═ nap (splitter 1:8)
     * Fuera de la ruta: «cerca» (pegada al trazo, sin ligar), «otro» (ligada a otro cable), «lejana» y «final» (ligadas a b
     * pero después de la caja donde la luz sale de b).
     */
    public function test_varias_cajas_de_paso_y_entrada_a_splitter_sin_duplicar_ni_contar_las_de_fuera(): void
    {
        [$site, $odf] = $this->site();
        $a1 = $this->caja('junction_box', 0.5);
        $mufa = $this->caja('junction_box', 1);
        $cerca = $this->caja('junction_box', 1.2, 0.00001);
        $a2 = $this->caja('junction_box', 1.5);
        $otro = $this->caja('junction_box', 1.7);
        $deriva = $this->caja('junction_box', 2);
        $lejana = $this->caja('junction_box', 2.5);
        $final = $this->caja('junction_box', 3);
        [$nap, $in, $cli] = $this->nap(3.5);

        $a = $this->cable([$site => 1, $a1 => [1, 2], $mufa => 2], 0, 1);
        $b = $this->cable([$mufa => 1, $a2 => [1, 2], $deriva => [1, 2], $lejana => [1, 2], $final => 2], 1, 3, 2000);
        $c = $this->cable([$deriva => 1, $nap => 2], 2, 3.5, 1000);
        $this->cable([$otro => 1], 1.7, 1.9);
        DB::table('mapared_fibers_cut')->insert(['fiber_id' => $b, 'layer_id' => $deriva, 'state' => 'open']);

        $this->une(P::class, $odf, F::class, $a, $site, 0, 1);
        $this->une(F::class, $a, F::class, $a, $a1, 1, 2);   // de paso: el hilo unido consigo mismo
        $this->une(F::class, $a, F::class, $b, $mufa, 2, 1);
        $this->une(F::class, $b, F::class, $b, $a2, 1, 2);   // de paso
        $sp = $this->dev('splitter', $deriva);
        $this->une(F::class, $b, P::class, $this->port($sp, 'in'), $deriva, 1);
        $salidas = array_map(fn ($n) => $this->port($sp, 'out', (string) $n), range(1, 8));
        $this->une(P::class, $salidas[0], F::class, $c, $deriva, 0, 1);
        $this->une(F::class, $c, P::class, $in, $nap, 2);

        // lectura guardada con la forma de PotenciaCajaService::fila() (#3023: hora, ONU y estado entran al resumen)
        $mock = $this->mock(PotenciaCajaService::class);
        $mock->shouldReceive('lecturasGuardadas')->andReturnUsing(
            fn ($puertos) => $puertos->mapWithKeys(fn ($p) => [$p->id => [
                'actual_dbm' => -16.45, 'tiene_onu' => true, 'estado_onu' => 'Online', 'leida_at' => '2026-01-10 08:00:00',
            ]])->all()
        );
        $mock->shouldReceive('ultimaLecturaVivo')->andReturn(null);
        $mock->shouldReceive('enfriamientoRestante')->andReturn(0);
        $r = $this->calculo($nap);
        $this->assertSame('guardada', $r['lectura']['origen']);
        $this->assertSame('2026-01-10 08:00:00', $r['lectura']['hora']);
        $this->assertSame(0, $r['lectura']['sin_onu']);

        // A1 + mufa + A2 + deriva; no cuentan cerca, otro, lejana ni final
        $this->assertSame(4, $r['desglose']['detalle']['empalmes']);
        $this->assertEqualsWithDelta(0.4, $r['desglose']['filas']['empalmes'], 0.001);
        // 7 − .3 − .3 − .1 − .25 − .1(A1) − .1(mufa) − .25 − .1(A2) − .1(deriva) − 10.5 − .25 − 10.5
        $this->assertEqualsWithDelta(-15.85, $r['esperada_dbm'], 0.001);
        $this->assertEqualsWithDelta(round(7.0 - $r['esperada_dbm'], 3), $r['desglose']['total_db'], 0.001);

        // el semáforo compara la real contra la esperada que ya trae las cuatro cajas: −16.45 + drop .6 = −15.85
        $this->assertEqualsWithDelta(-15.85, $r['real_dbm'], 0.001);
        $this->assertEqualsWithDelta(0.0, $r['diferencia_db'], 0.001);
        $this->assertSame('verde', $r['semaforo']);

        $pasos = collect(app(PresupuestoCajaService::class)->presupuesto($nap)['pasos'])->where('concepto', 'empalme_caja');
        $this->assertSame([$a1, $mufa, $a2, $deriva], $pasos->pluck('caja_id')->all(), 'en orden de recorrido');
        $this->assertSame(['paso', null, 'paso', 'entrada_equipo'], $pasos->map(fn ($p) => $p['detalle']['caja_de_empalme'] ?? null)->values()->all());

        // la potencia de entrada de la caja usa la misma cuenta: 4 cajas + pigtail
        $e = $this->empalmesEntrada($nap);
        $this->assertSame(5, $e['cantidad']);
        $this->assertEqualsWithDelta(0.5, $e['db'], 0.001);
        $this->assertEqualsWithDelta(-5.35, app(PresupuestoCajaService::class)->entrada($nap)['entrada_dbm'], 0.001);
    }

    public function test_la_caja_destino_no_se_cuenta_como_empalme_de_la_ruta(): void
    {
        // si el destino es una caja de empalme con splitter, su entrada no se suma: la descuenta el cálculo de la caja
        [$site, $odf] = $this->site();
        $destino = $this->caja('junction_box', 1);
        $a = $this->cable([$site => 1, $destino => 2], 0, 1);
        $sp = $this->dev('splitter', $destino);
        $in = $this->port($sp, 'in');
        foreach (range(1, 8) as $n) {
            $this->port($sp, 'out', (string) $n);
        }
        $this->une(P::class, $odf, F::class, $a, $site, 0, 1);
        $this->une(F::class, $a, P::class, $in, $destino, 2);

        $p = app(PresupuestoCajaService::class)->presupuesto($destino);
        $this->assertSame([], collect($p['pasos'])->where('concepto', 'empalme_caja')->all());
        $this->assertEqualsWithDelta(-4.45, $p['esperada_dbm'], 0.001);
    }
}
