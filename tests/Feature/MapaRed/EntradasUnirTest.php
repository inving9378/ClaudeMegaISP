<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1991 — mapared:entradas-unir. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test). */
class EntradasUnirTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private array $entradas = [];
    private array $cables = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $now = now()->toDateTimeString();
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'Site A']), 'text' => 'Site A', 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (['Troncal A', 'Troncal B', 'Troncal C'] as $i => $nombre) {
            $c = DB::table('mapared_cables')->insertGetId(['nombre' => $nombre, 'numero_hilos' => 2, 'hilos_por_buffer' => 2, 'created_at' => $now, 'updated_at' => $now]);
            $this->cables[] = $c;
            $e = DB::table('mapared_site_entradas')->insertGetId(['layer_id' => $this->site, 'nombre' => 'Ducto '.($i + 1), 'lado' => 'izquierda', 'posicion' => $i * 10, 'tipo' => 'troncal', 'cable_id' => $c, 'created_at' => $now, 'updated_at' => $now]);
            $this->entradas[] = $e;
            DB::table('mapared_site_entrada_cables')->insert(['layer_id' => $this->site, 'entrada_id' => $e, 'cable_id' => $c, 'orden' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('mapared_site_entradas')->insert(['layer_id' => $this->site, 'nombre' => 'Ducto D', 'lado' => 'derecha', 'posicion' => 0, 'tipo' => 'ducto', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('mapared_rutas_rejilla')->insert(['layer_id' => $this->site, 'connection_id' => 990001, 'desde' => '{}', 'hasta' => '{}', 'puntos' => '[]', 'entrada_id' => $this->entradas[2], 'created_at' => $now, 'updated_at' => $now]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob(storage_path("app/mapared/respaldos/entradas-unir-{$this->site}-*")) ?: []);
        parent::tearDown();
    }

    private function estado(): array
    {
        return [
            'entradas' => DB::table('mapared_site_entradas')->where('layer_id', $this->site)->orderBy('id')->get(['id', 'lado', 'cable_id'])->map(fn ($r) => (array) $r)->all(),
            'puente' => DB::table('mapared_site_entrada_cables')->where('layer_id', $this->site)->orderBy('id')->get(['id', 'entrada_id', 'cable_id', 'orden'])->map(fn ($r) => (array) $r)->all(),
            'rutas' => DB::table('mapared_rutas_rejilla')->where('layer_id', $this->site)->pluck('entrada_id', 'id')->all(),
        ];
    }

    private function unir(array $extra = []): int
    {
        return $this->artisan('mapared:entradas-unir', ['--site' => $this->site, '--lado' => 'izquierda'] + $extra)->run();
    }

    public function test_la_simulacion_no_escribe(): void
    {
        $antes = $this->estado();
        $this->assertSame(0, $this->unir());
        $this->assertSame($antes, $this->estado());
        $this->assertEmpty(glob(storage_path("app/mapared/respaldos/entradas-unir-{$this->site}-*")));
    }

    public function test_aplicar_mueve_todos_los_cables_sin_duplicar(): void
    {
        $this->assertSame(0, $this->unir(['--aplicar' => true]));
        $e = $this->estado();
        $this->assertCount(2, $e['entradas']); // una izquierda + la derecha intacta
        $this->assertSame(3, count($e['puente']));
        $this->assertSame([$this->entradas[0]], array_values(array_unique(array_column($e['puente'], 'entrada_id'))));
        $this->assertSame($this->cables, array_column($e['puente'], 'cable_id'));
        $this->assertSame([1, 2, 3], array_column($e['puente'], 'orden'));
        $this->assertSame([$this->entradas[0]], array_values($e['rutas']));
        $this->assertNotEmpty(glob(storage_path("app/mapared/respaldos/entradas-unir-{$this->site}-izquierda-*.sql")));
    }

    public function test_aplicar_y_deshacer_deja_los_conteos_como_al_inicio(): void
    {
        $antes = $this->estado();
        $this->unir(['--aplicar' => true]);
        $this->assertNotSame($antes, $this->estado());
        $this->assertSame(0, $this->unir(['--deshacer' => true]));
        $this->assertSame($antes, $this->estado());
    }

    public function test_guardia_de_entorno_no_toca_nada_en_produccion(): void
    {
        $antes = $this->estado();
        config(['updates.enabled' => true]);
        $this->assertSame(1, $this->unir(['--aplicar' => true]));
        $this->assertSame($antes, $this->estado());
    }
}
