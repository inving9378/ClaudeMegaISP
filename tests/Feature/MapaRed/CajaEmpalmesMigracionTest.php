<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * #2011 — la migración aditiva sube, baja y sube sin perder datos de las tablas previas.
 * Sin DatabaseTransactions: el DDL hace commit implícito. Solo megaisp_test; limpia lo que crea.
 */
class CajaEmpalmesMigracionTest extends TestCase
{
    public function test_migracion_sube_baja_y_sube_sin_perder_datos(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $m = require base_path('app/Modules/Addons/MapaRed/migrations/2026_11_23_220000_create_mapared_caja_empalmes_splitters_troncales.php');
        $now = now()->toDateTimeString();
        $caja = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'dialog' => 'service_box', 'data' => '{"name":"Caja A"}',
            'text' => 'Caja A', 'classification' => 'project', 'coords' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $ent = DB::table('mapared_caja_entradas')->insertGetId(['layer_id' => $caja, 'lado' => 'izq', 'posicion' => 1, 'created_at' => $now, 'updated_at' => $now]);
        try {
            $this->assertTrue(Schema::hasTable('mapared_caja_empalmes'));
            $m->down();
            $this->assertFalse(Schema::hasTable('mapared_caja_empalmes'));
            $this->assertFalse(Schema::hasTable('mapared_caja_splitters'));
            $this->assertFalse(Schema::hasColumn('mapared_caja_entradas', 'troncal_id'));
            $this->assertTrue(DB::table('mapared_caja_entradas')->where('id', $ent)->exists(), 'La entrada previa sobrevive al down');
            $m->up();
            $this->assertTrue(Schema::hasTable('mapared_caja_empalme_extremos'));
            $this->assertTrue(Schema::hasColumn('mapared_caja_entradas', 'troncal_id'));
            $this->assertTrue(Schema::hasColumn('mapared_caja_entradas', 'extremo'));
            $this->assertTrue(DB::table('mapared_caja_entradas')->where('id', $ent)->exists(), 'La entrada previa sobrevive al up');
        } finally {
            DB::table('mapared_caja_entradas')->where('id', $ent)->delete();
            DB::table('mapared_layers')->where('id', $caja)->delete();
        }
    }
}
