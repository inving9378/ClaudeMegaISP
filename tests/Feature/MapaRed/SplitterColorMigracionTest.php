<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * #2231 — las columnas de color del splitter suben, bajan y suben; los splitters previos quedan blancos.
 * Sin DatabaseTransactions: el DDL hace commit implícito. Solo megaisp_test; limpia lo que crea.
 */
class SplitterColorMigracionTest extends TestCase
{
    public function test_migracion_sube_baja_y_sube_y_los_existentes_quedan_blancos(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $m = require base_path('app/Modules/Addons/MapaRed/migrations/2026_11_27_230000_add_color_to_mapared_splitters_devices.php');
        $m->down();
        $id = DB::table('mapared_devices')->insertGetId([
            'name' => 'Splitter de prueba', 'type' => 'splitter', 'layer_id' => 1, 'data' => '{"ports":4}',
            'position_x' => 0, 'position_y' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $this->assertFalse(Schema::hasColumn('mapared_devices', 'color_splitter'));
            $this->assertFalse(Schema::hasColumn('mapared_devices_ports', 'color_cola'));
            $m->up();
            $this->assertSame('blanco', DB::table('mapared_devices')->where('id', $id)->value('color_splitter'));
            $this->assertTrue(Schema::hasColumn('mapared_devices_ports', 'color_cola'));
        } finally {
            if (! Schema::hasColumn('mapared_devices', 'color_splitter')) {
                $m->up();
            }
            DB::table('mapared_devices')->where('id', $id)->delete();
        }
    }
}
