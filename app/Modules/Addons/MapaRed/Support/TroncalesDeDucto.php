<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedCuarto;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntradaCable;

/**
 * #1990 (tramo C de #1988), #2060 — troncales DIBUJADAS (mapared_layers rutas) respecto al punto del ducto en la
 * pared. Solo lectura. Contrato: docs/mapared/contrato-ducto-cables.md.
 */
class TroncalesDeDucto
{
    public const RADIO_M = 200;
    private const MAX_FUERA = 20;
    private const R = 6371008.8;

    /** @return array{lat:float,lng:float,origen:string}|null null = el site no tiene coordenadas */
    public static function puntoDelDucto(MapaRedLayer $site, MapaRedSiteEntrada $entrada): ?array
    {
        $c = is_array($site->coords) ? $site->coords : [];
        $lat = $site->lat ?? ($c['lat'] ?? null);
        $lng = $site->lng ?? ($c['lng'] ?? null);
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }
        $lat = (float) $lat;
        $lng = (float) $lng;
        $cuarto = MapaRedCuarto::where('layer_id', $site->id)->first();
        if (! $cuarto || ! $cuarto->metros_por_px || ! $cuarto->ancho_px || ! $cuarto->alto_px) {
            return ['lat' => $lat, 'lng' => $lng, 'origen' => 'site'];
        }
        // Misma geometría que puntoDeEntrada (rejillasSite.js): pared izquierda x=0 / derecha x=ancho, y=posición.
        $x = $entrada->lado === 'derecha' ? $cuarto->ancho_px : 0;
        $y = min(max(0, (int) $entrada->posicion), $cuarto->alto_px);
        $este = ($x - $cuarto->ancho_px / 2) * $cuarto->metros_por_px;
        $sur = ($y - $cuarto->alto_px / 2) * $cuarto->metros_por_px;

        return [
            'lat' => $lat - rad2deg($sur / self::R),
            'lng' => $lng + rad2deg($este / (self::R * max(cos(deg2rad($lat)), 0.01))),
            'origen' => 'pared',
        ];
    }

    /**
     * Candidatas = troncales DIBUJADAS (mismo servicio de búsqueda que #1903). Sin `$texto`: hasta el radio máximo,
     * con las que pasan de `$radio` marcadas «fuera de rango». Con `$texto`: por nombre, a cualquier distancia.
     * Las que ya están en un ducto del site salen marcadas. Solo lectura.
     */
    public static function listar(MapaRedLayer $site, MapaRedSiteEntrada $entrada, ?int $radio = null, ?string $texto = null): ?array
    {
        $p = self::puntoDelDucto($site, $entrada);
        if (! $p) {
            return null;
        }
        $maximo = TroncalesCercanas::radioMaximo();
        $radio = max(1, min($radio ?? self::RADIO_M, $maximo));
        $texto = trim((string) $texto);
        $halladas = $texto === ''
            ? TroncalesCercanas::listar($p['lat'], $p['lng'], $maximo)
            : TroncalesCercanas::buscarPorNombre($p['lat'], $p['lng'], $texto);
        if ($texto === '') {
            // Todas las que están en rango y solo las primeras de fuera (en zonas densas son cientos).
            $dentro = array_values(array_filter($halladas, fn ($t) => $t['distancia_m'] <= $radio));
            $fuera = array_values(array_filter($halladas, fn ($t) => $t['distancia_m'] > $radio));
            $halladas = array_merge($dentro, array_slice($fuera, 0, self::MAX_FUERA));
        }

        $cableDe = CableDeRuta::existentes(array_column($halladas, 'nombre', 'id'));
        $enDucto = MapaRedSiteEntradaCable::where('layer_id', $site->id)->pluck('entrada_id', 'cable_id');
        $ductos = $enDucto->isEmpty() ? collect() : MapaRedSiteEntrada::where('layer_id', $site->id)->pluck('nombre', 'id');

        $lista = array_map(function ($t) use ($cableDe, $enDucto, $ductos, $entrada, $radio) {
            $cable = $cableDe[$t['id']] ?? null;
            $hilos = $cable ? (int) $cable->numero_hilos : CableDeRuta::numeroHilos($t['hilos_total'], $t['nombre']);
            $de = $cable ? ($enDucto[$cable->id] ?? null) : null;

            return [
                'ruta_id' => $t['id'], 'cable_id' => $cable ? (int) $cable->id : null, 'nombre' => $t['nombre'],
                'tipo' => ($cable->codigo_tipo ?? null) ?: CableDeRuta::tipo($hilos, $t['nombre']),
                'hilos' => $hilos, 'distancia_m' => $t['distancia_m'], 'fuera_de_rango' => $t['distancia_m'] > $radio,
                'en_ducto' => $de ? ['entrada_id' => (int) $de, 'nombre' => $ductos[$de] ?? null, 'este' => (int) $de === (int) $entrada->id] : null,
            ];
        }, $halladas);

        $enRango = array_filter($lista, fn ($t) => ! $t['fuera_de_rango']);
        $vacio = $texto === '' ? ! array_filter($enRango, fn ($t) => ! $t['en_ducto']) : ! $lista;
        $mensaje = null;
        if ($vacio) {
            $mensaje = match (true) {
                $texto !== '' => "No hay troncales con «{$texto}» en el nombre.",
                (bool) $enRango => "Las troncales a menos de {$radio} metros del ducto ya están en un ducto.",
                default => "No hay troncales a menos de {$radio} metros del ducto.",
            };
        }

        return [
            'entrada' => ['id' => $entrada->id, 'nombre' => $entrada->nombre],
            'radio_m' => $radio,
            'radio_max_m' => $maximo,
            'busqueda' => $texto,
            'origen' => $p['origen'],
            'punto' => ['lat' => round($p['lat'], 7), 'lng' => round($p['lng'], 7)],
            'troncales' => $lista,
            'vacio' => $vacio,
            'mensaje_vacio' => $mensaje,
        ];
    }
}
