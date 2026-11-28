<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\OrdenDirectaIrving;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #1416 — las dos rutas reales de la marca «orden directa de Irving» (contrato de #1413):
 * - sesión: POST /api/roadmap/items/{id}/orden-directa (circuito.decidir + login autorizado);
 * - API externa: POST /api/roadmap-externo/{token}/item/{id}/orden-directa (solo el token de escritura).
 * Cada rechazo se comprueba también en la base: el item NO queda marcado. Datos sintéticos.
 */
class OrdenDirectaRutasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const WRITE_TOKEN  = 'test-write-tok-1416';
    private const READ_TOKEN   = 'test-read-tok-1416';
    private const CREATE_TOKEN = 'test-create-tok-1416';

    protected function setUp(): void
    {
        parent::setUp();
        // Mismo motivo que RoadmapExternalCreateTest: el contador del throttle sobrevive entre
        // pruebas con CACHE_DRIVER=file exportado en la terminal.
        Cache::flush();
        config([
            'roadmap_externo.write_token'  => self::WRITE_TOKEN,
            'roadmap_externo.read_token'   => self::READ_TOKEN,
            'roadmap_externo.create_token' => self::CREATE_TOKEN,
            'circuito.orden_directa.logins' => [],
        ]);
        Permission::firstOrCreate(['name' => 'circuito.decidir', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Las rutas de la API externa solo se registran en local/dev (#9991016); en `testing` no
        // existen. Se carga el archivo REAL de rutas del módulo con el entorno en local (no una copia
        // de la ruta) y se regresa a testing.
        if (! app('router')->has('roadmap-externo.orden-directa')) {
            $env = $this->app['env'];
            $this->app['env'] = 'local';
            Route::group([], base_path('app/Modules/Addons/Roadmap/routes.php'));
            $this->app['env'] = $env;
            app('router')->getRoutes()->refreshNameLookups();
            app('router')->getRoutes()->refreshActionLookups();
        }
    }

    private function item(): RoadmapItem
    {
        return RoadmapItem::create(['title' => 'Prueba #1416 ' . uniqid(), 'description' => 'Ajustar los permisos del rol de caja', 'status' => 'pending']);
    }

    private function usuario(bool $conPermiso = true): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $conPermiso && $user->givePermissionTo('circuito.decidir');

        return $user;
    }

    private function sinMarca(RoadmapItem $i): void
    {
        $this->assertFalse(OrdenDirectaIrving::vigente($i->fresh()), 'El item no debió quedar marcado.');
    }

    // ── Vía sesión ─────────────────────────────────────────────────────────────

    public function test_sesion_login_autorizado_marca_y_sella_su_login(): void
    {
        $user = $this->usuario();
        config(['circuito.orden_directa.logins' => [$user->login_user]]);
        $i = $this->item();

        $this->actingAs($user)->postJson("/api/roadmap/items/{$i->id}/orden-directa")
            ->assertOk()->assertJson(['ok' => true, 'orden_directa_por' => 'irving:' . $user->login_user]);
        $this->assertTrue(OrdenDirectaIrving::vigente($i->fresh()));
    }

    public function test_sesion_con_permiso_pero_login_no_autorizado_da_403(): void
    {
        $user = $this->usuario();
        config(['circuito.orden_directa.logins' => ['otra_cuenta']]);
        $i = $this->item();

        $this->actingAs($user)->postJson("/api/roadmap/items/{$i->id}/orden-directa")->assertStatus(403);
        $this->sinMarca($i);
    }

    public function test_sesion_login_autorizado_sin_permiso_da_403(): void
    {
        $user = $this->usuario(false);
        config(['circuito.orden_directa.logins' => [$user->login_user]]);
        $i = $this->item();

        $this->actingAs($user)->postJson("/api/roadmap/items/{$i->id}/orden-directa")->assertStatus(403);
        $this->sinMarca($i);
    }

    public function test_sesion_sin_logins_configurados_nadie_marca(): void
    {
        $i = $this->item();
        $this->actingAs($this->usuario())->postJson("/api/roadmap/items/{$i->id}/orden-directa")->assertStatus(403);
        $this->sinMarca($i);
    }

    public function test_sesion_sin_usuario_no_marca(): void
    {
        config(['circuito.orden_directa.logins' => ['cualquiera']]);
        $i = $this->item();
        $status = $this->postJson("/api/roadmap/items/{$i->id}/orden-directa")->status();
        $this->assertContains($status, [401, 302, 403], "Sin sesión respondió {$status}.");
        $this->sinMarca($i);
    }

    public function test_sesion_item_inexistente_da_404(): void
    {
        $user = $this->usuario();
        config(['circuito.orden_directa.logins' => [$user->login_user]]);
        $this->actingAs($user)->postJson('/api/roadmap/items/999999999/orden-directa')->assertStatus(404);
    }

    // ── Vía API externa ────────────────────────────────────────────────────────

    public function test_api_con_token_de_escritura_marca(): void
    {
        $i = $this->item();
        $this->postJson('/api/roadmap-externo/' . self::WRITE_TOKEN . "/item/{$i->id}/orden-directa")
            ->assertOk()->assertJson(['ok' => true, 'orden_directa_por' => 'irving:api-externa']);
        $this->assertTrue(OrdenDirectaIrving::vigente($i->fresh()));
    }

    public function test_api_con_token_de_lectura_creacion_o_falso_da_403(): void
    {
        $i = $this->item();
        foreach ([self::READ_TOKEN, self::CREATE_TOKEN, 'token-inventado'] as $token) {
            $this->postJson("/api/roadmap-externo/{$token}/item/{$i->id}/orden-directa")->assertStatus(403);
        }
        $this->sinMarca($i);
    }

    public function test_api_sin_token_de_escritura_configurado_nadie_marca(): void
    {
        config(['roadmap_externo.write_token' => '']);
        $i = $this->item();
        $this->postJson("/api/roadmap-externo//item/{$i->id}/orden-directa")->assertStatus(404);
        $this->postJson('/api/roadmap-externo/' . self::WRITE_TOKEN . "/item/{$i->id}/orden-directa")->assertStatus(403);
        $this->sinMarca($i);
    }

    public function test_api_item_inexistente_da_404(): void
    {
        $this->postJson('/api/roadmap-externo/' . self::WRITE_TOKEN . '/item/999999999/orden-directa')->assertStatus(404);
    }
}
