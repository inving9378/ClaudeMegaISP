<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisService;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use App\Modules\Addons\Roadmap\Services\TorreAutomationPolicy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\CreatesApplication;

/**
 * #2155 — lo que retiene una persona (freno humano, `solo_humano`, `manual`, exclusión del pool,
 * rótulo en el título) no lo aprueba, no lo suelta ni lo despacha ningún atajo.
 */
class AtajosRespetanRetencionHumanaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        config([
            'circuito.jarvis.enabled'             => true,
            'circuito.jarvis.consolidado.enabled' => false,
            'circuito.jarvis.automerge.enabled'   => false,
        ]);
        // El revisor encendido es lo que hace despachable a `aprobado_revisor` (se deshace al final).
        app(RoadmapCircuitoService::class)->setRevisorEnabled(true);
    }

    /** Item con el brief contestado: sin marcas de retención, el atajo «ya decidido» lo aprueba. */
    private function item(array $marcas = [], string $estado = 'requiere_irving'): RoadmapItem
    {
        $i = RoadmapItem::create([
            'title'             => $marcas['title'] ?? 'Item de ejemplo ' . uniqid(),
            'status'            => 'pending',
            'estado_aprobacion' => $estado,
            'nivel_riesgo'      => 'B',
        ]);
        unset($marcas['title']);

        // Directo, como quedan en la BD: `solo_humano` no es asignable en masa.
        $i->forceFill($marcas + [
            'estado_aprobacion' => $estado,
            'preguntas'         => [[
                'id'             => 'q1',
                'pregunta'       => '¿Cuál variante?',
                'opciones'       => [['texto' => 'La primera', 'recomendada' => true, 'reversible' => true]],
                'opcion_elegida' => RoadmapItem::claveOpcion('La primera'),
            ]],
        ])->saveQuietly();

        return $i->fresh();
    }

    private function destrabar(): void
    {
        Artisan::call('circuito:destrabar-bandeja', ['--apply' => true, '--limit' => 1000000]);
    }

    private function despachable(RoadmapItem $i): bool
    {
        return RoadmapItem::query()->whereKey($i->id)->despachable()->exists();
    }

    public static function marcas(): array
    {
        return [
            'freno humano'           => [['origen_bloqueo' => 'humano']],
            'solo_humano'            => [['solo_humano' => true]],
            'manual'                 => [['automatizacion_override' => 'manual']],
            'fuera del pool'         => [['excluir_pool_automatico' => true]],
            'sesión supervisada'     => [['requiere_sesion_supervisada' => true]],
            'rótulo SOLO HUMANO'     => [['title' => '[SOLO HUMANO · root] Item de ejemplo']],
            'rótulo root'            => [['title' => '[Dev · root] Item de ejemplo']],
        ];
    }

    public function test_control_sin_marcas_el_atajo_si_aprueba_y_se_despacha(): void
    {
        $i = $this->item();

        $this->destrabar();

        $this->assertSame('aprobado_revisor', $i->fresh()->estado_aprobacion);
        $this->assertSame('jarvis-ya-decidido', $i->fresh()->aprobado_por);
        $this->assertTrue($this->despachable($i));
    }

    /** @dataProvider marcas */
    public function test_el_destrabe_no_aprueba_ni_suelta_ni_despacha(array $marcas): void
    {
        $i     = $this->item($marcas);
        $antes = $i->only(['estado_aprobacion', 'aprobado_por', 'origen_bloqueo', 'solo_humano',
            'automatizacion_override', 'excluir_pool_automatico', 'requiere_sesion_supervisada']);

        $this->destrabar();

        $this->assertSame($antes, $i->fresh()->only(array_keys($antes)));
        $this->assertFalse($this->despachable($i));
    }

    /** @dataProvider marcas */
    public function test_ningun_carril_lo_aprueba_aunque_llegue_con_columnas_recortadas(array $marcas): void
    {
        $i      = $this->item($marcas);
        $jarvis = app(JarvisService::class);
        // Sin las columnas de retención por persona (la exclusión del pool no es una de ellas).
        $corto  = fn () => RoadmapItem::select(['id', 'title', 'estado_aprobacion', 'nivel_riesgo', 'preguntas', 'log',
            'excluir_pool_automatico'])->find($i->id);

        $this->assertFalse($jarvis->evaluarYaDecidido($corto())['aprobado']);
        $this->assertFalse($jarvis->clasificarMecanico($corto())['mecanico']);

        if (empty($marcas['excluir_pool_automatico'])) {
            $this->assertNotNull($corto()->retenidoPorPersona());
            $this->assertSame('requiere_irving',
                app(TorreAutomationPolicy::class)->estadoInicial($corto(), 'jarvis.ya_decidido'));
        }
    }

    /** @dataProvider marcas */
    public function test_ya_aprobado_y_retenido_no_se_despacha(array $marcas): void
    {
        // La sesión supervisada no cambia el reclamo (fuera del alcance de #2155).
        if (! empty($marcas['requiere_sesion_supervisada'])) {
            $this->markTestSkipped('`requiere_sesion_supervisada` no filtra el reclamo.');
        }
        $i = $this->item($marcas, 'aprobado_irving');
        // El rótulo marca `solo_humano` al guardar el título; `item()` ya pasó por ese guardado.

        $this->assertFalse($this->despachable($i));
        $this->assertNotNull($i->motivoNoDespachable(false));
    }

    public function test_el_rotulo_marca_solo_humano_y_queda_en_el_log(): void
    {
        $i = $this->item([], 'aprobado_irving');
        $this->assertTrue($this->despachable($i));

        $i->title = '[SOLO HUMANO] Item de ejemplo';
        $i->save();

        $this->assertTrue((bool) $i->fresh()->solo_humano);
        $this->assertFalse($this->despachable($i));
        $this->assertNotEmpty(collect($i->fresh()->log)->filter(fn ($e) => isset($e['flags']['solo_humano'])));
    }

    public function test_la_palabra_suelta_no_es_rotulo(): void
    {
        foreach (['Candado solo_humano F2', 'Revisar el item marcado SOLO HUMANO (root)', '[root cause] Ajuste', '[RESPUESTA] Ajuste'] as $t) {
            $this->assertFalse(RoadmapItem::tituloPideSoloHumano($t), $t);
        }
    }

    public function test_el_atajo_no_borra_el_bloqueo_por_bucle(): void
    {
        $i = $this->item(['bloqueado_por_bucle' => true]);

        app(JarvisService::class)->aprobarYaDecidido($i);

        $this->assertTrue((bool) $i->fresh()->bloqueado_por_bucle);
    }
}
