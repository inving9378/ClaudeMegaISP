<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #3275 (F1 de #3250) — entradas fijas por caja. Datos sintéticos; correr SOLO por nombre de archivo. */
class EntradasFijasCajaTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRACION = 'app/Modules/Addons/MapaRed/migrations/2026_12_21_160000_add_entradas_to_mapared_modelos_caja.php';

    private const TRAZO = [['lat' => 19.1, 'lng' => -99.1], ['lat' => 19.2, 'lng' => -99.2]];

    private int $proyecto = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-EF', 'classification' => 'project', 'level' => 1]);
        static $u = 0;
        $u++;
        $user = User::forceCreate(['name' => 'Prueba ef', 'login_user' => "prueba_ef_{$u}", 'email' => "prueba_ef_{$u}@sistema.local", 'estado' => 'activo']);
        $permisos = ['mapa_red_view', 'maps_junction_box_edit', 'maps_service_box_edit', 'maps_junction_box_add'];
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $user->givePermissionTo($permisos);
        $this->actingAs($user);
    }

    private function capa(string $dialog, string $tipo = 'marker', array $extra = []): int
    {
        return DB::table('mapared_layers')->insertGetId($extra + [
            'type' => $tipo, 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $this->proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => $dialog, 'data' => json_encode(['name' => 'PRUEBA']), 'text' => 'PRUEBA', 'inputs' => 6,
        ]);
    }

    private function entrada(int $caja, ?int $numero): void
    {
        DB::table('mapared_layers_routes')->insert(['layer_id' => $caja, 'route_id' => $this->capa('route', 'polyline'), 'input' => $numero]);
    }

    private function entradasDe(int $caja): int
    {
        return (int) $this->postJson("/mapa-red/api/layers/configuration/{$caja}")->assertOk()->json('inputs');
    }

    private function agregar(int $caja, int $numero)
    {
        return $this->postJson("/mapa-red/api/layers/create-input/{$caja}", [
            'inputs' => $numero, 'route' => $this->capa('route', 'polyline'), 'coords' => self::TRAZO,
            'total_distance' => 1, 'calculate_distance' => 0, 'real_distance' => 0,
        ]);
    }

    private function modelo(?int $entradas): int
    {
        return $this->postJson('/mapa-red/api/modelos-caja', ['nombre' => 'PRUEBA-EF', 'icono' => 'mdi-lan', 'entradas' => $entradas])
            ->assertCreated()->json('id');
    }

    public function test_toda_caja_muestra_al_menos_seis_entradas_sin_escribir_nada(): void
    {
        $caja = $this->capa('junction_box', 'marker', ['inputs' => 2]);
        $this->assertSame(6, $this->entradasDe($caja));
        $this->assertSame(2, (int) DB::table('mapared_layers')->where('id', $caja)->value('inputs'));
        $this->assertSame(0, DB::table('mapared_layers_routes')->where('layer_id', $caja)->count());
    }

    public function test_gana_el_mayor_entre_modelo_guardado_y_numero_usado(): void
    {
        $ocho = $this->modelo(8);
        $this->assertSame(8, $this->entradasDe($this->capa('service_box', 'marker', ['modelo_caja_id' => $ocho])));
        $this->assertSame(9, $this->entradasDe($this->capa('service_box', 'marker', ['modelo_caja_id' => $ocho, 'inputs' => 9])));
        $this->assertSame(6, $this->entradasDe($this->capa('service_box', 'marker', ['modelo_caja_id' => $this->modelo(null)])));

        $caja = $this->capa('junction_box');
        $this->entrada($caja, 11);
        $this->assertSame(11, $this->entradasDe($caja));

        // Fuera de las cajas no cambia nada.
        $this->assertSame(2, $this->entradasDe($this->capa('site', 'marker', ['inputs' => 2])));
    }

    public function test_el_modelo_valida_el_numero_de_entradas(): void
    {
        $id = $this->modelo(8);
        $this->putJson("/mapa-red/api/modelos-caja/{$id}", ['entradas' => 0])->assertStatus(422);
        $this->putJson("/mapa-red/api/modelos-caja/{$id}", ['entradas' => 100])->assertStatus(422);
        $this->putJson("/mapa-red/api/modelos-caja/{$id}", ['entradas' => null])->assertOk()->assertJsonPath('entradas', null);
    }

    public function test_agregar_no_repite_numero_en_la_caja(): void
    {
        $caja = $this->capa('junction_box');
        $this->entrada($caja, 1);

        $this->agregar($caja, 1)->assertStatus(422)->assertJsonValidationErrors('inputs');
        $this->assertSame(1, DB::table('mapared_layers_routes')->where('layer_id', $caja)->count());

        $this->agregar($caja, 2)->assertOk();
        // El mismo número en otra caja sí se puede.
        $this->agregar($this->capa('service_box'), 1)->assertOk();
    }

    public function test_el_alta_con_numeros_repetidos_no_crea_la_caja(): void
    {
        $antes = DB::table('mapared_layers')->where('dialog', 'junction_box')->count();
        $cable = fn () => ['route' => $this->capa('route', 'polyline'), 'input' => 1, 'coords' => self::TRAZO,
            'total_distance' => 1, 'calculate_distance' => 0, 'real_distance' => 0];

        $alta = fn (array $cables) => $this->postJson('/mapa-red/api/layers', [
            'type' => 'marker', 'route' => 'boxes', 'dialog' => 'junction_box', 'icon' => 'mdi-map-marker', 'label' => 'name',
            'classification' => 'project', 'project_id' => $this->proyecto, 'coords' => ['lat' => 19.4, 'lng' => -99.1],
            'data' => ['name' => 'PRUEBA-ALTA'], 'text' => 'PRUEBA-ALTA', 'selected_routes' => $cables,
        ]);

        $alta([$cable(), $cable()])->assertStatus(422)->assertJsonValidationErrors('inputs');

        $this->assertSame($antes, DB::table('mapared_layers')->where('dialog', 'junction_box')->count());

        $alta([$cable(), ['input' => 2] + $cable()])->assertOk();
        $this->assertSame($antes + 1, DB::table('mapared_layers')->where('dialog', 'junction_box')->count());
    }

    public function test_la_migracion_baja_y_sube_sin_tocar_los_modelos(): void
    {
        // El esquema se mueve fuera de la transacción de la prueba (en MySQL el ALTER la confirma).
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        try {
            $migracion = require base_path(self::MIGRACION);
            $antes = DB::table('mapared_modelos_caja')->orderBy('id')->get(['id', 'nombre', 'icono'])->toJson();
            $migracion->down();
            $this->assertFalse(Schema::hasColumn('mapared_modelos_caja', 'entradas'));
            $migracion->up();
            $migracion->up(); // con la columna ya puesta no truena
            $this->assertTrue(Schema::hasColumn('mapared_modelos_caja', 'entradas'));
            $this->assertSame($antes, DB::table('mapared_modelos_caja')->orderBy('id')->get(['id', 'nombre', 'icono'])->toJson());
        } finally {
            DB::table('mapared_layers')->where('project_id', $this->proyecto)->delete();
            DB::table('mapared_proyects')->where('id', $this->proyecto)->delete();
            DB::table('users')->where('login_user', 'like', 'prueba_ef_%')->delete();
        }
    }
}
