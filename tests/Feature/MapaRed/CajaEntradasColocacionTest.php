<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #2177 — lado, orden y capacidad de las entradas de una caja. Datos sintéticos; correr SOLO por nombre (megaisp_test). */
class CajaEntradasColocacionTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRACION = 'app/Modules/Addons/MapaRed/migrations/2026_11_27_000000_add_colocacion_a_entradas_de_caja.php';

    private int $proyecto = 0;
    private int $caja = 0;
    private array $cables = [];
    private array $entradas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-CE', 'classification' => 'project', 'level' => 1]);
        $this->caja = $this->capa('junction_box', 'marker');
        foreach ([1, 2, 3] as $n) {
            $this->cables[$n] = $this->capa('route', 'polyline');
            $this->entradas[$n] = DB::table('mapared_layers_routes')->insertGetId(['layer_id' => $this->caja, 'route_id' => $this->cables[$n], 'input' => $n]);
        }
        static $u = 0;
        $u++;
        $user = User::forceCreate(['name' => 'Prueba ce', 'login_user' => "prueba_ce_{$u}", 'email' => "prueba_ce_{$u}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_junction_box_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $user->givePermissionTo(['mapa_red_view', 'maps_junction_box_edit']);
        $this->actingAs($user);
    }

    private function capa(string $dialog, string $tipo): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => $tipo, 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $this->proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => $dialog, 'data' => json_encode(['name' => 'PRUEBA']), 'text' => 'PRUEBA', 'inputs' => 6,
        ]);
    }

    private function config(): array
    {
        return $this->postJson("/mapa-red/api/layers/configuration/{$this->caja}")->assertOk()->json();
    }

    private function colocar(array $cuerpo)
    {
        return $this->putJson("/mapa-red/api/layers/{$this->caja}/entradas-colocacion", $cuerpo);
    }

    /** input => [lado, orden] tal como quedó guardado. */
    private function guardado(): array
    {
        return DB::table('mapared_layers_routes')->where('layer_id', $this->caja)->orderBy('input')->get()
            ->mapWithKeys(fn ($e) => [$e->input => [$e->lado, $e->orden]])->all();
    }

    public function test_migrar_conserva_lado_y_orden_de_cada_caja_y_el_rollback_no_toca_las_entradas(): void
    {
        // El esquema se mueve fuera de la transacción de la prueba (en MySQL el ALTER la confirma).
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        try {
            $migracion = require base_path(self::MIGRACION);
            $antes = DB::table('mapared_layers_routes')->orderBy('id')->get(['id', 'layer_id', 'route_id', 'input'])->toJson();
            $migracion->down();
            $this->assertFalse(Schema::hasColumn('mapared_layers_routes', 'lado'));
            $this->assertFalse(Schema::hasColumn('mapared_layers_routes', 'orden'));
            $this->assertFalse(Schema::hasColumn('mapared_layers', 'capacidad_entradas'));
            $migracion->up();
            $migracion->up(); // con las columnas ya puestas no truena
            $this->assertSame($antes, DB::table('mapared_layers_routes')->orderBy('id')->get(['id', 'layer_id', 'route_id', 'input'])->toJson());
            $this->assertSame(0, DB::table('mapared_layers_routes')->whereNotNull('lado')->orWhereNotNull('orden')->count());
        } finally {
            DB::table('mapared_layers_routes')->where('layer_id', $this->caja)->delete();
            DB::table('mapared_layers')->where('project_id', $this->proyecto)->delete();
            DB::table('mapared_proyects')->where('id', $this->proyecto)->delete();
            DB::table('users')->where('id', auth()->id())->delete();
            DB::table('model_has_permissions')->where('model_id', auth()->id())->delete();
            DB::beginTransaction();
        }
    }

    public function test_sin_colocacion_guardada_la_respuesta_no_cambia(): void
    {
        $c = $this->config();
        $this->assertArrayNotHasKey('capacidad_entradas', $c);
        foreach ($c['routes'] as $r) {
            $this->assertArrayNotHasKey('lado', $r);
            $this->assertArrayNotHasKey('orden', $r);
        }
    }

    public function test_mover_y_reordenar_se_guarda_sin_cambiar_el_numero(): void
    {
        [1 => $a, 2 => $b, 3 => $c] = $this->entradas;
        $this->colocar(['izq' => [$c], 'der' => [$b, $a]])->assertOk();

        $this->assertSame([1 => ['der', 2], 2 => ['der', 1], 3 => ['izq', 1]], $this->guardado());
        $vista = collect($this->config()['routes'])->keyBy('route_id');
        $this->assertSame([1, 'der', 2], [$vista[$a]['current_input'], $vista[$a]['lado'], $vista[$a]['orden']]);
    }

    public function test_rechaza_una_lista_incompleta_ajena_o_repetida(): void
    {
        [1 => $a, 2 => $b, 3 => $c] = $this->entradas;
        $this->colocar(['izq' => [$a], 'der' => [$b]])->assertStatus(422);
        $this->colocar(['izq' => [$a, $c, 999999999], 'der' => [$b]])->assertStatus(422);
        $this->colocar(['izq' => [$a, $a, $c], 'der' => [$b]])->assertStatus(422);
        $this->assertSame([null, null], $this->guardado()[1]);
    }

    public function test_la_capacidad_solo_se_guarda_y_se_puede_quitar(): void
    {
        $this->colocar(['capacidad_entradas' => 2])->assertOk()->assertJsonPath('capacidad_entradas', 2);
        $this->assertCount(3, $this->config()['routes']); // pasarse no bloquea nada
        $this->colocar(['capacidad_entradas' => null])->assertOk()->assertJsonMissingPath('capacidad_entradas');
        $this->assertSame([null, null], $this->guardado()[1]);
    }

    public function test_el_cable_nuevo_queda_al_final_del_lado_elegido(): void
    {
        $nuevo = $this->capa('route', 'polyline');
        $this->postJson("/mapa-red/api/layers/create-input/{$this->caja}", [
            'inputs' => 4, 'route' => $nuevo, 'lado' => 'izq', 'real_distance' => 10, 'calculate_distance' => 10, 'coords' => [['lat' => 19.1, 'lng' => -99.1], ['lat' => 19.2, 'lng' => -99.2]], 'total_distance' => 10,
        ])->assertOk();

        // En la izquierda estaban las entradas 1 y 3: la nueva (4, par) va después.
        $this->assertSame(['izq', 4], $this->guardado()[4]);
    }

    public function test_sin_permiso_de_edicion_no_se_mueve(): void
    {
        $u = User::forceCreate(['name' => 'Solo ve', 'login_user' => 'prueba_ce_ve', 'email' => 'prueba_ce_ve@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);
        $this->colocar(['capacidad_entradas' => 2])->assertForbidden();
    }

    public function test_agregar_entrada_suma_una_libre_a_la_caja_sin_crear_cables(): void
    {
        $antes = DB::table('mapared_layers_routes')->where('layer_id', $this->caja)->count();
        $this->assertSame(7, $this->colocar(['agregar_entrada' => true])->assertOk()->json('inputs'));
        $this->assertSame(8, $this->colocar(['agregar_entrada' => true])->assertOk()->json('inputs'));
        $this->assertSame(8, (int) DB::table('mapared_layers')->where('id', $this->caja)->value('inputs'));
        $this->assertSame($antes, DB::table('mapared_layers_routes')->where('layer_id', $this->caja)->count());
    }
}
