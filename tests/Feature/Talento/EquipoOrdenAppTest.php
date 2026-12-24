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
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * App de campo (27-nov-2026): el equipo de la orden (#1200 Fase E4) llega a la app en `equipo_trabajo`
 * — en «Mi día» (/talento/api/ots/hoy) el nombre y cuántas personas, y en el detalle (/talento/api/ots/{id})
 * además el líder y los compañeros, marcando «tú». Datos sintéticos; los avisos se cambian por un registro.
 * Correr SOLO por nombre de archivo (megaisp_test, transacción que se deshace).
 */
class EquipoOrdenAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoArea $area;
    private TalentoWorkOrderType $tipo;
    private TalentoEquipo $equipo;
    private TalentoColaborador $lider;
    private TalentoColaborador $apoyo;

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

        $this->area = TalentoArea::create(['nombre' => 'Área sintética ' . Str::random(6), 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => 'planta_externa',
            'talento_area_id' => $this->area->id, 'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id')
                ?? DB::table('projects')->insertGetId(['title' => 'Proyecto sintético', 'project_lead' => 'Prueba', 'created_at' => now(), 'updated_at' => now()]),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        $this->lider = $this->colaborador('Líder');
        $this->apoyo = $this->colaborador('Apoyo');
        $this->equipo = app(EquiposService::class)->crear($this->area, 'Cuadrilla Sintética', null);
        app(EquiposService::class)->agregarIntegrante($this->equipo, $this->lider, null);
        app(EquiposService::class)->agregarIntegrante($this->equipo, $this->apoyo, null);
    }

    private function colaborador(string $nombre): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate([
            'user_id' => $userId, 'type' => 'interno', 'department' => $this->area->nombre, 'status' => 'active',
        ]);
    }

    private function crearOrden(array $datos): int
    {
        $admin = User::find(DB::table('users')->insertGetId([
            'name' => 'Admin', 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
        $admin->assignRole('super-administrator');
        $admin->givePermissionTo('talento.work_orders.manage');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return (int) $this->actingAs($admin)->postJson('/talento/api/ordenes', array_merge([
            'type_id' => $this->tipo->id, 'scheduled_at' => now()->toDateString() . ' 10:00', 'notes' => 'Orden sintética',
            'estimado_minutos' => 60,
        ], $datos))->assertStatus(201)->json('id');
    }

    private function enMiDia(TalentoColaborador $c, int $taskId): array
    {
        Sanctum::actingAs(User::find($c->user_id));

        return collect($this->getJson('/talento/api/ots/hoy')->assertOk()->json('ots'))
            ->first(fn ($o) => $o['origen'] === 'task' && (int) $o['id'] === $taskId);
    }

    private function detalle(TalentoColaborador $c, int $taskId): array
    {
        Sanctum::actingAs(User::find($c->user_id));

        return $this->getJson("/talento/api/ots/{$taskId}")->assertOk()->json('ot');
    }

    public function test_la_orden_de_un_equipo_llega_a_la_app_con_su_equipo_lider_y_companeros(): void
    {
        $taskId = $this->crearOrden(['colaborador_id' => $this->lider->id, 'equipo_id' => $this->equipo->id, 'modo_asignacion' => 'equipo']);

        // Mi día: nombre y personas, para los dos integrantes.
        foreach ([$this->lider, $this->apoyo] as $c) {
            $this->assertSame(['nombre' => 'Cuadrilla Sintética', 'personas' => 2], $this->enMiDia($c, $taskId)['equipo_trabajo']);
        }

        // Detalle visto por el compañero de apoyo: el líder es el otro y «tú» es él.
        $equipo = $this->detalle($this->apoyo, $taskId)['equipo_trabajo'];
        $this->assertSame('Cuadrilla Sintética', $equipo['nombre']);
        $this->assertSame(2, $equipo['personas']);
        $this->assertSame(['nombre' => 'Líder Sintético', 'eres_tu' => false], $equipo['lider']);
        $this->assertSame([['nombre' => 'Apoyo Sintético', 'eres_tu' => true]], $equipo['companeros']);

        // Visto por el líder: «tú» es el líder.
        $this->assertTrue($this->detalle($this->lider, $taskId)['equipo_trabajo']['lider']['eres_tu']);
    }

    public function test_la_orden_de_personas_sin_equipo_fijo_trae_companeros_sin_nombre_de_equipo(): void
    {
        $taskId = $this->crearOrden(['colaborador_id' => $this->lider->id, 'auxiliares' => [$this->apoyo->id]]);

        $this->assertSame(['nombre' => null, 'personas' => 2], $this->enMiDia($this->lider, $taskId)['equipo_trabajo']);
        $equipo = $this->detalle($this->lider, $taskId)['equipo_trabajo'];
        $this->assertNull($equipo['nombre']);
        $this->assertSame('Apoyo Sintético', $equipo['companeros'][0]['nombre']);
    }

    public function test_la_orden_de_una_sola_persona_no_trae_equipo(): void
    {
        $taskId = $this->crearOrden(['colaborador_id' => $this->lider->id]);

        $this->assertNull($this->enMiDia($this->lider, $taskId)['equipo_trabajo']);
        $this->assertNull($this->detalle($this->lider, $taskId)['equipo_trabajo']);
    }

    public function test_con_las_ordenes_en_equipo_apagadas_no_se_muestra_equipo(): void
    {
        $taskId = $this->crearOrden(['colaborador_id' => $this->lider->id, 'equipo_id' => $this->equipo->id, 'modo_asignacion' => 'equipo']);
        // 8-dic-2026: planta externa tiene su propio interruptor (ordenes_equipo_planta_externa); apagados los dos.
        config(['unificacion.interruptores.ordenes_equipo' => false, 'unificacion.interruptores.ordenes_equipo_planta_externa' => false]);

        $this->assertArrayNotHasKey('equipo_trabajo', $this->enMiDia($this->lider, $taskId));
        $this->assertNull($this->detalle($this->lider, $taskId)['equipo_trabajo']);
    }
}
