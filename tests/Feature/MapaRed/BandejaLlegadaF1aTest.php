<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** #2778 — F1a de la bandeja de llegada: la pérdida de fusión existe, es nula por defecto y la llave arranca OFF. */
class BandejaLlegadaF1aTest extends TestCase
{
    public function test_columna_perdida_fusion_db_existe_y_es_nula_por_defecto(): void
    {
        $this->assertTrue(Schema::hasColumn('mapared_asignaciones_hilo', 'perdida_fusion_db'));

        $id = DB::table('mapared_asignaciones_hilo')->insertGetId([
            'layer_id' => 1, 'cable_id' => 1, 'hilo_id' => 1, 'device_port_id' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertNull(DB::table('mapared_asignaciones_hilo')->where('id', $id)->value('perdida_fusion_db'));
    }

    // 16-dic (orden de Irving): la bandeja de llegada va encendida por defecto, igual en dev y en producción.
    public function test_llave_bandeja_llegada_default_encendida(): void
    {
        $this->assertTrue((bool) config('mapared.bandeja_llegada_habilitada'));
    }
}
