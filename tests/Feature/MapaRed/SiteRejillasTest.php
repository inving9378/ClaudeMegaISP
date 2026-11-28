<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1398 (M-S2) — entradas de fibra, rejillas y rutas de cable del site. Datos sintéticos dentro de
 * una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class SiteRejillasTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-REJILLAS', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE',
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function conPermiso(array $permisos): void
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba rejillas', 'login_user' => "prueba_rej_{$n}", 'email' => "prueba_rej_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);
        $this->actingAs($u);
    }

    private function base(): string
    {
        return "/mapa-red/api/layers/{$this->site}";
    }

    public function test_crear_renombrar_y_borrar_entrada(): void
    {
        $this->conPermiso(['mapa_red_view', 'maps_site_edit']);
        $id = $this->postJson($this->base() . '/entradas-site', ['lado' => 'izquierda', 'posicion' => 120])
            ->assertCreated()->assertJsonPath('entradas.0.nombre', 'E1')->json('entradas.0.id');
        $this->putJson($this->base() . "/entradas-site/{$id}", ['nombre' => 'Troncal norte', 'lado' => 'derecha'])
            ->assertOk()->assertJsonPath('entradas.0.nombre', 'Troncal norte')->assertJsonPath('entradas.0.lado', 'derecha');
        $this->postJson($this->base() . '/entradas-site', ['lado' => 'diagonal'])->assertStatus(422);
        $this->deleteJson($this->base() . "/entradas-site/{$id}")->assertOk()->assertJsonCount(0, 'entradas');
    }

    public function test_rejilla_ortogonal_y_ruta_se_recalcula_al_borrarla(): void
    {
        $this->conPermiso(['mapa_red_view', 'maps_site_edit']);
        $id = $this->postJson($this->base() . '/rejillas', ['nombre' => 'R1', 'puntos' => [['x' => 0, 'y' => 200], ['x' => 600, 'y' => 200]]])
            ->assertCreated()->assertJsonPath('rejillas.0.largo_px', 600)->json('rejillas.0.id');
        // Diagonal: se rechaza.
        $this->postJson($this->base() . '/rejillas', ['nombre' => 'X', 'puntos' => [['x' => 0, 'y' => 0], ['x' => 50, 'y' => 50]]])->assertStatus(422);

        $r = $this->postJson($this->base() . '/rutas-rejilla', ['cables' => [
            ['connection_id' => 9001, 'desde' => ['x' => 100, 'y' => 50], 'hasta' => ['x' => 500, 'y' => 60]],
        ]])->assertOk();
        $this->assertSame([$id], $r->json('rutas.0.rejillas'));
        $this->getJson($this->base() . '/rejillas')->assertJsonPath('rejillas.0.cables', 1);

        $this->deleteJson($this->base() . "/rejillas/{$id}")->assertOk()->assertJsonPath('rutas.0.rejillas', []);
        $this->assertNull(DB::table('mapared_rutas_rejilla')->where('connection_id', 9001)->value('puntos'));
    }

    /** #2043 — la pantalla decide con `rejillas_visibles`; apagado de fábrica y la API sigue respondiendo. */
    public function test_la_respuesta_del_site_informa_el_interruptor_de_rejillas(): void
    {
        $this->assertFalse((require config_path('mapared.php'))['rejillas_visibles']);
        $this->conPermiso(['mapa_red_view']);
        config(['mapared.rejillas_visibles' => false]);
        $this->getJson($this->base() . '/rejillas')->assertOk()->assertJsonPath('rejillas_visibles', false)->assertJsonPath('rejillas', []);
        config(['mapared.rejillas_visibles' => true]);
        $this->getJson($this->base() . '/rejillas')->assertOk()->assertJsonPath('rejillas_visibles', true);
    }

    public function test_sin_permiso_de_escritura_no_guarda(): void
    {
        $this->conPermiso(['mapa_red_view']);
        $this->postJson($this->base() . '/rejillas', ['nombre' => 'R', 'puntos' => [['x' => 0, 'y' => 0], ['x' => 10, 'y' => 0]]])->assertForbidden();
        $this->getJson($this->base() . '/rejillas')->assertOk();
    }

    /** #1987 — ruta manual: se guarda y se recupera, «Ruta automática» la limpia y cambiar una rejilla la recalcula. */
    public function test_ruta_manual_se_guarda_se_limpia_y_se_recalcula(): void
    {
        $this->conPermiso(['mapa_red_view', 'maps_site_edit']);
        $rej = $this->postJson($this->base() . '/rejillas', ['nombre' => 'R1', 'puntos' => [['x' => 0, 'y' => 200], ['x' => 600, 'y' => 200]]])->assertCreated()->json('rejillas.0.id');
        $auto = $this->postJson($this->base() . '/rutas-rejilla', ['cables' => [
            ['connection_id' => 9101, 'desde' => ['x' => 100, 'y' => 50], 'hasta' => ['x' => 500, 'y' => 60]],
        ]])->assertOk()->assertJsonPath('rutas.0.manual', false)->json('rutas.0.puntos');
        $this->assertGreaterThanOrEqual(2, count($auto));

        $manual = [$auto[0], ['x' => $auto[0]['x'], 'y' => 120], ['x' => 500, 'y' => 120], ['x' => 500, 'y' => 60]];
        // Tramo diagonal o extremo movido: se rechaza.
        $this->putJson($this->base() . '/rutas-rejilla/9101/manual', ['puntos' => [$auto[0], ['x' => 300, 'y' => 90], end($auto)]])->assertStatus(422);
        $this->putJson($this->base() . '/rutas-rejilla/9101/manual', ['puntos' => [['x' => 90, 'y' => 50], ['x' => 90, 'y' => 60], end($auto)]])->assertStatus(422);

        $this->putJson($this->base() . '/rutas-rejilla/9101/manual', ['puntos' => $manual])->assertOk();
        $fila = DB::table('mapared_rutas_rejilla')->where('connection_id', 9101)->first();
        $this->assertSame(1, (int) $fila->manual);
        $this->assertSame($manual, json_decode($fila->puntos, true));

        // Cambiar una rejilla recalcula el cable, pero la ruta manual conserva sus dobleces.
        $this->putJson($this->base() . "/rejillas/{$rej}", ['nombre' => 'R1', 'puntos' => [['x' => 0, 'y' => 210], ['x' => 600, 'y' => 210]]])->assertOk();
        $fila = DB::table('mapared_rutas_rejilla')->where('connection_id', 9101)->first();
        $this->assertSame($manual, json_decode($fila->puntos, true));
        $this->assertSame(1, (int) $fila->manual);

        // «Ruta automática»: la limpia y regresa al camino más corto.
        $this->deleteJson($this->base() . '/rutas-rejilla/9101/manual')->assertOk();
        $fila = DB::table('mapared_rutas_rejilla')->where('connection_id', 9101)->first();
        $this->assertSame(0, (int) $fila->manual);
        $this->assertNotSame($manual, json_decode($fila->puntos, true));
    }
}
