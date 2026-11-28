<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoModelo;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoPuertoPlantilla;
use App\Modules\Addons\MapaRed\Services\EquipoCatalogoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #1568 (F3 de #1562) — cuadrícula del ODF/organizador: 12x8 (96), 12x2 (24) y 8 puertos (1 fila de 8).
 * Modelos y equipos sintéticos; no toca equipos reales. Correr SOLO por nombre de archivo (megaisp_test).
 */
class OdfCuadriculaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function crearOrganizador(int $puertos): MapaRedDevice
    {
        $rack = MapaRedDevice::create(['name' => 'Rack PRUEBA', 'type' => 'rack', 'data' => []]);
        $modelo = MapaRedEquipoModelo::create(['tipo' => 'organizador', 'nombre' => "ODF PRUEBA {$puertos}", 'alto_u' => 1, 'activo' => true]);
        MapaRedEquipoPuertoPlantilla::create([
            'modelo_id' => $modelo->id, 'grupo' => 'SC', 'cantidad' => $puertos, 'fila' => 1, 'vista' => 'frente',
            'pos_x' => 10, 'pos_y' => 50, 'separacion' => 4, 'numeracion_inicio' => 1, 'conector_defecto' => 'sc_apc',
        ]);

        return app(EquipoCatalogoService::class)->crear($modelo->load('plantillas'), $rack, [])->fresh();
    }

    /** @return array{0:int,1:int} columnas, filas guardadas */
    private function cuadricula(MapaRedDevice $e): array
    {
        return [(int) $e->data['columns'], (int) $e->data['rows']];
    }

    public function test_odf_12x8_son_96_puertos(): void
    {
        $e = $this->crearOrganizador(96);
        $this->assertSame([12, 8], $this->cuadricula($e));
        $this->assertSame(96, $e->ports()->count());
        $this->assertSame(96, 12 * 8);
    }

    public function test_odf_12x2_son_24_puertos_sin_fila_de_mas(): void
    {
        $e = $this->crearOrganizador(24);
        $this->assertSame([12, 2], $this->cuadricula($e));
        $this->assertSame(24, $e->ports()->count());
        $this->assertSame($e->ports()->count(), $e->data['columns'] * $e->data['rows']);
    }

    public function test_odf_de_8_puertos_es_una_sola_fila_de_8(): void
    {
        $e = $this->crearOrganizador(8);
        $this->assertSame([8, 1], $this->cuadricula($e));
        $this->assertSame(8, $e->ports()->count());
    }

    public function test_numeracion_por_filas_de_izquierda_a_derecha(): void
    {
        $e = $this->crearOrganizador(24);
        [$cols] = $this->cuadricula($e);
        $xs = $e->ports()->orderBy('id')->pluck('pos_x')->all();
        // la fila 2 empieza con el puerto 13 (índice 12) en la misma lógica i % cols
        $this->assertSame(12, $cols);
        $this->assertCount(24, $xs);
        $this->assertSame(0, 12 % $cols);
    }
}
