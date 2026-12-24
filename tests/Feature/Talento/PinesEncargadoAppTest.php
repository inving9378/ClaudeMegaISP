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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 20-nov-2026: el encargado de planta externa revisa desde la app los pines que le mandan (los ve, saca la
 * orden o los descarta) y el mapa es solo del área. Datos sintéticos; los avisos no salen.
 */
class PinesEncargadoAppTest extends TestCase
{
    use CatalogoDeCarpetasDePrueba, CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;

    private TalentoColaborador $tecnico;

    private TalentoArea $area;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}
        });
        $this->area = TalentoArea::activas()->get()->first(fn ($a) => Str::lower(Str::ascii($a->nombre)) === 'planta externa')
            ?? TalentoArea::query()->forceCreate(['nombre' => 'Planta externa', 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => TalentoWorkOrderType::AREA_PLANTA_EXTERNA,
            'talento_area_id' => $this->area->id,
            'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id')
                ?? DB::table('projects')->insertGetId(['title' => 'Proyecto sintético', 'project_lead' => 'Prueba', 'created_at' => now(), 'updated_at' => now()]),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        DB::table('talento_work_order_templates')->insert([
            'type_id' => $this->tipo->id, 'name' => 'Plantilla sintética', 'title' => 'Plantilla sintética', 'priority' => 'Media', 'active' => true, 'sort_order' => 1,
            'fields' => json_encode([
                ['key' => 'coordenadas', 'type' => 'coordenadas', 'when' => 'creacion', 'label' => 'Coordenadas', 'required' => false, 'sort_order' => 10],
                ['key' => 'potencia', 'type' => 'numero', 'when' => 'cierre', 'label' => 'Potencia', 'required' => false, 'sort_order' => 20],
            ]),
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

    private function encargado(): User
    {
        $u = User::find($this->colaborador(['department' => 'Supervisión'])->user_id);
        $u->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.manage', 'talento.recorridos.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    /** Carpeta con un pin y su foto; enviada salvo que se pida en borrador. @return int id del pin */
    private function pin(string $estado = 'enviado', ?int $colaboradorId = null): int
    {
        $carpeta = DB::table('talento_recorridos')->insertGetId([
            'colaborador_id' => $colaboradorId ?? $this->tecnico->id, 'titulo' => 'Troncal sintética', 'iniciado_por' => 'colaborador',
            'modo' => 'a_pie', 'fuente' => 'app', 'estado' => $estado, 'enviado_at' => $estado === 'enviado' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $pin = DB::table('talento_hallazgos')->insertGetId([
            'recorrido_id' => $carpeta, 'severidad' => 'critica', 'descripcion' => 'Caja caída', 'lat' => 19.7301, 'lng' => -99.0902,
            'fuente_ubicacion' => 'gps', 'orden' => 1, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_hallazgo_fotos')->insert([
            'hallazgo_id' => $pin, 'ruta' => 'talento/recorridos/sintetica.jpg', 'bytes' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $pin;
    }

    /** 14-dic-2026: el encargado ve también los pines de carpetas sin enviar, desde que se crean; no los de una archivada. */
    public function test_el_encargado_ve_los_pines_enviados_y_el_tecnico_no(): void
    {
        $enviado = $this->pin();
        $borrador = $this->pin('borrador');
        $archivado = $this->pin('borrador');
        DB::table('talento_recorridos')->where('id', DB::table('talento_hallazgos')->where('id', $archivado)->value('recorrido_id'))
            ->update(['archivada_at' => now()]);

        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->getJson('/talento/api/pines/por-revisar')->assertForbidden();
        $this->getJson('/talento/api/me')->assertJsonPath('puede_revisar_pines', false)->assertJsonPath('ve_mapa', true);

        Sanctum::actingAs($this->encargado());
        $ids = collect($this->getJson('/talento/api/pines/por-revisar')->assertOk()->json('pines'))->pluck('id');
        $this->assertTrue($ids->contains($enviado));
        $this->assertTrue($ids->contains($borrador), 'El jefe ve el pin desde que se crea, aunque la carpeta no se envíe.');
        $this->assertFalse($ids->contains($archivado), 'El de una carpeta archivada no.');
        $me = $this->getJson('/talento/api/me')->assertOk();
        $this->assertTrue($me->json('puede_revisar_pines'));
        $this->assertGreaterThanOrEqual(1, $me->json('pines_por_revisar'));
    }

    public function test_desde_la_app_sale_la_orden_del_pin_y_el_encargado_la_ve_en_su_mapa(): void
    {
        $pin = $this->pin();
        Sanctum::actingAs($encargado = $this->encargado());

        $entrada = $this->getJson("/talento/api/pines/{$pin}/para-orden")->assertOk();
        $this->assertSame('Alta', $entrada->json('prioridad'));
        $this->assertCount(1, $entrada->json('fotos'));

        $tipo = collect($this->getJson('/talento/api/pines/catalogo-orden')->assertOk()->json('tipos'))->firstWhere('id', $this->tipo->id);
        $this->assertSame(['coordenadas'], collect($tipo['plantillas'][0]['campos'])->pluck('key')->all(), 'Solo los campos que se llenan al crear.');
        $this->assertContains($this->tecnico->id, collect($this->getJson('/talento/api/pines/catalogo-orden')->json('personas'))->pluck('colaborador_id'));

        $taskId = (int) $this->postJson('/talento/api/pines/ordenes', [
            'type_id' => $this->tipo->id, 'template_id' => $tipo['plantillas'][0]['id'], 'colaborador_id' => $this->tecnico->id,
            'scheduled_at' => now()->toDateString(), 'notes' => 'Levantar la caja', 'priority' => 'Alta',
            'hallazgo_ids' => [$pin], 'datos' => ['coordenadas' => '19.7301,-99.0902'], 'estimado_minutos' => 60,
        ])->assertCreated()->json('id');

        $this->assertSame('convertido', DB::table('talento_hallazgos')->where('id', $pin)->value('estado'));
        $enMapa = collect($this->getJson('/talento/api/mapa/ordenes')->assertOk()->json('ordenes'))->firstWhere('id', $taskId);
        $this->assertNotNull($enMapa, 'El encargado ve las órdenes de planta externa aunque no sean suyas.');
        $this->assertFalse($enMapa['mia']);
        $this->assertCount(1, $enMapa['asignados']);
        $this->assertNotContains($pin, collect($this->getJson('/talento/api/pines/por-revisar')->json('pines'))->pluck('id'));
    }

    public function test_descartar_un_pin_desde_la_app(): void
    {
        $pin = $this->pin();
        Sanctum::actingAs($this->encargado());

        $this->postJson("/talento/api/pines/{$pin}/descartar", ['motivo' => ''])->assertStatus(422)->assertJsonValidationErrors('motivo');
        $this->postJson("/talento/api/pines/{$pin}/descartar", ['motivo' => 'Ya se arregló'])->assertOk();
        $this->postJson("/talento/api/pines/{$pin}/descartar", ['motivo' => 'Otra vez'])->assertStatus(422)
            ->assertJsonPath('message', 'Ese pin ya tiene orden o se descartó.');
        $this->assertSame('descartado', DB::table('talento_hallazgos')->where('id', $pin)->value('estado'));
    }

    /** 26-nov-2026: el jefe de planta externa cierra el pin cuando el trabajo ya se hizo; antes lo tenía que descartar. */
    public function test_cerrar_un_pin_como_hecho_desde_la_app(): void
    {
        $pin = $this->pin();
        Sanctum::actingAs($this->encargado());

        $this->postJson("/talento/api/pines/{$pin}/hecho")->assertOk()->assertJsonPath('message', 'Pin cerrado como hecho.');
        $h = DB::table('talento_hallazgos')->find($pin);
        $this->assertSame(['hecho', null], [$h->estado, $h->motivo_descarte]);
        $this->assertNotContains($pin, collect($this->getJson('/talento/api/pines/por-revisar')->json('pines'))->pluck('id'));

        $this->postJson("/talento/api/pines/{$pin}/hecho", ['nota' => 'Otra vez'])->assertStatus(422)
            ->assertJsonPath('message', 'Ese pin ya se cerró como hecho.');
        $this->postJson("/talento/api/pines/{$pin}/descartar", ['motivo' => 'Ya no'])->assertStatus(422)
            ->assertJsonPath('message', 'Ese pin ya se cerró como hecho.');
    }

    public function test_el_tecnico_no_lo_cierra_pero_ve_su_pin_como_hecho(): void
    {
        $pin = $this->pin();
        $tecnico = User::find($this->tecnico->user_id);
        Sanctum::actingAs($tecnico);
        $this->postJson("/talento/api/pines/{$pin}/hecho")->assertForbidden();
        $this->assertSame('pendiente', DB::table('talento_hallazgos')->where('id', $pin)->value('estado'));

        Sanctum::actingAs($this->encargado());
        $this->postJson("/talento/api/pines/{$pin}/hecho", ['nota' => 'Ya estaba'])->assertOk();

        Sanctum::actingAs($tecnico);
        $enCarpeta = collect($this->getJson('/talento/api/carpetas')->assertOk()->json('carpetas'))->flatMap(fn ($c) => $c['pines'])->firstWhere('id', $pin);
        $this->assertSame(['hecho', null], [$enCarpeta['estado'], $enCarpeta['orden']]);
    }

    /** 23-nov-2026: «no puedo seleccionar a qué colaborador le asigno la OT»; solo salía el personal del área. */
    public function test_salen_las_personas_activas_primero_las_de_planta_externa(): void
    {
        $encargado = $this->encargado();
        // Su equipo de otra área (lo que le ofrece «Nueva orden» de la web) y alguien de planta externa dado de baja.
        $otra = $this->colaborador(['department' => 'Mostrador', 'supervisor_id' => TalentoColaborador::where('user_id', $encargado->id)->value('id')]);
        $baja = $this->colaborador(['department' => 'Planta externa', 'status' => 'inactive']);
        Sanctum::actingAs($encargado);

        $personas = collect($this->getJson('/talento/api/pines/catalogo-orden')->assertOk()->json('personas'));
        $this->assertTrue($personas->firstWhere('colaborador_id', $this->tecnico->id)['de_area']);
        $this->assertFalse($personas->firstWhere('colaborador_id', $otra->id)['de_area'], 'También sale quien no es del área, como en la web.');
        $this->assertNull($personas->firstWhere('colaborador_id', $baja->id));
        $primeraDeFuera = $personas->search(fn ($p) => ! $p['de_area']);
        $this->assertFalse($personas->slice($primeraDeFuera)->contains('de_area', true), 'Primero las de planta externa.');
    }

    /**
     * 23-nov-2026: el encargado puso el pin él mismo; no tiene que mandarse la carpeta para sacar la orden.
     * 14-dic-2026: tampoco la de su gente; el técnico ya no puede quitar el pin que tiene orden.
     */
    public function test_el_encargado_saca_la_orden_de_su_propio_pin_sin_enviar_la_carpeta(): void
    {
        $encargado = $this->encargado();
        $suyo = $this->pin('borrador', TalentoColaborador::where('user_id', $encargado->id)->value('id'));
        $ajeno = $this->pin('borrador');
        Sanctum::actingAs($encargado);

        $plantilla = DB::table('talento_work_order_templates')->where('type_id', $this->tipo->id)->value('id');
        $orden = fn (int $pin) => $this->postJson('/talento/api/pines/ordenes', [
            'type_id' => $this->tipo->id, 'template_id' => $plantilla, 'colaborador_id' => $this->tecnico->id,
            'scheduled_at' => now()->toDateString(), 'priority' => 'Alta', 'hallazgo_ids' => [$pin],
            'datos' => ['coordenadas' => '19.7301,-99.0902'], 'estimado_minutos' => 60,
        ]);
        $orden($ajeno)->assertCreated();
        $orden($suyo)->assertCreated();
        $carpetaAjena = DB::table('talento_hallazgos')->where('id', $ajeno)->value('recorrido_id');
        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->deleteJson("/talento/api/carpetas/{$carpetaAjena}/pines/{$ajeno}")->assertStatus(422);
        Sanctum::actingAs($encargado);

        $this->assertSame('convertido', DB::table('talento_hallazgos')->where('id', $suyo)->value('estado'));
        $carpeta = DB::table('talento_hallazgos')->where('id', $suyo)->value('recorrido_id');
        $this->assertSame('borrador', DB::table('talento_recorridos')->where('id', $carpeta)->value('estado'), 'Su carpeta sigue abierta.');
        $this->deleteJson("/talento/api/carpetas/{$carpeta}/pines/{$suyo}")->assertStatus(422);
    }

    public function test_sin_permiso_no_crea_ordenes_por_la_ruta_de_pines(): void
    {
        $pin = $this->pin();
        Sanctum::actingAs(User::find($this->tecnico->user_id));

        $this->postJson('/talento/api/pines/ordenes', [
            'type_id' => $this->tipo->id, 'colaborador_id' => $this->tecnico->id, 'scheduled_at' => now()->toDateString(), 'hallazgo_ids' => [$pin],
        ])->assertForbidden();
        $this->assertSame('pendiente', DB::table('talento_hallazgos')->where('id', $pin)->value('estado'));
    }

    public function test_el_mapa_sale_por_el_area_asignada_y_al_supervisor_del_area(): void
    {
        $porArea = $this->colaborador(['department' => 'Campo', 'talento_area_id' => $this->area->id]);
        $supervisor = $this->colaborador(['department' => 'Supervisión']);
        $interna = $this->colaborador(['department' => 'Planta interna']);
        $anterior = $this->area->supervisor_colaborador_id;
        $this->area->forceFill(['supervisor_colaborador_id' => $supervisor->id])->save();

        foreach ([[$porArea, true], [$supervisor, true], [$interna, false]] as [$col, $ve]) {
            Sanctum::actingAs(User::find($col->user_id));
            $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('ve_mapa', $ve);
        }
        $this->area->forceFill(['supervisor_colaborador_id' => $anterior])->save();
    }

    public function test_al_enviar_la_carpeta_le_llega_el_aviso_al_supervisor_del_area(): void
    {
        $this->sembrarCatalogoDeCarpetas(); // el pin toma una categoría activa del catálogo real
        $supervisor = $this->encargado();
        $otroAdmin = $this->encargado();
        $fichaSupervisor = TalentoColaborador::where('user_id', $supervisor->id)->value('id');
        $anterior = $this->area->supervisor_colaborador_id;
        $this->area->forceFill(['supervisor_colaborador_id' => $fichaSupervisor])->save();
        foreach ([$supervisor, $otroAdmin] as $u) {
            DB::table('talento_device_tokens')->insert(['user_id' => $u->id, 'token' => 'tok_' . $u->id, 'platform' => 'android', 'created_at' => now(), 'updated_at' => now()]);
        }
        config(['services.firebase.server_key' => 'clave-de-prueba']);
        Http::fake();

        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $carpeta = $this->postJson('/talento/api/carpetas')->assertCreated()->json('carpeta.id');
        DB::table('talento_hallazgos')->insert([
            'recorrido_id' => $carpeta, 'severidad' => 'media', 'descripcion' => 'Poste inclinado', 'lat' => 19.73, 'lng' => -99.09,
            'categoria_id' => DB::table('talento_hallazgo_categorias')->where('activo', true)->value('id'),
            'fuente_ubicacion' => 'gps', 'orden' => 1, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson("/talento/api/carpetas/{$carpeta}/enviar")->assertOk();

        Http::assertSent(fn ($r) => $r['to'] === 'tok_' . $supervisor->id && $r['notification']['title'] === 'Pines por revisar');
        Http::assertNotSent(fn ($r) => $r['to'] === 'tok_' . $otroAdmin->id);
        $this->area->forceFill(['supervisor_colaborador_id' => $anterior])->save();
    }
}
