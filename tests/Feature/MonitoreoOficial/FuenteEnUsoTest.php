<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #3844: aviso «la usan N expedientes» al borrar una fuente; no bloquea. Datos sintéticos. Correr solo por nombre. */
class FuenteEnUsoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $dir = sys_get_temp_dir() . '/monitoreo-oficial-layout-' . getmypid();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/master.blade.php', "<html><body>@yield('content')</body></html>");
        app('view')->getFinder()->prependNamespace('core-layout', $dir);
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach (['monitoring.manage_integrations', 'monitoring.manage_sources'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function fuente(): MonitoringSource
    {
        return MonitoringSource::create(['authority' => 'Autoridad X', 'name' => 'Fuente ' . Str::random(5), 'source_type' => 'manual', 'status' => 'disponible']);
    }

    public function test_la_configuracion_avisa_cuantos_expedientes_usan_la_fuente(): void
    {
        $f = $this->fuente();
        foreach ([1, 2] as $n) {
            DB::table('monitoring_cases')->insert(['source_id' => $f->id, 'authority' => 'A', 'name' => 'Exp ' . $n, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($this->usuario())->get('/monitoreo-oficial/configuracion')
            ->assertOk()->assertSee('data-en-uso="2"', false);
    }

    public function test_borrar_no_se_bloquea_y_desvincula_expedientes(): void
    {
        $f = $this->fuente();
        DB::table('monitoring_cases')->insert(['source_id' => $f->id, 'authority' => 'A', 'name' => 'Exp', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->usuario())->delete('/monitoreo-oficial/fuentes/' . $f->id)->assertRedirect();

        $this->assertNull(MonitoringSource::find($f->id));
        $this->assertSame(0, DB::table('monitoring_cases')->where('source_id', $f->id)->count());
    }
}
