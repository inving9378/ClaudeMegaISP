<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Esqueleto de la prueba de `mapared:importar-legacy` (#2461: en entorno protegido sin --aplicar corre en
 * simulación). Datos legacy `map_*` inventados. Correr por nombre de archivo, solo sobre la BD de pruebas.
 */
class ImportarLegacyAplicarSimulacionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());

        $usuario = (int) (DB::table('users')->value('id') ?: User::factory()->create()->id);

        DB::table('map_proyects')->insert([
            'id' => 990001, 'name' => 'Proyecto de prueba', 'parent_id' => null,
            'classification' => 'project', 'level' => 1000000, 'created_by' => $usuario, 'updated_by' => $usuario,
        ]);
        DB::table('map_layers')->insert([
            'id' => 990001, 'project_id' => 990001, 'classification' => 'project', 'type' => 'marker',
            'route' => 'x', 'dialog' => 'box', 'text' => 'Caja de prueba', 'icon' => 'x', 'label' => 'x',
            'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]), 'data' => json_encode(['name' => 'Caja de prueba']),
            'inputs' => 6, 'level' => 1000000,
        ]);
    }

    public function test_sin_aplicar_en_entorno_protegido_corre_en_simulacion_y_no_escribe(): void
    {
        config(['mapared.aplicar_produccion.permitir' => false]);
        Artisan::call('list'); // la primera llamada arranca el kernel de consola
        $this->app['env'] = 'production';
        $tablas = [
            'mapared_devices_ports_connections', 'mapared_layers_routes', 'mapared_fibers_cut', 'mapared_fibers',
            'mapared_devices_ports', 'mapared_ports', 'mapared_devices', 'mapared_layers', 'mapared_proyects',
        ];
        $antes = collect($tablas)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();

        $this->artisan('mapared:importar-legacy')
            ->expectsOutputToContain('simulación')
            ->expectsOutputToContain('RESUMEN mapared:importar-legacy')
            ->expectsOutputToContain('mapared_proyects')
            ->assertExitCode(0);

        // Ninguna tabla mapared_* recibe filas nuevas.
        foreach ($tablas as $t) {
            $this->assertSame($antes[$t], DB::table($t)->count(), "La simulación escribió en $t");
        }
    }
}
