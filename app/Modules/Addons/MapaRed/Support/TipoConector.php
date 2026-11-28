<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use Illuminate\Support\Facades\DB;

/**
 * #2220 — punto único del tipo de conector (APC o UPC) de un puerto. El dato es `conector_tipo` del puerto
 * (sc_apc, sc_upc, lc_apc, lc_upc); un puerto óptico sin dato es APC. Gemelo JS: helper/tipoConector.js.
 */
class TipoConector
{
    public const PULIDOS = ['apc', 'upc'];

    private const EQUIPOS_DE_FIBRA = ['organizer', 'odf', 'splitter'];

    /** ¿El puerto lleva fibra? Organizador, ODF y splitter completos; OLT salvo consola; en lo demás, solo SFP/PON. */
    public static function esOptico(?string $tipoEquipo, ?string $tipoPuerto, $transfer = null, ?string $nombre = null): bool
    {
        if (in_array($tipoEquipo, self::EQUIPOS_DE_FIBRA, true)) {
            return true;
        }
        if ($tipoPuerto === 'console') {
            return false;
        }

        return $tipoEquipo === 'olt' || ! empty($transfer) || preg_match('/^\s*(SFP|QSFP|PON)/i', (string) $nombre) === 1;
    }

    /** 'apc' | 'upc' | null (puerto que no es de fibra). */
    public static function pulido(?string $conector, ?string $tipoEquipo, ?string $tipoPuerto = null, $transfer = null, ?string $nombre = null): ?string
    {
        if (! self::esOptico($tipoEquipo, $tipoPuerto, $transfer, $nombre)) {
            return null;
        }

        return str_ends_with(strtolower((string) $conector), 'upc') ? 'upc' : 'apc';
    }

    /**
     * Pone el mismo tipo a todos los puertos ópticos del equipo, conservando la forma (SC o LC) que ya tuvieran.
     *
     * @return int puertos cambiados
     */
    public static function aplicar(MapaRedDevice $equipo, string $pulido): int
    {
        if (! in_array($pulido, self::PULIDOS, true)) {
            return 0;
        }
        // La forma de partida de un puerto sin dato: SC en fibra pasiva y OLT, LC en los SFP de switch y router.
        $forma = in_array($equipo->type, ['switch', 'router'], true) ? 'lc' : 'sc';
        $puertos = $equipo->ports()->get()
            ->filter(fn ($p) => self::esOptico($equipo->type, $p->type, $p->transfer, (string) $p->name));

        return DB::transaction(function () use ($equipo, $puertos, $pulido, $forma) {
            $cambiados = 0;
            $grupos = $puertos->groupBy(fn ($p) => (explode('_', (string) $p->conector_tipo)[0] ?: $forma) . '_' . $pulido);
            foreach ($grupos as $valor => $grupo) {
                $cambiados += $equipo->ports()->whereIn('id', $grupo->pluck('id'))->update(['conector_tipo' => $valor]);
            }

            return $cambiados;
        });
    }
}
