<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedRackUnidadLibre;

/**
 * #2181 — validación de un bloque de unidades libres: cabe en el rack y no se traslapa con equipos
 * ni con otros bloques del mismo rack (errores() solo lee).
 * #2183 — y lo que les pasa cuando un equipo entra en ellos o se deshace, con su historial.
 *
 * Los equipos se toman donde la pantalla los dibuja (DisposicionRack::layoutEfectivo), porque en un
 * rack nunca acomodado rack_u y alto_u están vacíos.
 */
final class UnidadesLibresRack
{
    public const MAX_ETIQUETA = 40;

    /**
     * @param  ?int  $ignorarId  bloque que se está editando (no choca consigo mismo)
     * @return array<int, string>  motivos de rechazo; vacío = válido
     */
    public static function errores(MapaRedDevice $rack, int $unidadInicial, int $cantidad, ?string $etiqueta = null, ?int $ignorarId = null): array
    {
        if ($rack->type !== 'rack') {
            return ['Las unidades libres solo se marcan en un rack.'];
        }
        if ($etiqueta !== null && mb_strlen($etiqueta) > self::MAX_ETIQUETA) {
            return ['La etiqueta admite hasta ' . self::MAX_ETIQUETA . ' caracteres.'];
        }
        if ($cantidad < 1) {
            return ['Debe abarcar al menos 1U.'];
        }
        if ($unidadInicial < 1) {
            return ['La U inicial debe ser 1 o mayor.'];
        }
        $capacidad = DisposicionRack::capacidad($rack);
        $fin = $unidadInicial + $cantidad - 1;
        if ($fin > $capacidad) {
            return ["No cabe: ocuparía de la U {$unidadInicial} a la U {$fin} y el rack tiene {$capacidad}U."];
        }

        $errores = [];
        foreach (self::ocupados($rack, $capacidad, $ignorarId) as [$nombre, $inicio, $alto]) {
            $finOcupado = $inicio + $alto - 1;
            if ($unidadInicial <= $finOcupado && $inicio <= $fin) {
                $errores[] = "Se encima con {$nombre} (U {$inicio} a {$finOcupado}).";
            }
        }

        return $errores;
    }

    /**
     * Lo que queda de un bloque (de $cantidad U desde $inicio) al ocupar $alto U desde $u:
     * ninguno, uno (se encogió o no se tocó) o dos (el equipo quedó en medio).
     *
     * @return array<int, array{0:int, 1:int}>  [[U inicial, cantidad], ...]
     */
    public static function restos(int $inicio, int $cantidad, int $u, int $alto): array
    {
        $fin = $inicio + $cantidad - 1;
        $finEquipo = $u + $alto - 1;
        if ($finEquipo < $inicio || $u > $fin) {
            return [[$inicio, $cantidad]];
        }
        $restos = [];
        if ($u > $inicio) {
            $restos[] = [$inicio, $u - $inicio];
        }
        if ($finEquipo < $fin) {
            $restos[] = [$finEquipo + 1, $fin - $finEquipo];
        }

        return $restos;
    }

    /**
     * Un equipo quedó en esas U: los bloques que pisa se encogen, se parten o desaparecen.
     *
     * @return array<int, array{rack_id:int, unidad_inicial:int, cantidad:int, etiqueta:?string}>  cómo estaban los tocados
     */
    public static function ocupar(int $rackId, int $u, int $alto): array
    {
        $tocados = [];
        foreach (MapaRedRackUnidadLibre::where('rack_id', $rackId)->orderBy('unidad_inicial')->get() as $b) {
            $restos = self::restos($b->unidad_inicial, $b->cantidad, $u, $alto);
            if ($restos === [[$b->unidad_inicial, $b->cantidad]]) {
                continue;
            }
            $antes = self::datos($b);
            $tocados[] = $antes;
            if ($restos === []) {
                $b->delete();
                MapaRedHistorial::registrarEdicion(MapaRedRackUnidadLibre::class, (int) $b->id, 'unidades_libres', $antes, null);
                MapaRedHistorial::registrarEliminacion(MapaRedRackUnidadLibre::class, (int) $b->id);
                continue;
            }
            [$primero, $segundo] = [$restos[0], $restos[1] ?? null];
            $b->update(['unidad_inicial' => $primero[0], 'cantidad' => $primero[1]]);
            MapaRedHistorial::registrarEdicion(MapaRedRackUnidadLibre::class, (int) $b->id, 'unidades_libres', $antes, self::datos($b));
            if ($segundo !== null) {
                self::crear(['unidad_inicial' => $segundo[0], 'cantidad' => $segundo[1]] + $antes);
            }
        }

        return $tocados;
    }

    /**
     * Deshacer: vuelve a dejar un bloque como estaba. Quita los pedazos que quedaron dentro de su rango
     * y lo crea de nuevo; si ya no cabe (alguien usó esas U) no toca nada.
     *
     * @param  array{unidad_inicial:int, cantidad:int, etiqueta?:?string}  $bloque
     */
    public static function restaurar(MapaRedDevice $rack, array $bloque): void
    {
        $inicio = (int) $bloque['unidad_inicial'];
        $fin = $inicio + (int) $bloque['cantidad'] - 1;
        $pedazos = MapaRedRackUnidadLibre::where('rack_id', $rack->id)->get()
            ->filter(fn ($b) => $b->unidad_inicial >= $inicio && $b->unidad_inicial + $b->cantidad - 1 <= $fin);
        $etiqueta = $bloque['etiqueta'] ?? null;
        foreach ($pedazos as $p) {
            $p->delete();
        }
        if (self::errores($rack, $inicio, (int) $bloque['cantidad'], $etiqueta) !== []) {
            foreach ($pedazos as $p) {
                MapaRedRackUnidadLibre::create(self::datos($p));
            }

            return;
        }
        foreach ($pedazos as $p) {
            MapaRedHistorial::registrarEliminacion(MapaRedRackUnidadLibre::class, (int) $p->id);
        }
        self::crear(['rack_id' => (int) $rack->id, 'unidad_inicial' => $inicio, 'cantidad' => (int) $bloque['cantidad'], 'etiqueta' => $etiqueta]);
    }

    public static function crear(array $datos): MapaRedRackUnidadLibre
    {
        $bloque = MapaRedRackUnidadLibre::create($datos);
        MapaRedHistorial::registrarCreacion(MapaRedRackUnidadLibre::class, (int) $bloque->id);
        MapaRedHistorial::registrarEdicion(MapaRedRackUnidadLibre::class, (int) $bloque->id, 'unidades_libres', null, self::datos($bloque));

        return $bloque;
    }

    /** @return array{rack_id:int, unidad_inicial:int, cantidad:int, etiqueta:?string} */
    public static function datos(MapaRedRackUnidadLibre $b): array
    {
        return ['rack_id' => $b->rack_id, 'unidad_inicial' => $b->unidad_inicial, 'cantidad' => $b->cantidad, 'etiqueta' => $b->etiqueta];
    }

    /** Los bloques de todos los racks de un site, como los pide la pantalla. */
    public static function delSite(int $site): array
    {
        $racks = MapaRedDevice::where('layer_id', $site)->where('type', 'rack')->pluck('id');

        return MapaRedRackUnidadLibre::whereIn('rack_id', $racks)->orderBy('rack_id')->orderBy('unidad_inicial')->get()
            ->map(fn ($b) => ['id' => (int) $b->id] + self::datos($b))->values()->all();
    }

    /** @return array<int, array{0:string, 1:int, 2:int}>  [nombre, U inicial, alto] de equipos y bloques */
    private static function ocupados(MapaRedDevice $rack, int $capacidad, ?int $ignorarId): array
    {
        $equipos = MapaRedDevice::where('parent_id', $rack->id)->get()->keyBy('id');
        $layout = DisposicionRack::layoutEfectivo($equipos->map(fn ($e) => [
            'id' => (int) $e->id, 'type' => (string) $e->type, 'rack_u' => $e->rack_u, 'alto_u' => DisposicionRack::alto($e),
        ])->values()->all(), $capacidad);

        $ocupados = [];
        foreach ($layout as $id => $lugar) {
            $ocupados[] = ["«{$equipos[$id]->name}»", $lugar['rack_u'], $lugar['alto_u']];
        }

        $bloques = MapaRedRackUnidadLibre::where('rack_id', $rack->id)
            ->when($ignorarId, fn ($q) => $q->where('id', '!=', $ignorarId))
            ->orderBy('unidad_inicial')->get();
        foreach ($bloques as $b) {
            $ocupados[] = ['otras unidades libres', $b->unidad_inicial, $b->cantidad];
        }

        return $ocupados;
    }
}
