<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #2006: las dos rutas de Talento que no estaban en config/route_permission.php abren con el
 * permiso de su pantalla, y sin él responden 403. Datos sintéticos dentro de una transacción; correr
 * SOLO por nombre de archivo contra megaisp_test.
 */
class RutasSinPermisoTalentoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function colaborador(array $permisos = [], ?string $rol = null): TalentoColaborador
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $usuario = User::find($id);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }
        if ($permisos) {
            $usuario->givePermissionTo($permisos);
        }
        if ($rol) {
            $usuario->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return TalentoColaborador::query()->forceCreate(['user_id' => $id, 'type' => 'interno', 'status' => 'active']);
    }

    /** Código HTTP de las dos rutas sobre la persona indicada: [metas, historial de supervisión]. */
    private function codigos(TalentoColaborador $quien, TalentoColaborador $sobre): array
    {
        $this->actingAs(User::find($quien->user_id));
        $base = "/talento/api/colaboradores/{$sobre->id}";

        return [
            $this->getJson("{$base}/metas")->status(),
            $this->getJson("{$base}/supervision-historial")->status(),
        ];
    }

    public function test_los_roles_que_ya_entraban_siguen_entrando(): void
    {
        $otro = $this->colaborador();

        foreach (['super-administrator', 'DESARROLLADOR'] as $rol) {
            // El middleware los exime; el controller sí pide los permisos que en la instalación tienen.
            $quien = $this->colaborador(['talento.manage', 'talento.compensation.view'], $rol);

            $this->assertSame([200, 200], $this->codigos($quien, $otro), $rol);
        }
    }

    public function test_administrativo_con_el_permiso_de_gestion_abre_las_dos(): void
    {
        $quien = $this->colaborador(['talento.view', 'talento.manage', 'talento.compensation.view']);

        $this->assertSame([200, 200], $this->codigos($quien, $this->colaborador()));
    }

    public function test_mostrador_tecnico_y_vendedor_ven_solo_sus_metas(): void
    {
        $otro = $this->colaborador();

        foreach (['mostrador', 'técnico', 'vendedor'] as $perfil) {
            $quien = $this->colaborador(['talento.view']);

            $this->assertSame([200, 403], $this->codigos($quien, $quien), "{$perfil} sobre sí mismo");
            $this->assertSame([403, 403], $this->codigos($quien, $otro), "{$perfil} sobre otra persona");
        }
    }

    public function test_supervisor_ve_las_metas_de_su_equipo(): void
    {
        $supervisor = $this->colaborador(['talento.view']);
        $subordinado = $this->colaborador();
        $subordinado->forceFill(['supervisor_id' => $supervisor->id])->save();

        $this->assertSame([200, 403], $this->codigos($supervisor, $subordinado));
    }

    public function test_sin_permiso_recibe_403_incluso_sobre_si_mismo(): void
    {
        $quien = $this->colaborador();

        $this->assertSame([403, 403], $this->codigos($quien, $quien));
    }

    public function test_cada_ruta_pide_el_permiso_de_su_pantalla(): void
    {
        $mapa = config('route_permission');
        $metas = '/talento/api/colaboradores/{id}/metas';
        $historial = '/talento/api/colaboradores/{id}/supervision-historial';

        $this->assertSame(['talento.view'], array_keys(array_filter($mapa, fn ($rutas) => in_array($metas, $rutas, true))));
        $this->assertSame(['talento.manage'], array_keys(array_filter($mapa, fn ($rutas) => in_array($historial, $rutas, true))));
    }
}
