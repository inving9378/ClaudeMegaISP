<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Prueba de humo (#3495) de las rutas GET de Monitoreo Oficial: con el permiso de la pantalla abre (200);
 * sin permiso no abre (403/redirección). Rutas con id: se prueba con id inexistente (404, nunca 403/500).
 * Datos sintéticos. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class HumoRutasMonitoreoOficialTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usarLayoutMinimo();
    }

    /** El layout real exige public/js/app.js compilado; un árbol sin build (merge-runner) respondería 500. */
    private function usarLayoutMinimo(): void
    {
        $dir = sys_get_temp_dir() . '/monitoreo-oficial-layout-' . getmypid();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/master.blade.php', "<html><body>@yield('content')</body></html>");
        app('view')->getFinder()->prependNamespace('core-layout', $dir);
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
            'panel' => ['/monitoreo-oficial', 'monitoring.view'],
            'configuracion' => ['/monitoreo-oficial/configuracion', 'monitoring.manage_integrations'],
            'expediente crear' => ['/monitoreo-oficial/expedientes/crear', 'monitoring.manage_cases'],
            'fuente crear' => ['/monitoreo-oficial/fuentes/crear', 'monitoring.manage_sources'],
        ];
    }

    /** GET con parámetro: se prueba con id inexistente */
    public static function conParametro(): array
    {
        return [
            'expediente ver' => ['/monitoreo-oficial/expedientes/999999999', 'monitoring.view'],
            'expediente editar' => ['/monitoreo-oficial/expedientes/999999999/editar', 'monitoring.manage_cases'],
            'fuente editar' => ['/monitoreo-oficial/fuentes/999999999/editar', 'monitoring.manage_sources'],
            'documento descargar' => ['/monitoreo-oficial/documentos/999999999/descargar', 'monitoring.view'],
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
    public function test_ruta_con_id_con_permiso_da_404_no_403_ni_error(string $ruta, string $permiso): void
    {
        $r = $this->actingAs($this->usuario([$permiso]))->get($ruta);
        $this->assertSame(404, $r->getStatusCode(), "$ruta con $permiso devolvió {$r->getStatusCode()}");
    }

    /** @dataProvider conParametro */
    public function test_ruta_con_id_sin_permiso_no_abre(string $ruta, string $permiso): void
    {
        $r = $this->actingAs($this->usuario())->get($ruta);
        $this->assertContains($r->getStatusCode(), [302, 403], "$ruta sin permiso devolvió {$r->getStatusCode()}");
    }

    public function test_sin_sesion_redirige_al_login(): void
    {
        foreach (array_merge(array_column(self::pantallas(), 0), array_column(self::conParametro(), 0)) as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
    }
}
