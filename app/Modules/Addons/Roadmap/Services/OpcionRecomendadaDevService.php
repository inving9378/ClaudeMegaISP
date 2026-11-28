<?php

namespace App\Modules\Addons\Roadmap\Services;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;

/**
 * #1820 (fase de #1796) — bandeja requiere_irving: si el item es dev-only y NO toca la frontera dura,
 * se toma la opción recomendada de cada pregunta, se registra en el log (actor «regla-opcion-recomendada»)
 * y el item vuelve al pool. Interruptor apagado = comportamiento anterior (no hace nada).
 * Frontera dura (o sin recomendada en alguna pregunta) = no toca nada: sigue con Irving.
 */
class OpcionRecomendadaDevService
{
    public const ACTOR = 'regla-opcion-recomendada';

    /** Categorías del des-trabador que NUNCA se destraban por esta vía. */
    private const CATEGORIAS_DURAS = ['dinero', 'seguridad', 'prod'];

    /** @return array{aplicado:bool,motivo:string,respuestas:array<string,string>} */
    public function intentar(RoadmapItem $item, ?string $categoria = null): array
    {
        $no = fn (string $m) => ['aplicado' => false, 'motivo' => $m, 'respuestas' => []];

        if (! app(RoadmapCircuitoService::class)->opcionRecomendadaDev()) {
            return $no('interruptor_apagado');
        }
        if (in_array($categoria, self::CATEGORIAS_DURAS, true)) {
            return $no("categoria_dura:{$categoria}");
        }

        $preguntas = $item->preguntasNormalizadas();
        if ($preguntas === []) {
            return $no('sin_preguntas');
        }

        $textoPreg = '';
        $respuestas = [];
        foreach ($preguntas as $p) {
            $textoPreg .= ' ' . ($p['pregunta'] ?? '');
            foreach ((array) ($p['opciones'] ?? []) as $o) {
                $textoPreg .= ' ' . ($o['texto'] ?? '');
            }
            if (! empty($p['opcion_elegida'])) {
                continue; // ya respondida (por Irving): se respeta
            }
            $rec = null;
            foreach ((array) ($p['opciones'] ?? []) as $o) {
                if (! empty($o['recomendada'])) {
                    $rec = $o;
                    break;
                }
            }
            if ($rec === null || ($rec['reversible'] ?? null) === false) {
                return $no("sin_recomendada_reversible:{$p['id']}");
            }
            $respuestas[(string) $p['id']] = (string) $rec['clave'];
        }
        if ($respuestas === []) {
            return $no('nada_que_responder');
        }

        $c = (new FronteraDuraClassifier())->clasificar([], trim($item->title . ' ' . $item->description . ' ' . $textoPreg));
        if ($c['frontera']) {
            return $no('frontera_dura: ' . implode('; ', $c['motivos']));
        }

        $estado = app(TorreAutomationPolicy::class)->estadoInicial($item, 'destrabe');
        if ($estado === 'requiere_irving') {
            return $no('politica_torre');
        }

        foreach ($respuestas as $pid => $clave) {
            $item->responderPregunta($pid, $clave);
        }
        $item->estado_aprobacion = $estado;
        $item->aprobado_por = 'regla permanente de Irving: opción recomendada (dev-only)';
        $item->revisado_at = now();
        $log = $item->log ?: [];
        $log[] = [
            'ts' => now()->toIso8601String(), 'por' => self::ACTOR, 'decision' => 'opcion_recomendada_dev',
            'estado' => $estado, 'respuestas' => $respuestas,
        ];
        $item->log = $log;
        $item->save();

        return ['aplicado' => true, 'motivo' => 'ok', 'respuestas' => $respuestas];
    }
}
