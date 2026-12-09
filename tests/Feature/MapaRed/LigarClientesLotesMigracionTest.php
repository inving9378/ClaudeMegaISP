<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Item #2390 — la migración de la tabla de registro sube, es idempotente y baja (DDL: sin transacción de prueba). */
class LigarClientesLotesMigracionTest extends TestCase
{
    public function test_migracion_de_registro_es_reversible(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $ruta = 'app/Modules/Addons/MapaRed/migrations/2026_12_04_150000_create_mapared_ligado_registro_table.php';
        $migracion = require base_path($ruta);
        Schema::dropIfExists('mapared_ligado_registro');
        $this->assertFalse(Schema::hasTable('mapared_ligado_registro'));
        $migracion->up();
        $this->assertTrue(Schema::hasTable('mapared_ligado_registro'));
        $migracion->up(); // idempotente
        $migracion->down();
        $this->assertFalse(Schema::hasTable('mapared_ligado_registro'));
        $migracion->up();
        $this->assertTrue(Schema::hasTable('mapared_ligado_registro'));
    }
}
