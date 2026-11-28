<?php

namespace App\Modules\Addons\Roadmap\Services;

/**
 * #1806 (punto 5 de #1788) — FORMA ESTÁNDAR de repartir la clasificación del backlog.
 *
 * Con MÁS de `UMBRAL` items por clasificar se reparten entre las terminales libres: un GRUPO DE
 * MÓDULOS por terminal, sin traslapes (un módulo entero cae en un solo grupo). Determinista: el
 * mismo backlog da el mismo reparto, así dos terminales calculan lo mismo sin coordinarse.
 * Puro (sin BD): recibe filas [id, modulo] y devuelve el plan.
 */
class RepartoClasificacionService
{
    public const UMBRAL = 20;

    /**
     * @param  iterable<array{id:int,modulo:?string}>  $items
     * @return array{repartir:bool,total:int,grupos:array<int,array{modulos:string[],items:int[]}>}
     */
    public function plan(iterable $items, int $terminales, int $umbral = self::UMBRAL): array
    {
        $porModulo = [];
        $total = 0;
        foreach ($items as $it) {
            $mod = trim((string) ($it['modulo'] ?? '')) ?: '(sin módulo)';
            $porModulo[$mod][] = (int) $it['id'];
            $total++;
        }

        $n = max(1, min($terminales, count($porModulo) ?: 1));
        if ($total <= $umbral || $n === 1) {
            return ['repartir' => false, 'total' => $total, 'grupos' => [1 => [
                'modulos' => array_keys($porModulo), 'items' => array_merge([], ...array_values($porModulo)),
            ]]];
        }

        // Módulos grandes primero (desempate por nombre) → cada uno al grupo más ligero.
        uksort($porModulo, fn ($a, $b) => [count($porModulo[$b]), $a] <=> [count($porModulo[$a]), $b]);
        $grupos = array_fill(1, $n, ['modulos' => [], 'items' => []]);
        foreach ($porModulo as $mod => $ids) {
            $k = 1;
            foreach ($grupos as $i => $g) {
                if (count($g['items']) < count($grupos[$k]['items'])) {
                    $k = $i;
                }
            }
            $grupos[$k]['modulos'][] = $mod;
            $grupos[$k]['items'] = array_merge($grupos[$k]['items'], $ids);
        }

        return ['repartir' => true, 'total' => $total, 'grupos' => $grupos];
    }
}
