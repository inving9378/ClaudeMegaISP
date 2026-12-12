<?php

namespace App\Modules\Addons\MapaRed\Optica;

/**
 * Luz F4 paso 1 (#1634) — adaptador PURO (sin BD): rama del árbol de RutaLuzService → elementos
 * ordenados de CalculadorPerdidas.
 *
 * Entrada: los nodos de RutaLuzService (id, tipo, padre, nivel, relacion, distancia, sin_distancia,
 * sin_dato) y el id del nodo hoja; la rama es la cadena hoja → raíz por `padre`.
 *
 * Reglas: olt_pon → olt; odf / organizador / puerto_cliente → conector (pulido por defecto APC,
 * configurable); empalme → fusión (con o sin dato: se usa la pérdida por defecto del catálogo);
 * splitter → razón 1:N del catálogo (la mayor que no exceda N; si N es menor que la mínima, la
 * mínima); tramo → fibra con distancia.tramo (metros). Un tramo sin distancia NO se inventa: entra
 * con 0 m (cota) y el resultado queda como rango, con potencia exacta null. `equipo` no aporta pérdida.
 */
class AdaptadorRamaLuz
{
    private CatalogoOptico $catalogo;
    private string $pulido;

    /** @param CatalogoOptico|array<string,mixed> $catalogo */
    public function __construct($catalogo = [], string $pulido = 'apc')
    {
        $this->catalogo = $catalogo instanceof CatalogoOptico ? $catalogo : new CatalogoOptico($catalogo);
        if (!in_array($pulido, $this->catalogo->pulidos(), true)) {
            throw new ErrorRutaOptica("Pulido de conector inválido '{$pulido}'.");
        }
        $this->pulido = $pulido;
    }

    /**
     * @param array<int,array<string,mixed>> $nodos Nodos de RutaLuzService (lista o indexados por id).
     * @return array{elementos: array, sin_distancia: bool, tramos_sin_distancia: int, avisos: array, nodos: array}
     */
    public function adaptar(array $nodos, string $hojaId): array
    {
        $porId = [];
        foreach ($nodos as $n) {
            $porId[$n['id']] = $n;
        }
        if (!isset($porId[$hojaId])) {
            throw new ErrorRutaOptica("Nodo '{$hojaId}' no existe en la rama.");
        }
        $cadena = [];
        $vistos = [];
        for ($id = $hojaId; $id !== null; $id = $porId[$id]['padre'] ?? null) {
            if (!isset($porId[$id]) || isset($vistos[$id])) {
                throw new ErrorRutaOptica("Rama inconsistente en el nodo '{$id}'.");
            }
            $vistos[$id] = true;
            $cadena[] = $porId[$id];
        }
        $cadena = array_reverse($cadena);
        if (($cadena[0]['tipo'] ?? null) !== 'olt_pon') {
            throw new ErrorRutaOptica('La rama debe empezar en el puerto PON de la OLT.');
        }

        $el = [];
        $ids = [];
        $sinDist = 0;
        $avisos = [];
        foreach ($cadena as $n) {
            $antes = count($el);
            switch ($n['tipo']) {
                case 'olt_pon':
                    $el[] = ['tipo' => 'olt'];
                    break;
                case 'odf':
                case 'organizador':
                case 'puerto_cliente':
                    $el[] = ['tipo' => 'conector', 'pulido' => $this->pulido];
                    break;
                case 'empalme':
                    $el[] = ['tipo' => 'fusion'];
                    break;
                case 'splitter':
                    $razon = $this->razon($n['relacion'] ?? null);
                    if ($razon === null) {
                        $avisos[] = "Splitter '{$n['id']}' sin relación 1:N: no se pudo contar su pérdida.";
                    } else {
                        $el[] = ['tipo' => 'splitter', 'razon' => $razon];
                    }
                    break;
                case 'tramo':
                    $m = $n['distancia']['tramo'] ?? null;
                    $sinD = !is_numeric($m) || $m < 0;
                    if ($sinD) {
                        $m = 0;
                        $sinDist++;
                    }
                    // #2798: la fibra de reserva (raquetas) del tramo suma atenuación; sin raquetas no cambia nada.
                    $reserva = is_numeric($n['distancia']['reserva'] ?? null) ? (float) $n['distancia']['reserva'] : 0.0;
                    $el[] = ['tipo' => 'fibra', 'metros' => (float) $m + ($sinD ? 0.0 : $reserva)];
                    break;
            }
            if (count($el) > $antes) {
                $ids[] = $n['id'];
            }
        }
        $el[] = ['tipo' => 'onu'];
        $ids[] = $hojaId;

        return [
            'elementos' => $el,
            'sin_distancia' => $sinDist > 0,
            'tramos_sin_distancia' => $sinDist,
            'avisos' => $avisos,
            'nodos' => $ids,
        ];
    }

    /**
     * Adapta y calcula. Con tramos sin distancia la potencia NO es exacta: se devuelve null y la
     * cota (con 0 m en esos tramos = mejor caso posible) como potencia máxima.
     */
    public function evaluar(array $nodos, string $hojaId, ?CalculadorPerdidas $calc = null): array
    {
        $a = $this->adaptar($nodos, $hojaId);
        $r = ($calc ?? new CalculadorPerdidas($this->catalogo))->calcular($a['elementos']);
        $exacta = !$a['sin_distancia'] && $a['avisos'] === [];
        $sal = ['exacta' => $exacta, 'avisos' => $a['avisos'], 'tramos_sin_distancia' => $a['tramos_sin_distancia']];
        foreach (['bajada', 'subida'] as $d) {
            $sal[$d] = [
                'potencia_dbm' => $exacta ? $r[$d]['potencia_final_dbm'] : null,
                'cota_maxima_dbm' => $r[$d]['potencia_final_dbm'],
                'estado' => $exacta ? $r[$d]['estado'] : null,
            ];
        }

        return $sal;
    }

    /** #1706 — también la usa PresupuestoOptico: una sola regla para pasar «1:N» a la razón del catálogo. */
    public function razon($relacion): ?int
    {
        if (!is_string($relacion) || !preg_match('/^1:(\d+)$/', $relacion, $m)) {
            return null;
        }
        $n = (int) $m[1];
        $cat = $this->catalogo->razonesSplitter();
        sort($cat);
        $elegida = $cat[0] ?? null;
        foreach ($cat as $r) {
            if ($r <= $n) {
                $elegida = $r;
            }
        }

        return $elegida;
    }
}
