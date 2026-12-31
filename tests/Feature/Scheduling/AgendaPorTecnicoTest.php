<?php

namespace Tests\Feature\Scheduling;

use App\Models\Module;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/** Agenda por técnico (#3773): el calendario filtra por técnico y solo ve a otros quien ve todas. */
class AgendaPorTecnicoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // La base de pruebas puede no traer el catálogo de módulos sembrado.
        if (!Module::where('name', 'Task')->exists()) {
            Module::forceCreate(['name' => 'Task', 'is_main' => 1]);
        }
    }

    private function usuario(string $n, ?string $rol = null): User
    {
        $u = User::forceCreate(['name' => 'AGENDA-PRUEBA ' . $n, 'login_user' => 'agenda_' . $n . '_' . uniqid(), 'email' => $n . uniqid() . '@example.test', 'password' => 'x']);
        if ($rol) {
            $u->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        }
        return $u;
    }

    public function test_admin_filtra_por_tecnico_en_el_rango(): void
    {
        config(['unificacion.interruptores.calendario_f4' => true]);
        $admin = $this->usuario('admin', 'super-administrator');
        $this->actingAs($admin);
        $u = $this->usuario('tec');

        $suya = Task::forceCreate(['title' => 'AGENDA-PRUEBA suya', 'status' => 'ToDo', 'start_date' => '2031-03-10', 'archived' => false]);
        $suya->users()->attach($u->id);
        $otra = Task::forceCreate(['title' => 'AGENDA-PRUEBA otra', 'status' => 'ToDo', 'start_date' => '2031-03-11', 'archived' => false]);
        $fuera = Task::forceCreate(['title' => 'AGENDA-PRUEBA fuera', 'status' => 'ToDo', 'start_date' => '2031-06-11', 'archived' => false]);
        $fuera->users()->attach($u->id);

        $ids = (new TaskService())->getTasksToEvents([
            'rango_inicio' => '2031-03-09', 'rango_fin' => '2031-03-15', 'tecnico_id' => $u->id,
        ])->pluck('id')->all();

        $this->assertContains($suya->id, $ids);
        $this->assertNotContains($otra->id, $ids);
        $this->assertNotContains($fuera->id, $ids);
    }

    public function test_sin_permiso_total_solo_se_ve_a_si_mismo(): void
    {
        $u = $this->usuario('propio');
        $this->actingAs($u);
        $ajeno = $this->usuario('ajeno');
        $mia = Task::forceCreate(['title' => 'AGENDA-PRUEBA mia', 'status' => 'ToDo', 'start_date' => '2031-03-10', 'archived' => false]);
        $mia->users()->attach($u->id);
        $deAjeno = Task::forceCreate(['title' => 'AGENDA-PRUEBA ajena', 'status' => 'ToDo', 'start_date' => '2031-03-10', 'archived' => false]);
        $deAjeno->users()->attach($ajeno->id);

        $ids = (new TaskService())->getTasksToEvents(['tecnico_id' => $ajeno->id])->pluck('id')->all();
        $this->assertContains($mia->id, $ids);
        $this->assertNotContains($deAjeno->id, $ids);
    }
}
