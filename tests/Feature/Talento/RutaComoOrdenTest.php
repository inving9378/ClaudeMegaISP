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
 * 2-dic-2026, pedido del jefe de planta externa: «que la ruta se genere como orden de trabajo». La ruta dibujada de una
 * carpeta sale como orden con lo que mide, su tiempo estimado (días) y varias personas; queda en el inicio de la ruta,
 * quien la recibe ve la ruta en su mapa y la carpeta dice qué orden salió. Datos sintéticos.
 */
class RutaComoOrdenTest extends TestCase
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

    private function carpetaConRuta(): int
    {
        Sanctum::actingAs($this->jefe);
        $carpeta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Tendido sintético'])->assertCreated()->json('carpeta.id');
        $this->postJson("/talento/api/carpetas/{$carpeta}/ruta", ['puntos' => [[19.7300, -99.0900], [19.7300, -99.0870], [19.7330, -99.0870]]])
            ->assertOk();

        return $carpeta;
    }

    private function ordenDeRuta(int $carpeta, array $extra = [])
    {
        return $this->postJson('/talento/api/pines/ordenes', array_merge([
            'type_id' => $this->tipo->id, 'template_id' => $this->plantilla, 'colaborador_id' => $this->tecnico->id, 'auxiliares' => [$this->apoyo->id],
            'modo_asignacion' => 'personas', 'scheduled_at' => now()->toDateString(), 'priority' => 'Media',
            'ruta_carpeta_id' => $carpeta, 'estimado_minutos' => 3 * 480, 'notes' => 'Fibra de 48 hilos con herraje tipo A',
        ], $extra));
    }

    public function test_la_ruta_sale_como_orden_para_varias_personas_y_la_ven_en_su_mapa(): void
    {
        $carpeta = $this->carpetaConRuta();
        $orden = (int) $this->ordenDeRuta($carpeta)->assertCreated()->json('id');

        $t = Task::find($orden);
        $this->assertSame(['19.73,-99.09', 1440], [$t->geo_data, (int) $t->estimado_minutos]);
        $this->assertStringContainsString('Ruta a seguir: ', $t->description);
        $this->assertStringContainsString('de la carpeta «Tendido sintético»', $t->description);
        $this->assertStringContainsString('Fibra de 48 hilos', $t->description);
        $this->assertEqualsCanonicalizing([(int) $this->tecnico->user_id, (int) $this->apoyo->user_id],
            DB::table('task_user')->where('task_id', $orden)->pluck('user_id')->map(fn ($v) => (int) $v)->all());

        $rutaOrden = collect($this->getJson('/talento/api/carpetas')->json('carpetas'))->firstWhere('id', $carpeta)['ruta_orden'];
        $this->assertSame([$orden, 1440, 'ToDo'], [$rutaOrden['id'], $rutaOrden['estimado_min'], $rutaOrden['estado']]);

        // Apoyo la ve en su mapa con la ruta a seguir, y la carpeta del jefe le sale para ver.
        Sanctum::actingAs(User::find($this->apoyo->user_id));
        $mapa = $this->getJson('/talento/api/mapa/ordenes')->assertOk();
        $o = collect($mapa->json('ordenes'))->firstWhere('id', $orden);
        $this->assertSame([true, $carpeta], [$o['de_ruta'], $o['carpeta_id']]);
        $this->assertNotNull(collect($mapa->json('rutas'))->firstWhere('carpeta_id', $carpeta));
        $this->assertNotNull(collect($this->getJson('/talento/api/carpetas')->json('del_area'))->firstWhere('id', $carpeta));
    }

    public function test_una_orden_abierta_por_ruta_y_sin_ruta_no_hay_orden(): void
    {
        $carpeta = $this->carpetaConRuta();
        $orden = (int) $this->ordenDeRuta($carpeta)->assertCreated()->json('id');
        $this->ordenDeRuta($carpeta)->assertStatus(422)->assertJsonPath('error', "Esta ruta ya tiene la orden #{$orden} abierta.");

        $sinRuta = (int) $this->postJson('/talento/api/carpetas', ['titulo' => 'Sin ruta'])->assertCreated()->json('carpeta.id');
        $this->ordenDeRuta($sinRuta)->assertStatus(422)->assertJsonPath('error', 'Esa carpeta no tiene una ruta dibujada.');
    }
}
