<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCase;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Contrato (#3540): las pantallas GET de Monitoreo Oficial leen solo datos locales.
 * Http::fake() hace fallar la prueba ante cualquier petición externa; con datos sembrados
 * en la base de pruebas cada pantalla responde 200 y no sale ninguna petición HTTP.
 * Datos inventados. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class ContratoMonitoreoOficialTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private MonitoringCase $expediente;
    private MonitoringSource $fuente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usarLayoutMinimo();

        // Cualquier petición saliente revienta la prueba.
        Http::fake(function ($request) {
            $this->fail('Salió una petición HTTP externa: ' . $request->url());
        });

        $this->fuente = MonitoringSource::create([
            'authority' => 'AUTORIDAD-PRUEBA', 'name' => 'Fuente sintética ' . Str::random(5),
            'source_type' => 'manual_pdf', 'status' => 'disponible',
        ]);
        $this->expediente = MonitoringCase::create([
            'source_id' => $this->fuente->id, 'name' => 'Expediente sintético ' . Str::random(5),
            'authority' => 'AUTORIDAD-PRUEBA', 'case_number' => 'EXP-' . Str::random(6),
        ]);
    }

    /** El layout real exige public/js/app.js compilado; un árbol sin build respondería 500. */
    private function usarLayoutMinimo(): void
    {
        $dir = sys_get_temp_dir() . '/monitoreo-oficial-layout-' . getmypid();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/master.blade.php', "<html><body>@yield('content')</body></html>");
        app('view')->getFinder()->prependNamespace('core-layout', $dir);
    }

    private function usuarioConTodo(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach (['monitoring.view', 'monitoring.manage_integrations', 'monitoring.manage_cases', 'monitoring.manage_sources'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_las_pantallas_get_responden_200_sin_peticiones_externas(): void
    {
        $rutas = [
            '/monitoreo-oficial',
            '/monitoreo-oficial/configuracion',
            '/monitoreo-oficial/expedientes/crear',
            '/monitoreo-oficial/expedientes/' . $this->expediente->id,
            '/monitoreo-oficial/expedientes/' . $this->expediente->id . '/editar',
            '/monitoreo-oficial/fuentes/crear',
            '/monitoreo-oficial/fuentes/' . $this->fuente->id . '/editar',
        ];

        $usuario = $this->usuarioConTodo();
        foreach ($rutas as $ruta) {
            $r = $this->actingAs($usuario)->get($ruta);
            $this->assertSame(200, $r->getStatusCode(), "$ruta devolvió {$r->getStatusCode()}");
        }

        Http::assertNothingSent();
    }

    public function test_el_expediente_sembrado_se_muestra_desde_la_base_local(): void
    {
        $r = $this->actingAs($this->usuarioConTodo())->get('/monitoreo-oficial/expedientes/' . $this->expediente->id);
        $r->assertOk()->assertSee($this->expediente->name);

        Http::assertNothingSent();
    }
}
