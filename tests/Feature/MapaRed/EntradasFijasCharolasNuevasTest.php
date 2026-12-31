<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** #3311 — entradas fijas solo en charolas nuevas. Datos sintéticos; correr SOLO por nombre (megaisp_test). */
class EntradasFijasCharolasNuevasTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRACION = 'app/Modules/Addons/MapaRed/migrations/2026_12_23_210000_add_sin_entradas_fijas_to_mapared_devices.php';

    private function charola(int $capa): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => 'PRUEBA', 'type' => 'charole', 'layer_id' => $capa]);
    }

    private function marca(int $charola): int
    {
        return (int) DB::table('mapared_devices')->where('id', $charola)->value('sin_entradas_fijas');
    }

    public function test_las_charolas_que_ya_existian_quedan_marcadas_y_las_nuevas_no(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        // El esquema se mueve fuera de la transacción de la prueba (en MySQL el ALTER la confirma).
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-EF', 'classification' => 'project', 'level' => 1]);
        try {
            $capa = DB::table('mapared_layers')->insertGetId([
                'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
                'coords' => '[]', 'dialog' => 'junction_box', 'data' => json_encode(['name' => 'PRUEBA']), 'text' => 'PRUEBA', 'inputs' => 6,
            ]);
            $migracion = require base_path(self::MIGRACION);
            $migracion->down();
            $this->assertFalse(Schema::hasColumn('mapared_devices', 'sin_entradas_fijas'));
            $existente = $this->charola($capa);
            $migracion->up();
            $nueva = $this->charola($capa);
            $migracion->up(); // repetida no truena ni cambia lo marcado
            $this->assertSame(1, $this->marca($existente));
            $this->assertSame(0, $this->marca($nueva));
        } finally {
            DB::table('mapared_devices')->whereIn('layer_id', DB::table('mapared_layers')->where('project_id', $proyecto)->pluck('id'))->delete();
            DB::table('mapared_layers')->where('project_id', $proyecto)->delete();
            DB::table('mapared_proyects')->where('id', $proyecto)->delete();
            DB::beginTransaction();
        }
    }
}
