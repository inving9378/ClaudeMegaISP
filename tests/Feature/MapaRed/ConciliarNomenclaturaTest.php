<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1932 — mapared:conciliar-nomenclatura: clases con datos inventados y sin escrituras. */
class ConciliarNomenclaturaTest extends TestCase
{
    use DatabaseTransactions;

    private function caja(string $nombre, string $clasif): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => 'x', 'text' => $nombre, 'icon' => 'x', 'label' => 'x', 'coords' => '[]',
            'dialog' => 'service_box', 'classification' => $clasif, 'data' => json_encode(['name' => $nombre]),
        ]);
    }

    private function cliente(?string $nomenclatura): int
    {
        $u = (int) (DB::table('users')->value('id') ?: \App\Models\User::factory()->create()->id);
        $id = DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        $nid = null;
        if ($nomenclatura !== null) {
            $nid = DB::table('nomenclatures')->insertGetId(['name' => $nomenclatura.':1', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('client_additional_information')->insert(['client_id' => $id, 'box_nomenclator' => $nid, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_clasifica_y_no_escribe(): void
    {
        $this->caja('Z901C1', 'network');
        $this->caja('Z902C1', 'project');
        $this->caja('Z903C1', 'network');
        $this->caja('Z903C1', 'network');
        $this->caja('Z905C1', 'network');
        $this->cliente('D1Z901C1');   // coincide
        $this->cliente('D1Z902C1');   // solo proyectos
        $this->cliente('D1Z904C1');   // sin coincidencia
        $this->cliente('D1Z903C1');   // ambiguo
        $this->cliente('D1W905C1');   // ambiguo (agresiva)
        $this->cliente(null);         // vacía

        $tablas = ['clients', 'client_additional_information', 'nomenclatures', 'mapared_layers'];
        $antes = array_map(fn ($t) => DB::table($t)->count(), $tablas);

        $this->artisan('mapared:conciliar-nomenclatura', ['--csv' => 'prueba-1932.csv'])->assertExitCode(0);

        $this->assertSame($antes, array_map(fn ($t) => DB::table($t)->count(), $tablas));
        $csv = file_get_contents(storage_path('app/conciliacion-nomenclatura/prueba-1932.csv'));
        @unlink(storage_path('app/conciliacion-nomenclatura/prueba-1932.csv'));
        foreach (['coincide', 'solo_proyectos', 'sin_coincidencia', 'varias_cajas_en_red', 'solo_con_normalizacion_agresiva'] as $c) {
            $this->assertStringContainsString($c, $csv);
        }
    }
}
