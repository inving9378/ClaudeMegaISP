<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Optica\AdaptadorRamaLuz;
use App\Modules\Addons\MapaRed\Optica\CalculadorPerdidas;
use App\Modules\Addons\MapaRed\Optica\CatalogoOptico;
use App\Modules\Addons\MapaRed\Optica\ErrorRutaOptica;

/**
 * Item #1641 (luz F4) — potencia esperada y margen por caja/punto de la ruta iluminada.
 *
 * Recorre el árbol de `RutaLuzService::desdePuertoPon()` (sin modificarlo) y, para cada nodo, calcula
 * la potencia que llegaría a una ONU conectada en ese punto, a 1490 nm (bajada) y 1310 nm (subida),
 * con su margen contra la sensibilidad de la ONU (bajada) / de la OLT (subida).
 *
 * La conversión rama → elementos del calculador es ÚNICA: `AdaptadorRamaLuz` (#1634). Aquí solo se
 * arma la cadena de cada nodo (con un índice de padres hecho una vez) y se le pasa esa cadena, no el
 * árbol entero, para que el costo sea proporcional a la profundidad y no cuadrático.
 *
 * Todo valor es «esperado (topología + catálogo)»: no es lectura en vivo. Con un tramo sin distancia o
 * un splitter sin relación 1:N el valor no es exacto: potencia null y la cota (mejor caso) aparte.
 */
class PotenciaRutaService
{
    public const ETIQUETA = 'esperado (topología + catálogo)';

    public function __construct(private RutaLuzService $ruta)
    {
    }

    /**
     * @param  array<string,mixed>  $catalogo  Sobrescritura de CatalogoOptico.
     * @param  string  $pulido  Pulido de conector por defecto (apc|upc).
     */
    public function desdePuertoPon(int $puertoId, array $catalogo = [], string $pulido = 'apc', int $maxNodos = 20000): array
    {
        return $this->delArbol($this->ruta->desdePuertoPon($puertoId, $maxNodos), $catalogo, $pulido);
    }

    /**
     * #3421 — `calcular()` con la BAJADA del presupuesto de la caja (PresupuestoCajaService::bajadaDeRuta), que es la que
     * manda: potencia real del PON y pérdidas capturadas, el mismo valor de la barra de «Configurar caja». La subida no cambia.
     */
    public function delArbol(array $arbol, array $catalogo = [], string $pulido = 'apc'): array
    {
        $catalogo = $catalogo ?: config('mapared.optica', []);
        $salida = $this->calcular($arbol, $catalogo, $pulido);
        if (empty($arbol['puerto_id'])) {
            return $salida;
        }
        $cat = new CatalogoOptico($catalogo);
        $presupuesto = app(PresupuestoCajaService::class)->bajadaDeRuta((int) $arbol['puerto_id'], $arbol['nodos'] ?? []);
        foreach ($salida['nodos'] as &$n) {
            $p = $presupuesto[$n['id']] ?? null;
            if (! $p) {
                continue;
            }
            $final = $p['potencia_final_dbm'];
            $margen = $final - $cat->valor('onu_sensibilidad_dbm');
            $n['exacta'] = $p['exacta'];
            $n['supuestos'] = $p['avisos'];
            $n['bajada'] = $this->direccion([
                'longitud_onda_nm' => $p['longitud_onda_nm'],
                'sensibilidad_dbm' => $cat->valor('onu_sensibilidad_dbm'),
                'potencia_final_dbm' => $final,
                'margen_db' => round($margen, 3),
                'estado' => $margen < 0 ? 'insuficiente' : ($margen < $cat->valor('margen_justo_db') ? 'justo' : 'ok'),
                'perdida_total_db' => $p['perdida_total_db'],
                'sobrecarga' => $final > $cat->valor('onu_sobrecarga_dbm'),
            ], ! $p['exacta']);
        }
        unset($n);

        return $salida;
    }

    /** Aplica el cálculo a un árbol ya resuelto por RutaLuzService (útil para pruebas y reuso). */
    public function calcular(array $arbol, array $catalogo = [], string $pulido = 'apc'): array
    {
        $cat = new CatalogoOptico($catalogo);
        $calc = new CalculadorPerdidas($cat);
        $adaptador = new AdaptadorRamaLuz($cat, $pulido);
        $salida = [
            'puerto_id' => $arbol['puerto_id'] ?? null,
            'origen' => $arbol['origen'] ?? null,
            'etiqueta' => self::ETIQUETA,
            'aviso' => $arbol['aviso'] ?? RutaLuzService::AVISO,
            'truncado' => $arbol['truncado'] ?? false,
            'motivo' => $arbol['motivo'] ?? null,
            'nodos' => [],
        ];
        $porId = [];
        foreach ($arbol['nodos'] ?? [] as $nd) {
            $porId[$nd['id']] = $nd;
        }
        foreach ($arbol['nodos'] ?? [] as $nd) {
            // Cadena raíz → nodo con el índice ya armado; padre desconocido o ciclo = no se inventa.
            $cadena = [];
            $vistos = [];
            for ($x = $nd; $x !== null; $x = $x['padre'] !== null ? ($porId[$x['padre']] ?? false) : null) {
                if ($x === false || isset($vistos[$x['id']])) {
                    continue 2;
                }
                $vistos[$x['id']] = true;
                $cadena[] = $x;
            }
            try {
                $a = $adaptador->adaptar($cadena, $nd['id']);
            } catch (ErrorRutaOptica $e) {
                continue; // la rama no empieza en el puerto PON: no se calcula
            }
            $res = $calc->calcular($a['elementos']);
            $exacta = ! $a['sin_distancia'] && $a['avisos'] === [];
            $supuestos = $a['avisos'];
            if ($a['tramos_sin_distancia'] > 0) {
                $supuestos[] = "{$a['tramos_sin_distancia']} tramo(s) sin distancia: cota con 0 m, potencia exacta desconocida.";
            }
            $salida['nodos'][] = [
                'id' => $nd['id'],
                'tipo' => $nd['tipo'],
                'etiqueta' => $nd['etiqueta'] ?? null,
                'caja_id' => $nd['caja_id'] ?? null,
                'exacta' => $exacta,
                'supuestos' => $supuestos,
                'bajada' => $this->direccion($res['bajada'], ! $exacta),
                'subida' => $this->direccion($res['subida'], ! $exacta),
            ];
        }

        return $salida;
    }

    private function direccion(array $d, bool $inexacta): array
    {
        $r = [
            'longitud_onda_nm' => $d['longitud_onda_nm'],
            'etiqueta' => self::ETIQUETA,
            'sensibilidad_dbm' => $d['sensibilidad_dbm'],
            // Sin exactitud, el cálculo es solo una COTA (mejor caso).
            'potencia_dbm' => $inexacta ? null : $d['potencia_final_dbm'],
            'margen_db' => $inexacta ? null : $d['margen_db'],
            'estado' => $inexacta ? null : $d['estado'],
            'potencia_max_dbm' => $inexacta ? $d['potencia_final_dbm'] : null,
            'margen_max_db' => $inexacta ? $d['margen_db'] : null,
            'perdida_db' => $inexacta ? null : $d['perdida_total_db'],
        ];
        if (isset($d['sobrecarga'])) {
            $r['sobrecarga'] = $inexacta ? null : $d['sobrecarga'];
        }

        return $r;
    }
}
