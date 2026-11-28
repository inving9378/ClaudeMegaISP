<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #1332 (Fase B de #1330) — reglas del lienzo del site: racks y entradas (troncales) se arrastran
 * directo y se guardan al soltar (decisión de Irving del 2026-11-12). Gemela de
 * resources/js/components/module/mapared/helper/lienzoSite.js.
 *
 * Una caja: ['clave' => 'rack-12' | 'entrada-7', 'tipo' => 'rack'|'entrada', 'nombre' => string,
 *            'x' => int, 'y' => int, 'ancho' => int, 'alto' => int]
 * Solo se revisa lo que se MOVIÓ contra todo lo demás: dos racks que ya estaban encimados de antes
 * (p. ej. creados en la misma esquina) no impiden mover un tercero.
 */
final class DisposicionLienzo
{
    /**
     * @param  array<int, array>  $cajas
     * @param  array<int, string>  $movidas  claves de las cajas que se movieron
     * @return array<int, array{clave:string, motivo:string}>  vacío = válido
     */
    public static function conflictos(array $cajas, array $movidas, int $pasillo, int $margen, int $min, ?array $cuarto = null): array
    {
        $errores = [];
        $porClave = [];
        foreach ($cajas as $c) {
            $porClave[$c['clave']] = $c;
        }

        foreach ($movidas as $clave) {
            // El cuarto cambió de tamaño: no puede dejar fuera a ningún rack (las entradas van libres).
            if ($clave === 'cuarto') {
                foreach ($cajas as $c) {
                    if ($cuarto !== null && $c['tipo'] === 'rack' && self::fueraDelCuarto($c, $cuarto)) {
                        $errores[] = ['clave' => 'cuarto', 'motivo' => "El cuarto dejaría fuera a «{$c['nombre']}»."];
                        break;
                    }
                }
                continue;
            }
            $m = $porClave[$clave] ?? null;
            if ($m === null) {
                continue;
            }
            if ($m['x'] < $min || $m['y'] < $min) {
                $errores[] = ['clave' => $clave, 'motivo' => "Se sale del lienzo: la orilla es {$min} px arriba y a la izquierda."];
                continue;
            }
            if ($cuarto !== null && $m['tipo'] === 'rack' && self::fueraDelCuarto($m, $cuarto)) {
                $errores[] = ['clave' => $clave, 'motivo' => 'Se sale del cuarto: agrándalo desde su esquina o acomódalo dentro.'];
                continue;
            }
            foreach ($cajas as $o) {
                if ($o['clave'] === $clave) {
                    continue;
                }
                $sep = ($m['tipo'] === 'rack' && $o['tipo'] === 'rack') ? $pasillo : $margen;
                if (self::seTocan($m, $o, 0)) {
                    $errores[] = ['clave' => $clave, 'motivo' => "Quedaría encima de «{$o['nombre']}»."];
                    break;
                }
                if (self::seTocan($m, $o, $sep)) {
                    $errores[] = ['clave' => $clave, 'motivo' => $sep === $pasillo
                        ? "Quedaría a menos de {$pasillo} px de «{$o['nombre']}»: deja el pasillo para las líneas."
                        : "Quedaría pegado a «{$o['nombre']}» (mínimo {$margen} px)."];
                    break;
                }
            }
        }

        return $errores;
    }

    /** El cuarto empieza en la esquina del lienzo y mide ['ancho' => px, 'alto' => px]. */
    public static function fueraDelCuarto(array $c, array $cuarto): bool
    {
        return $c['x'] + $c['ancho'] > $cuarto['ancho'] || $c['y'] + $c['alto'] > $cuarto['alto'];
    }

    /** ¿Los rectángulos se tocan dejando `$sep` px de separación? */
    public static function seTocan(array $a, array $b, int $sep): bool
    {
        return $a['x'] < $b['x'] + $b['ancho'] + $sep && $b['x'] < $a['x'] + $a['ancho'] + $sep
            && $a['y'] < $b['y'] + $b['alto'] + $sep && $b['y'] < $a['y'] + $a['alto'] + $sep;
    }
}
