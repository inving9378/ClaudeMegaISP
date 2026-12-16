<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #2971 — reacomodo en cascada: al poner un equipo de $alto U en la U $u, los que se encimen se empujan hacia
 * abajo (U mayores) y, si abajo ya no caben, hacia arriba. Solo se rechaza si algún equipo se sale del rack.
 * Puro (sin BD): trabaja sobre [{id, nombre, rack_u, alto_u}] de los demás equipos del rack destino.
 */
final class CascadaRack
{
    /**
     * @param  array<int, array{id:int, nombre?:string, rack_u:int, alto_u:int}>  $otros
     * @return array{ok:bool, motivo:?string, empujados:array<int, array{id:int, nombre:string, rack_u_antes:int, rack_u:int}>}
     */
    public static function calcular(array $otros, int $u, int $alto, int $capacidad): array
    {
        $alto = max(1, $alto);
        $fin = $u + $alto - 1;
        if ($u < 1) {
            return self::no('No cabe: quedaría arriba de la U 1.');
        }
        if ($fin > $capacidad) {
            return self::no("No cabe: ocuparía de la U {$u} a la U {$fin} y el rack tiene {$capacidad}U.");
        }
        $otros = array_values($otros);
        usort($otros, fn ($a, $b) => [$a['rack_u'], $a['id']] <=> [$b['rack_u'], $b['id']]);

        $abajo = self::haciaAbajo($otros, $u, $fin, $capacidad);
        if ($abajo !== null) {
            return ['ok' => true, 'motivo' => null, 'empujados' => $abajo];
        }
        $arriba = self::haciaArriba($otros, $u, $fin);
        if ($arriba !== null) {
            return ['ok' => true, 'motivo' => null, 'empujados' => $arriba];
        }

        return self::no("No cabe: al empujar a los demás equipos el rack de {$capacidad}U no alcanza.");
    }

    /** @return ?array  null si algo se sale por abajo */
    private static function haciaAbajo(array $otros, int $u, int $fin, int $capacidad): ?array
    {
        $piso = $fin + 1;
        $res = [];
        foreach ($otros as $o) {
            $oFin = $o['rack_u'] + $o['alto_u'] - 1;
            if ($oFin < $u) {
                continue; // arriba del hueco, no estorba
            }
            $nuevo = max($o['rack_u'], $piso);
            if ($nuevo + $o['alto_u'] - 1 > $capacidad) {
                return null;
            }
            if ($nuevo !== (int) $o['rack_u']) {
                $res[] = self::fila($o, $nuevo);
            }
            $piso = $nuevo + $o['alto_u'];
        }

        return $res;
    }

    /** @return ?array  null si algo se sale por arriba */
    private static function haciaArriba(array $otros, int $u, int $fin): ?array
    {
        $techo = $u - 1;
        $res = [];
        foreach (array_reverse($otros) as $o) {
            if ($o['rack_u'] > $fin) {
                continue; // debajo del hueco, no estorba
            }
            $oFin = $o['rack_u'] + $o['alto_u'] - 1;
            $nuevoFin = min($oFin, $techo);
            $nuevo = $nuevoFin - $o['alto_u'] + 1;
            if ($nuevo < 1) {
                return null;
            }
            if ($nuevo !== (int) $o['rack_u']) {
                $res[] = self::fila($o, $nuevo);
            }
            $techo = $nuevo - 1;
        }

        return $res;
    }

    private static function fila(array $o, int $nuevo): array
    {
        return ['id' => (int) $o['id'], 'nombre' => (string) ($o['nombre'] ?? ('equipo #' . $o['id'])), 'rack_u_antes' => (int) $o['rack_u'], 'rack_u' => $nuevo];
    }

    private static function no(string $motivo): array
    {
        return ['ok' => false, 'motivo' => $motivo, 'empujados' => []];
    }
}
