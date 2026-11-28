<?php

namespace App\Modules\Addons\MapaRed\Optica;

use App\Modules\Addons\MapaRed\Models\MapaRedEmpalme;

/**
 * Caja de servicio (#2012, tramo b de #2010) — cálculo automático. Servicio PURO sobre arreglos:
 * sin base de datos. El tramo c (#2013) lo conectará a las tablas del tramo a (#2011); mientras
 * `contrato-caja-servicio.md` no esté en main, esta es la estructura de entrada:
 *
 * [
 *   'potencia_entrada_dbm' => 5.0,          // potencia que entra por el lado de entrada
 *   'lado_entrada'         => 'izquierda',  // por dónde llega la luz (default izquierda)
 *   'nm'                   => 1490,         // longitud de onda (default 1490)
 *   'distancias_m'         => ['izquierda' => 0, 'derecha' => 0], // cable de cada lado hasta la caja
 *   'buffers'              => [12, 12],     // hilos por buffer del cable; el índice 1-based es el buffer
 *   'splitters'            => [['id' => 'S1', 'razon' => 8, 'perdida_puertos_db' => [1 => 10.4]]],
 *   'empalmes'             => [[
 *       'id' => 'E1', 'tipo' => 'fusion|mecanico|conectorizado',
 *       'perdida_db' => null,                // medida real; null = se usa la sugerida y queda «estimado»
 *       'a' => <extremo>, 'b' => <extremo>,
 *   ]],
 *   'clientes'             => [['nombre' => 'Cliente A', 'splitter' => 'S1', 'puerto' => 3, 'estado' => 'activo']],
 *   'catalogo'             => [],           // sobrescritura de CatalogoOptico (opcional)
 * ]
 * <extremo> = ['tipo'=>'hilo','lado'=>'izquierda|derecha','buffer'=>1,'hilo'=>12]
 *           | ['tipo'=>'splitter_entrada','splitter'=>'S1']
 *           | ['tipo'=>'splitter_puerto','splitter'=>'S1','puerto'=>1]
 *
 * Paso de largo: un hilo que ningún empalme toca es continuo entre las dos entradas (se «crea»
 * solo, sin captura). Hilo cortado = aparece en algún empalme. La atenuación por distancia y la
 * pérdida de fusión/splitter salen de `CatalogoOptico` (misma fórmula del presupuesto óptico de
 * Optica/, no se inventa otra); mecánico/conectorizado de `MapaRedEmpalme::PERDIDA_DB_DEFAULT`.
 */
class CajaServicioCalculo
{
    private CatalogoOptico $catalogo;

    public function calcular(array $in, array $hilosCortados = []): array
    {
        $this->catalogo = new CatalogoOptico($in['catalogo'] ?? []);
        $nm = (int) ($in['nm'] ?? 1490);
        $entrada = $in['lado_entrada'] ?? 'izquierda';
        $salida = $entrada === 'izquierda' ? 'derecha' : 'izquierda';
        $pIn = (float) ($in['potencia_entrada_dbm'] ?? 0.0);
        $dist = ['izquierda' => (float) ($in['distancias_m']['izquierda'] ?? 0), 'derecha' => (float) ($in['distancias_m']['derecha'] ?? 0)];
        $att = fn (string $lado): float => round($this->catalogo->fibraDbKm($nm) * $dist[$lado] / 1000, 3);
        $buffers = $in['buffers'] ?? [];

        $cortadosFuera = [];
        foreach ($hilosCortados as $h) {
            $cortadosFuera[$h['buffer'] . ':' . $h['hilo']] = true;
        }

        $splitters = [];
        foreach ($in['splitters'] ?? [] as $s) {
            $splitters[$s['id']] = $s;
        }

        // Grafo: nodo => lista de [nodoDestino, perdida, etiqueta, estimado, detalle]
        $ady = [];
        $tocados = [];
        $sumideros = [];
        foreach ($in['empalmes'] ?? [] as $e) {
            [$p, $est] = $this->perdidaEmpalme($e);
            $a = $this->nodo($e['a']);
            $b = $this->nodo($e['b']);
            foreach ([$e['a'], $e['b']] as $ex) {
                if ($ex['tipo'] === 'hilo') {
                    $tocados[$ex['buffer'] . ':' . $ex['hilo']] = true;
                }
            }
            $det = ['elemento' => 'empalme', 'id' => $e['id'] ?? null, 'tipo' => $e['tipo'], 'perdida_db' => $p, 'estimado' => $est];
            // Los puertos del splitter son salidas y su entrada es destino: el empalme no se recorre al revés.
            if ($e['b']['tipo'] !== 'splitter_puerto' && $e['a']['tipo'] !== 'splitter_entrada') {
                $ady[$a][] = [$b, $p, $det];
            }
            if ($e['a']['tipo'] !== 'splitter_puerto' && $e['b']['tipo'] !== 'splitter_entrada') {
                $ady[$b][] = [$a, $p, $det];
            }
            foreach ([[$e['a'], $b], [$e['b'], $a]] as [$ex, $otro]) {
                if ($ex['tipo'] === 'hilo' && str_starts_with($otro, 'SP:')) {
                    $sumideros[$this->nodo($ex)] = true; // alimentado por el splitter, no por la entrada
                }
            }
        }
        foreach ($splitters as $id => $s) {
            $razon = (int) $s['razon'];
            for ($n = 1; $n <= $razon; $n++) {
                $override = $s['perdida_puertos_db'][$n] ?? null;
                $p = $override !== null ? (float) $override : $this->catalogo->splitterDb($razon);
                $det = ['elemento' => 'splitter', 'id' => $id, 'razon' => $razon, 'puerto' => $n, 'perdida_db' => $p, 'estimado' => $override === null];
                $ady["SI:$id"][] = ["SP:$id:$n", $p, $det];
            }
        }

        // Fuentes: todos los hilos vivos del lado de entrada, con la atenuación hasta la caja.
        $niveles = [];
        $cola = [];
        foreach ($buffers as $bi => $nHilos) {
            for ($h = 1; $h <= $nHilos; $h++) {
                if (isset($cortadosFuera[($bi + 1) . ':' . $h])) {
                    continue;
                }
                $nodo = "H:$entrada:" . ($bi + 1) . ":$h";
                if (isset($sumideros[$nodo])) {
                    continue;
                }
                $niveles[$nodo] = ['perdida' => $att($entrada), 'ruta' => [['elemento' => 'cable', 'lado' => $entrada, 'perdida_db' => $att($entrada), 'estimado' => false]]];
                $cola[] = $nodo;
            }
        }
        while ($cola) {
            $n = array_shift($cola);
            foreach ($ady[$n] ?? [] as [$dest, $p, $det]) {
                if (isset($niveles[$dest]) || $this->hiloCortado($dest, $cortadosFuera)) {
                    continue;
                }
                $niveles[$dest] = ['perdida' => round($niveles[$n]['perdida'] + $p, 3), 'ruta' => array_merge($niveles[$n]['ruta'], [$det])];
                $cola[] = $dest;
            }
        }

        $potencia = fn (float $perdida): float => round($pIn - $perdida, 3);

        // Splitters: potencia esperada por puerto.
        $salidaSplitters = [];
        foreach ($splitters as $id => $s) {
            $entN = $niveles["SI:$id"] ?? null;
            $puertos = [];
            for ($n = 1; $n <= (int) $s['razon']; $n++) {
                $pn = $niveles["SP:$id:$n"] ?? null;
                $puertos[$n] = $pn === null ? ['puerto' => $n, 'con_luz' => false, 'perdida_db' => null, 'potencia_dbm' => null, 'ruta' => []]
                    : ['puerto' => $n, 'con_luz' => true, 'perdida_db' => $pn['perdida'], 'potencia_dbm' => $potencia($pn['perdida']), 'ruta' => $pn['ruta'], 'estimado' => $this->hayEstimado($pn['ruta'])];
            }
            $salidaSplitters[$id] = ['id' => $id, 'razon' => (int) $s['razon'], 'con_luz' => $entN !== null,
                'perdida_entrada_db' => $entN['perdida'] ?? null, 'potencia_entrada_dbm' => $entN ? $potencia($entN['perdida']) : null, 'puertos' => $puertos];
        }

        // Hilos: paso de largo (creados automáticamente) y cortados con su potencia.
        $pasoLargo = [];
        $cortados = [];
        foreach ($buffers as $bi => $nHilos) {
            $b = $bi + 1;
            for ($h = 1; $h <= $nHilos; $h++) {
                $k = "$b:$h";
                if (!isset($tocados[$k])) {
                    $vivo = !isset($cortadosFuera[$k]);
                    $perdida = round($att($entrada) + $att($salida), 3);
                    $pasoLargo[] = ['buffer' => $b, 'hilo' => $h, 'perdida_db' => $vivo ? $perdida : null, 'potencia_salida_dbm' => $vivo ? $potencia($perdida) : null, 'con_luz' => $vivo];
                    continue;
                }
                foreach (['izquierda', 'derecha'] as $lado) {
                    $nv = $niveles["H:$lado:$b:$h"] ?? null;
                    $lejos = $nv === null ? null : round($nv['perdida'] + ($lado === $entrada && !isset($sumideros["H:$lado:$b:$h"]) ? 0 : $att($lado)), 3);
                    $cortados[] = ['buffer' => $b, 'hilo' => $h, 'lado' => $lado, 'con_luz' => $nv !== null,
                        'potencia_en_caja_dbm' => $nv ? $potencia($nv['perdida']) : null,
                        'potencia_extremo_lejano_dbm' => $lejos !== null ? $potencia($lejos) : null,
                        // Entrada→caja en el lado de entrada; alimentado por el splitter, hacia su lado.
                        'direccion' => $nv === null ? null : ($lado === $entrada && !isset($sumideros["H:$lado:$b:$h"]) ? 'hacia_caja' : 'hacia_' . $lado)];
                }
            }
        }

        $clientes = [];
        foreach ($in['clientes'] ?? [] as $c) {
            $pn = $niveles["SP:{$c['splitter']}:{$c['puerto']}"] ?? null;
            $clientes[] = ['nombre' => $c['nombre'], 'splitter' => $c['splitter'], 'puerto' => $c['puerto'], 'estado' => $c['estado'] ?? 'activo',
                'con_luz' => $pn !== null, 'potencia_dbm' => $pn ? $potencia($pn['perdida']) : null];
        }

        return [
            'hilos_creados_automaticamente' => count($pasoLargo),
            'paso_de_largo' => $pasoLargo,
            'hilos_cortados' => $cortados,
            'splitters' => array_values($salidaSplitters),
            'clientes' => $clientes,
        ];
    }

    /** Clientes que pierden la luz al cortar los hilos dados ([['buffer'=>1,'hilo'=>12], ...]). */
    public function clientesAfectadosPorCorte(array $in, array $hilos): array
    {
        $antes = $this->calcular($in)['clientes'];
        $despues = $this->calcular($in, $hilos)['clientes'];
        $afectados = [];
        foreach ($antes as $i => $c) {
            if ($c['con_luz'] && !$despues[$i]['con_luz']) {
                $afectados[] = $c;
            }
        }

        return $afectados;
    }

    private function nodo(array $e): string
    {
        return match ($e['tipo']) {
            'hilo' => "H:{$e['lado']}:{$e['buffer']}:{$e['hilo']}",
            'splitter_entrada' => "SI:{$e['splitter']}",
            'splitter_puerto' => "SP:{$e['splitter']}:{$e['puerto']}",
            default => throw new ErrorRutaOptica("Extremo de empalme desconocido '{$e['tipo']}'."),
        };
    }

    private function hiloCortado(string $nodo, array $cortadosFuera): bool
    {
        if (!str_starts_with($nodo, 'H:')) {
            return false;
        }
        [, , $b, $h] = explode(':', $nodo);

        return isset($cortadosFuera["$b:$h"]);
    }

    /** @return array{0: float, 1: bool} [pérdida, estimado] */
    private function perdidaEmpalme(array $e): array
    {
        if (isset($e['perdida_db'])) {
            return [(float) $e['perdida_db'], false];
        }
        $tipo = $e['tipo'] ?? 'fusion';
        $sug = $tipo === 'fusion' ? $this->catalogo->fusionDb() : (MapaRedEmpalme::PERDIDA_DB_DEFAULT[$tipo] ?? $this->catalogo->fusionDb());

        return [(float) $sug, true];
    }

    private function hayEstimado(array $ruta): bool
    {
        foreach ($ruta as $p) {
            if (!empty($p['estimado'])) {
                return true;
            }
        }

        return false;
    }
}
