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
 * 2-dic-2026, pedido del jefe de planta externa: tiempo estimado contra tiempo real. El reloj corre al iniciar o
 * continuar y se detiene al pausar, cerrar, empezar otra orden o terminar el día; varias personas juntas cuentan una
 * vez; si se pasan de lo estimado, el motivo es obligatorio para cerrar. Datos sintéticos, reloj simulado.
 */
class TiempoEstimadoOrdenesTest extends TestCase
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
        Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00'));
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

    public function test_pausa_no_cuenta_y_si_se_pasa_pide_el_motivo_para_cerrar(): void
    {
        [$carpeta, $orden] = $this->orden(60);
        // Al tocar el pin y la orden en el mapa se ve el estimado.
        $this->assertSame(60, collect($this->getJson('/talento/api/carpetas')->json('carpetas'))->firstWhere('id', $carpeta)['pines'][0]['orden']['estimado_min']);
        $this->como($this->tecnico);
        $this->assertSame(60, collect($this->getJson('/talento/api/mapa/ordenes')->json('ordenes'))->firstWhere('id', $orden)['estimado_min']);

        $this->postJson("/talento/api/ots/{$orden}/iniciar")->assertOk();
        $this->avanzar(40);
        $this->postJson("/talento/api/ots/{$orden}/pausar")->assertOk()->assertJsonPath('tiempo.corriendo', false);
        $this->avanzar(30); // en pausa: no cuenta
        $this->assertTrue($this->getJson("/talento/api/ots/{$orden}")->json('ot.tiempo.pausada'));
        $this->postJson("/talento/api/ots/{$orden}/continuar")->assertOk()->assertJsonPath('tiempo.corriendo', true);
        $this->avanzar(30);

        $this->postJson("/talento/api/ots/{$orden}/completar")->assertStatus(422)
            ->assertJsonPath('code', 'MOTIVO_EXCEDIDO')->assertJsonPath('estimado_min', 60)->assertJsonPath('real_min', 70);
        $this->postJson("/talento/api/ots/{$orden}/completar", ['motivo_excedido' => 'El poste estaba caído y hubo que pedir escalera'])->assertOk();

        $t = Task::find($orden);
        $this->assertSame([70, 'El poste estaba caído y hubo que pedir escalera'], [(int) $t->minutos_reales, $t->motivo_excedido]);
        $this->assertSame(0, DB::table('talento_orden_tiempos')->where('tarea_id', $orden)->whereNull('fin_at')->count());
    }

    public function test_varios_juntos_cuentan_una_vez_y_sin_pasarse_no_pide_motivo(): void
    {
        [, $orden] = $this->orden(90);
        $this->como($this->tecnico);
        $this->postJson("/talento/api/ots/{$orden}/iniciar")->assertOk();
        $this->avanzar(10);
        $this->como($this->apoyo); // del área: entra a ayudar
        $this->postJson("/talento/api/ots/{$orden}/continuar")->assertOk();
        $this->avanzar(30);
        $this->como($this->tecnico);
        $this->postJson("/talento/api/ots/{$orden}/pausar")->assertOk();
        $this->avanzar(20);
        $this->como($this->apoyo);
        $this->postJson("/talento/api/ots/{$orden}/completar")->assertOk();

        $t = Task::find($orden);
        $this->assertSame([60, null], [(int) $t->minutos_reales, $t->motivo_excedido]);
    }

    public function test_la_plantilla_trae_el_estimado_y_terminar_el_dia_u_otra_orden_detienen_el_reloj(): void
    {
        [, $a] = $this->orden(null);
        $this->assertSame(45, (int) Task::find($a)->estimado_minutos, 'Sin escribirlo, el de la plantilla');
        [, $b] = $this->orden(120);

        $this->como($this->tecnico);
        $this->postJson("/talento/api/ots/{$a}/iniciar")->assertOk();
        $this->avanzar(15);
        $this->postJson("/talento/api/ots/{$b}/iniciar")->assertOk();
        $this->assertSame('otra_orden', DB::table('talento_orden_tiempos')->where('tarea_id', $a)->value('fin_motivo'));
        $this->assertSame(15, $this->getJson("/talento/api/ots/{$a}")->json('ot.tiempo.real_min'));

        $this->avanzar(50);
        DB::table('talento_attendances')->insert([
            'colaborador_id' => $this->tecnico->id, 'check_in_at' => now()->subHours(3), 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/talento/api/asistencia/checkout', ['lat' => 19.73, 'lng' => -99.09])->assertOk();
        $tramo = DB::table('talento_orden_tiempos')->where('tarea_id', $b)->first();
        $this->assertSame(['dia', '2026-12-02 10:05:00'], [$tramo->fin_motivo, (string) $tramo->fin_at]);
        $this->assertSame([false, true, 50], [
            $this->getJson("/talento/api/ots/{$b}")->json('ot.tiempo.corriendo'),
            $this->getJson("/talento/api/ots/{$b}")->json('ot.tiempo.pausada'),
            $this->getJson("/talento/api/ots/{$b}")->json('ot.tiempo.real_min'),
        ]);
    }
}
