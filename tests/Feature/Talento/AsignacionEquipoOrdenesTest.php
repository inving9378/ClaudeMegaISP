<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEquipo;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AvisoOrdenColaborador;
use App\Modules\Addons\Talento\Services\EquiposService;
use App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService;
use App\Modules\Addons\Talento\Services\ReconocimientoPorRolService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Item #1200, Fase E3/E4 — asignar una orden de planta externa a un equipo fijo y verla en equipo.
 * Datos sintéticos; los avisos se cambian por un registro (no sale nada real). Correr SOLO por
 * nombre de archivo (megaisp_test, transacción que se deshace).
 */
class AsignacionEquipoOrdenesTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoArea $area;
    private TalentoWorkOrderType $tipo;
    private TalentoEquipo $equipo;
    private TalentoColaborador $a;
    private TalentoColaborador $b;
    private object $avisos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        config([
            'unificacion.interruptores.participantes_d8'                 => true,
            'unificacion.interruptores.ordenes_equipo'                   => true,
            'unificacion.interruptores.porcentajes_rol_d8b'              => true,
            'unificacion.interruptores.porcentajes_rol_d8b_responsable'  => 70,
            'unificacion.interruptores.porcentajes_rol_d8b_participante' => 30,
        ]);
        // Avisos: se registra a quién se avisaría, sin push, campanita ni WhatsApp.
        $this->avisos = new class extends AvisoOrdenColaborador {
            public array $avisados = [];

            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void
            {
                $this->avisados[] = $usuario->id;
            }
        };
        $this->app->instance(AvisoOrdenColaborador::class, $this->avisos);

        $this->area = TalentoArea::create(['nombre' => 'Área sintética ' . Str::random(6), 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => 'planta_externa',
            'talento_area_id' => $this->area->id, 'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id')
                ?? DB::table('projects')->insertGetId(['title' => 'Proyecto sintético', 'project_lead' => 'Prueba', 'created_at' => now(), 'updated_at' => now()]),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        $this->a = $this->colaborador($this->area->nombre);
        $this->b = $this->colaborador($this->area->nombre);
        $this->equipo = $this->servicio()->crear($this->area, 'Equipo Sintético', null);
        $this->servicio()->agregarIntegrante($this->equipo, $this->a, null);
        $this->servicio()->agregarIntegrante($this->equipo, $this->b, null);
    }

    private function servicio(): EquiposService
    {
        return app(EquiposService::class);
    }

    private function usuario(array $extra = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));

        return User::find($id);
    }

    private function colaborador(?string $departamento): TalentoColaborador
    {
        return TalentoColaborador::query()->forceCreate([
            'user_id' => $this->usuario()->id, 'type' => 'interno', 'department' => $departamento, 'status' => 'active',
        ]);
    }

    private function admin(): User
    {
        $u = $this->usuario();
        $u->assignRole('super-administrator');
        // En dev el rol trae talento.work_orders.manage (la vía de siempre para crear órdenes); en
        // megaisp_test no, así que se le da explícito para que la prueba refleje dev.
        $u->givePermissionTo('talento.work_orders.manage');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    /** Supervisor del área dada, con assign_team y ver órdenes (sin talento.work_orders.manage). */
    private function supervisorDe(TalentoArea $area): User
    {
        $c = $this->colaborador(null);
        $area->update(['supervisor_colaborador_id' => $c->id]);
        $u = User::find($c->user_id);
        $u->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.assign_team']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    private function crear(User $quien, array $datos)
    {
        return $this->actingAs($quien)->postJson('/talento/api/ordenes', array_merge([
            'type_id' => $this->tipo->id, 'scheduled_at' => now()->toDateString() . ' 10:00', 'notes' => 'Orden sintética',
            'estimado_minutos' => 60,
        ], $datos));
    }

    private function participantes(int $taskId)
    {
        return DB::table('talento_order_participants')->where('origen', 'task')->where('orden_id', $taskId)->orderBy('id')->get();
    }

    public function test_asignar_a_un_equipo_crea_una_asignacion_por_integrante_con_el_lider_como_responsable(): void
    {
        $admin = $this->admin();
        $r = $this->crear($admin, ['colaborador_id' => $this->a->id, 'equipo_id' => $this->equipo->id, 'modo_asignacion' => 'equipo']);
        $r->assertStatus(201);
        $taskId = (int) $r->json('id');

        $this->assertEqualsCanonicalizing([$this->a->user_id, $this->b->user_id], DB::table('task_user')->where('task_id', $taskId)->pluck('user_id')->all());
        $filas = $this->participantes($taskId);
        $this->assertSame([(int) $this->a->user_id, 'principal'], [(int) $filas[0]->user_id, $filas[0]->rol], 'El líder queda como responsable.');
        $this->assertSame([(int) $this->b->user_id, 'participante'], [(int) $filas[1]->user_id, $filas[1]->rol]);
        foreach ($filas as $f) {
            $this->assertSame($this->equipo->id, (int) $f->equipo_id, 'Copia del equipo de origen.');
            $this->assertSame($admin->id, (int) $f->asignado_por, 'Copia de quién asignó.');
        }
        // Avisos a los dos; E4: el detalle trae el equipo.
        $this->assertEqualsCanonicalizing([$this->a->user_id, $this->b->user_id], $this->avisos->avisados);
        $this->assertSame($this->equipo->nombre, $r->json('equipo.nombre'));
        $this->assertSame($this->a->id, (int) $r->json('colaborador.id'));
    }

    public function test_los_dos_integrantes_ven_la_orden_en_mi_dia_y_un_ajeno_no(): void
    {
        $taskId = (int) $this->crear($this->admin(), ['colaborador_id' => $this->b->id, 'equipo_id' => $this->equipo->id])->assertStatus(201)->json('id');
        $ajeno = $this->colaborador($this->area->nombre);
        $ids = fn (TalentoColaborador $c) => collect(app(OrdenTrabajoUnifiedService::class)->summaryForHoy($c->id))
            ->where('origen', 'task')->pluck('id')->map(fn ($x) => (int) $x)->all();

        $this->assertContains($taskId, $ids($this->a));
        $this->assertContains($taskId, $ids($this->b));
        $this->assertNotContains($taskId, $ids($ajeno));
    }

    public function test_el_supervisor_asigna_a_equipos_de_su_area_y_el_de_otra_area_recibe_403(): void
    {
        $propio = $this->supervisorDe($this->area);
        $otraArea = TalentoArea::create(['nombre' => 'Otra área ' . Str::random(6), 'active' => true]);
        $ajeno = $this->supervisorDe($otraArea);

        $this->crear($ajeno, ['colaborador_id' => $this->a->id, 'equipo_id' => $this->equipo->id])->assertStatus(403);
        $this->crear($propio, ['colaborador_id' => $this->a->id, 'equipo_id' => $this->equipo->id])->assertStatus(201);
    }

    public function test_los_equipos_asignables_dependen_del_area_que_supervisa(): void
    {
        $propio = $this->supervisorDe($this->area);
        $otraArea = TalentoArea::create(['nombre' => 'Otra área ' . Str::random(6), 'active' => true]);
        $ajeno = $this->supervisorDe($otraArea);
        $sinPermiso = $this->usuario();

        $this->actingAs($propio)->getJson('/talento/api/equipos-asignables?type_id=' . $this->tipo->id)
            ->assertOk()->assertJsonPath('equipos.0.id', $this->equipo->id)->assertJsonCount(2, 'equipos.0.integrantes');
        $this->actingAs($ajeno)->getJson('/talento/api/equipos-asignables?type_id=' . $this->tipo->id)
            ->assertOk()->assertJsonCount(0, 'equipos')->assertJsonCount(0, 'personas')->assertJsonCount(0, 'otras_personas');
        $this->actingAs($sinPermiso)->getJson('/talento/api/equipos-asignables?type_id=' . $this->tipo->id)->assertStatus(403);
    }

    public function test_el_choque_de_agenda_se_revisa_por_cada_integrante(): void
    {
        $admin = $this->admin();
        // B ya tiene otra orden a la misma hora (asignada sola, a él).
        $this->crear($admin, ['colaborador_id' => $this->b->id])->assertStatus(201);

        $r = $this->crear($admin, ['colaborador_id' => $this->a->id, 'equipo_id' => $this->equipo->id]);
        $r->assertStatus(422);
        $this->assertNotNull($r->json('choque'), 'Choca por el integrante de apoyo aunque el líder esté libre.');
    }

    public function test_cambiar_el_equipo_despues_no_altera_las_ordenes_ya_asignadas(): void
    {
        $taskId = (int) $this->crear($this->admin(), ['colaborador_id' => $this->a->id, 'equipo_id' => $this->equipo->id])->assertStatus(201)->json('id');
        $antes = $this->participantes($taskId)->map(fn ($f) => [$f->user_id, $f->rol, $f->equipo_id])->all();

        $this->servicio()->quitarIntegrante($this->equipo, $this->b, null);
        $this->servicio()->agregarIntegrante($this->equipo, $this->colaborador($this->area->nombre), null);

        $this->assertSame($antes, $this->participantes($taskId)->map(fn ($f) => [$f->user_id, $f->rol, $f->equipo_id])->all());
        $this->assertEqualsCanonicalizing([$this->a->user_id, $this->b->user_id], DB::table('task_user')->where('task_id', $taskId)->pluck('user_id')->all());
    }

    public function test_el_integrante_de_apoyo_no_recibe_puntos_adicionales(): void
    {
        $taskId = (int) $this->crear($this->admin(), ['colaborador_id' => $this->a->id, 'equipo_id' => $this->equipo->id])->assertStatus(201)->json('id');
        $porRol = app(ReconocimientoPorRolService::class);

        $this->assertSame(0, (int) Task::find($taskId)->points, 'Planta externa sigue en 0 puntos.');
        $this->assertFalse((bool) Task::find($taskId)->is_billable, 'Y no cobrable.');
        // Aunque la orden tuviera puntos, el equipo reparte el 100 %: 70 % el líder y 30 % el apoyo.
        $this->assertSame(0.7, round($porRol->factor('task', $taskId, (int) $this->a->user_id), 2));
        $this->assertSame(0.3, round($porRol->factor('task', $taskId, (int) $this->b->user_id), 2));
    }

    public function test_reglas_del_equipo_lider_tamano_estado_e_interruptor(): void
    {
        $admin = $this->admin();
        $ajeno = $this->colaborador($this->area->nombre);

        $this->crear($admin, ['colaborador_id' => $ajeno->id, 'equipo_id' => $this->equipo->id])
            ->assertStatus(422)->assertJsonPath('error', 'El líder tiene que ser integrante del equipo.');

        $otraArea = TalentoArea::create(['nombre' => 'Otra área ' . Str::random(6), 'active' => true]);
        $equipoAjeno = $this->servicio()->crear($otraArea, 'Equipo de otra área', null);
        $this->crear($admin, ['colaborador_id' => $this->a->id, 'equipo_id' => $equipoAjeno->id])->assertStatus(422);

        $grande = $this->servicio()->crear($this->area, 'Equipo grande', null);
        $miembros = collect(range(1, 7))->map(fn () => $this->colaborador($this->area->nombre))
            ->each(fn ($c) => $this->servicio()->agregarIntegrante($grande, $c, null));
        $this->crear($admin, ['colaborador_id' => $miembros[0]->id, 'equipo_id' => $grande->id])
            ->assertStatus(422)->assertJsonPath('errors.equipo_id', fn ($m) => str_contains($m, 'como máximo 6'));

        $this->servicio()->desactivar($grande, null);
        $this->crear($admin, ['colaborador_id' => $miembros[0]->id, 'equipo_id' => $grande->id])->assertStatus(422);

        // 8-dic-2026: planta externa tiene su propio interruptor (ordenes_equipo_planta_externa); apagados los dos.
        config(['unificacion.interruptores.ordenes_equipo' => false, 'unificacion.interruptores.ordenes_equipo_planta_externa' => false]);
        $this->crear($admin, ['colaborador_id' => $this->a->id, 'equipo_id' => $this->equipo->id])
            ->assertStatus(422)->assertJsonPath('error', 'Las órdenes en equipo todavía no están activas.');
    }

    public function test_modo_personas_el_lider_es_del_area_y_los_auxiliares_pueden_ser_de_otra(): void
    {
        $admin = $this->admin();
        $deOtraArea = $this->colaborador('Departamento ajeno ' . Str::random(4));

        // 17-dic-2026: de líder, solo alguien del área.
        $this->crear($admin, ['colaborador_id' => $deOtraArea->id, 'auxiliares' => [$this->a->id], 'modo_asignacion' => 'personas'])
            ->assertStatus(422);
        // De auxiliar, también alguien de otra área (antes se rechazaba).
        $conOtra = $this->crear($admin, ['colaborador_id' => $this->a->id, 'auxiliares' => [$deOtraArea->id], 'modo_asignacion' => 'personas'])
            ->assertStatus(201);
        $this->assertCount(2, $this->participantes((int) $conOtra->json('id')));
        // A otra hora: a las 10:00 ya tiene la de arriba (choque de agenda).
        $ok = $this->crear($admin, ['colaborador_id' => $this->a->id, 'auxiliares' => [$this->b->id], 'modo_asignacion' => 'personas',
            'scheduled_at' => now()->toDateString() . ' 13:00'])->assertStatus(201);
        $this->assertNull($this->participantes((int) $ok->json('id'))[0]->equipo_id, 'Sin equipo, la copia no trae equipo de origen.');
    }

    public function test_la_lista_trae_aparte_a_la_gente_de_otras_areas(): void
    {
        $deOtraArea = $this->colaborador('Departamento ajeno ' . Str::random(4));
        // Quien ve a todos (como el jefe de planta externa con «administrar órdenes»).
        $admin = $this->admin();
        $admin->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.assign_team']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $resp = $this->actingAs($admin)->getJson('/talento/api/equipos-asignables?type_id=' . $this->tipo->id)->assertOk();

        $delArea = collect($resp->json('personas'))->pluck('colaborador_id');
        $otras = collect($resp->json('otras_personas'))->pluck('colaborador_id');
        $this->assertTrue($delArea->contains($this->a->id));
        $this->assertFalse($otras->contains($this->a->id), 'Quien es del área no se repite en otras.');
        $this->assertTrue($otras->contains($deOtraArea->id), 'La persona de otra área sale aparte.');
        $this->assertFalse($delArea->contains($deOtraArea->id));
    }

    public function test_sin_equipo_la_orden_sigue_siendo_de_una_sola_persona(): void
    {
        $r = $this->crear($this->admin(), ['colaborador_id' => $this->a->id])->assertStatus(201);

        $this->assertSame([(int) $this->a->user_id], DB::table('task_user')->where('task_id', $r->json('id'))->pluck('user_id')->map(fn ($x) => (int) $x)->all());
        $this->assertNull($r->json('equipo'));
        $this->assertSame([$this->a->user_id], $this->avisos->avisados);
    }
}
