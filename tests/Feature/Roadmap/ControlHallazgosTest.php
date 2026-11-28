<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlDebt;
use App\Modules\Addons\Roadmap\Models\DevctlEvidence;
use App\Modules\Addons\Roadmap\Models\DevctlFinding;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2207 — hallazgos y deuda técnica, en una transacción que se deshace. Requiere las migraciones
 * devctl_* aplicadas en la base de pruebas.
 */
class ControlHallazgosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/roadmap/control';

    private DevctlComponent $componente;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('roadmap_control.habilitado', true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['view', 'evaluar', 'priorizar'] as $p) {
            Permission::firstOrCreate(['name' => "roadmap.control.{$p}", 'guard_name' => 'web']);
        }

        $this->componente = DevctlComponent::create([
            'clave' => 'prueba:hallazgos', 'nombre' => 'Componente de prueba', 'tipo' => 'modulo', 'origen' => 'manual',
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function persona(string ...$permisos): User
    {
        $u = User::factory()->create();
        foreach ($permisos as $p) {
            $u->givePermissionTo("roadmap.control.{$p}");
        }

        return $u;
    }

    private function todo(): User
    {
        $u = $this->persona('view', 'evaluar', 'priorizar');
        $this->actingAs($u);

        return $u;
    }

    private function alta(string $tipo = 'hallazgos', array $extra = [])
    {
        return $this->postJson(
            self::BASE . "/evaluaciones/componentes/{$this->componente->id}/{$tipo}",
            $extra + ['titulo' => 'La exportación pierde acentos', 'detalle' => 'El archivo sale con signos raros.']
        );
    }

    private function accion(int $id, string $ruta, array $datos = [], string $tipo = 'hallazgos', string $grupo = 'evaluaciones')
    {
        return $this->postJson(self::BASE . "/{$grupo}/{$tipo}/{$id}/{$ruta}", $datos);
    }

    private function aprobar(int $id, string $tipo = 'hallazgos')
    {
        return $this->accion($id, 'aprobacion', ['confirmo' => true], $tipo, 'priorizacion');
    }

    private function item(array $extra = []): RoadmapItem
    {
        $i = new RoadmapItem();
        $i->forceFill($extra + [
            'title' => 'Tarea de prueba control ' . uniqid(), 'status' => 'pending', 'estado_aprobacion' => 'pendiente_revision',
        ])->save();

        return $i->refresh();
    }

    private function foto(int $itemId): array
    {
        return (array) DB::table('roadmap_items')->where('id', $itemId)->first();
    }

    private function evidencia(array $extra = []): DevctlEvidence
    {
        return DevctlEvidence::create($extra + [
            'component_id' => $this->componente->id, 'tipo' => 'validacion_manual', 'fecha' => now()->toDateString(),
            'origen' => 'prueba', 'alcance' => 'prueba', 'version' => 'V1.0',
            'vigente_hasta' => now()->addMonth()->toDateString(), 'registrada_por_id' => 1,
        ]);
    }

    public function test_cada_accion_exige_su_permiso(): void
    {
        $this->actingAs($this->persona('view'));
        $this->alta()->assertForbidden();

        $this->actingAs($this->persona('view', 'evaluar'));
        $id = $this->alta()->assertCreated()->json('id');
        $this->accion($id, 'propuesta', ['accion' => 'crear'])->assertOk();
        $antes = RoadmapItem::count();
        $this->aprobar($id)->assertForbidden();
        $this->accion($id, 'descarte', ['motivo' => 'No aplica'], 'hallazgos', 'priorizacion')->assertForbidden();
        $this->assertSame($antes, RoadmapItem::count());

        $this->actingAs($this->persona());
        $this->getJson(self::BASE . "/componentes/{$this->componente->id}/seguimiento")->assertForbidden();
    }

    public function test_el_mismo_hallazgo_no_se_registra_dos_veces(): void
    {
        $this->todo();
        $id = $this->alta()->assertCreated()->json('id');

        $this->alta('hallazgos', ['titulo' => '  LA EXPORTACION  pierde acentos. '])
            ->assertOk()->assertJson(['id' => $id, 'nuevo' => false]);

        $this->assertSame(1, DevctlFinding::where('component_id', $this->componente->id)->count());
    }

    public function test_nada_se_crea_sin_aprobacion_y_la_tarea_nace_sin_aprobar(): void
    {
        $this->todo();
        $antes = RoadmapItem::count();
        $id = $this->alta()->json('id');
        $this->aprobar($id)->assertStatus(422);
        $this->accion($id, 'propuesta', ['accion' => 'crear', 'nivel' => 'A'])->assertStatus(422);
        $this->accion($id, 'propuesta', ['accion' => 'crear'])->assertOk();
        $this->assertSame($antes, RoadmapItem::count());
        $this->accion($id, 'aprobacion', [], 'hallazgos', 'priorizacion')->assertStatus(422);

        $r = $this->aprobar($id)->assertOk()->assertJson(['creada' => true]);

        $item = RoadmapItem::findOrFail($r->json('item_id'));
        $this->assertSame(['pendiente_revision', 'B'], [$item->estado_aprobacion, $item->nivel_riesgo]);
        $this->assertSame($antes + 1, RoadmapItem::count());
        $this->assertSame($item->id, DevctlFinding::find($id)->roadmap_item_id);
    }

    public function test_un_hallazgo_y_su_deuda_comparten_una_sola_tarea(): void
    {
        $this->todo();
        $id = $this->alta()->json('id');
        $deuda = $this->alta('deudas', ['titulo' => 'Reescribir la exportación', 'finding_id' => $id])->json('id');
        $this->accion($id, 'propuesta', ['accion' => 'crear'])->assertOk();
        $tarea = $this->aprobar($id)->json('item_id');
        $antes = RoadmapItem::count();

        // No se puede pedir otra para el mismo hallazgo.
        $this->accion($id, 'propuesta', ['accion' => 'crear'])->assertStatus(422);
        // La deuda nacida de él reutiliza la tarea.
        $this->accion($deuda, 'propuesta', ['accion' => 'crear'], 'deudas')->assertOk();
        $this->aprobar($deuda, 'deudas')->assertOk()->assertJson(['item_id' => $tarea, 'creada' => false]);

        $posterior = $this->alta('deudas', ['titulo' => 'Otra deuda del mismo', 'finding_id' => $id])->json('id');
        $this->assertSame($tarea, DevctlDebt::find($posterior)->roadmap_item_id);
        $this->assertSame($antes, RoadmapItem::count());
    }

    public function test_un_titulo_ya_abierto_se_vincula_en_vez_de_duplicar(): void
    {
        $this->todo();
        $existente = $this->item(['title' => 'Corregir acentos de la exportación']);
        $id = $this->alta()->json('id');
        $this->accion($id, 'propuesta', ['accion' => 'crear', 'titulo' => 'corregir acentos de la exportacion'])->assertOk();
        $antes = RoadmapItem::count();

        $this->aprobar($id)->assertOk()->assertJson(['item_id' => $existente->id, 'creada' => false]);

        $this->assertSame($antes, RoadmapItem::count());
    }

    public function test_vincular_bloquear_y_resolver_no_tocan_la_tarea_retenida(): void
    {
        $this->todo();
        $item = $this->item(['solo_humano' => true, 'excluir_pool_automatico' => true, 'estado_aprobacion' => 'requiere_irving']);
        $foto = $this->foto($item->id);
        $id = $this->alta()->json('id');

        $this->accion($id, 'propuesta', ['accion' => 'vincular', 'item_id' => $item->id])->assertOk();
        $this->aprobar($id)->assertOk();
        $this->accion($id, 'bloqueo', ['bloqueo' => true, 'motivo' => 'Frena el cierre mensual'])->assertOk();
        $this->assertTrue(DevctlFinding::find($id)->bloqueo);
        $this->accion($id, 'resolucion', ['evidencia_id' => $this->evidencia()->id, 'nota' => 'Verificado'])->assertOk();

        $this->assertSame($foto, $this->foto($item->id));
    }

    public function test_no_se_vincula_una_tarea_cancelada_y_el_rechazo_limpia_la_propuesta(): void
    {
        $this->todo();
        $id = $this->alta()->json('id');
        $cancelada = $this->item(['estado_aprobacion' => 'cancelado']);
        $this->accion($id, 'propuesta', ['accion' => 'vincular', 'item_id' => $cancelada->id])->assertStatus(422);

        $this->accion($id, 'propuesta', ['accion' => 'crear'])->assertOk();
        $this->accion($id, 'rechazo', ['motivo' => 'Falta detalle'], 'hallazgos', 'priorizacion')->assertOk();

        $this->assertNull(DevctlFinding::find($id)->propuesta_at);
        $this->aprobar($id)->assertStatus(422);
    }

    public function test_cerrar_la_tarea_no_cierra_la_deuda_ni_el_componente_sin_evidencia(): void
    {
        $this->todo();
        $deuda = $this->alta('deudas')->json('id');
        $item = $this->item();
        $this->accion($deuda, 'propuesta', ['accion' => 'vincular', 'item_id' => $item->id], 'deudas')->assertOk();
        $this->aprobar($deuda, 'deudas')->assertOk();
        DB::table('roadmap_items')->where('id', $item->id)
            ->update(['estado_aprobacion' => 'completado', 'status' => 'done', 'completed_at' => now()]);

        $this->assertSame('abierto', DevctlDebt::find($deuda)->estado);
        $this->assertSame('sin_informacion', $this->componente->refresh()->estado_desarrollo);

        $this->accion($deuda, 'resolucion', ['nota' => 'Ya quedó'], 'deudas')->assertStatus(422);
        $otro = DevctlComponent::create(['clave' => 'prueba:ajeno', 'nombre' => 'Ajeno', 'tipo' => 'modulo', 'origen' => 'manual']);
        $ajena = $this->evidencia(['component_id' => $otro->id]);
        $vencida = $this->evidencia(['fecha' => now()->subMonths(2)->toDateString(), 'vigente_hasta' => now()->subDay()->toDateString()]);
        foreach ([$ajena->id, $vencida->id] as $mala) {
            $this->accion($deuda, 'resolucion', ['evidencia_id' => $mala, 'nota' => 'Ya quedó'], 'deudas')->assertStatus(422);
        }
        $this->assertSame('abierto', DevctlDebt::find($deuda)->estado);

        $buena = $this->evidencia();
        $this->accion($deuda, 'resolucion', ['evidencia_id' => $buena->id, 'nota' => 'Verificado'], 'deudas')->assertOk();
        $this->assertSame(['resuelto', $buena->id], [DevctlDebt::find($deuda)->estado, DevctlDebt::find($deuda)->evidence_id]);
        $this->assertSame('sin_informacion', $this->componente->refresh()->estado_desarrollo);
    }

    public function test_rechaza_datos_sensibles_y_deja_las_solicitudes_en_el_historial(): void
    {
        $this->todo();
        $this->alta('hallazgos', ['detalle' => 'Escribir a persona@example.com'])
            ->assertStatus(422)->assertJsonValidationErrors('detalle');

        $this->postJson(self::BASE . "/evaluaciones/componentes/{$this->componente->id}/solicitud",
            ['tipo' => 'auditoria', 'motivo' => 'Antes de certificar'])->assertCreated();

        $this->assertSame('pendiente', $this->componente->refresh()->estado_auditoria);
        $this->assertSame(1, $this->componente->historial()->where('evento', 'solicitud')->count());
    }

    public function test_el_expediente_muestra_la_tarea_con_su_estado_actual(): void
    {
        $this->todo();
        $id = $this->alta()->json('id');
        $item = $this->item();
        $this->accion($id, 'propuesta', ['accion' => 'vincular', 'item_id' => $item->id])->assertOk();
        $this->aprobar($id)->assertOk();
        DB::table('roadmap_items')->where('id', $item->id)->update(['estado_aprobacion' => 'en_progreso']);

        $this->getJson(self::BASE . "/componentes/{$this->componente->id}/seguimiento")->assertOk()
            ->assertJsonPath('hallazgos.0.tarea.estado_aprobacion', 'en_progreso')
            ->assertJsonPath('totales.hallazgos', 1)->assertJsonPath('puede.priorizar', true);
    }
}
