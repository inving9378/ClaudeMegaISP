<?php

namespace Tests\Feature\Embajadores;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Prueba de humo (#3493) de las rutas GET del módulo Embajadores: con el permiso de la pantalla no hay
 * 403 ni error de servidor (los datos sintéticos pueden dar 200 o 404 en rutas con id); sin permiso no abre.
 * Datos sintéticos. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class HumoRutasEmbajadoresTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private ?string $appJsProvisional = null;

    /** Un worktree sin build de JS (merge-runner) rompe el layout con filemtime(): se crea un app.js provisional. */
    protected function setUp(): void
    {
        parent::setUp();
        $js = public_path('js/app.js');
        if (! file_exists($js)) {
            if (! is_dir(dirname($js))) {
                mkdir(dirname($js), 0775, true);
            }
            file_put_contents($js, '');
            $this->appJsProvisional = $js;
        }
    }

    protected function tearDown(): void
    {
        if ($this->appJsProvisional && file_exists($this->appJsProvisional)) {
            @unlink($this->appJsProvisional);
        }
        parent::tearDown();
    }

    private function usuario(array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    /** ruta => permiso (según routes.php y module.json) */
    public static function pantallas(): array
    {
        return [
            'dashboard' => ['/embajadores', 'embajadores.view'],
            'resumen' => ['/embajadores/dashboard/summary', 'embajadores.view'],
            'clientes' => ['/embajadores/clientes', 'embajadores.view'],
            'clientes data' => ['/embajadores/clientes/data', 'embajadores.view'],
            'metricas' => ['/embajadores/metrics', 'embajadores.view'],
            'metricas data' => ['/embajadores/metrics/data', 'embajadores.view'],
            'video' => ['/embajadores/video', 'embajadores.view'],
            'comisiones' => ['/embajadores/comisiones', 'embajadores.view'],
            'comisiones data' => ['/embajadores/comisiones/data', 'embajadores.view'],
            'configuracion' => ['/embajadores/configuracion', 'embajadores.configure'],
            'configuracion get' => ['/embajadores/configuracion/get', 'embajadores.configure'],
            'tiers' => ['/embajadores/tiers', 'embajadores.configure'],
            'tiers data' => ['/embajadores/tiers/data', 'embajadores.configure'],
        ];
    }

    /** GET con parámetro: se prueba con id inexistente */
    public static function conParametro(): array
    {
        return [
            ['/embajadores/clientes/por-cliente-isp/999999999', 'embajadores.view'],
            ['/embajadores/clientes/999999999/tree', 'embajadores.view'],
            ['/embajadores/clientes/999999999', 'embajadores.view'],
        ];
    }

    /** @dataProvider pantallas */
    public function test_con_permiso_la_pantalla_abre(string $ruta, string $permiso): void
    {
        $r = $this->actingAs($this->usuario([$permiso]))->get($ruta);
        $this->assertSame(200, $r->getStatusCode(), "$ruta con $permiso devolvió {$r->getStatusCode()}");
    }

    /** @dataProvider pantallas */
    public function test_sin_permiso_la_pantalla_no_abre(string $ruta, string $permiso): void
    {
        $r = $this->actingAs($this->usuario())->get($ruta);
        $this->assertContains($r->getStatusCode(), [302, 403], "$ruta sin permiso devolvió {$r->getStatusCode()}");
    }

    /** @dataProvider conParametro */
    public function test_ruta_con_id_con_permiso_no_da_403_ni_error(string $ruta, string $permiso): void
    {
        $r = $this->actingAs($this->usuario([$permiso]))->get($ruta);
        $this->assertContains($r->getStatusCode(), [200, 404], "$ruta con $permiso devolvió {$r->getStatusCode()}");
    }

    /** @dataProvider conParametro */
    public function test_ruta_con_id_sin_permiso_no_abre(string $ruta, string $permiso): void
    {
        $r = $this->actingAs($this->usuario())->get($ruta);
        $this->assertContains($r->getStatusCode(), [302, 403], "$ruta sin permiso devolvió {$r->getStatusCode()}");
    }

    public function test_sin_sesion_redirige_al_login(): void
    {
        foreach (array_column(self::pantallas(), 0) as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
    }

    public function test_landing_publica_no_pide_sesion(): void
    {
        $this->assertNotContains($this->get('/registro')->getStatusCode(), [401, 403, 500]);
    }

    public function test_terms_publico_de_la_api_movil_abre_sin_sesion(): void
    {
        $this->assertSame(200, $this->getJson('/api/megafamilia/embajadores/terms')->getStatusCode());
    }

    public function test_api_movil_con_sanctum_no_abre_sin_token(): void
    {
        foreach (['status', 'link', 'dashboard', 'notifications-log', 'red', 'recompensas', 'comisiones', 'prospects'] as $p) {
            $this->getJson("/api/megafamilia/embajadores/$p")->assertStatus(401);
        }
    }
}
