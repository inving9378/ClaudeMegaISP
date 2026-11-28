<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\DevctlDependency;
use App\Modules\Addons\Roadmap\Models\DevctlFreeze;
use App\Modules\Addons\Roadmap\Models\DevctlPlanStage;
use App\Modules\Addons\Roadmap\Models\DevctlPriorityConfig;
use App\Modules\Addons\Roadmap\Models\DevctlPriorityScore;
use App\Modules\Addons\Roadmap\Services\Control\PlanMaestro;
use App\Modules\Addons\Roadmap\Services\Control\PrioridadComponentes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2206 — API de prioridades y plan maestro, dentro de una transacción que se deshace.
 * Requiere las migraciones devctl_* aplicadas en la base de pruebas.
 */
class ControlPlanTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/roadmap/control';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('roadmap_control.habilitado', true);
        // Las tablas append-only se vacían por consulta directa: todo se deshace al terminar.
        DB::table('devctl_freezes')->delete();
        DB::table('devctl_priority_scores')->delete();
        DB::table('devctl_dependencies')->delete();
        DB::table('devctl_certifications')->delete();
        DB::table('devctl_assessment_evidences')->delete();
        DB::table('devctl_assessments')->delete();
        DB::table('devctl_evidences')->delete();
        DB::table('devctl_component_items')->delete();
        DB::table('devctl_component_history')->delete();
        DB::table('devctl_components')->update(['padre_id' => null]);
        DB::table('devctl_components')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['view', 'priorizar', 'configurar'] as $p) {
            Permission::firstOrCreate(['name' => "roadmap.control.{$p}", 'guard_name' => 'web']);
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(string ...$permisos): User
    {
        $sufijo = uniqid();
        $u = User::forceCreate([
            'name' => 'Prueba', 'login_user' => "devplan_{$sufijo}", 'email' => "devplan_{$sufijo}@example.test",
            'password' => 'x',
        ]);
        foreach ($permisos as $p) {
            $u->givePermissionTo("roadmap.control.{$p}");
        }

        return $u;
    }

    private function componente(string $clave, array $extra = []): DevctlComponent
    {
        return DevctlComponent::create($extra + [
            'clave' => $clave, 'nombre' => ucfirst($clave), 'tipo' => 'modulo', 'origen' => 'carpeta',
            'ruta' => "app/Modules/Addons/{$clave}", 'clasificacion' => 'confirmado',
        ])->refresh();
    }

    private function calificacion(array $extra = []): array
    {
        return $extra + [
            'factores' => ['impacto_economico' => ['nivel' => 'alto', 'justificacion' => 'Sostiene el cobro']],
            'motivo'   => 'Revisión del plan',
        ];
    }

    private function etapa(string $clave): DevctlPlanStage
    {
        return DevctlPlanStage::query()->where('clave', $clave)->sole();
    }

    public function test_leer_exige_vista_y_cada_escritura_su_permiso(): void
    {
        $c = $this->componente('alfa');
        $etapa = $this->etapa('core');
        $calificar = self::BASE . "/priorizacion/componentes/{$c->id}";

        $this->actingAs($this->usuario());
        $this->getJson(self::BASE . '/plan')->assertForbidden();
        $this->getJson(self::BASE . "/componentes/{$c->id}/prioridad")->assertForbidden();

        $this->actingAs($this->usuario('view'));
        $this->getJson(self::BASE . '/plan')->assertOk()->assertJsonPath('puede.priorizar', false);
        $this->postJson($calificar, $this->calificacion())->assertForbidden();
        $this->postJson("{$calificar}/etapa", ['etapa_id' => $etapa->id])->assertForbidden();
        $this->postJson(self::BASE . "/priorizacion/etapas/{$etapa->id}", ['orden' => 2, 'motivo' => 'Cambio'])->assertForbidden();

        $this->actingAs($this->usuario('view', 'priorizar'));
        $this->postJson(self::BASE . '/priorizacion/configuracion', [])->assertForbidden();
        $this->assertSame(0, DevctlPriorityScore::query()->count());
    }

    public function test_apagada_en_la_instancia_responde_404(): void
    {
        config()->set('roadmap_control.habilitado', false);
        $this->actingAs($this->usuario('view'));

        $this->getJson(self::BASE . '/plan')->assertNotFound();
    }

    public function test_sin_calificar_se_declara_y_no_se_inventa(): void
    {
        $c = $this->componente('alfa');
        $this->actingAs($this->usuario('view'));

        $this->getJson(self::BASE . '/plan')->assertOk()
            ->assertJsonPath('componentes.0.nivel', null)
            ->assertJsonPath('componentes.0.puntaje', null)
            ->assertJsonPath('componentes.0.desbloquea', null)
            ->assertJsonPath('componentes.0.situacion', 'sin_dependencias')
            ->assertJsonPath('siguiente.accion', 'calificar_prioridad')
            ->assertJsonPath('siguiente.componente.id', $c->id);
    }

    public function test_el_ajuste_sin_motivo_se_rechaza_y_los_textos_se_filtran(): void
    {
        $c = $this->componente('alfa');
        $url = self::BASE . "/priorizacion/componentes/{$c->id}";
        $this->actingAs($this->usuario('view', 'priorizar'));

        $this->postJson($url, ['ajuste_nivel' => 'P0'])->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->postJson($url, ['ajuste_nivel' => 'P0', 'motivo' => ''])->assertUnprocessable();
        $this->postJson($url, $this->calificacion(['factores' => ['dependencias' => ['nivel' => 'alto', 'justificacion' => 'A mano']]]))
            ->assertUnprocessable()->assertJsonValidationErrors('factores');
        $this->postJson($url, $this->calificacion(['factores' => ['urgencia' => ['nivel' => 'alto']]]))->assertUnprocessable();
        $this->postJson($url, $this->calificacion(['motivo' => 'Avisar a persona@example.test']))
            ->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->assertSame(0, DevctlPriorityScore::query()->count());
    }

    public function test_calificar_deja_historial_explicado_y_no_toca_los_items(): void
    {
        $c = $this->componente('alfa');
        $url = self::BASE . "/priorizacion/componentes/{$c->id}";
        $antes = DB::table('roadmap_items')->selectRaw('count(*) as n, max(updated_at) as u')->first();
        $this->actingAs($this->usuario('view', 'priorizar'));

        $this->postJson($url, $this->calificacion())->assertCreated()
            ->assertJsonPath('calculo.puntaje', 15)
            ->assertJsonPath('calculo.nivel', 'P4');
        $this->postJson($url, $this->calificacion([
            'escalamientos' => ['seguridad' => 'Acceso sin control'], 'ajuste_nivel' => 'P3', 'esfuerzo' => 'xl',
            'motivo'        => 'Se detectó un hueco',
        ]))->assertCreated()
            ->assertJsonPath('calculo.nivel', 'P0')
            ->assertJsonPath('calculo.origen_nivel', 'escalamiento')
            ->assertJsonPath('calculo.ajuste.aplicado', false);

        $this->getJson(self::BASE . "/componentes/{$c->id}/prioridad")->assertOk()
            ->assertJsonCount(2, 'historial')
            ->assertJsonPath('historial.0.motivo', 'Se detectó un hueco')
            ->assertJsonPath('historial.1.nivel', 'P4')
            ->assertJsonPath('declarado.esfuerzo', 'xl')
            ->assertJsonPath('calculo.nivel', 'P0');
        $this->assertSame(2, DevctlComponentHistory::query()->where('component_id', $c->id)->where('evento', 'prioridad')->count());
        $this->assertEquals($antes, DB::table('roadmap_items')->selectRaw('count(*) as n, max(updated_at) as u')->first());
    }

    public function test_el_area_se_sugiere_hasta_que_una_persona_la_confirma(): void
    {
        $c = $this->componente('core-clientes', ['nombre' => 'Clientes']);
        $etapa = $this->etapa('clientes-ventas');
        $url = self::BASE . "/priorizacion/componentes/{$c->id}/etapa";
        $this->actingAs($this->usuario('view', 'priorizar'));

        $this->getJson(self::BASE . '/plan')
            ->assertJsonPath('componentes.0.etapa_id', null)
            ->assertJsonPath('componentes.0.etapa_sugerida_id', $etapa->id);
        $this->postJson($url, [])->assertUnprocessable();
        $this->postJson($url, ['etapa_id' => $etapa->id])->assertOk()->assertJsonPath('cambio', true);
        $this->postJson($url, ['etapa_id' => $etapa->id])->assertOk()->assertJsonPath('cambio', false);

        $r = $this->getJson(self::BASE . '/plan')
            ->assertJsonPath('componentes.0.etapa_id', $etapa->id)
            ->assertJsonPath('componentes.0.etapa_sugerida_id', null);
        $fila = collect($r->json('etapas'))->firstWhere('id', $etapa->id);
        $this->assertSame(1, $fila['componentes']);
        $this->assertSame(1, $fila['sin_prioridad']);
        $this->assertNotContains('core-clientes', $fila['fuera_del_inventario']);
        $this->assertContains('core-crm', $fila['fuera_del_inventario']);
    }

    public function test_congelar_exige_motivo_avisa_y_no_frena_una_correccion_critica(): void
    {
        $c = $this->componente('alfa');
        $etapa = $this->etapa('comercial');
        $url = self::BASE . "/priorizacion/etapas/{$etapa->id}";
        $this->actingAs($this->usuario('view', 'priorizar'));
        $this->postJson(self::BASE . "/priorizacion/componentes/{$c->id}/etapa", ['etapa_id' => $etapa->id])->assertOk();
        $this->postJson(self::BASE . "/priorizacion/componentes/{$c->id}", $this->calificacion())->assertCreated();

        $this->postJson($url, ['congelada' => true, 'motivo' => 'Se pausa'])
            ->assertUnprocessable()->assertJsonValidationErrors('motivo_congelamiento');
        $this->postJson($url, ['condiciones_avance' => 'Cierre del área anterior'])
            ->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->postJson($url, [
            'congelada' => true, 'motivo_congelamiento' => 'Esperar al núcleo', 'motivo' => 'Se pausa',
            'condiciones_avance' => 'Cierre del área anterior',
        ])->assertOk()->assertJsonPath('cambio', true);

        $r = $this->getJson(self::BASE . '/plan')
            ->assertJsonPath('componentes.0.congelada', true)
            ->assertJsonPath('siguiente.accion', 'sin_pendientes');
        $fila = collect($r->json('etapas'))->firstWhere('id', $etapa->id);
        $this->assertSame('Cierre del área anterior', $fila['condiciones_avance']);
        $this->assertSame('Se pausa', $fila['historial'][0]['motivo']);

        $this->postJson(self::BASE . "/priorizacion/componentes/{$c->id}", $this->calificacion([
            'escalamientos' => ['facturacion' => 'Cobra de más'],
        ]))->assertCreated();
        $this->getJson(self::BASE . '/plan')->assertJsonPath('siguiente.componente.id', $c->id);

        $this->postJson($url, ['congelada' => false, 'motivo' => 'Se reanuda'])->assertOk();
        $this->assertNull($etapa->refresh()->motivo_congelamiento);
        $this->assertCount(2, $etapa->historial);
    }

    public function test_un_congelamiento_por_componente_tambien_se_respeta_hasta_que_se_levanta(): void
    {
        $c = $this->componente('alfa');
        $this->actingAs($this->usuario('view', 'priorizar'));
        $this->postJson(self::BASE . "/priorizacion/componentes/{$c->id}", $this->calificacion())->assertCreated();
        $freeze = DevctlFreeze::create([
            'clase' => 'congelamiento', 'component_id' => $c->id, 'motivo' => 'Esperar al núcleo',
            'aprobada_por_id' => auth()->id(), 'aprobada_por_login' => auth()->user()->login_user,
        ]);

        $this->getJson(self::BASE . '/plan')->assertOk()
            ->assertJsonPath('componentes.0.congelada', true)
            ->assertJsonPath('siguiente.componente', null);

        $freeze->update(['levantada_at' => now()]);
        $this->getJson(self::BASE . '/plan')->assertOk()
            ->assertJsonPath('componentes.0.congelada', false)
            ->assertJsonPath('siguiente.componente.id', $c->id);
    }

    public function test_la_siguiente_accion_va_a_la_raiz_del_bloqueo_sin_ejecutar_nada(): void
    {
        [$a, $b] = [$this->componente('alfa'), $this->componente('beta')];
        DevctlDependency::create([
            'component_id' => $a->id, 'depende_de_id' => $b->id, 'tipo' => 'funcional', 'exigencia' => 'obligatoria',
            'estado' => 'confirmada', 'situacion' => 'pendiente', 'confianza' => 'alta',
            'evidencia' => 'Acordado', 'origen' => 'persona',
        ]);
        $this->actingAs($this->usuario('view', 'priorizar'));
        $this->postJson(self::BASE . "/priorizacion/componentes/{$a->id}", $this->calificacion([
            'ajuste_nivel' => 'P1',
        ]))->assertCreated();
        $filas = DB::table('devctl_component_history')->count();

        $this->getJson(self::BASE . '/plan')->assertOk()
            ->assertJsonPath('siguiente.accion', 'destrabar')
            ->assertJsonPath('siguiente.componente.id', $b->id)
            ->assertJsonPath('siguiente.para.id', $a->id);
        $this->assertSame($filas, DB::table('devctl_component_history')->count());
    }

    public function test_cambiar_pesos_crea_version_nueva_y_recalcula(): void
    {
        $c = $this->componente('alfa');
        $this->actingAs($this->usuario('view', 'priorizar', 'configurar'));
        $this->postJson(self::BASE . "/priorizacion/componentes/{$c->id}", $this->calificacion())->assertCreated();
        $v = (int) DevctlPriorityConfig::query()->max('version');
        $base = DevctlPriorityConfig::vigente()->only(['pesos', 'umbrales', 'escalamientos', 'tope_desbloqueos']);
        $nueva = ['notas' => 'Más peso económico'] + $base;
        $nueva['pesos']['impacto_economico'] = 40;

        $this->postJson(self::BASE . '/priorizacion/configuracion', $nueva)
            ->assertUnprocessable()->assertJsonValidationErrors('pesos');
        $nueva['pesos']['dependencias'] = 0;
        $this->postJson(self::BASE . '/priorizacion/configuracion', $nueva)
            ->assertCreated()->assertJsonPath('version', $v + 1);

        $this->getJson(self::BASE . '/plan')->assertJsonPath('componentes.0.puntaje', 30);
        // Lo registrado conserva el cálculo con la versión de entonces.
        $this->assertSame($v, DevctlPriorityScore::query()->sole()->resultado['config_version']);
    }

    public function test_el_numero_de_consultas_no_crece_con_los_componentes(): void
    {
        $plan = app(PlanMaestro::class);
        $prioridades = app(PrioridadComponentes::class);
        $userId = $this->usuario()->id;
        $contar = function () use ($plan) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $plan->panorama();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $prioridades->registrar($this->componente('c0'), $this->calificacion(), $userId);
        $conUno = $contar();
        foreach (range(1, 6) as $i) {
            $prioridades->registrar($this->componente("c{$i}"), $this->calificacion(), $userId);
        }

        $this->assertSame($conUno, $contar());
        $this->assertLessThanOrEqual(10, $conUno);
    }
}
