<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoCarpetaRuta;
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
 * 4-dic-2026, pedido del jefe de planta externa: «generar varias rutas dentro de la misma carpeta y pueda generar más
 * OT» y «que al cerrar la orden de una ruta se ponga en verde la línea». Cada ruta tiene su orden y dice cómo va; la
 * app 1.54 o anterior sigue trabajando con la primera. Datos sintéticos.
 */
class CarpetaVariasRutasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const RUTA_A = [[19.7300, -99.0900], [19.7300, -99.0870], [19.7330, -99.0870]];

    private const RUTA_B = [[19.7400, -99.1000], [19.7420, -99.1000]];

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    private TalentoColaborador $apoyo;

    private int $plantilla;

    private User $jefe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        TalentoCarpetaRuta::olvidarTabla();
        config([
            'unificacion.interruptores.participantes_d8' => true,
            'unificacion.interruptores.ordenes_equipo'   => true,
        ]);
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}
        });
        Carbon::setTestNow(Carbon::parse('2026-12-04 09:00:00'));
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

    private function carpeta(string $titulo = 'Tendido sintético'): int
    {
        Sanctum::actingAs($this->jefe);

        return (int) $this->postJson('/talento/api/carpetas', ['titulo' => $titulo])->assertCreated()->json('carpeta.id');
    }

    private function agregarRuta(int $carpeta, array $puntos): int
    {
        return (int) $this->postJson("/talento/api/carpetas/{$carpeta}/rutas", ['puntos' => $puntos])->assertCreated()->json('ruta_id');
    }

    private function ordenDeRuta(array $ruta)
    {
        return $this->postJson('/talento/api/pines/ordenes', $ruta + [
            'type_id' => $this->tipo->id, 'template_id' => $this->plantilla, 'colaborador_id' => $this->tecnico->id, 'auxiliares' => [$this->apoyo->id],
            'modo_asignacion' => 'personas', 'scheduled_at' => now()->toDateString(), 'priority' => 'Media', 'estimado_minutos' => 480,
        ]);
    }

    private function deLaCarpeta(int $carpeta): array
    {
        return collect($this->getJson('/talento/api/carpetas')->assertOk()->json('carpetas'))->firstWhere('id', $carpeta);
    }

    public function test_varias_rutas_en_una_carpeta_cada_una_con_su_orden_y_su_estado(): void
    {
        $carpeta = $this->carpeta();
        $a = $this->agregarRuta($carpeta, self::RUTA_A);
        $b = $this->agregarRuta($carpeta, self::RUTA_B);

        $c = $this->deLaCarpeta($carpeta);
        $this->assertSame([[$a, 1, 'Ruta 1'], [$b, 2, 'Ruta 2']], array_map(fn ($r) => [$r['id'], $r['numero'], $r['nombre']], $c['rutas']));
        $this->assertEqualsWithDelta(222, $c['rutas'][1]['metros'], 5, 'Unos 222 m al norte.');
        // La app 1.54 o anterior ve la primera ruta, como antes.
        $this->assertSame([self::RUTA_A, $c['rutas'][0]['metros'], null], [$c['ruta_trazada'], $c['ruta_trazada_m'], $c['ruta_orden']]);

        // Una orden por ruta: la de la Ruta 2 sale en su inicio y dice cuál es.
        $ordenB = (int) $this->ordenDeRuta(['ruta_id' => $b])->assertCreated()->json('id');
        $t = Task::find($ordenB);
        $this->assertSame('19.74,-99.1', $t->geo_data);
        $this->assertStringContainsString('de la carpeta «Tendido sintético» (Ruta 2)', $t->description);
        $this->ordenDeRuta(['ruta_id' => $b])->assertStatus(422)->assertJsonPath('error', "Esta ruta ya tiene la orden #{$ordenB} abierta.");
        $ordenA = (int) $this->ordenDeRuta(['ruta_id' => $a])->assertCreated()->json('id');

        $c = $this->deLaCarpeta($carpeta);
        $this->assertSame([[$ordenA, 'ToDo'], [$ordenB, 'ToDo']], array_map(fn ($r) => [$r['orden']['id'], $r['orden']['estado']], $c['rutas']));
        $this->assertSame($ordenA, $c['ruta_orden']['id']);

        // Se cierra la orden de la Ruta 2: la ruta dice «Done» (la app la pinta verde); la Ruta 1 sigue igual.
        Task::whereKey($ordenB)->update(['status' => 'Done']);
        $c = $this->deLaCarpeta($carpeta);
        $this->assertSame(['ToDo', 'Done'], array_column(array_column($c['rutas'], 'orden'), 'estado'));

        // Quien recibió la orden ve en su mapa las rutas de la carpeta, cada una con su estado.
        Sanctum::actingAs(User::find($this->apoyo->user_id));
        $mapa = $this->getJson('/talento/api/mapa/ordenes')->assertOk();
        $rutas = collect($mapa->json('rutas'))->where('carpeta_id', $carpeta)->keyBy('ruta_id');
        $this->assertSame(['ToDo', 'Done'], [$rutas[$a]['orden']['estado'], $rutas[$b]['orden']['estado']]);
        $this->assertSame(['Ruta 2', 'Tendido sintético', self::RUTA_B], [$rutas[$b]['nombre'], $rutas[$b]['titulo'], $rutas[$b]['puntos']]);
        $this->assertTrue(collect($mapa->json('ordenes'))->firstWhere('id', $ordenA)['de_ruta']);
    }

    public function test_cambiar_y_quitar_una_ruta_y_la_app_vieja_trabaja_con_la_primera(): void
    {
        $carpeta = $this->carpeta();
        $a = $this->agregarRuta($carpeta, self::RUTA_A);
        $b = $this->agregarRuta($carpeta, self::RUTA_B);

        $this->putJson("/talento/api/carpetas/{$carpeta}/rutas/{$b}", ['puntos' => self::RUTA_A])->assertOk()
            ->assertJsonPath('carpeta.rutas.1.puntos', self::RUTA_A);
        $this->putJson("/talento/api/carpetas/{$carpeta}/rutas/{$b}", ['puntos' => [[19.74, -99.10]]])->assertStatus(422);
        $this->postJson("/talento/api/carpetas/{$carpeta}/rutas", ['puntos' => []])->assertStatus(422);

        // Quitar la Ruta 1: queda la 2, que pasa a ser la que ve la app vieja; el número no se reusa.
        $this->deleteJson("/talento/api/carpetas/{$carpeta}/rutas/{$a}")->assertOk();
        $c = $this->deLaCarpeta($carpeta);
        $this->assertSame([[$b, 2]], array_map(fn ($r) => [$r['id'], $r['numero']], $c['rutas']));
        $this->assertSame(self::RUTA_A, $c['ruta_trazada']);
        $this->assertSame(3, TalentoCarpetaRuta::find($this->agregarRuta($carpeta, self::RUTA_B))->numero);
        $this->deleteJson("/talento/api/carpetas/{$carpeta}/rutas/{$a}")->assertNotFound();

        // La app 1.54: dibujar cambia la primera, [] la quita y la orden con ruta_carpeta_id es de la primera.
        $this->postJson("/talento/api/carpetas/{$carpeta}/ruta", ['puntos' => self::RUTA_B])->assertOk()
            ->assertJsonPath('carpeta.rutas.0.id', $b)->assertJsonPath('carpeta.ruta_trazada', self::RUTA_B);
        $orden = (int) $this->ordenDeRuta(['ruta_carpeta_id' => $carpeta])->assertCreated()->json('id');
        $this->assertSame($orden, TalentoCarpetaRuta::find($b)->tarea_id);
        $this->postJson("/talento/api/carpetas/{$carpeta}/ruta", ['puntos' => []])->assertOk();
        $this->assertCount(1, $this->deLaCarpeta($carpeta)['rutas']);

        // Otro no puede cambiar las rutas del jefe.
        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->putJson("/talento/api/carpetas/{$carpeta}/rutas/{$b}", ['puntos' => self::RUTA_A])->assertNotFound();

        // Sin ninguna ruta, la app vieja no saca orden.
        Sanctum::actingAs($this->jefe);
        $sinRuta = $this->carpeta('Sin ruta');
        $this->ordenDeRuta(['ruta_carpeta_id' => $sinRuta])->assertStatus(422)->assertJsonPath('error', 'Esa carpeta no tiene una ruta dibujada.');
    }

    public function test_la_carpeta_se_completa_al_cerrar_las_ordenes_de_todas_sus_rutas(): void
    {
        $carpeta = $this->carpeta();
        $ordenA = (int) $this->ordenDeRuta(['ruta_id' => $this->agregarRuta($carpeta, self::RUTA_A)])->assertCreated()->json('id');
        $ordenB = (int) $this->ordenDeRuta(['ruta_id' => $this->agregarRuta($carpeta, self::RUTA_B)])->assertCreated()->json('id');

        Task::whereKey($ordenA)->update(['status' => 'Done', 'validated_at' => now()]);
        $this->assertFalse($this->deLaCarpeta($carpeta)['todo_cerrado']);
        Task::whereKey($ordenB)->update(['status' => 'Done', 'validated_at' => now()]);
        $this->assertTrue($this->deLaCarpeta($carpeta)['completada']);

        // Una ruta nueva sin orden no la regresa a abierta.
        $this->agregarRuta($carpeta, self::RUTA_A);
        $this->assertTrue($this->deLaCarpeta($carpeta)['todo_cerrado']);
    }

    public function test_la_migracion_copia_la_ruta_vieja_de_cada_carpeta_como_ruta_1(): void
    {
        $conRuta = $this->carpeta('Vieja con ruta');
        $quitada = $this->carpeta('Vieja sin ruta');
        DB::table('talento_recorridos')->where('id', $conRuta)->update(['ruta_trazada' => json_encode(self::RUTA_A), 'ruta_trazada_m' => 650, 'ruta_tarea_id' => 990001]);
        DB::table('talento_recorridos')->where('id', $quitada)->update(['ruta_trazada' => null, 'ruta_tarea_id' => 990002]);

        $migracion = require base_path('app/Modules/Addons/Talento/migrations/2026_12_04_100000_create_talento_carpeta_rutas.php');
        $migracion->up();
        $migracion->up();

        $copias = TalentoCarpetaRuta::withTrashed()->whereIn('recorrido_id', [$conRuta, $quitada])->orderBy('recorrido_id')->get();
        $this->assertSame([[$conRuta, 1, self::RUTA_A, 650, 990001, false], [$quitada, 1, [], 0, 990002, true]],
            $copias->map(fn ($r) => [$r->recorrido_id, $r->numero, $r->puntos, $r->metros, $r->tarea_id, $r->trashed()])->all());
        $this->assertSame([self::RUTA_A, 650], [$this->deLaCarpeta($conRuta)['ruta_trazada'], $this->deLaCarpeta($conRuta)['ruta_trazada_m']]);
        $this->assertSame([], $this->deLaCarpeta($quitada)['rutas']);
    }
}
