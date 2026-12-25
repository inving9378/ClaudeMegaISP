<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AvisoOrdenColaborador;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 2-dic-2026, pedido del jefe de planta externa: el trayecto de un punto a otro empieza con «Comenzar trayecto» y
 * termina solo al iniciar la siguiente orden o al terminar el día; el resumen del día dice cuánto fue de órdenes, de
 * trayectos y de otras cosas. Datos sintéticos, reloj simulado.
 */
class TrayectosPlantaExternaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, FotoDePinDePrueba;

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    private TalentoColaborador $apoyo;

    private int $plantilla;

    private int $categoria;

    private User $jefe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        config([
            'unificacion.interruptores.participantes_d8' => true,
            'unificacion.interruptores.ordenes_equipo'   => true,
        ]);
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}
        });
        Carbon::setTestNow(Carbon::parse('2026-12-02 07:30:00'));
        $area = TalentoArea::activas()->get()->first(fn ($a) => Str::lower(Str::ascii($a->nombre)) === 'planta externa')
            ?? TalentoArea::query()->forceCreate(['nombre' => 'Planta externa', 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => TalentoWorkOrderType::AREA_PLANTA_EXTERNA,
            'talento_area_id' => $area->id, 'familia' => 'Familia sintética ' . Str::random(6),
            'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id')
                ?? DB::table('projects')->insertGetId(['title' => 'Proyecto sintético', 'project_lead' => 'Prueba', 'created_at' => now(), 'updated_at' => now()]),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        $this->plantilla = DB::table('talento_work_order_templates')->insertGetId([
            'type_id' => $this->tipo->id, 'name' => 'Plantilla sintética', 'title' => $this->tipo->name, 'priority' => 'Media', 'active' => true,
            'sort_order' => 1, 'fields' => '[]', 'estimated_minutes' => 45, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->categoria = DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Corte sintético', 'grupo' => $this->tipo->familia, 'severidad_sugerida' => 'alta', 'activo' => true, 'orden' => 999,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tecnico = $this->colaborador('Tecnico', ['department' => 'Planta externa']);
        $this->apoyo = $this->colaborador('Apoyo', ['department' => 'Planta externa']);
        $this->jefe = User::find($this->colaborador('Jefe', ['department' => 'Planta externa'])->user_id);
        $this->jefe->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.manage', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function colaborador(string $nombre, array $datos = []): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(array_merge(['user_id' => $userId, 'type' => 'interno', 'status' => 'active'], $datos));
    }

    /** @return array{0:int,1:int} [carpeta, orden] del jefe, asignada a Tecnico */
    private function orden(?int $estimado, array $extra = []): array
    {
        Sanctum::actingAs($this->jefe);
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal sintética'])->assertCreated()->json('carpeta.id');
        $pin = (int) $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $this->categoria, 'descripcion' => 'Fibra cortada en el poste', 'foto' => $this->fotoDePin(),
        ])->assertCreated()->json('pin_id');
        $orden = (int) $this->postJson('/talento/api/pines/ordenes', array_filter([
            'type_id' => $this->tipo->id, 'template_id' => $this->plantilla, 'colaborador_id' => $this->tecnico->id,
            'scheduled_at' => now()->toDateString(), 'priority' => 'Media', 'hallazgo_ids' => [$pin], 'estimado_minutos' => $estimado,
        ]) + $extra)->assertCreated()->json('id');

        return [$carpeta, $orden];
    }

    private function como(TalentoColaborador $c): void
    {
        Sanctum::actingAs(User::find($c->user_id));
    }

    private function avanzar(int $minutos): void
    {
        Carbon::setTestNow(now()->addMinutes($minutos));
    }

    private function a(string $hora): void
    {
        Carbon::setTestNow(Carbon::parse("2026-12-02 {$hora}:00"));
    }

    public function test_un_dia_con_ordenes_y_trayectos_y_su_resumen(): void
    {
        [, $a] = $this->orden(120);
        [, $b] = $this->orden(60);

        $this->como($this->tecnico);
        DB::table('talento_attendances')->insert([
            'colaborador_id' => $this->tecnico->id, 'check_in_at' => '2026-12-02 08:00:00', 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->a('08:30');
        $this->postJson("/talento/api/ots/{$a}/iniciar")->assertOk();
        $this->a('10:00');
        $this->postJson("/talento/api/ots/{$a}/completar")->assertOk();
        $this->postJson('/talento/api/trayectos/iniciar', ['lat' => 19.7405, 'lng' => -99.0900])->assertCreated()
            ->assertJsonPath('trayecto.desde_tarea_id', $a);

        // Llega a la siguiente: al iniciarla termina el trayecto, en el lugar de la orden.
        $this->a('10:40');
        $this->postJson("/talento/api/ots/{$b}/iniciar")->assertOk();
        $this->assertNull($this->getJson('/talento/api/trayectos/actual')->json('trayecto'));
        $this->a('12:00');
        $this->postJson("/talento/api/ots/{$b}/completar", ['motivo_excedido' => 'Había que cambiar todo el herraje'])->assertOk();
        $this->postJson('/talento/api/trayectos/iniciar')->assertCreated();
        $this->a('12:30');
        $this->postJson('/talento/api/asistencia/checkout', ['lat' => 19.73, 'lng' => -99.09])->assertOk();

        $this->actingAs($this->jefe);
        $dia = collect($this->getJson('/talento/api/recorridos/productividad?fecha=2026-12-02')->assertOk()->json('personas'))
            ->firstWhere('colaborador_id', $this->tecnico->id);
        $this->assertSame([270, 170, 70, 30], [$dia['jornada_min'], $dia['ordenes_min'], $dia['trayectos_min'], $dia['otros_min']]);

        [$t1, $t2] = $dia['trayectos'];
        $this->assertSame([$a, $b, 40, 'orden'], [$t1['desde']['id'], $t1['hasta']['id'], $t1['minutos'], $t1['motivo']]);
        $this->assertGreaterThan(1000, $t1['metros'], 'De donde empezó el trayecto a la orden siguiente');
        $this->assertSame([$b, null, 30, 'dia'], [$t2['desde']['id'], $t2['hasta'], $t2['minutos'], $t2['motivo']]);

        $ordenB = collect($dia['ordenes'])->firstWhere('id', $b);
        $this->assertSame([60, 80, true, 'Había que cambiar todo el herraje'], [$ordenB['estimado_min'], $ordenB['real_min'], $ordenB['excedido'], $ordenB['motivo_excedido']]);
    }

    public function test_el_trayecto_pausa_la_orden_que_iba_y_solo_el_jefe_ve_el_resumen(): void
    {
        [, $a] = $this->orden(120);
        $this->como($this->tecnico);
        $this->postJson("/talento/api/ots/{$a}/iniciar")->assertOk();
        $this->a('08:00');
        $this->postJson('/talento/api/trayectos/iniciar')->assertCreated();
        $this->assertSame('trayecto', DB::table('talento_orden_tiempos')->where('tarea_id', $a)->value('fin_motivo'));
        $this->assertTrue($this->getJson("/talento/api/ots/{$a}")->json('ot.tiempo.pausada'));

        $this->actingAs(User::find($this->tecnico->user_id));
        $this->getJson('/talento/api/recorridos/productividad')->assertForbidden();
    }

    /** 24-dic-2026: al cerrar, el trayecto a la siguiente empieza solo; «Iniciar» al llegar lo detiene. */
    public function test_al_cerrar_la_orden_el_trayecto_empieza_solo_y_se_detiene_al_iniciar_la_siguiente(): void
    {
        [, $a] = $this->orden(60);
        [, $b] = $this->orden(60);
        $this->como($this->tecnico);
        $this->diaIniciado($this->tecnico, '08:00');
        $this->a('08:30');
        $this->postJson("/talento/api/ots/{$a}/iniciar")->assertOk();
        $this->a('09:20');
        $this->postJson("/talento/api/ots/{$a}/completar")->assertOk()->assertJsonPath('trayecto_iniciado', true);

        $this->a('09:30');
        $this->getJson('/talento/api/trayectos/actual')->assertJsonPath('trayecto.desde_tarea_id', $a);
        // «Comenzar trayecto» de las apps anteriores sigue el mismo y le pone de dónde sale.
        $this->postJson('/talento/api/trayectos/iniciar', ['lat' => 19.7405, 'lng' => -99.09])->assertCreated();
        $this->assertSame(1, DB::table('talento_trayectos')->where('user_id', $this->tecnico->user_id)->count());

        $this->a('09:50');
        $this->postJson("/talento/api/ots/{$b}/iniciar")->assertOk();
        $t = DB::table('talento_trayectos')->where('user_id', $this->tecnico->user_id)->first();
        $this->assertSame(
            ['2026-12-02 09:20:00', '2026-12-02 09:50:00', 'orden', $b, 19.7405],
            [(string) $t->inicio_at, (string) $t->fin_at, $t->fin_motivo, (int) $t->hasta_tarea_id, (float) $t->inicio_lat]
        );
    }

    /**
     * Sin su día iniciado no corre. 25-dic-2026: un cierre que sube tarde (sin señal) cuenta igual: el reloj de la orden
     * llega hasta el cierre y el trayecto, de ahí a la orden que ya había empezado.
     */
    public function test_sin_dia_iniciado_no_corre_y_un_cierre_tardio_cuenta_hasta_la_siguiente(): void
    {
        [, $a] = $this->orden(60);
        [, $b] = $this->orden(60);
        [, $c] = $this->orden(60);
        $this->como($this->tecnico);
        $this->a('08:30');
        $this->postJson("/talento/api/ots/{$a}/iniciar")->assertOk();
        $this->a('09:00');
        $this->postJson("/talento/api/ots/{$a}/completar")->assertOk()->assertJsonPath('trayecto_iniciado', false);
        $this->assertNull($this->getJson('/talento/api/trayectos/actual')->json('trayecto'));

        $this->diaIniciado($this->tecnico, '09:05');
        $this->a('09:10');
        $this->postJson("/talento/api/ots/{$b}/iniciar")->assertOk();
        $this->a('10:00');
        $this->postJson("/talento/api/ots/{$c}/iniciar")->assertOk();
        $this->a('10:05');
        $this->withHeader('X-Hecho-En', '2026-12-02 09:40:00')
            ->postJson("/talento/api/ots/{$b}/completar")->assertOk()->assertJsonPath('trayecto_iniciado', false);

        $t = DB::table('talento_trayectos')->where('user_id', $this->tecnico->user_id)->get();
        $this->assertCount(1, $t);
        $this->assertSame(
            ['2026-12-02 09:40:00', '2026-12-02 10:00:00', 'orden', $b, $c],
            [(string) $t[0]->inicio_at, (string) $t[0]->fin_at, $t[0]->fin_motivo, (int) $t[0]->desde_tarea_id, (int) $t[0]->hasta_tarea_id]
        );
        $this->assertSame(30, (int) Task::find($b)->minutos_reales, 'B cuenta hasta su cierre, no hasta que inició C');
        $this->assertSame('2026-12-02 09:40:00', (string) DB::table('talento_orden_tiempos')->where('tarea_id', $b)->value('fin_at'));
        $this->assertTrue(DB::table('talento_orden_tiempos')->where('tarea_id', $c)->whereNull('fin_at')->exists(), 'C sigue corriendo');
    }

    /** 25-dic-2026: «la única forma en que no debe contar es que se cierre el día». */
    public function test_el_trayecto_empieza_al_iniciar_el_dia_y_solo_lo_detienen_una_orden_o_terminar_el_dia(): void
    {
        [, $a] = $this->orden(60);
        $this->como($this->tecnico);
        $this->a('08:00');
        $this->postJson('/talento/api/asistencia/checkin', ['lat' => 19.7405, 'lng' => -99.09])->assertCreated();
        $this->getJson('/talento/api/trayectos/actual')
            ->assertJsonPath('trayecto.desde_tarea_id', null)->assertJsonPath('trayecto.termina_a_mano', false);
        $this->postJson('/talento/api/trayectos/terminar')->assertStatus(422);

        $this->a('08:40');
        $this->postJson("/talento/api/ots/{$a}/iniciar")->assertOk();
        // Pausarla también: cuenta hasta que la continúa.
        $this->a('09:00');
        $this->postJson("/talento/api/ots/{$a}/pausar")->assertOk();
        $this->getJson('/talento/api/trayectos/actual')->assertJsonPath('trayecto.desde_tarea_id', $a);
        $this->a('09:10');
        $this->postJson("/talento/api/ots/{$a}/continuar")->assertOk();
        $this->a('09:30');
        $this->postJson("/talento/api/ots/{$a}/completar")->assertOk()->assertJsonPath('trayecto_iniciado', true);
        $this->a('10:00');
        $this->postJson('/talento/api/asistencia/checkout', ['lat' => 19.73, 'lng' => -99.09])->assertOk();

        $t = DB::table('talento_trayectos')->where('user_id', $this->tecnico->user_id)->orderBy('inicio_at')->get();
        $this->assertSame(
            [['08:00', '08:40', 'orden'], ['09:00', '09:10', 'orden'], ['09:30', '10:00', 'dia']],
            $t->map(fn ($x) => [substr((string) $x->inicio_at, 11, 5), substr((string) $x->fin_at, 11, 5), $x->fin_motivo])->all()
        );
        $this->assertSame(19.7405, (float) $t[0]->inicio_lat);

        // El jefe no: su día no es de órdenes, y el trayecto que empiece lo termina a mano.
        $this->como(TalentoColaborador::where('user_id', $this->jefe->id)->first());
        $this->a('10:05');
        $this->postJson('/talento/api/asistencia/checkin', ['lat' => 19.7405, 'lng' => -99.09])->assertCreated();
        $this->assertNull($this->getJson('/talento/api/trayectos/actual')->json('trayecto'));
        $this->postJson('/talento/api/trayectos/iniciar')->assertCreated()->assertJsonPath('trayecto.termina_a_mano', true);
        $this->postJson('/talento/api/trayectos/terminar')->assertOk();
    }

    /** 25-dic-2026: la comida pausa el trayecto; al regresar de comer sigue solo. */
    public function test_la_comida_pausa_el_trayecto_y_al_regresar_sigue(): void
    {
        $this->como($this->tecnico);
        $this->a('08:00');
        $this->postJson('/talento/api/asistencia/checkin', ['lat' => 19.7405, 'lng' => -99.09])->assertCreated();
        $this->a('13:00');
        $this->postJson('/talento/api/asistencia/comida/inicio')->assertOk();
        $this->assertNull($this->getJson('/talento/api/trayectos/actual')->json('trayecto'));
        $this->postJson('/talento/api/trayectos/iniciar')->assertStatus(422);
        $this->a('14:00');
        $this->postJson('/talento/api/asistencia/comida/fin')->assertOk();
        $this->getJson('/talento/api/trayectos/actual')->assertJsonPath('trayecto.termina_a_mano', false);
        $this->a('14:30');
        $this->postJson('/talento/api/asistencia/checkout', ['lat' => 19.73, 'lng' => -99.09])->assertOk();

        $t = DB::table('talento_trayectos')->where('user_id', $this->tecnico->user_id)->orderBy('inicio_at')->get();
        $this->assertSame(
            [['08:00', '13:00', 'comida'], ['14:00', '14:30', 'dia']],
            $t->map(fn ($x) => [substr((string) $x->inicio_at, 11, 5), substr((string) $x->fin_at, 11, 5), $x->fin_motivo])->all()
        );
    }

    /** 24-dic-2026: la orden de planta externa se crea con tiempo estimado (el escrito o el de la plantilla) y no se le quita. */
    public function test_planta_externa_no_crea_ni_deja_quitar_el_estimado(): void
    {
        DB::table('talento_work_order_templates')->where('id', $this->plantilla)->update(['estimated_minutes' => null]);
        Sanctum::actingAs($this->jefe);
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal sintética'])->assertCreated()->json('carpeta.id');
        $pin = (int) $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $this->categoria, 'descripcion' => 'Fibra cortada en el poste', 'foto' => $this->fotoDePin(),
        ])->assertCreated()->json('pin_id');
        $pedido = [
            'type_id' => $this->tipo->id, 'template_id' => $this->plantilla, 'colaborador_id' => $this->tecnico->id,
            'scheduled_at' => now()->toDateString(), 'priority' => 'Media', 'hallazgo_ids' => [$pin],
        ];
        $this->postJson('/talento/api/pines/ordenes', $pedido)->assertStatus(422)->assertJsonStructure(['errors' => ['estimado_minutos']]);
        $this->assertSame(0, Task::where('talento_type_id', $this->tipo->id)->count());

        DB::table('talento_work_order_templates')->where('id', $this->plantilla)->update(['estimated_minutes' => 45]);
        $orden = (int) $this->postJson('/talento/api/pines/ordenes', $pedido)->assertCreated()->json('id');
        $this->assertSame(45, (int) Task::find($orden)->estimado_minutos, 'Sin escribirlo, el de la plantilla');

        // Editar pide que la orden sea de su equipo.
        $this->tecnico->update(['supervisor_id' => TalentoColaborador::where('user_id', $this->jefe->id)->value('id')]);
        $this->jefe->givePermissionTo('talento.ordenes.editar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->jefe);
        $this->putJson("/talento/api/ordenes/{$orden}", ['estimado_minutos' => null])->assertStatus(422);
        $this->assertSame(45, (int) Task::find($orden)->estimado_minutos);
        $this->putJson("/talento/api/ordenes/{$orden}", ['estimado_minutos' => 90])->assertOk();
        $this->assertSame(90, (int) Task::find($orden)->estimado_minutos);
    }

    private function diaIniciado(TalentoColaborador $c, string $hora): void
    {
        DB::table('talento_attendances')->insert([
            'colaborador_id' => $c->id, 'check_in_at' => "2026-12-02 {$hora}:00", 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
