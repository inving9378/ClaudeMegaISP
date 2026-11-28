<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1985 (rejillas 1/3) — modelo de rejillas con tramos y ancho en cm, y ruta persistida por cable.
 * Datos sintéticos dentro de una transacción. Correr SOLO por nombre de archivo (BD de pruebas).
 */
class RejillasModeloTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-REJ-MODELO', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $u = User::forceCreate(['name' => 'Prueba modelo', 'login_user' => 'prueba_rejmod_' . uniqid(), 'email' => uniqid('prueba_rejmod_') . '@sistema.local', 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function base(): string
    {
        return "/mapa-red/api/layers/{$this->site}";
    }

    private static function tramo(int $x0, int $y0, int $x1, int $y1): array
    {
        return ['a' => ['x' => $x0, 'y' => $y0], 'b' => ['x' => $x1, 'y' => $y1]];
    }

    private function cable(int $id, int $dx, int $dy, int $hx, int $hy, array $extra = []): array
    {
        return ['connection_id' => $id, 'desde' => ['x' => $dx, 'y' => $dy], 'hasta' => ['x' => $hx, 'y' => $hy]] + $extra;
    }

    public function test_rejilla_con_tramos_ancho_por_defecto_snap_y_capacidad(): void
    {
        $r = $this->postJson($this->base() . '/rejillas', ['nombre' => 'T', 'tramos' => [self::tramo(2, 201, 300, 201), self::tramo(300, 200, 300, 400)]])
            ->assertCreated()->assertJsonPath('rejillas.0.ancho_cm', 12)->assertJsonPath('rejillas.0.capacidad_cables', 6)
            ->assertJsonPath('rejillas.0.largo_cm', 500)->assertJsonPath('rejillas.0.largo_m', 5);
        $this->assertSame([['x' => 0, 'y' => 200], ['x' => 300, 'y' => 200]], [$r->json('rejillas.0.tramos.0.a'), $r->json('rejillas.0.tramos.0.b')], 'snap a 5');
        $id = $r->json('rejillas.0.id');
        $this->putJson($this->base() . "/rejillas/{$id}", ['ancho_cm' => 30])->assertOk()->assertJsonPath('rejillas.0.capacidad_cables', 15);
        // Diagonal y tramo de largo cero: se rechazan.
        $this->postJson($this->base() . '/rejillas', ['tramos' => [self::tramo(0, 0, 50, 50)]])->assertStatus(422);
        $this->postJson($this->base() . '/rejillas', ['tramos' => [self::tramo(10, 10, 11, 10)]])->assertStatus(422); // 11 → 10: largo 0
    }

    public function test_la_rejilla_vieja_se_conserva_como_dato(): void
    {
        $now = now()->toDateTimeString();
        $id = DB::table('mapared_rejillas')->insertGetId(['layer_id' => $this->site, 'nombre' => 'Vieja', 'puntos' => json_encode([['x' => 0, 'y' => 100], ['x' => 200, 'y' => 100]]), 'ancho_px' => 40, 'created_at' => $now, 'updated_at' => $now]);
        $this->getJson($this->base() . '/rejillas')->assertOk()->assertJsonPath('rejillas.0.ancho_cm', 12)->assertJsonPath('rejillas.0.tramos_efectivos.0.b.x', 200)->assertJsonPath('rejillas.0.ancho_px', 40);
        $this->putJson($this->base() . "/rejillas/{$id}", ['tramos' => [self::tramo(0, 100, 400, 100)]])->assertOk();
        $fila = DB::table('mapared_rejillas')->find($id);
        $this->assertSame([['x' => 0, 'y' => 100], ['x' => 200, 'y' => 100]], json_decode($fila->puntos, true), 'puntos viejos intactos');
        $this->assertSame(40, (int) $fila->ancho_px);
    }

    public function test_ruta_persistida_con_entrada_salida_largo_y_sueltos(): void
    {
        $this->postJson($this->base() . '/rejillas', ['nombre' => 'R', 'tramos' => [self::tramo(0, 200, 600, 200)]])->assertCreated();
        $r = $this->postJson($this->base() . '/rutas-rejilla', ['cables' => [$this->cable(9101, 100, 50, 500, 60)]])->assertOk();
        $r->assertJsonPath('rutas.0.pendiente', false)->assertJsonPath('rutas.0.largo_cm', 690)->assertJsonPath('rutas.0.suelto_ini_cm', 150)
            ->assertJsonPath('rutas.0.suelto_fin_cm', 140)->assertJsonPath('rutas.0.punto_entrada.x', 100)->assertJsonPath('rutas.0.punto_salida.x', 500);
        $fila = DB::table('mapared_rutas_rejilla')->where('connection_id', 9101)->first();
        $this->assertSame(690, (int) $fila->largo_cm);
        $this->assertNotNull($fila->puntos);
    }

    public function test_sin_rejilla_queda_pendiente_y_borrar_o_cambiar_recalcula(): void
    {
        $r = $this->postJson($this->base() . '/rutas-rejilla', ['cables' => [$this->cable(9102, 100, 50, 500, 60)]])->assertOk();
        $r->assertJsonPath('rutas.0.pendiente', true);
        $this->assertNotEmpty($r->json('rutas.0.aviso'));
        $this->assertNull(DB::table('mapared_rutas_rejilla')->where('connection_id', 9102)->value('puntos'));

        // Crear una rejilla recalcula las rutas pendientes.
        $id = $this->postJson($this->base() . '/rejillas', ['tramos' => [self::tramo(0, 200, 600, 200)]])->assertCreated()->json('rejillas.0.id');
        $this->getJson($this->base() . '/rejillas')->assertJsonPath('rutas.0.pendiente', false)->assertJsonPath('rutas.0.rejillas', [$id]);
        // Moverla recalcula: el cable ahora baja a y=300.
        $this->putJson($this->base() . "/rejillas/{$id}", ['tramos' => [self::tramo(0, 300, 600, 300)]])->assertOk();
        $this->assertSame(300, DB::table('mapared_rutas_rejilla')->where('connection_id', 9102)->value('punto_entrada') ? json_decode(DB::table('mapared_rutas_rejilla')->where('connection_id', 9102)->value('punto_entrada'), true)['y'] : null);
        // Borrarla la deja pendiente otra vez.
        $this->deleteJson($this->base() . "/rejillas/{$id}")->assertOk()->assertJsonPath('rutas.0.pendiente', true);
        $this->assertSame(1, DB::table('mapared_rutas_rejilla')->where('connection_id', 9102)->where('pendiente', 1)->count());
    }

    public function test_varios_cables_por_el_endpoint_llevan_carril_propio(): void
    {
        $this->postJson($this->base() . '/rejillas', ['tramos' => [self::tramo(0, 200, 600, 200)]])->assertCreated();
        $r = $this->postJson($this->base() . '/rutas-rejilla', ['cables' => [
            $this->cable(9201, 100, 50, 500, 60), $this->cable(9202, 120, 50, 480, 60), $this->cable(9203, 140, 50, 460, 60),
        ]])->assertOk();
        $ys = array_map(fn ($x) => $x['puntos'][1]['y'], $r->json('rutas'));
        $this->assertCount(3, array_unique($ys));
    }

    public function test_rendimiento_con_un_site_muy_cargado(): void
    {
        // 12 rejillas en malla (6 horizontales × 6 verticales cruzadas) y 400 cables.
        for ($i = 0; $i < 6; $i++) {
            $this->postJson($this->base() . '/rejillas', ['tramos' => [self::tramo(0, 100 + $i * 100, 1000, 100 + $i * 100)]])->assertCreated();
            $this->postJson($this->base() . '/rejillas', ['tramos' => [self::tramo(100 + $i * 150, 0, 100 + $i * 150, 800)]])->assertCreated();
        }
        $cables = [];
        for ($i = 0; $i < 400; $i++) {
            $cables[] = $this->cable(9300 + $i, 10 + ($i * 7) % 950, 10 + ($i * 13) % 780, 20 + ($i * 31) % 940, 15 + ($i * 17) % 770);
        }
        $t = microtime(true);
        $this->postJson($this->base() . '/rutas-rejilla', ['cables' => $cables])->assertOk();
        $seg = microtime(true) - $t;
        $this->assertLessThan(20, $seg, "400 cables en {$seg}s");
        $this->assertSame(400, DB::table('mapared_rutas_rejilla')->where('layer_id', $this->site)->count());
    }
}
