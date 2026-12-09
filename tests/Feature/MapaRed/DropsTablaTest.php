<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * #2428 (drop A1 de #2425) — tabla aditiva `mapared_drops` y longitud en línea recta. Datos genéricos.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class DropsTablaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    public function test_la_tabla_tiene_origen_punto_final_y_longitud(): void
    {
        foreach (['enlace_servicio_id', 'salida_id', 'lat_origen', 'lng_origen', 'lat_fin', 'lng_fin', 'longitud_m', 'estado'] as $col) {
            $this->assertTrue(Schema::hasColumn('mapared_drops', $col), "falta $col");
        }
    }

    public function test_al_guardar_calcula_la_longitud_en_linea_recta(): void
    {
        // 0.001° de latitud ≈ 111.19 m en cualquier punto.
        $drop = MapaRedDrop::create([
            'enlace_servicio_id' => 900001, 'lat_origen' => 19.4000000, 'lng_origen' => -99.1000000,
            'lat_fin' => 19.4010000, 'lng_fin' => -99.1000000,
        ]);

        $this->assertEqualsWithDelta(111.19, (float) $drop->fresh()->longitud_m, 0.05);
        $this->assertSame('activo', $drop->fresh()->estado);
    }

    public function test_sin_punto_final_no_inventa_longitud(): void
    {
        $drop = MapaRedDrop::create(['salida_id' => 900002, 'lat_origen' => 19.4, 'lng_origen' => -99.1]);

        $this->assertNull($drop->fresh()->longitud_m);
    }
}
