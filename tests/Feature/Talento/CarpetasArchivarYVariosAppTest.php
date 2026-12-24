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
 * 27-nov-2026, pedido del jefe de planta externa (app 1.48): la orden del pin para varias personas de planta externa
 * (la cierra quien la haga y queda registrado), el pin dice a quién se asignó y quién la cerró, el supervisor abre la
 * orden de su gente solo para ver, y las carpetas se archivan (sin borrar nada) y se les cambia el nombre. Datos
 * sintéticos; los avisos no salen.
 */
class CarpetasArchivarYVariosAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, FotoDePinDePrueba;

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    private TalentoColaborador $apoyo;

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
        $this->apoyo = $this->colaborador('Manuel', ['department' => 'Planta externa']);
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

    private function jefe(): User
    {
        $u = User::find($this->colaborador('Jefe', ['department' => 'Supervisión'])->user_id);
        $u->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.manage', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    /** @return array{0: int, 1: int} [carpeta, pin] de quien está en sesión */
    private function carpetaConPin(string $titulo = 'Troncal sintética'): array
    {
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => $titulo])->assertCreated()->json('carpeta.id');
        $pin = (int) $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $this->categoria, 'descripcion' => 'Fibra cortada en el poste', 'foto' => $this->fotoDePin(),
        ])->assertCreated()->json('pin_id');

        return [$carpeta, $pin];
    }

    private function ordenDe(int $pin, array $asignacion): int
    {
        return (int) $this->postJson('/talento/api/pines/ordenes', array_merge([
            'type_id' => $this->tipo->id, 'template_id' => $this->plantilla,
            'scheduled_at' => now()->toDateString(), 'priority' => 'Media', 'hallazgo_ids' => [$pin], 'estimado_minutos' => 60,
        ], $asignacion))->assertCreated()->json('id');
    }

    private function pinEn(int $carpeta, string $lista = '/talento/api/carpetas'): ?array
    {
        $c = collect($this->getJson($lista)->assertOk()->json('carpetas'))->firstWhere('id', $carpeta);

        return $c['pines'][0] ?? null;
    }

    public function test_varias_personas_la_ven_la_cierra_quien_la_hace_y_el_pin_lo_dice(): void
    {
        Sanctum::actingAs($jefe = $this->jefe());
        $this->assertTrue($this->getJson('/talento/api/pines/catalogo-orden')->assertOk()->json('varias_personas'));
        [$carpeta, $pin] = $this->carpetaConPin();
        $taskId = $this->ordenDe($pin, [
            'colaborador_id' => $this->tecnico->id, 'auxiliares' => [$this->apoyo->id], 'modo_asignacion' => 'personas',
        ]);

        $orden = $this->pinEn($carpeta)['orden'];
        $this->assertEqualsCanonicalizing(['Tecnico Sintético', 'Manuel Sintético'], $orden['asignados']);
        $this->assertSame([], $orden['cerro']);

        // La orden se le mandó a Tecnico al frente, pero la hace y la cierra Manuel, que también la ve en su app.
        Sanctum::actingAs($manuel = User::find($this->apoyo->user_id));
        $this->postJson("/talento/api/ots/{$taskId}/iniciar")->assertOk();
        $this->postJson("/talento/api/ots/{$taskId}/completar")->assertOk();
        $this->assertSame($manuel->id, (int) Task::find($taskId)->completed_by);

        Sanctum::actingAs($jefe);
        $orden = $this->pinEn($carpeta)['orden'];
        $this->assertSame(['Done', ['Manuel Sintético']], [$orden['estado'], $orden['cerro']]);
    }

    public function test_el_supervisor_abre_la_orden_de_su_gente_solo_para_ver(): void
    {
        Sanctum::actingAs($this->jefe());
        [, $pin] = $this->carpetaConPin();
        $taskId = $this->ordenDe($pin, ['colaborador_id' => $this->tecnico->id]);

        // Antes: «No se pudo cargar la orden de trabajo».
        $ot = $this->getJson("/talento/api/ots/{$taskId}")->assertOk()->json('ot');
        $this->assertTrue($ot['solo_ver']);
        $this->assertSame(['Tecnico Sintético', []], [$ot['tecnico'], $ot['auxiliares']]);
        $this->assertNull($ot['cerro']);

        // Quien la tiene asignada la ve para trabajarla. 2-dic-2026 (jefe de planta externa): otra persona del área
        // también la abre para trabajarla (le avisa que no es suya); alguien de otra área sin permisos, no.
        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->assertArrayNotHasKey('solo_ver', $this->getJson("/talento/api/ots/{$taskId}")->assertOk()->json('ot'));
        Sanctum::actingAs(User::find($this->colaborador('Otro', ['department' => 'Planta externa'])->user_id));
        $this->assertTrue($this->getJson("/talento/api/ots/{$taskId}")->assertOk()->json('ot.ajena'));
        Sanctum::actingAs(User::find($this->colaborador('Otro', ['department' => 'Instalaciones'])->user_id));
        $this->getJson("/talento/api/ots/{$taskId}")->assertNotFound();
    }

    public function test_la_carpeta_se_archiva_sin_borrar_nada_y_vuelve(): void
    {
        Sanctum::actingAs($this->jefe());
        [$carpeta, $pin] = $this->carpetaConPin('Revisión FO Tultitlán');
        $taskId = $this->ordenDe($pin, ['colaborador_id' => $this->tecnico->id]);

        $this->postJson("/talento/api/carpetas/{$carpeta}/archivar")->assertOk()->assertJsonPath('carpeta.titulo', 'Revisión FO Tultitlán');
        $this->assertNull($this->pinEn($carpeta), 'Sale de «Mis carpetas».');
        $archivado = $this->pinEn($carpeta, '/talento/api/carpetas/archivadas');
        $this->assertSame([$pin, [$taskId]], [$archivado['id'], $archivado['ordenes']], 'En «Archivadas» sigue con su pin y su orden.');
        $this->assertNotNull(Task::find($taskId));

        // Archivada no recibe pines; al sacarla del archivo vuelve a «Mis carpetas».
        $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.73, 'lng' => -99.09, 'categoria_id' => $this->categoria, 'descripcion' => 'Otro', 'foto' => $this->fotoDePin(),
        ])->assertStatus(422);
        $this->postJson("/talento/api/carpetas/{$carpeta}/desarchivar")->assertOk();
        $this->assertSame($pin, $this->pinEn($carpeta)['id']);
        $this->assertNull($this->pinEn($carpeta, '/talento/api/carpetas/archivadas'));

        // La carpeta de otra persona no se encuentra.
        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->postJson("/talento/api/carpetas/{$carpeta}/archivar")->assertNotFound();
    }

    public function test_se_le_cambia_el_nombre_a_la_carpeta(): void
    {
        Sanctum::actingAs($this->jefe());
        [$carpeta] = $this->carpetaConPin('Troncal Zumpango');

        $this->patchJson("/talento/api/carpetas/{$carpeta}", ['titulo' => '  Troncal Zumpango norte '])->assertOk()
            ->assertJsonPath('carpeta.titulo', 'Troncal Zumpango norte');
        $this->patchJson("/talento/api/carpetas/{$carpeta}", ['titulo' => '   '])->assertStatus(422);

        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->patchJson("/talento/api/carpetas/{$carpeta}", ['titulo' => 'Mía'])->assertNotFound();
    }
}
