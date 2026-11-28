<?php

namespace Tests\Feature\Modules\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\ChoqueAgendaOrdenes;
use App\Services\Supervision\AlcanceSupervisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Agenda por medias horas (18-nov-2026, plática Irving–David: «le ponen 10:02 y ya entra»): la hora de
 * una orden va en punto o a la media, cada orden ocupa 1 h y el formulario sabe qué medias horas tiene
 * libres cada persona. La tarea que nace de un ticket sigue la misma regla.
 * Datos 100 % sintéticos. Correr SOLO por nombre: megaisp_test dentro de una transacción que se deshace.
 */
class AgendaMediasHorasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PERMISOS = ['talento.work_orders.view', 'talento.work_orders.manage', 'talento.ordenes.editar'];

    private TalentoWorkOrderType $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Notification::fake();

        foreach (self::PERMISOS as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'PRUEBA-AGENDA Instalación', 'category' => 'campo', 'points' => 9,
            'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
    }

    private function usuario(array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $permisos && $user->givePermissionTo($permisos);

        return $user;
    }

    private function colaborador(): TalentoColaborador
    {
        return TalentoColaborador::create(['user_id' => $this->usuario()->id, 'type' => 'interno', 'status' => 'active']);
    }

    /** #1915: quien gestiona solo ve las órdenes de su equipo (supervisión directa). */
    private function deSuEquipo(User $gestor, TalentoColaborador $col): void
    {
        app(AlcanceSupervisionService::class)->asignar($col->user_id, $gestor);
    }

    private function orden(TalentoColaborador $col, string $inicio): Task
    {
        $t = Task::create([
            'title' => '[PRUEBA-AGENDA] orden', 'tipo' => 'campo', 'talento_type_id' => $this->tipo->id,
            'points' => 9, 'is_billable' => 0, 'status' => 'ToDo', 'priority' => 'Media',
            'start_date' => substr($inicio, 0, 10), 'start_time' => $inicio,
            'end_time' => date('Y-m-d H:i:s', strtotime($inicio) + 3600),
        ]);
        $t->users()->sync([$col->user_id]);

        return $t;
    }

    private function crear(User $gestor, TalentoColaborador $col, string $cuando)
    {
        return $this->actingAs($gestor)->postJson('/talento/api/ordenes', [
            'colaborador_id' => $col->id, 'type_id' => $this->tipo->id, 'scheduled_at' => $cuando,
        ]);
    }

    public function test_crear_pide_hora_en_punto_o_a_la_media(): void
    {
        $gestor = $this->usuario(self::PERMISOS);
        $col    = $this->colaborador();
        $dia    = now()->addDays(2)->format('Y-m-d');

        $this->crear($gestor, $col, "$dia 10:05")->assertStatus(422)
            ->assertJsonPath('error', ChoqueAgendaOrdenes::MENSAJE_HORA);
        $this->crear($gestor, $col, "$dia 10:30")->assertCreated();
        $this->crear($gestor, $col, "$dia 12:00")->assertCreated();
        $this->crear($gestor, $col, $dia)->assertCreated(); // sin hora: ocupa el día
    }

    public function test_editar_respeta_la_hora_vieja_pero_una_nueva_va_en_media_hora(): void
    {
        $gestor = $this->usuario(self::PERMISOS);
        $col    = $this->colaborador();
        $this->deSuEquipo($gestor, $col);
        $dia    = now()->addDays(2)->format('Y-m-d');
        $otro   = now()->addDays(3)->format('Y-m-d');
        $vieja  = $this->orden($col, "$dia 10:05:00"); // agendada antes de la regla

        $this->actingAs($gestor)->putJson("/talento/api/ordenes/{$vieja->id}", ['scheduled_at' => "$dia 11:10"])
            ->assertStatus(422)->assertJsonPath('error', ChoqueAgendaOrdenes::MENSAJE_HORA);
        // Mover de día conservando su hora se puede.
        $this->actingAs($gestor)->putJson("/talento/api/ordenes/{$vieja->id}", ['scheduled_at' => "$otro 10:05"])->assertOk();
        $this->actingAs($gestor)->putJson("/talento/api/ordenes/{$vieja->id}", ['scheduled_at' => "$otro 11:30"])->assertOk();
    }

    public function test_horario_marca_las_medias_horas_que_choca_una_orden_de_una_hora(): void
    {
        $gestor = $this->usuario(self::PERMISOS);
        $col    = $this->colaborador();
        $this->deSuEquipo($gestor, $col);
        $dia    = now()->addDays(2)->format('Y-m-d');
        $ocupa  = $this->orden($col, "$dia 10:00:00");

        $r = $this->actingAs($gestor)->getJson("/talento/api/ordenes/horario?fecha=$dia&colaborador_id={$col->id}")->assertOk();
        $franjas = collect($r->json('franjas'))->keyBy('hora');

        $this->assertSame('07:00', $r->json('franjas.0.hora'));
        $this->assertSame('20:00', collect($r->json('franjas'))->last()['hora']);
        foreach (['09:30', '10:00', '10:30'] as $h) {
            $this->assertTrue($franjas[$h]['ocupada'], "$h choca con la de las 10:00");
            $this->assertSame("#{$ocupa->id} PRUEBA-AGENDA Instalación a las 10:00", $franjas[$h]['por']);
        }
        foreach (['09:00', '11:00'] as $h) {
            $this->assertFalse($franjas[$h]['ocupada'], "$h queda libre");
        }

        // Al editar esa misma orden, su franja no se cuenta.
        $r = $this->actingAs($gestor)->getJson("/talento/api/ordenes/horario?fecha=$dia&colaborador_id={$col->id}&excluir={$ocupa->id}");
        $this->assertSame([], collect($r->json('franjas'))->where('ocupada', true)->values()->all());
    }

    public function test_reprogramar_con_hora_nueva_va_en_media_hora_y_el_horario_sale_por_la_orden(): void
    {
        $gestor = $this->usuario(self::PERMISOS);
        $col    = $this->colaborador();
        $this->deSuEquipo($gestor, $col);
        $dia    = now()->addDays(2)->format('Y-m-d');
        $otro   = now()->addDays(3)->format('Y-m-d');
        $orden  = $this->orden($col, "$dia 10:05:00");
        $ocupa  = $this->orden($col, "$otro 12:00:00");
        $mover  = fn (string $fecha) => $this->actingAs($gestor)
            ->postJson("/talento/api/ordenes/{$orden->id}/reprogramar", ['fecha' => $fecha, 'motivo' => 'El cliente pidió otro día']);

        $this->assertSame(ChoqueAgendaOrdenes::MENSAJE_HORA, $mover("$otro 09:10")->assertStatus(422)->json('error'));
        $mover($otro)->assertOk(); // solo el día: conserva su 10:05

        // Por la orden: la persona es quien la tiene y su propia franja no cuenta.
        $r = $this->actingAs($gestor)->getJson("/talento/api/ordenes/horario?fecha=$otro&orden_id={$orden->id}")->assertOk();
        $ocupadas = collect($r->json('franjas'))->where('ocupada', true)->pluck('hora')->all();
        $this->assertSame(['11:30', '12:00', '12:30'], $ocupadas, "solo la #{$ocupa->id}");
    }

    public function test_horario_de_alguien_fuera_de_su_equipo_no_se_puede_ver(): void
    {
        $soloVer = $this->usuario(['talento.work_orders.view']);
        $col     = $this->colaborador();
        $dia     = now()->addDays(2)->format('Y-m-d');

        $this->actingAs($soloVer)->getJson("/talento/api/ordenes/horario?fecha=$dia&colaborador_id={$col->id}")->assertForbidden();
    }

    public function test_la_tarea_de_un_ticket_sigue_la_misma_regla(): void
    {
        $admin = $this->usuario();
        $admin->assignRole(Role::findByName('super-administrator', 'web'));
        $col   = $this->colaborador();
        $dia   = now()->addDays(2)->format('Y-m-d');
        $this->orden($col, "$dia 10:00:00");
        $ticket  = $this->filaMinima('tickets');
        $project = DB::table('projects')->value('id') ?? $this->filaMinima('projects');

        $tarea = fn (string $hora) => $this->actingAs($admin)->postJson('/scheduling/task/add', [
            'title' => '[PRUEBA-AGENDA] tarea de ticket', 'project_id' => $project, 'status' => 'ToDo',
            'priority' => 'Media', 'description' => 'Revisar el servicio', 'assigned_to' => [$col->user_id],
            'ticket_id' => $ticket, 'start_date' => $dia, 'start_time' => $hora,
        ]);

        $tarea('12:05')->assertStatus(422)->assertJsonPath('errors.start_time.0', ChoqueAgendaOrdenes::MENSAJE_HORA);
        $this->assertStringStartsWith('Choque de agenda:', $tarea('10:30')->assertStatus(422)->json('message'));
        $tarea('11:00')->assertSuccessful();

        // 23-nov-2026: «Crear tarea» del ticket ve las horas ocupadas de quien la recibe, por usuario.
        $ocupadas = collect($this->actingAs($admin)->getJson("/scheduling/task/horario?fecha=$dia&user_id={$col->user_id}")
            ->assertOk()->json('franjas'))->where('ocupada', true)->pluck('hora')->all();
        $this->assertSame(['09:30', '10:00', '10:30'], $ocupadas, 'La tarea de ticket sin tipo de orden no ocupa agenda.');
        $this->actingAs($admin)->getJson("/scheduling/task/horario?fecha=$dia&user_id=0")->assertStatus(422);
    }

    /** Una fila con solo las columnas obligatorias, para tablas que aquí son de relleno. */
    private function filaMinima(string $tabla): int
    {
        $fila = [];
        foreach (Schema::getColumns($tabla) as $c) {
            if (! $c['nullable'] && $c['default'] === null && ! $c['auto_increment']) {
                $t = $c['type_name'];
                $fila[$c['name']] = str_contains($t, 'int') || str_contains($t, 'decimal') || str_contains($t, 'double')
                    ? 0 : (in_array($t, ['datetime', 'timestamp', 'date'], true) ? now() : 'x');
            }
        }
        Schema::disableForeignKeyConstraints();
        $id = DB::table($tabla)->insertGetId($fila);
        Schema::enableForeignKeyConstraints();

        return $id;
    }
}
