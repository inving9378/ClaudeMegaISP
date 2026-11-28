<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisService;
use App\Modules\Addons\Roadmap\Services\OrdenDirectaIrving;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #1413 — la marca «orden directa de Irving» levanta el freno por permisos; solo por la vía autorizada.
 * Ajustes de la revisión del 13-nov: solo desde la ruta configurada (no desde la consola), con el
 * usuario de la sesión web y con un login de `circuito.orden_directa.logins`. Datos sintéticos.
 */
class OrdenDirectaIrvingTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const TEXTO = 'Ajustar los permisos del rol de Mostrador en la pantalla de caja';

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['name' => 'circuito.decidir', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['circuito.orden_directa.logins' => []]);

        // Rutas de prueba con los nombres configurados (#1416 crea las reales con esos nombres).
        $marcar = fn (string $via) => function (int $id) use ($via) {
            try {
                app(OrdenDirectaIrving::class)->marcar(RoadmapItem::findOrFail($id), $via);

                return response()->json(['ok' => true]);
            } catch (\DomainException $e) {
                return response()->json(['error' => $e->getMessage()], 403);
            }
        };
        Route::post('/_prueba-1413/sesion/{id}', $marcar(OrdenDirectaIrving::VIA_SESION))->name('roadmap.orden-directa');
        Route::post('/_prueba-1413/api/{id}', $marcar(OrdenDirectaIrving::VIA_API_EXTERNA))->name('roadmap-externo.orden-directa');
        Route::post('/_prueba-1413/otra/{id}', $marcar(OrdenDirectaIrving::VIA_SESION))->name('roadmap.otra-pantalla');
    }

    private function item(string $texto = self::TEXTO): RoadmapItem
    {
        return RoadmapItem::create(['title' => 'Prueba orden directa ' . uniqid(), 'description' => $texto, 'status' => 'pending']);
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

    public function test_sin_marca_el_texto_con_permisos_se_frena(): void
    {
        $det = app(JarvisService::class)->fronteraDuraDeItemDetalle($this->item());
        $this->assertSame('credenciales', $det['categoria']);
    }

    public function test_con_marca_por_api_externa_pasa(): void
    {
        $i = $this->item();
        $this->postJson("/_prueba-1413/api/{$i->id}")->assertOk();
        $det = app(JarvisService::class)->fronteraDuraDeItemDetalle($i->fresh());
        $this->assertNull($det['categoria']);
        $this->assertSame('credenciales', $det['categoria_detectada']);
        $this->assertSame('irving:api-externa', $i->fresh()->orden_directa_por);
    }

    public function test_con_marca_sigue_frenando_produccion(): void
    {
        $i = $this->item('Hacer git push a origin y desplegar a prod');
        $this->postJson("/_prueba-1413/api/{$i->id}")->assertOk();
        $this->assertSame('produccion', app(JarvisService::class)->fronteraDuraDeItemDetalle($i->fresh())['categoria']);
    }

    public function test_desde_la_consola_no_marca_por_ninguna_via(): void
    {
        $i = $this->item();
        foreach ([OrdenDirectaIrving::VIA_SESION, OrdenDirectaIrving::VIA_API_EXTERNA] as $via) {
            try {
                app(OrdenDirectaIrving::class)->marcar($i, $via);
                $this->fail("La consola no debe poder marcar por la vía {$via}.");
            } catch (\DomainException) {
                $this->assertFalse(OrdenDirectaIrving::vigente($i->fresh()));
            }
        }
    }

    public function test_desde_otra_ruta_no_marca_aunque_el_usuario_este_autorizado(): void
    {
        $user = $this->usuario();
        config(['circuito.orden_directa.logins' => [$user->login_user]]);
        $i = $this->item();
        $this->actingAs($user)->postJson("/_prueba-1413/otra/{$i->id}")->assertStatus(403);
        $this->assertFalse(OrdenDirectaIrving::vigente($i->fresh()));
    }

    public function test_sesion_de_un_login_autorizado_marca_y_sella_su_login(): void
    {
        $user = $this->usuario();
        config(['circuito.orden_directa.logins' => [$user->login_user]]);
        $i = $this->item();
        $this->actingAs($user)->postJson("/_prueba-1413/sesion/{$i->id}")->assertOk();
        $this->assertTrue(OrdenDirectaIrving::vigente($i->fresh()));
        $this->assertSame('irving:' . $user->login_user, $i->fresh()->orden_directa_por);
    }

    public function test_sesion_con_permiso_pero_login_no_autorizado_no_marca(): void
    {
        $user = $this->usuario();
        config(['circuito.orden_directa.logins' => ['otra_cuenta']]);
        $i = $this->item();
        $this->actingAs($user)->postJson("/_prueba-1413/sesion/{$i->id}")->assertStatus(403);
        $this->assertFalse(OrdenDirectaIrving::vigente($i->fresh()));
    }

    public function test_sesion_con_login_autorizado_pero_sin_permiso_no_marca(): void
    {
        $user = $this->usuario(false);
        config(['circuito.orden_directa.logins' => [$user->login_user]]);
        $i = $this->item();
        $this->actingAs($user)->postJson("/_prueba-1413/sesion/{$i->id}")->assertStatus(403);
        $this->assertFalse(OrdenDirectaIrving::vigente($i->fresh()));
    }

    public function test_sin_logins_configurados_nadie_marca_por_sesion(): void
    {
        $user = $this->usuario();
        $i = $this->item();
        $this->actingAs($user)->postJson("/_prueba-1413/sesion/{$i->id}")->assertStatus(403);
        $this->assertFalse(OrdenDirectaIrving::vigente($i->fresh()));
    }

    public function test_sin_usuario_no_marca_por_sesion(): void
    {
        config(['circuito.orden_directa.logins' => ['cualquiera']]);
        $i = $this->item();
        $this->postJson("/_prueba-1413/sesion/{$i->id}")->assertStatus(403);
        $this->assertFalse(OrdenDirectaIrving::vigente($i->fresh()));
    }

    public function test_escritor_no_autorizado_es_rechazado(): void
    {
        $i = $this->item();
        $i->orden_directa_irving_at = now();
        $i->orden_directa_por = 'irving:falso';
        try {
            $i->save();
            $this->fail('El guardado debió rechazar la marca.');
        } catch (\DomainException) {
            $this->assertFalse(OrdenDirectaIrving::vigente($i->fresh()));
        }
    }

    public function test_mass_assignment_ignora_la_marca(): void
    {
        $i = RoadmapItem::create(['title' => 'Prueba ' . uniqid(), 'status' => 'pending',
            'orden_directa_irving_at' => now(), 'orden_directa_por' => 'irving:x']);
        $this->assertFalse(OrdenDirectaIrving::vigente($i->fresh()));
    }

    public function test_via_desconocida_no_marca(): void
    {
        $this->expectException(\DomainException::class);
        app(OrdenDirectaIrving::class)->marcar($this->item(), 'auditor');
    }
}
