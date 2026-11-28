<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

/**
 * #2206 — qué conviene hacer ahora, y por qué. PURO: solo recomienda; no ejecuta ni cambia nada.
 *
 * Aristas: ['de' => depende, 'a' => necesita, 'exigencia', 'estado', 'situacion']. Solo cuentan las
 * confirmadas que frenan; «pendiente» bloquea y «sin_informacion» se declara sin determinar.
 */
class SiguienteAccion
{
    /**
     * Cuántos componentes esperan (directa o indirectamente) a cada uno.
     * null = no se sabe (ninguna dependencia confirmada lo menciona, o la situación es desconocida).
     *
     * @return array<int, ?int> solo los componentes que aparecen en alguna dependencia confirmada
     */
    public function desbloqueos(array $aristas): array
    {
        $esperan = [];
        $mencionados = [];
        $dudosos = [];
        foreach ($aristas as $e) {
            if ($e['estado'] !== 'confirmada') {
                continue;
            }
            $mencionados[$e['de']] = $mencionados[$e['a']] = true;
            if (! in_array($e['exigencia'], ['obligatoria', 'bloqueante', 'sin_informacion'], true)) {
                continue;
            }
            if ($e['exigencia'] === 'sin_informacion' || $e['situacion'] === 'sin_informacion') {
                if ($e['situacion'] !== 'resuelta') {
                    $dudosos[$e['a']] = true;
                }
            } elseif ($e['situacion'] === 'pendiente') {
                $esperan[$e['a']][$e['de']] = $e['de'];
            }
        }

        $salida = [];
        foreach (array_keys($mencionados) as $id) {
            $total = count($this->alcanzables($esperan, $id));
            $salida[$id] = $total === 0 && isset($dudosos[$id]) ? null : $total;
        }

        return $salida;
    }

    /** @return array<int, string> bloqueado | sin_determinar | libre (los ausentes: sin dependencias registradas) */
    public function situaciones(array $aristas): array
    {
        $salida = [];
        foreach ($aristas as $e) {
            if ($e['estado'] !== 'confirmada') {
                continue;
            }
            $salida[$e['de']] ??= 'libre';
            $salida[$e['a']] ??= 'libre';
            if ($e['situacion'] === 'resuelta' || in_array($e['exigencia'], ['opcional', 'recomendada'], true)) {
                continue;
            }
            if ($e['situacion'] === 'pendiente' && $e['exigencia'] !== 'sin_informacion') {
                $salida[$e['de']] = 'bloqueado';
            } elseif ($salida[$e['de']] === 'libre') {
                $salida[$e['de']] = 'sin_determinar';
            }
        }

        return $salida;
    }

    /** Orden de «qué terminar primero»: prioridad, puntaje, lo que desbloquea, área y nombre. */
    public function ordenar(array $componentes): array
    {
        usort($componentes, fn ($x, $y) => [
            $x['nivel'] ?? 'P9', -($x['puntaje'] ?? -1), -($x['desbloquea'] ?? -1), $x['orden_etapa'] ?? PHP_INT_MAX, $x['nombre'],
        ] <=> [
            $y['nivel'] ?? 'P9', -($y['puntaje'] ?? -1), -($y['desbloquea'] ?? -1), $y['orden_etapa'] ?? PHP_INT_MAX, $y['nombre'],
        ]);

        return $componentes;
    }

    /**
     * @param array $componentes id, nombre, clasificacion, nivel, puntaje, desbloquea, orden_etapa,
     *                           congelada, escalado, items_abiertos (ids), evaluado, certificado
     * @return array{accion: string, componente: ?array, para: ?array, motivos: string[], alternativas: array}
     */
    public function elegir(array $componentes, array $aristas): array
    {
        if ($componentes === []) {
            return $this->salida('descubrir_inventario', null, ['No hay componentes en el inventario.']);
        }
        $porId = array_column($componentes, null, 'id');
        $ordenados = $this->ordenar($componentes);
        $priorizados = array_filter($ordenados, fn ($c) => $c['nivel'] !== null);

        if ($priorizados === []) {
            return $this->salida('calificar_prioridad', $ordenados[0], [
                'Ningún componente tiene prioridad: sin factores calificados no se puede decir qué va primero.',
                'Se propone empezar por el que más desbloquea (o, sin ese dato, el primero de la lista).',
            ]);
        }

        $bloquean = [];
        foreach ($aristas as $e) {
            if ($e['estado'] === 'confirmada' && $e['situacion'] === 'pendiente'
                && in_array($e['exigencia'], ['obligatoria', 'bloqueante'], true)) {
                $bloquean[$e['de']][$e['a']] = $e['a'];
            }
        }

        $opciones = [];
        $omitidos = 0;
        foreach ($priorizados as $c) {
            // Congelar no impide una corrección crítica (escalamiento).
            if ($c['congelada'] && ! $c['escalado']) {
                $omitidos++;
                continue;
            }
            $accion = $this->accionDe($c, $porId, $bloquean);
            if ($accion !== null && ! isset($opciones[$accion['clave']])) {
                $opciones[$accion['clave']] = $accion;
            }
            if (count($opciones) === 4) {
                break;
            }
        }

        if ($opciones === []) {
            return $this->salida('sin_pendientes', null, [
                $omitidos > 0
                    ? "Lo priorizado que queda está en áreas congeladas ({$omitidos})."
                    : 'Lo priorizado está certificado y sin items abiertos vinculados.',
            ]);
        }

        $opciones = array_values($opciones);
        $primera = array_shift($opciones);
        if ($omitidos > 0) {
            $primera['motivos'][] = "Se omitieron {$omitidos} componente(s) de áreas congeladas.";
        }
        unset($primera['clave']);

        return $primera + ['alternativas' => array_map(function ($o) {
            unset($o['clave']);

            return $o;
        }, $opciones)];
    }

    private function accionDe(array $c, array $porId, array $bloquean): ?array
    {
        $motivos = ["{$c['nombre']} tiene prioridad {$c['nivel']}"
            . ($c['puntaje'] === null ? '.' : " (puntaje {$c['puntaje']}).")];

        if (! empty($bloquean[$c['id']])) {
            $cadena = $this->alcanzables($bloquean, $c['id']);
            // Raíz = algo de la cadena que ya no espera a nadie.
            $raices = array_values(array_filter(
                array_map(fn ($id) => $porId[$id] ?? null, $cadena),
                fn ($r) => $r !== null && empty($bloquean[$r['id']])
            ));
            if ($raices === []) {
                return $this->opcion('revisar_bloqueo', $c, null, array_merge($motivos, [
                    'Está bloqueado y la cadena forma un ciclo o apunta a componentes fuera del plan: hay que revisar sus dependencias.',
                ]));
            }
            $raiz = $this->ordenar($raices)[0];

            return $this->opcion('destrabar', $raiz, $c, array_merge($motivos, [
                "Está bloqueado; lo que se puede avanzar de su cadena es {$raiz['nombre']}.",
            ]));
        }
        if ($c['clasificacion'] === 'candidato') {
            return $this->opcion('revisar_clasificacion', $c, null, array_merge($motivos, [
                'Sigue como candidato: una persona debe decidir si entra al inventario oficial.',
            ]));
        }
        if ($c['items_abiertos'] !== []) {
            return $this->opcion('avanzar_items', $c, null, array_merge($motivos, [
                'Tiene items abiertos vinculados: #' . implode(', #', array_slice($c['items_abiertos'], 0, 5)) . '.',
            ]));
        }
        if (! $c['evaluado']) {
            return $this->opcion('evaluar', $c, null, array_merge($motivos, [
                'No tiene ninguna evaluación: no hay nada demostrado.',
            ]));
        }
        if (! $c['certificado']) {
            return $this->opcion('completar_certificacion', $c, null, array_merge($motivos, [
                'Está evaluado pero ninguna versión está certificada.',
            ]));
        }

        return null;
    }

    private function opcion(string $accion, array $c, ?array $para, array $motivos): array
    {
        return [
            'clave' => "{$accion}:{$c['id']}", 'accion' => $accion,
            'componente' => ['id' => $c['id'], 'nombre' => $c['nombre'], 'nivel' => $c['nivel']],
            'para' => $para === null ? null : ['id' => $para['id'], 'nombre' => $para['nombre'], 'nivel' => $para['nivel']],
            'motivos' => $motivos,
        ];
    }

    private function salida(string $accion, ?array $c, array $motivos): array
    {
        $o = $c === null
            ? ['accion' => $accion, 'componente' => null, 'para' => null, 'motivos' => $motivos]
            : $this->opcion($accion, $c, null, $motivos);
        unset($o['clave']);

        return $o + ['alternativas' => []];
    }

    /** Todo lo alcanzable desde un nodo, sin contarlo. Iterativo: un ciclo no lo cuelga. */
    private function alcanzables(array $ady, int $desde): array
    {
        $vistos = [$desde => true];
        $cola = [$desde];
        $salida = [];
        while ($cola) {
            foreach ($ady[array_pop($cola)] ?? [] as $v) {
                if (! isset($vistos[$v])) {
                    $vistos[$v] = true;
                    $cola[] = $v;
                    $salida[] = $v;
                }
            }
        }

        return $salida;
    }
}
