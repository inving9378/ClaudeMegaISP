<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * #4211 (prueba de #2892 A1) — la migración aditiva agrega fila, columna, etiqueta y tipo_puerto
 * (sfp+, cobre, consola) a `mapared_devices_ports`; down() las quita sin tocar lo previo.
 * Sin DatabaseTransactions: el DDL hace commit implícito. Solo megaisp_test; datos inventados.
 */
class MigracionPosicionPuertoTest extends TestCase
{
    private const TABLA = 'mapared_devices_ports';
    private const COLUMNAS = ['fila', 'columna', 'etiqueta', 'tipo_puerto'];

    public function test_up_agrega_las_columnas_y_down_las_quita(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $m = require base_path('app/Modules/Addons/MapaRed/migrations/2026_12_12_220000_add_posicion_a_mapared_devices_ports.php');

        try {
            $m->down();
            foreach (self::COLUMNAS as $c) {
                $this->assertFalse(Schema::hasColumn(self::TABLA, $c), "down() debe quitar $c");
            }
            $this->assertTrue(Schema::hasColumn(self::TABLA, 'name'), 'down() no toca las columnas previas');

            $m->up();
            foreach (self::COLUMNAS as $c) {
                $this->assertTrue(Schema::hasColumn(self::TABLA, $c), "up() debe agregar $c");
            }

            // Idempotente: un segundo up() no revienta.
            $m->up();

            // Acepta cada tipo de puerto y deja NULL lo no capturado.
            $ids = [];
            foreach (['sfp+', 'cobre', 'consola'] as $i => $tipo) {
                $ids[] = DB::table(self::TABLA)->insertGetId(
                    ['name' => "prueba-4211-$i", 'fila' => 1 + $i, 'columna' => 2 + $i, 'etiqueta' => "E$i", 'tipo_puerto' => $tipo] + $this->base()
                );
            }
            $nulo = DB::table(self::TABLA)->insertGetId(['name' => 'prueba-4211-nulo'] + $this->base());
            $ids[] = $nulo;

            $this->assertSame(['sfp+', 'cobre', 'consola'], DB::table(self::TABLA)->whereIn('id', array_slice($ids, 0, 3))->orderBy('id')->pluck('tipo_puerto')->all());
            $fila = DB::table(self::TABLA)->where('id', $nulo)->first();
            $this->assertNull($fila->fila);
            $this->assertNull($fila->tipo_puerto);

            // down() conserva las filas previas (solo quita columnas).
            $m->down();
            $this->assertSame(4, DB::table(self::TABLA)->whereIn('id', $ids)->count());
        } finally {
            if (! Schema::hasColumn(self::TABLA, 'tipo_puerto')) {
                $m->up();
            }
            DB::table(self::TABLA)->where('name', 'like', 'prueba-4211%')->delete();
        }
    }

    private function base(): array
    {
        $cols = array_flip(Schema::getColumnListing(self::TABLA));
        $now = now()->toDateTimeString();
        $b = [];
        foreach (['device_id' => 987654, 'created_at' => $now, 'updated_at' => $now] as $k => $v) {
            if (isset($cols[$k])) {
                $b[$k] = $v;
            }
        }

        return $b;
    }
}
