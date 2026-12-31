<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedCable;
use App\Modules\Addons\MapaRed\Services\CableStructureService;
use App\Modules\Addons\MapaRed\Support\FiberColorScheme;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #4264 (F2a de #4049) — estructura de cable e hilos: creación de hilos/buffers/colores y longitud
 * Haversine. Datos y coordenadas inventados, solo megaisp_test. Correr SOLO por nombre de archivo.
 */
class CableStructureServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function cable(int $hilos, ?int $porBuffer = 12, ?string $geom = null): MapaRedCable
    {
        $datos = ['nombre' => 'PRUEBA-CAB-' . $hilos, 'numero_hilos' => $hilos, 'geom_json' => $geom];
        if ($porBuffer !== null) {
            $datos['hilos_por_buffer'] = $porBuffer;
        }

        return MapaRedCable::create($datos);
    }

    public function test_cable_de_24_hilos_crea_2_buffers_de_12_con_numeracion_global(): void
    {
        $cable = $this->cable(24);
        $hilos = $cable->hilos()->orderBy('numero_global')->get();

        $this->assertCount(24, $hilos);
        $this->assertSame(range(1, 24), $hilos->pluck('numero_global')->map(fn ($n) => (int) $n)->all());
        $this->assertSame([1, 2], $hilos->pluck('buffer')->unique()->values()->map(fn ($n) => (int) $n)->all());
        $this->assertSame(12, $hilos->where('buffer', 1)->count());
        $this->assertSame(12, $hilos->where('buffer', 2)->count());
    }

    public function test_colores_siguen_el_esquema_eia_tia_598(): void
    {
        $colores = FiberColorScheme::eiaTia598();
        $hilos = $this->cable(24)->hilos()->orderBy('numero_global')->get();

        $this->assertSame($colores[0], $hilos[0]->color);
        $this->assertSame($colores[11], $hilos[11]->color);
        $this->assertSame($colores[0], $hilos[12]->color, 'el color reinicia en cada buffer');
        $this->assertSame($colores[0], $hilos[0]->buffer_color);
        $this->assertSame($colores[1], $hilos[12]->buffer_color);
    }

    public function test_ultimo_buffer_parcial_cuando_no_es_multiplo(): void
    {
        $hilos = $this->cable(30)->hilos()->get();

        $this->assertCount(30, $hilos);
        $this->assertSame(6, $hilos->where('buffer', 3)->count());
    }

    public function test_hilos_por_buffer_usa_default_de_12_si_es_nulo(): void
    {
        $cable = MapaRedCable::create(['nombre' => 'PRUEBA-CAB-DEF', 'numero_hilos' => 13]);

        $this->assertSame(2, $cable->hilos()->pluck('buffer')->unique()->count());
    }

    public function test_sincronizar_es_idempotente_y_regenera_al_cambiar_el_conteo(): void
    {
        $cable = $this->cable(12);
        $ids = $cable->hilos()->orderBy('id')->pluck('id')->all();

        CableStructureService::sincronizarHilos($cable);
        $this->assertSame($ids, $cable->hilos()->orderBy('id')->pluck('id')->all(), 'sin cambio no se regeneran');

        $cable->numero_hilos = 48;
        $cable->save();
        $this->assertSame(48, $cable->hilos()->count());
    }

    public function test_sin_numero_de_hilos_no_crea_nada(): void
    {
        $cable = new MapaRedCable(['nombre' => 'PRUEBA-CAB-0']);
        $cable->numero_hilos = 0;
        $cable->id = 999999001;

        CableStructureService::sincronizarHilos($cable);

        $this->assertSame(0, MapaRedCable::query()->getModel()->hilos()->where('cable_id', 999999001)->count());
    }

    public function test_borrar_el_cable_borra_sus_hilos(): void
    {
        $cable = $this->cable(12);
        $id = $cable->id;
        $cable->delete();

        $this->assertSame(0, DB::table('mapared_hilos')->where('cable_id', $id)->count());
    }

    public function test_longitud_en_metros_desde_linestring(): void
    {
        // 0.001° de latitud ≈ 111.19 m (coordenadas inventadas).
        $geom = json_encode(['type' => 'LineString', 'coordinates' => [[-100.0, 20.0], [-100.0, 20.001], [-100.0, 20.002]]]);
        $m = CableStructureService::calcularLongitudMetros($geom);

        $this->assertEqualsWithDelta(222.39, $m, 0.5);
        $this->assertEqualsWithDelta(222.39, (float) $this->cable(12, 12, $geom)->longitud_metros, 0.5);
    }

    public function test_longitud_nula_con_geometria_vacia_o_invalida(): void
    {
        $this->assertNull(CableStructureService::calcularLongitudMetros(null));
        $this->assertNull(CableStructureService::calcularLongitudMetros(''));
        $this->assertNull(CableStructureService::calcularLongitudMetros(json_encode(['type' => 'LineString', 'coordinates' => [[-100.0, 20.0]]])));
        $this->assertNull(CableStructureService::calcularLongitudMetros('no es json'));
    }
}
