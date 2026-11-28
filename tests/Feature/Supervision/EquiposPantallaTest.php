<?php

namespace Tests\Feature\Supervision;

use App\Models\User;
use App\Services\Supervision\AlcanceSupervisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** #1865 (S2) — pantalla «Equipos»: 200 con supervision.ver, 403 sin él. Correr por nombre (megaisp_test). */
class EquiposPantallaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    public function test_pantalla_y_datos_200_con_permiso(): void
    {
        Permission::findOrCreate('supervision.ver', 'web');
        $u = User::factory()->create();
        $u->givePermissionTo('supervision.ver');
        $this->usarLayoutMinimo();
        $this->actingAs($u)->get('/supervision/equipos')->assertOk()->assertSee('<supervision-equipos', false);
        $this->actingAs($u)->getJson('/supervision/api/equipos')->assertOk()->assertJsonStructure(['equipos', 'sin_supervisor', 'candidatos']);
    }

    public function test_pantalla_403_sin_permiso(): void
    {
        $u = User::factory()->create();
        $this->assertNotSame(200, $this->actingAs($u)->get('/supervision/equipos')->getStatusCode()); // el middleware deniega (302/403)
        $this->actingAs($u)->getJson('/supervision/api/equipos')->assertStatus(403);
    }

    public function test_equipo_lista_a_su_cargo_incluso_inactivos_y_sin_supervisor_solo_activos(): void
    {
        Permission::findOrCreate('supervision.ver', 'web');
        Role::findOrCreate('Supervisor de área', 'web');
        $rol = Role::findOrCreate('Personal de prueba', 'web');
        $admin = User::factory()->create();
        $admin->givePermissionTo('supervision.ver');
        $sup = User::factory()->create(['active' => 1]);
        $sup->assignRole('Supervisor de área');
        [$activo, $inactivo, $libre, $libreInactivo] = collect([1, 0, 1, 0])
            ->map(fn ($a) => tap(User::factory()->create(['active' => $a]), fn ($u) => $u->assignRole($rol)))->all();
        $servicio = app(AlcanceSupervisionService::class);
        $servicio->asignar($activo->id, $sup->id, $admin);
        $servicio->asignar($inactivo->id, $sup->id, $admin);

        $d = $this->actingAs($admin)->getJson('/supervision/api/equipos')->assertOk()->json();

        $equipo = collect($d['equipos'])->firstWhere('id', $sup->id);
        $this->assertEqualsCanonicalizing([$activo->id, $inactivo->id], array_column($equipo['subalternos'], 'id'));
        $libres = array_column($d['sin_supervisor'], 'id');
        $this->assertContains($libre->id, $libres);
        $this->assertNotContains($libreInactivo->id, $libres);
        $this->assertNotContains($sup->id, $libres);
        $this->assertNotContains($inactivo->id, array_column($d['candidatos'], 'id'));
    }

    public function test_solo_ver_no_permite_asignar_ni_editar_areas(): void
    {
        Permission::findOrCreate('supervision.ver', 'web');
        $u = User::factory()->create();
        $u->givePermissionTo('supervision.ver');
        $this->actingAs($u)->postJson('/supervision/api/asignar', [])->assertStatus(403);
        $this->actingAs($u)->postJson('/supervision/areas', ['nombre' => 'Área de prueba'])->assertStatus(403);
    }

    /** El layout real exige public/js/app.js compilado; un árbol sin build respondería 500. */
    private function usarLayoutMinimo(): void
    {
        $dir = sys_get_temp_dir() . '/supervision-equipos-layout-' . getmypid();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/master.blade.php', "<html><body>@yield('content')</body></html>");
        app('view')->getFinder()->prependNamespace('core-layout', $dir);
    }
}
