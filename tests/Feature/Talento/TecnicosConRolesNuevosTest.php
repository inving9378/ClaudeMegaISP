<?php

namespace Tests\Feature\Talento;

use App\Models\Project;
use App\Models\User;
use App\Modules\Addons\Scheduling\Controllers\ProjectController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 30-nov-2026 (Irving: «no le pude asignar trabajo… no me sale en la lista la opción de técnico»): desde el 17-nov hay
 * roles de técnico de planta interna y externa, y las listas de «técnicos» solo buscaban TECNICO. Además, en Agendamiento
 * la lista de «Asignado a» solo traía a los equipos del proyecto. Datos sintéticos; correr SOLO por nombre.
 */
class TecnicosConRolesNuevosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(string $rol, string $estado = 'activo'): int
    {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $id = DB::table('users')->insertGetId([
            'name' => 'Sint ' . $rol . ' ' . Str::random(4), 'father_last_name' => Str::random(5), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => $estado, 'created_at' => now(), 'updated_at' => now(),
        ]);
        User::find($id)->assignRole($rol);

        return $id;
    }

    public function test_las_listas_de_tecnicos_incluyen_planta_interna_y_externa(): void
    {
        $interna = $this->usuario('TECNICO_INSTALADOR');
        $externa = $this->usuario('TECNICO_PLANTA');
        $tecnico = $this->usuario('TECNICO');
        $vendedor = $this->usuario('Vendedor');
        $baja = $this->usuario('TECNICO_INSTALADOR', 'inactivo');

        $ids = User::technicalRole()->activo()->pluck('id')->all();
        foreach ([$interna, $externa, $tecnico] as $id) {
            $this->assertContains($id, $ids);
        }
        $this->assertNotContains($vendedor, $ids);
        $this->assertNotContains($baja, $ids);
        $this->assertTrue(User::find($externa)->isTechnical());
        $this->assertFalse(User::find($vendedor)->isTechnical());
    }

    public function test_agendamiento_ofrece_a_todos_primero_los_del_equipo_del_proyecto(): void
    {
        $lider = $this->usuario('Administrador');
        $delEquipo = $this->usuario('TECNICO');
        $fuera = $this->usuario('TECNICO_INSTALADOR');
        $equipo = DB::table('teams')->insertGetId(['name' => 'Equipo sintético ' . Str::random(5), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('team_user')->insert(['team_id' => $equipo, 'user_id' => $delEquipo]);
        $proyecto = Project::create(['title' => 'Proyecto sintético', 'project_lead' => $lider]);
        $proyecto->teams()->attach($equipo);

        $lista = collect(app(ProjectController::class)->usersForProject($proyecto)->getData(true));
        $this->assertTrue($lista->firstWhere('id', $delEquipo)['en_equipo']);
        $this->assertFalse($lista->firstWhere('id', $fuera)['en_equipo'], 'quien no es del equipo también sale, abajo');
        $this->assertLessThan(
            $lista->search(fn ($u) => $u['id'] === $fuera),
            $lista->search(fn ($u) => $u['id'] === $delEquipo),
            'los del equipo van primero'
        );
    }
}
