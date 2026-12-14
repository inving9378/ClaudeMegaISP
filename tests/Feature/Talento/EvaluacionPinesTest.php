<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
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
 * 19-nov-2026: el encargado revisa la carpeta de pines que le envió el técnico y de cada pin saca una
 * orden («Nueva orden» con prioridad) o lo descarta. Datos sintéticos; los avisos no salen.
 */
class EvaluacionPinesTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}
        });
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo',
            'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id'),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        $this->tecnico = TalentoColaborador::query()->forceCreate([
            'user_id' => $this->usuario()->id, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa',
        ]);
    }

    private function usuario(): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function encargado(bool $conRecorridos = true): User
    {
        // super-administrator tiene todo; sin él se prueba que el permiso de recorridos sí se pide.
        $u = $this->usuario();
        $u->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.manage']);
        if ($conRecorridos) {
            $u->assignRole('super-administrator');
            $u->givePermissionTo('talento.recorridos.manage');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    /** Carpeta con dos pines; enviada salvo que se pida en borrador. @return array{0: int, 1: int[]} */
    private function carpeta(string $estado = 'enviado'): array
    {
        $id = DB::table('talento_recorridos')->insertGetId([
            'colaborador_id' => $this->tecnico->id, 'titulo' => 'Troncal sintética', 'iniciado_por' => 'colaborador',
            'modo' => 'a_pie', 'fuente' => 'app', 'estado' => $estado, 'enviado_at' => $estado === 'enviado' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $pines = [];
        foreach ([['critica', 19.7301, -99.0902], ['baja', 19.7310, -99.0910]] as $i => [$sev, $lat, $lng]) {
            $pines[] = DB::table('talento_hallazgos')->insertGetId([
                'recorrido_id' => $id, 'severidad' => $sev, 'descripcion' => 'Caja caída', 'lat' => $lat, 'lng' => $lng,
                'fuente_ubicacion' => 'gps', 'orden' => $i + 1, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return [$id, $pines];
    }

    private function crearOrden(User $quien, array $datos)
    {
        return $this->actingAs($quien)->postJson('/talento/api/ordenes', array_merge([
            'type_id' => $this->tipo->id, 'colaborador_id' => $this->tecnico->id,
            'scheduled_at' => now()->toDateString(), 'notes' => 'Levantar la caja',
        ], $datos));
    }

    public function test_la_orden_desde_un_pin_queda_ligada_con_su_prioridad_y_ubicacion(): void
    {
        [$carpeta, [$pin, $otro]] = $this->carpeta();

        $taskId = (int) $this->crearOrden($this->encargado(), ['hallazgo_ids' => [$pin], 'priority' => 'Alta'])->assertCreated()->json('id');

        $task = DB::table('tasks')->find($taskId);
        $this->assertSame(['Alta', '19.7301,-99.0902'], [$task->priority, $task->geo_data]);
        $this->assertTrue(DB::table('talento_hallazgo_ordenes')->where(['hallazgo_id' => $pin, 'tarea_id' => $taskId])->exists());
        $this->assertSame('convertido', DB::table('talento_hallazgos')->where('id', $pin)->value('estado'));
        $this->assertSame('enviado', DB::table('talento_recorridos')->where('id', $carpeta)->value('estado'), 'Aún queda un pin por revisar.');

        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $enMapa = collect($this->getJson('/talento/api/mapa/ordenes')->assertOk()->json('ordenes'))->firstWhere('id', $taskId);
        $this->assertSame([19.7301, -99.0902], [$enMapa['lat'], $enMapa['lng']]);
        $this->assertSame([$taskId], $this->getJson('/talento/api/carpetas')->json('carpetas.0.pines.0.ordenes'));
    }

    public function test_descartar_el_ultimo_pin_deja_la_carpeta_evaluada(): void
    {
        [$carpeta, [$pin, $otro]] = $this->carpeta();
        $encargado = $this->encargado();
        $this->crearOrden($encargado, ['hallazgo_ids' => [$pin]])->assertCreated();

        $this->actingAs($encargado)->postJson("/talento/api/recorridos/{$carpeta}/hallazgos/{$otro}/descartar", ['motivo' => 'Ya se arregló'])
            ->assertOk()->assertJsonPath('recorrido.estado', 'evaluado');

        $h = DB::table('talento_hallazgos')->find($otro);
        $this->assertSame(['descartado', 'Ya se arregló', $encargado->id], [$h->estado, $h->motivo_descarte, (int) $h->evaluado_por]);
    }

    /** 26-nov-2026: «Ya está hecho» cierra el pin sin orden, con su nota, y cuenta para dejar la carpeta evaluada. */
    public function test_ya_esta_hecho_cierra_el_pin_con_su_nota(): void
    {
        [$carpeta, [$pin, $otro]] = $this->carpeta();
        $encargado = $this->encargado();
        $this->crearOrden($encargado, ['hallazgo_ids' => [$pin]])->assertCreated();

        $this->actingAs($encargado)->postJson("/talento/api/recorridos/{$carpeta}/hallazgos/{$otro}/hecho", ['nota' => ' Lo hizo la cuadrilla 2 '])
            ->assertOk()->assertJsonPath('recorrido.estado', 'evaluado');

        $h = DB::table('talento_hallazgos')->find($otro);
        $this->assertSame(['hecho', 'Lo hizo la cuadrilla 2', $encargado->id], [$h->estado, $h->motivo_descarte, (int) $h->evaluado_por]);
        $this->crearOrden($encargado, ['hallazgo_ids' => [$otro]])->assertStatus(422)
            ->assertJsonPath('error', 'Ese pin ya se cerró como hecho.');
    }

    /** 14-dic-2026: del pin de una carpeta sin enviar sí sale (el jefe lo ve desde que se crea); de una archivada no. */
    public function test_no_sale_orden_de_un_pin_de_carpeta_archivada_ni_de_uno_ya_usado(): void
    {
        [$archivada, [$deArchivada]] = $this->carpeta('borrador');
        DB::table('talento_recorridos')->where('id', $archivada)->update(['archivada_at' => now()]);
        [, [$borrador]] = $this->carpeta('borrador');
        [, [$pin]] = $this->carpeta();
        $encargado = $this->encargado();

        $this->crearOrden($encargado, ['hallazgo_ids' => [$deArchivada]])->assertStatus(422)
            ->assertJsonPath('error', 'El pin es de una carpeta que se archivó.');
        $this->crearOrden($encargado, ['hallazgo_ids' => [$borrador]])->assertCreated();
        $this->crearOrden($encargado, ['hallazgo_ids' => [$pin]])->assertCreated();
        $this->crearOrden($encargado, ['hallazgo_ids' => [$pin]])->assertStatus(422)
            ->assertJsonPath('error', 'Ese pin ya tiene orden o se descartó.');
    }

    public function test_sin_permiso_de_recorridos_no_usa_pines(): void
    {
        [, [$pin]] = $this->carpeta();

        $this->crearOrden($this->encargado(false), ['hallazgo_ids' => [$pin]])->assertForbidden();
        $this->assertSame('pendiente', DB::table('talento_hallazgos')->where('id', $pin)->value('estado'));
    }

    public function test_para_orden_sugiere_la_prioridad_por_la_severidad(): void
    {
        [, [$critico, $leve]] = $this->carpeta();
        $encargado = $this->encargado();

        $this->actingAs($encargado)->getJson("/talento/api/recorridos/pin/{$critico}/para-orden")->assertOk()
            ->assertJsonPath('prioridad', 'Alta')->assertJsonPath('carpeta', 'Troncal sintética');
        $this->actingAs($encargado)->getJson("/talento/api/recorridos/pin/{$leve}/para-orden")->assertJsonPath('prioridad', 'Baja');
    }
}
