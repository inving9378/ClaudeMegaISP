<?php

namespace App\Modules\Addons\MapaRed\Support;

use Illuminate\Support\Facades\DB;

/**
 * #2067 — regla ÚNICA de la cara de un puerto. Gemelo JS: resources/js/components/module/mapared/helper/caraPuerto.js.
 *
 * Los cables que vienen del ducto SOLO entran por la parte TRASERA de un organizador (ODF o panel de parcheo);
 * el frente queda para los jumpers. Un puerto es trasero si su `vista` es 'atras' o, cuando no tiene `vista`
 * (datos del mapa viejo), si es de su lado `out`: ahí es donde el mapa viejo conecta los hilos de los cables
 * (el lado `in` recibe los jumpers de la OLT).
 */
class CaraPuerto
{
    public const ORGANIZADORES = ['odf', 'organizer'];

    /** Lado trasero de un organizador cuyos puertos no tienen `vista`. */
    public const LADO_TRASERO = 'out';

    public const AVISO_EQUIPO = 'Este equipo no recibe troncales por atrás; usa su ODF. Los cables del ducto solo se conectan a la parte trasera de un organizador.';

    public const AVISO_FRENTE = 'Ese no es un puerto trasero: el frente queda para los jumpers. Los cables del ducto solo se conectan por atrás.';

    public static function esOrganizador(?string $tipo): bool
    {
        return in_array((string) $tipo, self::ORGANIZADORES, true);
    }

    public static function esTrasero(?string $tipoEquipo, ?string $vista, ?string $tipoPuerto): bool
    {
        return self::esOrganizador($tipoEquipo) && ($vista === 'atras' || ($vista === null && $tipoPuerto === self::LADO_TRASERO));
    }

    /** Puertos traseros del equipo en su orden (cruza charolas: el orden es el del equipo completo). */
    public static function traseros(int $equipo, ?string $tipo = null)
    {
        $tipo ??= (string) DB::table('mapared_devices')->where('id', $equipo)->value('type');

        // `*`: `vista` puede no existir todavía y así no se consulta el esquema (#2245).
        return DB::table('mapared_devices_ports')->where('device_id', $equipo)->orderBy('id')->get()
            ->filter(fn ($p) => self::esTrasero($tipo, $p->vista ?? null, $p->type))
            ->map(fn ($p) => (object) ['id' => $p->id, 'name' => $p->name])->values();
    }
}
