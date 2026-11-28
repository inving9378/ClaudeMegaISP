<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * Código de colores de fibra (EIA/TIA-598, 12 colores con repetición). Única fuente:
 * resources/data/colores-fibra.json (la misma que lee resources/js/helpers/coloresFibra.js).
 *
 * Fibra = ((n-1) mod 12)+1; tubo = techo(n/12) con la misma secuencia; `ciclo` = vuelta de la
 * secuencia de tubos (1 para n <= 144, 2 después...). Se calcula por POSICIÓN, no por el token
 * guardado; el token histórico `indigo-11` se entiende como Aqua sin migrar datos.
 */
class FiberColorScheme
{
    private static ?array $colores = null;

    /** @return array<int, array{numero:int,nombre:string,token:string,hex:string,texto:string,alias:array}> */
    public static function colores(): array
    {
        if (self::$colores === null) {
            $json = json_decode(file_get_contents(dirname(__DIR__, 5) . '/resources/data/colores-fibra.json'), true);
            self::$colores = $json['colores'];
        }

        return self::$colores;
    }

    /** Nombres en español en orden de secuencia (contrato histórico). */
    public static function eiaTia598(): array
    {
        return array_column(self::colores(), 'nombre');
    }

    /** Tokens Quasar en orden de secuencia (los que lee config/fibers_color.php). */
    public static function tokens(): array
    {
        return array_column(self::colores(), 'token');
    }

    /** Color por número de 1..12 (cicla si se pasa de 12). */
    public static function color(int $n): array
    {
        $colores = self::colores();

        return $colores[(max($n, 1) - 1) % count($colores)];
    }

    /** @return array{n:int,fibra:array,tubo:array,ciclo:int} */
    public static function posicion(int $n): array
    {
        $n = max($n, 1);
        $total = count(self::colores());
        $tubo = intdiv($n - 1, $total) + 1;

        return [
            'n' => $n,
            'fibra' => self::color($n),
            'tubo' => self::color($tubo),
            'ciclo' => intdiv($tubo - 1, $total) + 1,
        ];
    }

    /** Resuelve un nombre («Azul»), token («blue-7») o alias («indigo-11») al color canónico, o null. */
    public static function resolver(?string $valor): ?array
    {
        if ($valor === null || trim($valor) === '') {
            return null;
        }
        $v = mb_strtolower(trim($valor));
        foreach (self::colores() as $c) {
            $candidatos = array_merge([$c['nombre'], $c['token']], $c['alias']);
            foreach ($candidatos as $cand) {
                if (mb_strtolower($cand) === $v) {
                    return $c;
                }
            }
        }

        return null;
    }
}
