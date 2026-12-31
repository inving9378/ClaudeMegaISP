<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedLayerRoute;
use App\Modules\Addons\MapaRed\Services\RecalcularDistanciaEntradasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #2791 — recalcular «Calculada» de las entradas. Datos inventados. Correr SOLO por nombre de archivo. */
class EntradasDistanciaRecalcularTest extends TestCase
{
    use DatabaseTransactions;

    private int $ruta;
    private int $e100;
    private int $e300;
    private int $eReal;
    private int $eYaCalc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $now = now()->toDateTimeString();
        $capa = fn (array $x) => DB::table('mapared_layers')->insertGetId($x + [
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'text' => 'X', 'dialog' => 'service_box',
            'classification' => 'project', 'data' => '{}', 'created_at' => $now, 'updated_at' => $now,
        ]);
        // Ruta en L: A → B 100 m al norte → C 200 m al este (largo 300 m).
        $a = ['lat' => 19.0, 'lng' => -99.0];
        $b = ['lat' => 19.0 + 100 / 111195, 'lng' => -99.0];
        $c = ['lat' => $b['lat'], 'lng' => -99.0 + 200 / (111195 * cos(deg2rad($b['lat'])))];
        $this->ruta = $capa(['dialog' => 'route', 'type' => 'polyline', 'coords' => json_encode([$a, $b, $c])]);
        $cajaB = $capa(['coords' => json_encode($b)]);
        $cajaC = $capa(['coords' => json_encode($c)]);
        $cajaFuera = $capa(['coords' => json_encode(['lat' => 20.0, 'lng' => -98.0])]);
        $fila = fn ($caja, $calc, $real) => DB::table('mapared_layers_routes')->insertGetId([
            'route_id' => $this->ruta, 'layer_id' => $caja, 'input' => 1, 'calculate_distance' => $calc, 'real_distance' => $real,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->e100 = $fila($cajaB, 0, 0);
        $this->e300 = $fila($cajaC, 0, 0);
        $this->eReal = $fila($cajaB, 0, 55.5);
        $this->eYaCalc = $fila($cajaC, 12.34, 0);
        $fila($cajaFuera, 0, 0);
    }

    public function test_ruta_en_L_llena_100_y_300_sin_tocar_real_ni_las_ya_calculadas(): void
    {
        $svc = app(RecalcularDistanciaEntradasService::class);
        $p = $svc->propuesta();
        $this->assertSame(['la caja no está sobre el trazo' => 1], $p['no_pudo']);
        $this->assertSame(3, $p['llenaria']);
        $svc->aplicar($p['filas']);
        $this->assertEqualsWithDelta(100, (float) MapaRedLayerRoute::find($this->e100)->calculate_distance, 0.5);
        $this->assertEqualsWithDelta(300, (float) MapaRedLayerRoute::find($this->e300)->calculate_distance, 0.5);
        $this->assertEquals(55.5, (float) MapaRedLayerRoute::find($this->eReal)->real_distance);
        $this->assertEquals(12.34, (float) MapaRedLayerRoute::find($this->eYaCalc)->calculate_distance);
    }

    public function test_todas_pisa_las_ya_calculadas_y_deshacer_restaura(): void
    {
        $svc = app(RecalcularDistanciaEntradasService::class);
        $r = $svc->aplicar($svc->propuesta(true)['filas']);
        $this->assertEqualsWithDelta(300, (float) MapaRedLayerRoute::find($this->eYaCalc)->calculate_distance, 0.5);
        $this->assertSame(['error' => null, 'restauradas' => 4], $svc->deshacer($r['archivo']));
        $this->assertEquals(12.34, (float) MapaRedLayerRoute::find($this->eYaCalc)->calculate_distance);
        $this->assertEquals(0, (float) MapaRedLayerRoute::find($this->e300)->calculate_distance);
        @unlink($r['archivo']);
    }

    public function test_tolerancia_proyecta_una_caja_cercana_al_trazo(): void
    {
        $svc = app(RecalcularDistanciaEntradasService::class);
        $coords = [['lat' => 19.0, 'lng' => -99.0], ['lat' => 19.0 + 100 / 111195, 'lng' => -99.0]];
        // 50 m al norte del inicio, desplazada ~2 m al este del trazo.
        $lat = 19.0 + 50 / 111195;
        $lng = -99.0 + 2 / (111195 * cos(deg2rad(19.0)));
        $this->assertNull($svc->distanciaConTolerancia($coords, $lat, $lng, 0));
        $this->assertEqualsWithDelta(50, $svc->distanciaConTolerancia($coords, $lat, $lng, 5), 0.5);
        $this->assertNull($svc->distanciaConTolerancia($coords, $lat, $lng, 1));
    }

    /** @return array<int,float> calculate_distance de las 5 entradas, por id */
    private function calculadas(): array
    {
        return DB::table('mapared_layers_routes')->orderBy('id')->pluck('calculate_distance', 'id')->map(fn ($v) => (float) $v)->all();
    }

    public function test_comando_sin_aplicar_es_simulacion_y_no_cambia_nada(): void
    {
        Artisan::call('list'); // la primera llamada arranca el kernel de consola
        $antes = DB::table('mapared_layers_routes')->orderBy('id')->get()->all();
        $this->assertSame(0, Artisan::call('mapared:entradas-distancia-recalcular'));
        $salida = Artisan::output();
        $this->assertStringContainsString('Vista previa: no se escribió nada', $salida);
        $this->assertStringContainsString('3 se llenarían', $salida);
        $this->assertEquals($antes, DB::table('mapared_layers_routes')->orderBy('id')->get()->all());
    }

    public function test_comando_con_aplicar_cambia_solo_lo_esperado(): void
    {
        Artisan::call('list');
        $antes = $this->calculadas();
        $this->assertSame(0, Artisan::call('mapared:entradas-distancia-recalcular', ['--aplicar' => true]));
        $salida = Artisan::output();
        $this->assertStringContainsString('Escritas 3 entradas', $salida);
        if (preg_match('/Respaldo: (\S+)/', $salida, $m) && is_file($m[1])) {
            @unlink($m[1]);
        }
        $despues = $this->calculadas();
        $cambiadas = array_keys(array_filter($despues, fn ($v, $id) => abs($v - $antes[$id]) > 0.001, ARRAY_FILTER_USE_BOTH));
        // Cambian las 2 entradas en 0 sobre el trazo y la de real_distance (calculada en 0); la ya calculada y la fuera del trazo, no.
        $this->assertEqualsCanonicalizing([$this->e100, $this->e300, $this->eReal], $cambiadas);
        $this->assertEquals(12.34, $despues[$this->eYaCalc]);
        $this->assertEquals(55.5, (float) MapaRedLayerRoute::find($this->eReal)->real_distance);
    }

    public function test_candado_de_produccion_sigue_exigido_para_aplicar(): void
    {
        Artisan::call('list');
        config(['mapared.aplicar_produccion.permitir' => false, 'mapared.aplicar_produccion.bitacora' => '']);
        $this->app['env'] = 'production';
        $antes = $this->calculadas();
        $this->assertSame(1, Artisan::call('mapared:entradas-distancia-recalcular', ['--aplicar' => true]));
        $salida = Artisan::output();
        $this->assertStringContainsString('No se escribió nada: entorno protegido', $salida);
        $this->assertStringContainsString('MAPARED_PERMITIR_APLICAR_PRODUCCION', $salida);
        $this->assertStringContainsString('--confirmar-produccion', $salida);
        $this->assertSame($antes, $this->calculadas());
        // La simulación sigue permitida en entorno protegido.
        $this->assertSame(0, Artisan::call('mapared:entradas-distancia-recalcular'));
        $this->assertSame($antes, $this->calculadas());
    }
}
