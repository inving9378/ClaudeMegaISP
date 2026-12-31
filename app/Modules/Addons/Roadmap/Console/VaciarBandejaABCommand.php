<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\FronteraDuraClassifier;
use App\Modules\Addons\Roadmap\Services\OpcionRecomendadaDevService;
use App\Modules\Addons\Roadmap\Services\TorreAutomationPolicy;
use App\Modules\Addons\Roadmap\Support\DependenciaItems;
use Illuminate\Console\Command;

/**
 * #4411 — La bandeja de Irving es solo para nivel C (y lo que cruce la frontera dura).
 *
 * Pasa por `requiere_irving` y saca los A/B solo-dev:
 *   · sin nivel  → se clasifica (B si no cruza la frontera; si la cruza se queda y se anota);
 *   · con preguntas abiertas → opción recomendada reversible (`OpcionRecomendadaDevService`);
 *   · sin preguntas → estado automático que dicte `TorreAutomationPolicy::estadoInicial`.
 * Lo retenido por una persona (manual / solo_humano / freno / fuera del pool), lo de nivel C, lo que
 * cruza la frontera dura y lo que cruza la frontera NO se toca. Lo que espera a OTRO item (#4436) pasa a espera silenciosa. Dry-run por defecto; el estado previo
 * queda en el log del item para revertir. Idempotente.
 */
class VaciarBandejaABCommand extends Command
{
    protected $signature = 'circuito:vaciar-bandeja-ab
        {--apply : escribe los cambios (sin esto solo muestra el plan)}
        {--limit=200 : tope de items a revisar}';

    protected $description = 'Saca de la bandeja de Irving los items A/B solo-dev (a la bandeja solo llegan los C) (#4411).';

    public const ACTOR = 'regla-bandeja-solo-c';

    public function handle(OpcionRecomendadaDevService $opciones, TorreAutomationPolicy $politica): int
    {
        $aplicar = (bool) $this->option('apply');
        $ids = RoadmapItem::where('estado_aprobacion', 'requiere_irving')
            ->whereNull('archivado_at')->where('status', '!=', 'done')
            ->orderBy('id')->limit((int) $this->option('limit'))->pluck('id');

        $antes = $ids->count();
        $sacados = ['A' => 0, 'B' => 0];
        $quedan = [];

        foreach ($ids as $id) {
            $item = RoadmapItem::find($id);
            $motivo = $this->evaluar($item, $opciones, $politica, $aplicar, $nivelUsado);
            if ($motivo === null) {
                $sacados[$nivelUsado] = ($sacados[$nivelUsado] ?? 0) + 1;
                $this->line(($aplicar ? '' : 'DRY ') . "→ SALE  #{$id} ({$nivelUsado})");
            } else {
                $quedan[$motivo][] = $id;
            }
        }

        $this->newLine();
        $this->info("Antes en bandeja: {$antes} · salen: " . array_sum($sacados)
            . " (A {$sacados['A']}, B {$sacados['B']}) · se quedan: " . ($antes - array_sum($sacados)));
        foreach ($quedan as $m => $l) {
            $this->line("  · {$m}: " . count($l) . ' → #' . implode(' #', $l));
        }
        if (! $aplicar) {
            $this->comment('DRY — nada escrito. Corre con --apply.');
        }

        return self::SUCCESS;
    }

    /** @return string|null null = sale de la bandeja; texto = por qué se queda. */
    private function evaluar(RoadmapItem $item, OpcionRecomendadaDevService $opciones, TorreAutomationPolicy $politica, bool $aplicar, &$nivelUsado): ?string
    {
        if ($item->retenidoPorPersona() !== null) {
            return 'retenido por una persona';
        }
        if (in_array((string) $item->automatizacion_override, ['manual'], true)) {
            return 'automatización manual';
        }
        if ($item->excluir_pool_automatico) {
            return 'fuera del pool automático';
        }
        if ($item->nivel_riesgo === 'C') {
            return 'nivel C (de Irving)';
        }
        $esperaOtro = str_starts_with((string) $item->motivo_espera, 'dependencia') || str_starts_with((string) $item->motivo_espera, 'prerrequisito');

        $texto = trim($item->title . ' ' . $item->description . ' ' . $item->prompt);
        $c = (new FronteraDuraClassifier())->clasificar([], $texto);
        if ($c['frontera']) {
            return 'frontera dura';
        }

        if ($esperaOtro) {
            return $this->esperaSilenciosa($item, $aplicar, $nivelUsado);
        }

        $nivel = $item->nivel_riesgo;
        if ($nivel === null) {
            $nivel = 'B'; // sin nivel: B (conservador, solo endurece); el clasificador de frontera ya pasó limpio
            if ($aplicar) {
                $item->forceFill(['nivel_riesgo' => 'B'])->save();
            }
        }
        $nivelUsado = $nivel;
        if (! in_array($nivel, ['A', 'B'], true)) {
            return 'nivel desconocido';
        }
        if (! $aplicar) {
            return $item->preguntasNormalizadas() !== [] && ! $this->todasConRecomendada($item) ? 'pregunta sin recomendada reversible' : null;
        }

        if ($item->preguntasNormalizadas() !== []) {
            $r = $opciones->intentar($item);
            if ($r['aplicado']) {
                return null;
            }
            if ($r['motivo'] !== 'nada_que_responder') {
                return 'opción recomendada: ' . $r['motivo'];
            }
        }

        $estado = $politica->estadoInicial($item, 'destrabe');
        if ($estado === 'requiere_irving') {
            return 'política de la Torre';
        }
        $previo = $item->estado_aprobacion;
        $log = $item->log ?: [];
        $log[] = ['ts' => now()->toIso8601String(), 'por' => self::ACTOR, 'decision' => 'sale_de_bandeja',
            'de' => $previo, 'estado' => $estado, 'nivel' => $nivel];
        $item->forceFill(['estado_aprobacion' => $estado, 'aprobado_por' => self::ACTOR,
            'revisado_at' => now(), 'log' => $log])->save();

        return null;
    }

    /**
     * #4436 (fase 2 de #4421) — el item solo espera a OTRO item: no es decisión de Irving. Se identifican
     * las dependencias abiertas (`depende_de` + los `#N` citados en `motivo_bloqueo`), se declaran en
     * `depende_de` (el despachador ya las respeta: «espera a #N»), se sube de prioridad la dependencia
     * y el item recupera su aprobación previa. Sin dependencia abierta identificable se queda en la bandeja.
     *
     * @return string|null null = sale; texto = por qué se queda
     */
    private function esperaSilenciosa(RoadmapItem $item, bool $aplicar, &$nivelUsado): ?string
    {
        if (! in_array($item->estado_previo_claim, ['aprobado_irving', 'aprobado_revisor', 'aprobado_claude'], true)) {
            return 'espera a otro item (sin aprobación previa conocida)';
        }
        $ids = DependenciaItems::ids($item->depende_de);
        preg_match_all('/#(\d{1,7})\b/', (string) $item->motivo_bloqueo, $m);
        $ids = array_values(array_unique(array_merge($ids, array_map('intval', $m[1] ?? []))));
        $ids = array_values(array_filter($ids, fn ($n) => $n !== (int) $item->id));
        $abiertas = $ids === [] ? collect() : RoadmapItem::whereIn('id', $ids)->where('estado_aprobacion', '!=', 'completado')->get();
        if ($abiertas->isEmpty()) {
            return 'espera a otro item (dependencia no identificable)';
        }
        $nivelUsado = $item->nivel_riesgo === 'A' ? 'A' : 'B';
        if (! $aplicar) {
            return null;
        }

        $depIds = $abiertas->pluck('id')->map(fn ($n) => (int) $n)->all();
        $subidas = [];
        foreach ($abiertas as $d) {
            if (! $d->urgente) {
                $d->urgente = true;
                $d->urgente_at = now();
                $d->urgente_by = self::ACTOR;
                $d->save();
                $subidas[] = (int) $d->id;
            }
        }
        $previo = $item->estado_aprobacion;
        $log = $item->log ?: [];
        $log[] = ['ts' => now()->toIso8601String(), 'por' => self::ACTOR, 'decision' => 'espera_silenciosa',
            'de' => $previo, 'estado' => $item->estado_previo_claim, 'depende_de' => $depIds, 'urgente_a' => $subidas,
            'motivo_espera_previo' => $item->motivo_espera];
        $item->forceFill([
            'depende_de' => array_values(array_unique(array_merge(DependenciaItems::ids($item->depende_de), $depIds))),
            'estado_aprobacion' => $item->estado_previo_claim, 'motivo_espera' => null, 'aprobado_por' => self::ACTOR,
            'revisado_at' => now(), 'log' => $log,
        ])->save();

        return null;
    }

    private function todasConRecomendada(RoadmapItem $item): bool
    {
        foreach ($item->preguntasNormalizadas() as $p) {
            if (! empty($p['opcion_elegida'])) {
                continue;
            }
            $ok = false;
            foreach ((array) ($p['opciones'] ?? []) as $o) {
                if (! empty($o['recomendada']) && ($o['reversible'] ?? null) !== false) {
                    $ok = true;
                }
            }
            if (! $ok) {
                return false;
            }
        }

        return true;
    }
}
