<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AvisoOrdenColaborador;
use App\Modules\Addons\Talento\Services\CalificacionTrabajoService;
use App\Modules\Addons\Talento\Services\LiquidationService;
use App\Modules\Addons\Talento\Services\OrderParticipantsService;
use App\Modules\Addons\Talento\Services\ReconocimientoPorRolService;
use App\Modules\Addons\Talento\Support\OrdenEquipo;
use App\Modules\Addons\Talento\Support\PayWeek;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 8-dic-2026 (decisión de David): el encargado de planta externa manda a una persona, a dos o a una cuadrilla con su
 * líder, aunque las órdenes en equipo generales sigan apagadas (ordenes_equipo_planta_externa). El pago no cambia
 * (esas órdenes valen 0 puntos); la calificación de la orden cuenta para todos los de la cuadrilla y «Iniciar» arranca
 * el reloj de toda la cuadrilla. Las órdenes de cliente siguen siendo de una persona. Datos sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class CuadrillaPlantaExternaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, FotoDePinDePrueba;

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $lider;

    private TalentoColaborador $apoyo;

    private TalentoColaborador $tercero;

    private int $plantilla;

    private int $categoria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        // Como en producción: las órdenes en equipo generales y el reparto del pago, apagados.
        config([
            'unificacion.interruptores.ordenes_equipo'                => false,
            'unificacion.interruptores.participantes_d8'              => false,
            'unificacion.interruptores.porcentajes_rol_d8b'           => false,
            'unificacion.interruptores.ordenes_equipo_planta_externa' => true,
        ]);
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}
        });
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
            'sort_order' => 1, 'fields' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->categoria = DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Corte sintético', 'grupo' => $this->tipo->familia, 'severidad_sugerida' => 'alta', 'activo' => true, 'orden' => 999,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->lider = $this->colaborador('Lider');
        $this->apoyo = $this->colaborador('Manuel');
        $this->tercero = $this->colaborador('Pedro');
    }

    private function colaborador(string $nombre, string $departamento = 'Planta externa'): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(['user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'department' => $departamento]);
    }

    private function jefe(): User
    {
        $u = User::find($this->colaborador('Jefe', 'Supervisión')->user_id);
        $u->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.manage', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    private function pin(): int
    {
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal sintética'])->assertCreated()->json('carpeta.id');

        return (int) $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $this->categoria, 'descripcion' => 'Fibra cortada en el poste', 'foto' => $this->fotoDePin(),
        ])->assertCreated()->json('pin_id');
    }

    private function pedirOrden(array $asignacion)
    {
        return $this->postJson('/talento/api/pines/ordenes', array_merge([
            'type_id' => $this->tipo->id, 'template_id' => $this->plantilla,
            'scheduled_at' => now()->toDateString(), 'priority' => 'Media', 'hallazgo_ids' => [$this->pin()], 'estimado_minutos' => 60,
        ], $asignacion));
    }

    private function cuadrilla(): int
    {
        Sanctum::actingAs($this->jefe());
        $this->assertTrue($this->getJson('/talento/api/pines/catalogo-orden')->assertOk()->json('varias_personas'));

        return (int) $this->pedirOrden([
            'colaborador_id' => $this->lider->id, 'auxiliares' => [$this->apoyo->id, $this->tercero->id], 'modo_asignacion' => 'personas',
        ])->assertCreated()->json('id');
    }

    public function test_el_jefe_manda_una_cuadrilla_con_los_interruptores_generales_apagados(): void
    {
        $taskId = $this->cuadrilla();

        $this->assertEqualsCanonicalizing(
            [$this->lider->user_id, $this->apoyo->user_id, $this->tercero->user_id],
            DB::table('task_user')->where('task_id', $taskId)->pluck('user_id')->map(fn ($id) => (int) $id)->all()
        );
        $roles = DB::table('talento_order_participants')->where('origen', 'task')->where('orden_id', $taskId)->pluck('rol', 'user_id');
        $this->assertSame('principal', $roles[$this->lider->user_id]);
        $this->assertSame(['participante', 'participante'], [$roles[$this->apoyo->user_id], $roles[$this->tercero->user_id]]);

        // Cada uno la ve en su app, con su líder y sus compañeros.
        Sanctum::actingAs(User::find($this->apoyo->user_id));
        $ot = $this->getJson("/talento/api/ots/{$taskId}")->assertOk()->json('ot');
        $this->assertSame(3, $ot['equipo_trabajo']['personas']);
        $this->assertSame('Lider Sintético', $ot['equipo_trabajo']['lider']['nombre']);
        $enMiDia = collect($this->getJson('/talento/api/ots/hoy')->assertOk()->json('ots'))
            ->first(fn ($o) => $o['origen'] === 'task' && (int) $o['id'] === $taskId);
        $this->assertSame(3, $enMiDia['equipo_trabajo']['personas']);

        // Los interruptores generales (los que mira el pago) siguen apagados.
        $this->assertFalse(app(OrderParticipantsService::class)->activo());
        $this->assertFalse(app(ReconocimientoPorRolService::class)->activo());
        $this->assertFalse(OrdenEquipo::activo());
    }

    public function test_el_pago_no_cambia_por_ir_en_cuadrilla(): void
    {
        $taskId = $this->cuadrilla();
        DB::table('tasks')->where('id', $taskId)->update(['status' => 'Done', 'validated_at' => now(), 'completed_by' => $this->apoyo->user_id]);

        foreach ([$this->lider, $this->apoyo, $this->tercero] as $c) {
            $unidades = app(LiquidationService::class)->countBillableUnits($c->id, PayWeek::boundsFor(now()));
            $this->assertSame(0, (int) $unidades['task'], 'Una orden de planta externa no suma puntos a nadie de la cuadrilla.');
        }
    }

    public function test_la_calificacion_cuenta_para_toda_la_cuadrilla(): void
    {
        $taskId = $this->cuadrilla();
        DB::table('tasks')->where('id', $taskId)->update(['status' => 'Done', 'validated_at' => now()]);
        $fuera = $this->colaborador('Ajeno');
        app(CalificacionTrabajoService::class)->calificar(Task::find($taskId), 4, null);

        $notas = app(CalificacionTrabajoService::class)->notasDe(
            [$this->lider->id, $this->apoyo->id, $this->tercero->id, $fuera->id], now()->subDay(), now()->addDay()
        );
        $this->assertSame([4], $notas[$this->lider->id]);
        $this->assertSame([4], $notas[$this->apoyo->id]);
        $this->assertSame([4], $notas[$this->tercero->id]);
        $this->assertArrayNotHasKey($fuera->id, $notas);
        // La nota se guarda una vez, a nombre del líder.
        $this->assertSame($this->lider->id, (int) DB::table('talento_calificaciones_trabajo')->where('tarea_id', $taskId)->value('colaborador_id'));
    }

    public function test_sin_su_interruptor_la_orden_es_de_una_persona(): void
    {
        config(['unificacion.interruptores.ordenes_equipo_planta_externa' => false]);
        Sanctum::actingAs($this->jefe());
        $this->assertFalse($this->getJson('/talento/api/pines/catalogo-orden')->assertOk()->json('varias_personas'));

        $this->pedirOrden([
            'colaborador_id' => $this->lider->id, 'auxiliares' => [$this->apoyo->id], 'modo_asignacion' => 'personas',
        ])->assertStatus(422)->assertJsonFragment(['Las órdenes en equipo todavía no están activas.']);
    }

    public function test_las_ordenes_de_cliente_siguen_siendo_de_una_persona(): void
    {
        $instalacion = TalentoWorkOrderType::create([
            'name' => 'Instalación sintética ' . Str::random(6), 'category' => 'campo', 'points' => 9, 'is_billable' => true,
            'requires_validation' => true, 'active' => true,
        ]);

        $this->assertFalse(OrdenEquipo::activo($instalacion));
        $this->assertTrue(OrdenEquipo::activo($this->tipo));
        $this->assertSame(
            'Las órdenes en equipo todavía no están activas.',
            OrdenEquipo::resolverAuxiliares([$this->apoyo->id], $this->lider->id, $instalacion)
        );
    }

    private function inicioSuDia(TalentoColaborador $c): void
    {
        DB::table('talento_attendances')->insert([
            'colaborador_id' => $c->id, 'check_in_at' => now()->subHour(), 'check_out_at' => null,
            'day_type' => 'worked', 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function relojCorriendo(TalentoColaborador $c, int $taskId): bool
    {
        return DB::table('talento_orden_tiempos')->where('tarea_id', $taskId)->where('user_id', $c->user_id)->whereNull('fin_at')->exists();
    }

    // 8-dic-2026 (decisión de David): «Iniciar» arranca el reloj de toda la cuadrilla.
    public function test_iniciar_arranca_el_reloj_de_la_cuadrilla_sin_mover_a_quien_esta_en_otra_orden(): void
    {
        $ocupado = $this->colaborador('Ocupado');
        Sanctum::actingAs($this->jefe());
        $taskId = (int) $this->pedirOrden([
            'colaborador_id' => $this->lider->id, 'auxiliares' => [$this->apoyo->id, $this->tercero->id, $ocupado->id], 'modo_asignacion' => 'personas',
        ])->assertCreated()->json('id');
        foreach ([$this->lider, $this->apoyo, $ocupado] as $c) {
            $this->inicioSuDia($c);
        }
        // «Ocupado» ya trae corriendo el reloj de otra orden; «Pedro» (tercero) no ha iniciado su día.
        $otra = DB::table('tasks')->insertGetId([
            'title' => 'Otra orden sintética', 'status' => 'InProgress', 'tipo' => 'campo', 'talento_type_id' => $this->tipo->id,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_orden_tiempos')->insert(['tarea_id' => $otra, 'user_id' => $ocupado->user_id, 'inicio_at' => now()->subMinutes(20), 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs(User::find($this->lider->user_id));
        $this->postJson("/talento/api/ots/{$taskId}/iniciar")->assertOk();

        $this->assertTrue($this->relojCorriendo($this->lider, $taskId));
        $this->assertTrue($this->relojCorriendo($this->apoyo, $taskId), 'El compañero que ya inició su día empieza a contar con la cuadrilla.');
        $this->assertFalse($this->relojCorriendo($this->tercero, $taskId), 'Sin iniciar su día no se le arranca.');
        $this->assertFalse($this->relojCorriendo($ocupado, $taskId), 'No se le mueve de la orden en que está.');
        $this->assertTrue($this->relojCorriendo($ocupado, $otra));

        // Quien se separa pausa el suyo; el de los demás sigue.
        Sanctum::actingAs(User::find($this->apoyo->user_id));
        $this->postJson("/talento/api/ots/{$taskId}/pausar")->assertOk()->assertJsonPath('tiempo.corriendo', false);
        $this->assertFalse($this->relojCorriendo($this->apoyo, $taskId));
        $this->assertTrue($this->relojCorriendo($this->lider, $taskId));

        // Quien llega después lo arranca con «Continuar».
        $this->inicioSuDia($this->tercero);
        Sanctum::actingAs(User::find($this->tercero->user_id));
        $this->postJson("/talento/api/ots/{$taskId}/continuar")->assertOk();
        $this->assertTrue($this->relojCorriendo($this->tercero, $taskId));
    }
}
