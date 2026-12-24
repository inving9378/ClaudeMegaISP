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
 * 2-dic-2026, pedido del jefe de planta externa: las órdenes de planta externa son del área. Cualquiera del área las
 * ve en el mapa y las puede hacer (quien inicia una que no es suya la toma; quien entra a una en curso se suma), ve
 * las carpetas del jefe sin poder cambiarlas, y el jefe cambia desde la app a quién está asignada. Datos sintéticos.
 */
class OrdenesDelAreaPlantaExternaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, FotoDePinDePrueba;

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    private TalentoColaborador $apoyo;

    private TalentoColaborador $externo;

    private int $plantilla;

    private int $categoria;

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
        $this->tecnico = $this->colaborador('Tecnico', ['department' => 'Planta externa']);
        $this->apoyo = $this->colaborador('Apoyo', ['department' => 'Planta externa']);
        $this->externo = $this->colaborador('Otro', ['department' => 'Instalaciones']);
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

    /** El jefe del área: de planta externa y revisa las carpetas (sin administrar todas las órdenes). */
    private function jefe(): User
    {
        $u = User::find($this->colaborador('Jefe', ['department' => 'Planta externa'])->user_id);
        $u->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.manage', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    /** @return array{0: int, 1: int} [carpeta, orden] creadas por quien está en sesión, asignada a Tecnico */
    private function carpetaConOrden(): array
    {
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal sintética'])->assertCreated()->json('carpeta.id');
        $pin = (int) $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $this->categoria, 'descripcion' => 'Fibra cortada en el poste', 'foto' => $this->fotoDePin(),
        ])->assertCreated()->json('pin_id');
        $orden = (int) $this->postJson('/talento/api/pines/ordenes', [
            'type_id' => $this->tipo->id, 'template_id' => $this->plantilla, 'colaborador_id' => $this->tecnico->id,
            'scheduled_at' => now()->toDateString(), 'priority' => 'Media', 'hallazgo_ids' => [$pin], 'estimado_minutos' => 60,
        ])->assertCreated()->json('id');

        return [$carpeta, $orden];
    }

    private function asignados(int $orden): array
    {
        return DB::table('task_user')->where('task_id', $orden)->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    public function test_cualquiera_del_area_la_ve_la_toma_al_iniciarla_y_otro_se_suma_al_cerrarla(): void
    {
        Sanctum::actingAs($this->jefe());
        [, $orden] = $this->carpetaConOrden();

        // Apoyo no la tiene asignada, pero es del área: la ve en el mapa, puede abrirla y le dice de quién es.
        Sanctum::actingAs(User::find($this->apoyo->user_id));
        $enMapa = collect($this->getJson('/talento/api/mapa/ordenes')->assertOk()->json('ordenes'))->firstWhere('id', $orden);
        $this->assertSame([false, true], [$enMapa['mia'], $enMapa['puede_trabajar']]);
        $ot = $this->getJson("/talento/api/ots/{$orden}")->assertOk()->json('ot');
        $this->assertTrue($ot['ajena']);
        $this->assertSame(['Tecnico Sintético'], $ot['asignada_a']);
        $this->assertArrayNotHasKey('solo_ver', $ot);

        // Nadie la había empezado: al iniciarla Apoyo la toma y pasa a su nombre.
        $this->postJson("/talento/api/ots/{$orden}/iniciar")->assertOk();
        $this->assertSame([(int) $this->apoyo->user_id], $this->asignados($orden));
        $this->assertTrue(DB::table('activity_log')->where('subject_id', $orden)->where('description', 'like', 'Planta externa: tomó la orden%')->exists());

        // Tecnico ya no la tiene, pero sigue siendo del área: la cierra él y se suma al equipo; queda que la cerró.
        Sanctum::actingAs($tecnico = User::find($this->tecnico->user_id));
        $this->postJson("/talento/api/ots/{$orden}/completar")->assertOk();
        $this->assertSame((int) $tecnico->id, (int) Task::find($orden)->completed_by);
        $this->assertEqualsCanonicalizing([(int) $this->apoyo->user_id, (int) $tecnico->id], $this->asignados($orden));
    }

    public function test_alguien_de_otra_area_no_la_abre_ni_la_inicia_y_reprogramar_sigue_siendo_de_quien_la_tiene(): void
    {
        Sanctum::actingAs($this->jefe());
        [, $orden] = $this->carpetaConOrden();

        Sanctum::actingAs(User::find($this->externo->user_id));
        $this->postJson("/talento/api/ots/{$orden}/iniciar")->assertNotFound();
        $this->assertSame([(int) $this->tecnico->user_id], $this->asignados($orden));

        Sanctum::actingAs(User::find($this->apoyo->user_id));
        $this->postJson("/talento/api/ots/{$orden}/reprogramar", ['fecha' => now()->addDay()->toDateString(), 'motivo' => 'No llego hoy al poste'])
            ->assertNotFound();
    }

    public function test_los_tecnicos_del_area_ven_las_carpetas_del_jefe_sin_poder_cambiarlas(): void
    {
        Sanctum::actingAs($this->jefe());
        [$carpeta] = $this->carpetaConOrden();

        Sanctum::actingAs(User::find($this->apoyo->user_id));
        $resp = $this->getJson('/talento/api/carpetas')->assertOk();
        $this->assertNull(collect($resp->json('carpetas'))->firstWhere('id', $carpeta), 'No es suya: no va en sus carpetas');
        $delJefe = collect($resp->json('del_area'))->firstWhere('id', $carpeta);
        $this->assertNotNull($delJefe);
        $this->assertSame([true, 'Jefe Sintético', 1], [$delJefe['solo_ver'], $delJefe['de'], count($delJefe['pines'])]);
        $this->patchJson("/talento/api/carpetas/{$carpeta}", ['titulo' => 'Otro nombre'])->assertNotFound();
    }

    public function test_el_jefe_cambia_desde_la_app_a_quien_esta_asignada_y_un_tecnico_no(): void
    {
        Sanctum::actingAs($jefe = $this->jefe());
        [, $orden] = $this->carpetaConOrden();
        $this->assertTrue($this->getJson("/talento/api/ots/{$orden}")->assertOk()->json('ot.puede_reasignar'));

        $this->postJson("/talento/api/ots/{$orden}/reasignar", ['colaborador_id' => $this->apoyo->id])
            ->assertOk()->assertJsonPath('asignada_a', ['Apoyo Sintético']);
        $this->assertSame([(int) $this->apoyo->user_id], $this->asignados($orden));
        $this->assertTrue(DB::table('activity_log')->where('subject_id', $orden)->where('description', 'like', 'Cambió a quién está asignada%')->exists());

        // A alguien que no es del área ni de su gente, no (salvo con «administrar órdenes», que el jefe sí tiene).
        Sanctum::actingAs(User::find($this->apoyo->user_id));
        $this->assertFalse($this->getJson("/talento/api/ots/{$orden}")->assertOk()->json('ot.puede_reasignar'));
        $this->postJson("/talento/api/ots/{$orden}/reasignar", ['colaborador_id' => $this->tecnico->id])->assertForbidden();
    }
}
