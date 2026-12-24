<?php

namespace Tests\Feature\MapaRed;

use App\Models\Municipality;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/**
 * Item #3121 — municipio de cada región-zona (mapared_layers). Correr por nombre de archivo.
 * No extiende Tests\TestCase: solo usa transacciones, así no reconstruye la base en cada corrida.
 */
class ZonaMunicipioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function zona(array $extra = []): MapaRedLayer
    {
        return MapaRedLayer::create(['type' => 'polygon', 'route' => '', 'dialog' => '', 'icon' => '', 'label' => '',
            'coords' => [], 'data' => [], 'text' => 'Z1 sintética'] + $extra);
    }

    public function test_la_zona_nace_sin_municipio(): void
    {
        $zona = $this->zona()->fresh();

        $this->assertNull($zona->municipality_id);
        $this->assertNull($zona->municipality);
    }

    public function test_el_municipio_se_guarda_y_se_lee_por_id(): void
    {
        // El catálogo llega vacío en las bases de prueba: se crea uno sintético.
        $municipio = Municipality::create(['name' => 'Municipio sintético', 'state_id' => 1])->fresh();
        $zona = $this->zona(['municipality_id' => $municipio->id])->fresh();

        $this->assertSame($municipio->id, (int) $zona->municipality_id);
        $this->assertSame($municipio->id, $zona->municipality->id);
    }

    public function test_la_columna_tiene_indice(): void
    {
        $indices = Schema::getConnection()->getDoctrineSchemaManager()->listTableIndexes('mapared_layers');

        $this->assertArrayHasKey('mapared_layers_municipality_id_index', $indices);
    }
}
