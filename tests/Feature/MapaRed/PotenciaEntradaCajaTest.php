<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\CajaCalculoService;
use App\Modules\Addons\MapaRed\Services\PotenciaEsperadaCajaService;
use App\Modules\Addons\MapaRed\Services\PresupuestoCajaService;
use App\Modules\Addons\MapaRed\Support\AsignacionesHilo;
use App\Modules\Addons\MapaRed\Support\FuenteDatosOltSmartOlt;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #2087 — potencia de entrada de una caja desde la OLT y la ruta. Red sintética (sin datos reales). */
class PotenciaEntradaCajaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        config(['mapared.optica' => []]); // valores del catálogo
    }

    private function caja(string $dialog, float $lng): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$dialog, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => $lng]);
    }

    private function cable(array $entradas, float $desde, float $hasta, ?float $metros = 1000): int
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'troncal prueba', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, $desde], [0, $hasta]]), 'distance' => $metros ?? 0]);
        foreach ($entradas as $caja => $e) {
            DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => $e]);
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

    /**
     * PON (7 dBm capturados) → ODF → troncal 1 km → fusión en mufa → troncal 1 km → splitter 1:N en mufa 2 →
     * troncal 1 km → caja de servicio (splitter).
     */
    private function red(int $razon, ?float $metrosMedio = 1000, ?float $pon = 7.0): array
    {
        $site = $this->caja('site', 0);
        $mufa = $this->caja('junction_box', 2);
        $deriva = $this->caja('junction_box', 4);
        $nap = $this->caja('service_box', 6);
        $a = $this->cable([$site => 1, $mufa => 2], 0, 2);
        $b = $this->cable([$mufa => 1, $deriva => 2], 2, 4, $metrosMedio);
        $c = $this->cable([$deriva => 1, $nap => 2], 4, 6);

        $ponId = $this->port($this->dev('olt', $site), 'out');
        DB::table('mapared_devices_ports')->where('id', $ponId)->update(['potencia_inicial_dbm' => $pon]);
        $odf = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $ponId, P::class, $odf, $site);
        $this->une(P::class, $odf, F::class, $a, $site, 0, 1);
        $this->une(F::class, $a, F::class, $b, $mufa, 2, 1);
        $sp = $this->dev('splitter', $deriva);
        $this->une(F::class, $b, P::class, $this->port($sp, 'in'), $deriva, 2);
        $salidas = array_map(fn ($n) => $this->port($sp, 'out', (string) $n), range(1, $razon));
        $this->une(P::class, $salidas[0], F::class, $c, $deriva, 0, 1);
        $enCaja = $this->port($this->dev('splitter', $nap), 'in');
        $this->une(F::class, $c, P::class, $enCaja, $nap, 2);

        return compact('site', 'mufa', 'deriva', 'nap', 'ponId', 'b');
    }

    private function entrada(int $caja): array
    {
        return app(PresupuestoCajaService::class)->entrada($caja);
    }

    /** #3421 — barra (presupuesto) y panel (PotenciaRutaService) dan el mismo valor, con la potencia del PON y no la del catálogo. */
    public function test_panel_y_barra_dan_la_misma_potencia(): void
    {
        $red = $this->red(8);
        $sp = (int) DB::table('mapared_devices')->where('layer_id', $red['nap'])->where('type', 'splitter')->value('id');
        foreach (range(1, 8) as $n) {
            $this->port($sp, 'out', (string) $n);
        }

        $barra = app(PresupuestoCajaService::class)->presupuesto($red['nap'])['esperada_dbm'];
        $panel = collect(app(\App\Modules\Addons\MapaRed\Services\PotenciaRutaService::class)->desdePuertoPon($red['ponId'])['nodos'])
            ->firstWhere('caja_id', $red['nap']);

        $this->assertNotNull($barra);
        $this->assertTrue($panel['exacta']);
        $this->assertEqualsWithDelta($barra, $panel['bajada']['potencia_dbm'], 0.001);
    }

    public static function splitters(): array
    {
        // 7.0 − latiguillo .30 − organizador .30 − pigtail .10 − fusión .10 − 3 km × .25 − entrada al splitter de la mufa 2 .10 (#3003) − splitter
        return ['1:8' => [8, 10.5, -5.15], '1:16' => [16, 13.8, -8.45]];
    }

    /** @dataProvider splitters */
    public function test_ruta_completa_desde_la_olt(int $razon, float $splitterDb, float $esperada): void
    {
        $red = $this->red($razon);
        $r = $this->entrada($red['nap']);

        $this->assertSame('calculada', $r['estado'], (string) $r['motivo']);
        $this->assertEqualsWithDelta($esperada, $r['entrada_dbm'], 0.001);
        $this->assertEqualsWithDelta(3000, $r['metros'], 0.1);
        $this->assertSame($red['ponId'], $r['origen']['puerto_id']);
        $this->assertSame('olt prueba', $r['origen']['olt']);
        $this->assertSame('capturado', $r['origen']['potencia_origen']);
        $p = array_column($r['perdidas'], null, 'tipo');
        $this->assertEqualsWithDelta(0.75, $p['fibra']['db'], 0.001);
        $this->assertSame(3, $p['empalmes']['cantidad']); // fusión de la mufa + entrada al splitter de la mufa 2 (#3003) + pigtail
        $this->assertEqualsWithDelta(0.6, $p['conectores']['db'], 0.001);
        $this->assertEqualsWithDelta($splitterDb, $p['splitters']['db'], 0.001); // el splitter de la propia caja no cuenta
        $this->assertSame(['1:'.$razon], $p['splitters']['relaciones']);
        $this->assertEqualsWithDelta(7.0 - $r['perdida_total_db'], $r['entrada_dbm'], 0.001);

        // las dos vistas de la caja usan el mismo valor
        $this->assertEqualsWithDelta($esperada, app(PotenciaEsperadaCajaService::class)->calcular($red['nap'])['entrada_dbm'], 0.001);
        $this->assertEqualsWithDelta($esperada, app(CajaCalculoService::class)->calcular($red['nap'])['potencia_entrada_dbm'], 0.001);
    }

    /** #2178 — la fusión capturada del hilo colocado entra al total de la ruta; sin captura (o al quitarla) no cambia nada. */
    public function test_la_fusion_capturada_del_hilo_entra_al_total_de_la_ruta(): void
    {
        $red = $this->red(8);
        $odf = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.layer_id', $red['site'])->where('d.type', 'odf')->first(['p.id', 'p.device_id', 'p.name']);
        // el hilo se funde en la cara trasera (mismo nombre) del puerto por el que entra la ruta
        $trasero = $this->port($odf->device_id, 'out', $odf->name);
        $coloca = fn (int $hilo, int $puerto) => DB::table('mapared_asignaciones_hilo')->insert(['layer_id' => $red['site'], 'cable_id' => 990001, 'hilo_id' => $hilo, 'device_port_id' => $puerto]);
        $coloca(990001, $trasero);
        $antes = $this->entrada($red['nap']);
        $this->assertEqualsWithDelta(-5.15, $antes['entrada_dbm'], 0.001); // colocado sin capturar: igual que antes (#2087)

        $this->assertTrue(AsignacionesHilo::fusion($red['site'], 990001, 0.45, null));
        $r = $this->entrada($red['nap']);
        $this->assertEqualsWithDelta(-5.50, $r['entrada_dbm'], 0.001);
        $this->assertEqualsWithDelta($antes['perdida_total_db'] + 0.35, $r['perdida_total_db'], 0.001);
        $this->assertEqualsWithDelta(0.65, array_column($r['perdidas'], null, 'tipo')['empalmes']['db'], 0.001);
        $this->assertEqualsWithDelta(-5.50, app(PotenciaEsperadaCajaService::class)->calcular($red['nap'])['entrada_dbm'], 0.001);
        $paso = collect(app(PresupuestoCajaService::class)->presupuesto($red['nap'])['pasos'])->firstWhere('concepto', 'fusion_pigtail');
        $this->assertSame([0.45, 'capturado'], [$paso['perdida_db'], $paso['origen']]);
        $this->assertDatabaseHas('mapared_asignaciones_hilo_historial', ['hilo_id' => 990001, 'accion' => 'fusion']);

        // quitar y deshacer devuelve el valor capturado
        AsignacionesHilo::desasignar($red['site'], [990001], null, $token);
        $this->assertEqualsWithDelta(-5.15, $this->entrada($red['nap'])['entrada_dbm'], 0.001);
        AsignacionesHilo::deshacer($red['site'], $token, null);
        $this->assertEqualsWithDelta(-5.50, $this->entrada($red['nap'])['entrada_dbm'], 0.001);

        AsignacionesHilo::fusion($red['site'], 990001, null, null);
        $this->assertEqualsWithDelta(-5.15, $this->entrada($red['nap'])['entrada_dbm'], 0.001);
        $this->assertFalse(AsignacionesHilo::fusion($red['site'], 990999, 0.2, null));
    }

    public function test_las_perdidas_salen_de_la_configuracion(): void
    {
        $red = $this->red(8);
        config(['mapared.optica' => ['troncal_db_km' => 1.0, 'splitter_db' => [8 => 11.0]]]);

        // 7.0 − .30 − .30 − .10 − .10 − 3 − .10 (entrada al splitter de la mufa 2, #3003) − 11
        $this->assertEqualsWithDelta(-7.9, $this->entrada($red['nap'])['entrada_dbm'], 0.001);
    }

    public function test_ruta_cortada_por_un_corte_sin_registrar_queda_sin_dato(): void
    {
        $red = $this->red(8);
        // el cable medio ahora «pasa» por la mufa (dos entradas) y el hilo no tiene corte ahí (#2056)
        $l = DB::table('mapared_fibers')->where('id', $red['b'])->value('fiber_id');
        DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $red['mufa'], 'input' => 3]);
        $r = $this->entrada($red['nap']);

        $this->assertSame('sin_dato', $r['estado']);
        $this->assertNull($r['entrada_dbm']);
        $this->assertNull($r['metros']);
        $this->assertSame([], $r['perdidas']);
        $this->assertStringContainsString('Ninguna ruta completa', $r['motivo']);

        $calc = app(CajaCalculoService::class)->calcular($red['nap']);
        $this->assertNull($calc['potencia_entrada_dbm']);
        $this->assertSame('sin_dato', $calc['potencia_entrada']['estado']);
        $this->assertNull(app(PotenciaEsperadaCajaService::class)->calcular($red['nap'])['entrada_dbm']);
    }

    public function test_tramo_sin_longitud_queda_sin_dato_con_su_origen(): void
    {
        $r = $this->entrada($this->red(8, null)['nap']);

        $this->assertNull($r['entrada_dbm']);
        $this->assertStringContainsString('no tiene longitud', $r['motivo']);
        $this->assertSame('olt prueba', $r['origen']['olt']);
    }

    public function test_puerto_pon_sin_potencia_no_usa_un_valor_supuesto(): void
    {
        $r = $this->entrada($this->red(8, 1000, null)['nap']);

        $this->assertNull($r['entrada_dbm']);
        $this->assertStringContainsString('no tiene potencia de salida', $r['motivo']);
    }

    public function test_la_potencia_de_instalacion_medida_gana_al_calculo(): void
    {
        $red = $this->red(8);
        DB::table('mapared_layers')->where('id', $red['nap'])->update(['potencia_instalacion_dbm' => -12.5]);
        $r = $this->entrada($red['nap']);

        $this->assertSame('medida', $r['estado']);
        $this->assertSame(-12.5, $r['entrada_dbm']);
        $this->assertEqualsWithDelta(-5.15, $r['calculada_dbm'], 0.001);
    }

    public function test_la_potencia_de_la_olt_se_lee_aunque_traiga_la_unidad(): void
    {
        DB::table('olts')->insert(['id' => 990001, 'name' => 'olt prueba']);
        foreach (['6.96 dBm', '7.26', '-'] as $i => $tx) {
            DB::table('olt_pon_ports')->insert(['olt_id' => 990001, 'board' => 1, 'pon_port' => $i, 'tx_power' => $tx]);
        }

        $this->assertSame([6.96, 7.26, null], array_column((new FuenteDatosOltSmartOlt())->puertosPon(990001), 'tx_dbm'));
    }

    /** #2141 — el puerto del mapa toma la potencia de la OLT solo con la liga: slot = tarjeta − 1 + primera_tarjeta, puerto = nombre. */
    public function test_el_puerto_del_mapa_toma_la_potencia_de_la_olt_solo_si_esta_ligada(): void
    {
        $red = $this->red(8, 1000, null);
        DB::table('olts')->insert(['id' => 990001, 'name' => 'olt prueba']);
        foreach ([[0, 0, '1.11 dBm'], [1, 0, '7 dBm'], [1, 1, '2.22 dBm']] as [$slot, $puerto, $tx]) {
            DB::table('olt_pon_ports')->insert(['olt_id' => 990001, 'board' => $slot, 'pon_port' => $puerto, 'tx_power' => $tx]);
        }
        DB::table('mapared_devices_ports')->where('id', $red['ponId'])->update(['name' => '00', 'card' => 2]);

        $sin = $this->entrada($red['nap']);
        $this->assertNull($sin['entrada_dbm']);
        $this->assertStringContainsString('no tiene potencia de salida', $sin['motivo']);

        $olt = DB::table('mapared_devices_ports')->where('id', $red['ponId'])->value('device_id');
        DB::table('mapared_devices')->where('id', $olt)->update(['olt_id' => 990001, 'data' => json_encode(['primera_tarjeta' => 0])]);

        $r = $this->entrada($red['nap']);
        $this->assertSame('calculada', $r['estado'], (string) $r['motivo']);
        $this->assertSame('olt', $r['origen']['potencia_origen']);
        $this->assertEqualsWithDelta(7.0, $r['origen']['potencia_dbm'], 0.001);
        $this->assertEqualsWithDelta(-5.15, $r['entrada_dbm'], 0.001);
    }
}
