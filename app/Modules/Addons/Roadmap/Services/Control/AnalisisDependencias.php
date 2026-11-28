<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

/**
 * #2205 — análisis PURO del grafo de dependencias entre componentes (sin base ni framework).
 *
 * Cada arista es ['de' => id que depende, 'a' => id que necesita, 'exigencia', 'estado', 'situacion'].
 * Las descartadas nunca cuentan; las «por_confirmar» solo si se piden (resultado hipotético).
 *
 *  - ciclo: grupo de componentes que se necesitan entre sí (componentes fuertemente conexos, calculados
 *    sin recursión: un ciclo largo no puede colgar ni desbordar el cálculo);
 *  - frena: exigencia obligatoria o bloqueante. Bloqueo = frena y está pendiente; si no se sabe su
 *    situación sale aparte como «sin determinar», nunca como bloqueo ni como libre;
 *  - alto impacto: de él dependen (directa o indirectamente, por aristas que frenan) al menos N;
 *  - punto único de fallo: al menos N lo necesitan directamente, sin alternativa registrada;
 *  - oleadas: orden por niveles de lo no resuelto; lo de una misma oleada puede ir en paralelo;
 *  - ruta crítica temporal: no se calcula, no hay estimaciones confiables registradas.
 */
class AnalisisDependencias
{
    private const FRENAN = ['obligatoria', 'bloqueante'];

    public function __construct(private int $minImpacto = 3, private int $minPuntoUnico = 2)
    {
    }

    public function analizar(array $aristas, bool $incluirPorConfirmar = false): array
    {
        $consideradas = array_values(array_filter($aristas, fn ($e) => $e['estado'] === 'confirmada'
            || ($incluirPorConfirmar && $e['estado'] === 'por_confirmar')));

        $frenan = array_values(array_filter($consideradas, fn ($e) => in_array($e['exigencia'], self::FRENAN, true)));
        $bloquean = array_values(array_filter($frenan, fn ($e) => $e['situacion'] === 'pendiente'));
        $sinResolver = array_values(array_filter($frenan, fn ($e) => $e['situacion'] !== 'resuelta'));

        $todo = $this->adyacencia($consideradas);

        $ciclos = [];
        foreach ($this->grupos($todo) as $grupo) {
            if ($this->esCiclo($grupo, $todo)) {
                sort($grupo);
                $ciclos[] = $grupo;
            }
        }
        sort($ciclos);

        return [
            'ciclos'                => $ciclos,
            'bloqueos'              => $this->bloqueos($bloquean),
            'sin_determinar'        => $this->pares(array_filter($frenan, fn ($e) => $e['situacion'] === 'sin_informacion')),
            'alto_impacto'          => $this->altoImpacto($frenan),
            'puntos_unicos'         => $this->puntosUnicos($frenan),
            'oleadas'               => $this->oleadas($sinResolver),
            // Posición de cada componente en el dibujo: 0 = no necesita a ningún otro.
            'capas'                 => $this->niveles($todo)['nivel'],
            'ruta_critica'          => [
                'disponible' => false,
                'motivo'     => 'No hay estimaciones de duración confiables registradas: solo se muestra la cadena de bloqueos.',
            ],
            'aristas_consideradas'  => count($consideradas),
            'incluye_por_confirmar' => $incluirPorConfirmar,
        ];
    }

    /** @return array{aristas: array, cadenas: array, causas: array} */
    private function bloqueos(array $aristas): array
    {
        $ady = $this->adyacencia($aristas);
        ['grupos' => $grupos, 'grupoDe' => $de, 'hijos' => $hijos, 'nivelGrupo' => $nivel] = $this->niveles($ady);

        $conPadre = [];
        foreach ($hijos as $g => $lista) {
            foreach ($lista as $h) {
                $conPadre[$h] = true;
            }
        }

        // Una cadena (la más larga) por cada componente bloqueado del que no cuelga otro.
        $cadenas = [];
        foreach ($grupos as $g => $miembros) {
            if (isset($conPadre[$g]) || (empty($hijos[$g]) && ! $this->esCiclo($miembros, $ady))) {
                continue;
            }
            $cadena = [];
            for ($actual = $g; $actual !== null;) {
                $paso = $grupos[$actual];
                sort($paso);
                $cadena[] = $paso;
                $siguiente = null;
                foreach ($hijos[$actual] ?? [] as $h) {
                    if ($siguiente === null || $nivel[$h] > $nivel[$siguiente]) {
                        $siguiente = $h;
                    }
                }
                $actual = $siguiente;
            }
            $cadenas[] = $cadena;
        }
        usort($cadenas, fn ($x, $y) => [count($y), $x[0]] <=> [count($x), $y[0]]);

        // Causa raíz: grupo que bloquea a otros (o a sí mismo en ciclo) y no espera a nadie fuera de él.
        $inverso = $this->invertir($ady);
        $causas = [];
        foreach ($grupos as $g => $miembros) {
            if (! empty($hijos[$g]) || (! isset($conPadre[$g]) && ! $this->esCiclo($miembros, $ady))) {
                continue;
            }
            $afectados = $this->alcanzables($inverso, $miembros);
            sort($miembros);
            $causas[] = ['componentes' => $miembros, 'afectados' => count($afectados)];
        }
        usort($causas, fn ($x, $y) => [$y['afectados'], $x['componentes']] <=> [$x['afectados'], $y['componentes']]);

        return ['aristas' => $this->pares($aristas), 'cadenas' => $cadenas, 'causas' => $causas];
    }

    private function altoImpacto(array $frenan): array
    {
        $inverso = $this->invertir($this->adyacencia($frenan));
        $salida = [];
        foreach ($inverso as $id => $directos) {
            $total = $directos === [] ? 0 : count($this->alcanzables($inverso, [$id]));
            if ($total >= $this->minImpacto) {
                $salida[] = ['id' => $id, 'dependientes' => $total, 'directos' => count($directos)];
            }
        }
        usort($salida, fn ($x, $y) => [$y['dependientes'], $x['id']] <=> [$x['dependientes'], $y['id']]);

        return $salida;
    }

    private function puntosUnicos(array $frenan): array
    {
        $salida = [];
        foreach ($this->invertir($this->adyacencia($frenan)) as $id => $directos) {
            if (count($directos) >= $this->minPuntoUnico) {
                sort($directos);
                $salida[] = ['id' => $id, 'dependientes' => $directos];
            }
        }
        usort($salida, fn ($x, $y) => [count($y['dependientes']), $x['id']] <=> [count($x['dependientes']), $y['id']]);

        return $salida;
    }

    /** @return array<int, array<int, array{componentes: int[], ciclo: bool}>> */
    private function oleadas(array $aristas): array
    {
        $ady = $this->adyacencia($aristas);
        ['grupos' => $grupos, 'nivelGrupo' => $nivel] = $this->niveles($ady);
        $oleadas = [];
        foreach ($grupos as $g => $miembros) {
            sort($miembros);
            $oleadas[$nivel[$g]][] = ['componentes' => $miembros, 'ciclo' => $this->esCiclo($miembros, $ady)];
        }
        ksort($oleadas);

        return array_values(array_map(function ($o) {
            usort($o, fn ($x, $y) => $x['componentes'] <=> $y['componentes']);

            return $o;
        }, $oleadas));
    }

    /**
     * Condensa los ciclos y numera por niveles: 0 = no necesita nada; n = 1 + el mayor de lo que necesita.
     */
    private function niveles(array $ady): array
    {
        // grupos() entrega primero lo que no depende de grupos posteriores: basta una pasada.
        $grupos = $this->grupos($ady);
        $grupoDe = [];
        foreach ($grupos as $g => $miembros) {
            foreach ($miembros as $id) {
                $grupoDe[$id] = $g;
            }
        }
        $hijos = $nivelGrupo = $nivel = [];
        foreach ($grupos as $g => $miembros) {
            $nivelGrupo[$g] = 0;
            $vecinos = [];
            foreach ($miembros as $id) {
                foreach ($ady[$id] as $v) {
                    if ($grupoDe[$v] !== $g) {
                        $vecinos[$grupoDe[$v]] = true;
                    }
                }
            }
            $hijos[$g] = array_keys($vecinos);
            sort($hijos[$g]);
            foreach ($hijos[$g] as $h) {
                $nivelGrupo[$g] = max($nivelGrupo[$g], $nivelGrupo[$h] + 1);
            }
            foreach ($miembros as $id) {
                $nivel[$id] = $nivelGrupo[$g];
            }
        }
        ksort($nivel);

        return compact('grupos', 'grupoDe', 'hijos', 'nivelGrupo', 'nivel');
    }

    /** Tarjan iterativo. Los grupos salen en orden: cada uno después de todo lo que necesita. */
    private function grupos(array $ady): array
    {
        $indice = $bajo = $enPila = $pila = $grupos = [];
        $n = 0;
        foreach (array_keys($ady) as $raiz) {
            if (isset($indice[$raiz])) {
                continue;
            }
            $trabajo = [[$raiz, 0]];
            while ($trabajo) {
                $tope = count($trabajo) - 1;
                [$v, $i] = $trabajo[$tope];
                if ($i === 0 && ! isset($indice[$v])) {
                    $indice[$v] = $bajo[$v] = $n++;
                    $pila[] = $v;
                    $enPila[$v] = true;
                }
                if (isset($ady[$v][$i])) {
                    $trabajo[$tope][1] = $i + 1;
                    $w = $ady[$v][$i];
                    if (! isset($indice[$w])) {
                        $trabajo[] = [$w, 0];
                    } elseif (! empty($enPila[$w])) {
                        $bajo[$v] = min($bajo[$v], $indice[$w]);
                    }
                    continue;
                }
                array_pop($trabajo);
                if ($trabajo) {
                    $padre = $trabajo[count($trabajo) - 1][0];
                    $bajo[$padre] = min($bajo[$padre], $bajo[$v]);
                }
                if ($bajo[$v] === $indice[$v]) {
                    $grupo = [];
                    do {
                        $w = array_pop($pila);
                        $enPila[$w] = false;
                        $grupo[] = $w;
                    } while ($w !== $v);
                    $grupos[] = $grupo;
                }
            }
        }

        return $grupos;
    }

    private function esCiclo(array $grupo, array $ady): bool
    {
        return count($grupo) > 1 || in_array($grupo[0], $ady[$grupo[0]], true);
    }

    /** @return array<int, int[]> toda arista aporta sus dos extremos como nodos */
    private function adyacencia(array $aristas): array
    {
        $ady = [];
        foreach ($aristas as $e) {
            $ady[$e['de']][$e['a']] = $e['a'];
            $ady[$e['a']] ??= [];
        }
        ksort($ady);

        return array_map('array_values', $ady);
    }

    private function invertir(array $ady): array
    {
        $inverso = array_fill_keys(array_keys($ady), []);
        foreach ($ady as $de => $vecinos) {
            foreach ($vecinos as $a) {
                $inverso[$a][] = $de;
            }
        }

        return $inverso;
    }

    /** Todo lo alcanzable desde el grupo de partida, sin contar a sus miembros. */
    private function alcanzables(array $ady, array $desde): array
    {
        $vistos = array_fill_keys($desde, true);
        $cola = $desde;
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

    /** @return array<int, array{de: int, a: int}> pares únicos (varios tipos entre los mismos dos = uno) */
    private function pares(array $aristas): array
    {
        $pares = [];
        foreach ($aristas as $e) {
            $pares["{$e['de']}|{$e['a']}"] = ['de' => $e['de'], 'a' => $e['a']];
        }

        return array_values($pares);
    }
}
