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

/** Pantalla de Métricas de Embajadores (#3582): textos en español, sin tarjeta fija PM2, clases Bootstrap 5. */
class PantallaMetricasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private ?string $appJsProvisional = null;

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

    public function test_textos_en_espanol_y_sin_clases_viejas(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        Permission::firstOrCreate(['name' => 'embajadores.view', 'guard_name' => 'web']);
        $u->givePermissionTo('embajadores.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $r = $this->actingAs($u->fresh())->get('/embajadores/metrics');
        $r->assertOk();
        foreach (['PM2', 'Worker Queue', 'Closure Table', 'text-right', 'thead-light', 'Performance', 'Stats Nocturnos', 'mr-2', 'font-weight-bold'] as $viejo) {
            $r->assertDontSee($viejo, false);
        }
        foreach (['Métricas de funcionamiento', 'Relaciones de red', 'Resúmenes diarios', 'Tareas programadas', 'Errores en el periodo', 'Promedio (ms)', 'Máximo (ms)', 'No se pudo cargar la información.'] as $nuevo) {
            $r->assertSee($nuevo, false);
        }
    }
}
