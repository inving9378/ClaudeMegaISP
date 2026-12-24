<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Support\EntradasFueraDelTrazo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #2499 — `mapared:entradas-fuera-del-trazo`: detecta entradas cuya caja cae a más de 30 m del trazo del cable, solo marca
 * como captura doble la que no sostiene nada y cuyo cable conserva otra entrada sobre el trazo; aplicar y revertir dejan
 * las tablas idénticas; el comando simula por defecto y se niega a escribir fuera de la base de dev. Datos genéricos.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class EntradasFueraDelTrazoTest extends TestCase
{
    use DatabaseTransactions;

    private array $e = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        // Cable recto de oeste a este (~1.1 km) sobre lat 20.
        $trazo = json_encode([['lat' => 20.0, 'lng' => -100.0], ['lat' => 20.0, 'lng' => -99.99]]);
        $cableA = $this->capa('route', 'Cable A', $trazo);
        $cableB = $this->capa('route', 'Cable B', $trazo);
        $cajaSobre = $this->capa('service_box', 'Caja sobre el trazo', null, 20.0, -99.995);
        $cajaLejos = $this->capa('service_box', 'Caja lejos', null, 20.003, -99.995); // ~330 m al norte
        $cajaLejos2 = $this->capa('junction_box', 'Caja lejos 2', null, 20.004, -99.996);

        $this->e['valida'] = $this->entrada($cableA, $cajaSobre, 1);
        $this->e['doble'] = $this->entrada($cableA, $cajaLejos, 1);       // captura doble limpia
        $this->e['con_fusion'] = $this->entrada($cableA, $cajaLejos2, 2); // fuera del trazo pero sostiene una fusión
        $this->e['sin_valida'] = $this->entrada($cableB, $cajaLejos, 2);  // su cable no tiene entrada sobre el trazo

        $hilo = DB::table('mapared_fibers')->insertGetId(['fiber_id' => $cableA, 'buffer' => 1, 'number' => 1, 'color' => 'blue',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('mapared_fibers_cut')->insert(['fiber_id' => $hilo, 'layer_id' => $cajaLejos2, 'route_id' => $this->e['con_fusion'],
            'state' => 'fusion', 'current_input' => 2, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function capa(string $dialog, string $t, ?string $coords = null, ?float $lat = null, ?float $lng = null): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => $dialog === 'route' ? 'polyline' : 'marker', 'route' => '', 'dialog' => $dialog,
            'icon' => '', 'label' => 'name', 'classification' => 'project', 'coords' => $coords ?? json_encode(['lat' => $lat, 'lng' => $lng]),
            'lat' => $lat, 'lng' => $lng, 'data' => json_encode(['name' => $t]), 'text' => $t, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function entrada(int $cable, int $caja, int $input): int
    {
        return DB::table('mapared_layers_routes')->insertGetId(['route_id' => $cable, 'layer_id' => $caja, 'input' => $input,
            'position_x' => 0, 'position_y' => 0, 'direction' => 'right', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function mias(array $filas): array
    {
        return collect($filas)->whereIn('id', array_values($this->e))->keyBy('id')->all();
    }

    private function volcado(): array
    {
        return collect(EntradasFueraDelTrazo::TABLAS)->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()
            ->map(fn ($r) => (array) $r)->all()])->all();
    }

    public function test_detecta_fuera_del_trazo_y_solo_marca_la_captura_doble_limpia(): void
    {
        $svc = app(EntradasFueraDelTrazo::class);
        $filas = $this->mias($svc->buscar());

        $this->assertArrayNotHasKey($this->e['valida'], $filas, 'la entrada sobre el trazo no se lista');
        $this->assertEqualsCanonicalizing([$this->e['doble'], $this->e['con_fusion'], $this->e['sin_valida']], array_keys($filas));
        $this->assertGreaterThan(30, $filas[$this->e['doble']]['metros']);
        $this->assertTrue($svc->esCapturaDoble($filas[$this->e['doble']]));
        $this->assertFalse($svc->esCapturaDoble($filas[$this->e['con_fusion']]), 'sostiene una fusión: no se toca');
        $this->assertFalse($svc->esCapturaDoble($filas[$this->e['sin_valida']]), 'su cable no tiene otra entrada válida');
    }

    public function test_aplicar_y_revertir_dejan_las_tablas_identicas(): void
    {
        $svc = app(EntradasFueraDelTrazo::class);
        $ids = [$this->e['doble'], $this->e['con_fusion']];
        $antes = $this->volcado();
        $snap = json_decode(json_encode($svc->snapshot($ids)), true); // igual que el respaldo JSON del comando

        $borradas = $svc->aplicar($ids);
        $this->assertSame(2, $borradas['mapared_layers_routes']);
        $this->assertSame(1, $borradas['mapared_fibers_cut']);
        $this->assertNotEquals($antes, $this->volcado());

        $svc->revertir($snap);
        $this->assertEquals($antes, $this->volcado());
    }

    public function test_el_comando_simula_por_defecto_y_se_niega_a_escribir_fuera_de_la_base_de_dev(): void
    {
        $antes = $this->volcado();

        $this->artisan('mapared:entradas-fuera-del-trazo')->expectsOutputToContain('Simulación')->assertExitCode(0);
        $this->assertEquals($antes, $this->volcado());

        $this->artisan('mapared:entradas-fuera-del-trazo', ['--aplicar' => true])->expectsOutputToContain('Se niega a escribir')->assertExitCode(1);
        $this->assertEquals($antes, $this->volcado());
    }
}
