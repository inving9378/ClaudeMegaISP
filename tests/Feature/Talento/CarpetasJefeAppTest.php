<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AvisoOrdenColaborador;
use App\Modules\Addons\Talento\Support\TrazaRecorrido;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 26-nov-2026, pedido del jefe de planta externa: carpetas con nombre, la ruta que dibuja para su gente (y lo que
 * mide), la orden del pin con su actividad y en la familia de su carpeta, y lo validado fuera del mapa. Datos
 * sintéticos; los avisos no salen.
 */
class CarpetasJefeAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, FotoDePinDePrueba;

    private const RUTA = [[19.7300, -99.0900], [19.7310, -99.0900], [19.7310, -99.0890]];

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    private int $plantilla;

    private int $categoria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}
        });
        $area = TalentoArea::activas()->get()->first(fn ($a) => Str::lower(Str::ascii($a->nombre)) === 'planta externa')
            ?? TalentoArea::query()->forceCreate(['nombre' => 'Planta externa', 'active' => true]);
        $familia = 'Familia sintética ' . Str::random(6);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => TalentoWorkOrderType::AREA_PLANTA_EXTERNA,
            'talento_area_id' => $area->id, 'familia' => $familia,
            'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id')
                ?? DB::table('projects')->insertGetId(['title' => 'Proyecto sintético', 'project_lead' => 'Prueba', 'created_at' => now(), 'updated_at' => now()]),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        // El título de la plantilla es el del tipo: sin la actividad, la orden decía «Nueva orden».
        $this->plantilla = DB::table('talento_work_order_templates')->insertGetId([
            'type_id' => $this->tipo->id, 'name' => 'Plantilla sintética', 'title' => $this->tipo->name, 'priority' => 'Media', 'active' => true, 'sort_order' => 1,
            'fields' => json_encode([['key' => 'coordenadas', 'type' => 'coordenadas', 'when' => 'creacion', 'label' => 'Coordenadas', 'required' => false, 'sort_order' => 10]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->categoria = DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Corte sintético', 'grupo' => $familia, 'severidad_sugerida' => 'alta', 'activo' => true, 'orden' => 999,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tecnico = $this->colaborador(['department' => 'Planta externa']);
    }

    private function usuario(): User
    {
        return User::find(DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function colaborador(array $datos = []): TalentoColaborador
    {
        return TalentoColaborador::query()->forceCreate(array_merge([
            'user_id' => $this->usuario()->id, 'type' => 'interno', 'status' => 'active',
        ], $datos));
    }

    private function jefe(): User
    {
        $u = User::find($this->colaborador(['department' => 'Supervisión'])->user_id);
        $u->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.manage', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    /** Carpeta de quien está en sesión con un pin de la actividad sintética. @return array{0: int, 1: int} [carpeta, pin] */
    private function carpetaConPin(string $titulo = 'Troncal sintética'): array
    {
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => $titulo])->assertCreated()->json('carpeta.id');
        $pin = (int) $this->postJson("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7305, 'lng' => -99.0900, 'categoria_id' => $this->categoria, 'descripcion' => 'Fibra cortada en el poste', 'foto' => $this->fotoDePin(),
        ])->assertCreated()->json('pin_id');

        return [$carpeta, $pin];
    }

    private function ordenDe(int $pin): int
    {
        return (int) $this->postJson('/talento/api/pines/ordenes', [
            'type_id' => $this->tipo->id, 'template_id' => $this->plantilla, 'colaborador_id' => $this->tecnico->id,
            'scheduled_at' => now()->toDateString(), 'priority' => 'Media', 'hallazgo_ids' => [$pin],
            'datos' => ['coordenadas' => '19.7305,-99.09'], 'estimado_minutos' => 60,
        ])->assertCreated()->json('id');
    }

    public function test_varias_carpetas_con_nombre_y_el_pin_cae_en_la_que_se_elige(): void
    {
        Sanctum::actingAs($this->jefe());
        $tultitlan = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Revisión FO Tultitlán'])->assertCreated()->json('carpeta.id');
        [$zumpango, $pin] = $this->carpetaConPin('Troncal Zumpango');

        $carpetas = collect($this->getJson('/talento/api/carpetas')->assertOk()->json('carpetas'))->keyBy('id');
        $this->assertSame(['Revisión FO Tultitlán', 'borrador', 0], [$carpetas[$tultitlan]['titulo'], $carpetas[$tultitlan]['estado'], count($carpetas[$tultitlan]['pines'])]);
        $this->assertSame([$pin], collect($carpetas[$zumpango]['pines'])->pluck('id')->all());
    }

    public function test_el_jefe_dibuja_la_ruta_de_su_carpeta_y_se_mide(): void
    {
        Sanctum::actingAs($this->jefe());
        [$carpeta] = $this->carpetaConPin();

        $c = $this->postJson("/talento/api/carpetas/{$carpeta}/ruta", ['puntos' => self::RUTA])->assertOk()->json('carpeta');
        $this->assertSame(self::RUTA, $c['ruta_trazada']);
        $this->assertSame((int) round(TrazaRecorrido::distancia(self::RUTA)), $c['ruta_trazada_m']);
        $this->assertEqualsWithDelta(216, $c['ruta_trazada_m'], 5, 'Unos 111 m al norte y 105 m al oriente.');

        $this->postJson("/talento/api/carpetas/{$carpeta}/ruta", ['puntos' => [[19.73, -99.09], [95, -99.09]]])->assertStatus(422);
        $this->postJson("/talento/api/carpetas/{$carpeta}/ruta", ['puntos' => []])->assertOk()
            ->assertJsonPath('carpeta.ruta_trazada', [])->assertJsonPath('carpeta.ruta_trazada_m', 0);

        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->postJson("/talento/api/carpetas/{$carpeta}/ruta", ['puntos' => self::RUTA])->assertNotFound();
    }

    public function test_la_orden_del_pin_sale_en_la_familia_de_su_carpeta_y_dice_la_actividad(): void
    {
        Sanctum::actingAs($this->jefe());
        [$carpeta, $pin] = $this->carpetaConPin();

        $this->getJson("/talento/api/pines/{$pin}/para-orden")->assertOk()->assertJsonPath('familia', $this->tipo->familia);
        $enCarpeta = collect($this->getJson('/talento/api/carpetas')->json('carpetas'))->firstWhere('id', $carpeta)['pines'][0];
        $this->assertSame($this->tipo->familia, $enCarpeta['familia']);

        $taskId = $this->ordenDe($pin);
        $this->assertSame("[{$this->tipo->name}] Corte sintético", Task::find($taskId)->title, 'Antes decía «Nueva orden».');
    }

    public function test_quien_recibe_la_orden_ve_la_ruta_y_lo_validado_sale_del_mapa(): void
    {
        Sanctum::actingAs($jefe = $this->jefe());
        [$carpeta, $pin] = $this->carpetaConPin('Tendido sintético');
        $this->postJson("/talento/api/carpetas/{$carpeta}/ruta", ['puntos' => self::RUTA])->assertOk();
        $taskId = $this->ordenDe($pin);

        Sanctum::actingAs($tecnico = User::find($this->tecnico->user_id));
        $mapa = $this->getJson('/talento/api/mapa/ordenes')->assertOk();
        $this->assertSame($carpeta, collect($mapa->json('ordenes'))->firstWhere('id', $taskId)['carpeta_id']);
        $ruta = collect($mapa->json('rutas'))->firstWhere('carpeta_id', $carpeta);
        $this->assertSame(['Tendido sintético', self::RUTA], [$ruta['titulo'], $ruta['puntos']]);
        $this->assertGreaterThan(200, $ruta['metros']);

        // Terminada y sin validar sigue en verde; validada sale del mapa del técnico y del jefe.
        DB::table('tasks')->where('id', $taskId)->update(['status' => 'Done', 'finish_at' => now()]);
        $this->assertContains($taskId, collect($this->getJson('/talento/api/mapa/ordenes')->json('ordenes'))->pluck('id'));
        DB::table('tasks')->where('id', $taskId)->update(['validated_at' => now()]);
        $this->assertNotContains($taskId, collect($this->getJson('/talento/api/mapa/ordenes')->json('ordenes'))->pluck('id'));

        Sanctum::actingAs($jefe);
        $this->assertNotContains($taskId, collect($this->getJson('/talento/api/mapa/ordenes')->json('ordenes'))->pluck('id'));
        $enCarpeta = collect($this->getJson('/talento/api/carpetas')->json('carpetas'))->firstWhere('id', $carpeta)['pines'][0];
        $this->assertSame(['Done', true], [$enCarpeta['orden']['estado'], $enCarpeta['orden']['validada']], 'En su carpeta queda como prueba.');
    }

    public function test_mantenimiento_se_prende_con_su_plantilla_y_proyecto(): void
    {
        $migracion = require base_path('app/Modules/Addons/Talento/migrations/2026_11_26_150100_activa_mantenimiento_de_planta_externa.php');
        $nombre = 'Mantenimiento preventivo y correctivo';
        if (DB::table('talento_work_order_types')->where('area', 'planta_externa')->where('name', $nombre)->exists()) {
            $migracion->down();
        }
        $tipoId = DB::table('talento_work_order_types')->where('area', 'planta_externa')->where('name', "{$nombre} (borrador)")->value('id')
            ?? DB::table('talento_work_order_types')->insertGetId([
                'name' => "{$nombre} (borrador)", 'category' => 'campo', 'area' => 'planta_externa', 'familia' => $nombre,
                'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        if (! DB::table('talento_work_order_templates')->where('type_id', $tipoId)->exists()) {
            DB::table('talento_work_order_templates')->insert([
                'type_id' => $tipoId, 'name' => 'Mantenimiento', 'title' => 'Mantenimiento', 'priority' => 'Media', 'fields' => '[]',
                'active' => false, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $migracion->up();

        $tipo = DB::table('talento_work_order_types')->find($tipoId);
        $this->assertSame([$nombre, 1], [$tipo->name, (int) $tipo->active]);
        $this->assertNotNull($tipo->project_id, 'Sin proyecto, la orden de planta externa se rechaza.');
        $this->assertSame(1, (int) DB::table('talento_work_order_templates')->where('type_id', $tipoId)->value('active'));

        Sanctum::actingAs($this->jefe());
        $this->assertContains($tipoId, collect($this->getJson('/talento/api/pines/catalogo-orden')->assertOk()->json('tipos'))->pluck('id'));
    }
}
