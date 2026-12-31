<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * #3803 — los comandos de auditoría de Mapa de red corren sin opciones de escritura, salen con 0
 * y no cambian ninguna tabla mapared_*. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ComandosAuditoriaSoloLecturaTest extends TestCase
{
    use DatabaseTransactions;

    public static function comandos(): array
    {
        return [
            'huecos-red' => ['mapared:huecos-red'],
            'cadena-luz-auditar' => ['mapared:cadena-luz-auditar'],
            'luz-esperada-vs-real' => ['mapared:luz-esperada-vs-real'],
            'diagnostico-racks' => ['mapared:diagnostico-racks'],
            'etiquetas-cajas-anomalias' => ['mapared:etiquetas-cajas-anomalias'],
            'estimar-fusiones-piloto' => ['mapared:estimar-fusiones-piloto'],
            'comparar-clave-con-distrito' => ['mapared:comparar-clave-con-distrito'],
        ];
    }

    private function conteos(): array
    {
        $out = [];
        foreach (Schema::getAllTables() as $t) {
            $nombre = array_values((array) $t)[0];
            if (str_starts_with($nombre, 'mapared_')) {
                $out[$nombre] = DB::table($nombre)->count();
            }
        }
        ksort($out);

        return $out;
    }

    /** @dataProvider comandos */
    public function test_comando_sale_con_cero_y_no_escribe(string $comando): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $now = now()->toDateTimeString();
        $rack = DB::table('mapared_devices')->insertGetId([
            'name' => 'PRUEBA-rack', 'type' => 'rack', 'parent_id' => null, 'position_x' => 1, 'position_y' => 1,
            'data' => json_encode([]), 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('mapared_devices')->insert([
            'name' => 'PRUEBA-odf', 'type' => 'organizer', 'parent_id' => $rack, 'position_x' => 1, 'position_y' => 1,
            'data' => json_encode(['rows' => 8, 'columns' => 12]), 'created_at' => $now, 'updated_at' => $now,
        ]);

        $antes = $this->conteos();
        $this->artisan($comando)->assertExitCode(0);
        $this->assertSame($antes, $this->conteos());
    }
}
