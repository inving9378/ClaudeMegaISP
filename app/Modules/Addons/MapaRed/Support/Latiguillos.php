<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedCuarto;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use App\Modules\Addons\MapaRed\Models\MapaRedRutaRejilla;

/**
 * #1499 (M-S9 F4b, parte de #1456) — datos propios del latiguillo (conexión puerto-a-puerto):
 * largo calculado desde su trazo + holgura (editable a mano), conector por extremo
 * tomado del puerto con aviso APC/UPC, y estado planeado/instalado con quién y cuándo.
 */
class Latiguillos
{
    public const CONECTORES = ['SC/APC', 'SC/UPC', 'LC/APC', 'LC/UPC'];
    public const ESTADOS = ['planeado', 'instalado'];

    /** Conexión del site (404 si no es de ese site). */
    public static function conexion(int $site, int $id): MapaRedDevicePortConnection
    {
        return MapaRedDevicePortConnection::withoutGlobalScopes()->where('layer_id', $site)->findOrFail($id);
    }

    /**
     * Recalcula largo_calculado_m = largo en px × metros_por_px + holgura; null si falta trazo o escala (entonces
     * queda el largo manual). #2044: con las rejillas visibles el px sale de la ruta por rejillas; ocultas, del trazo
     * por pasillos que dibuja el lienzo ($trazoPx, el servidor no lo conoce). $guardar=false solo lo calcula.
     */
    public static function recalcular(MapaRedDevicePortConnection $c, ?float $trazoPx = null, bool $guardar = true): MapaRedDevicePortConnection
    {
        $px = config('mapared.rejillas_visibles')
            ? MapaRedRutaRejilla::where('connection_id', $c->id)->value('largo_px')
            : ($trazoPx > 0 ? $trazoPx : null);
        $cuarto = MapaRedCuarto::where('layer_id', $c->layer_id)->first();
        $largo = null;
        if ($px !== null && $cuarto && $cuarto->metros_por_px) {
            $holgura = $c->holgura_m ?? $cuarto->holgura_m ?? 0;
            $largo = round((float) $px * $cuarto->metros_por_px + $holgura, 2);
        }
        $c->largo_calculado_m = $largo;
        if ($guardar) {
            $c->save();
        }

        return $c;
    }

    /** Conector por extremo tomado del puerto de cada lado (solo si el extremo es un puerto). */
    public static function conectoresDePuertos(MapaRedDevicePortConnection $c): array
    {
        // #2220: el puerto guarda «sc_apc»; el latiguillo usa «SC/APC».
        $de = function (string $tipo, $id): ?string {
            $v = $tipo === MapaRedDevicePort::class && $id
                ? MapaRedDevicePort::withoutGlobalScopes()->whereKey($id)->value('conector_tipo') : null;

            return $v ? strtoupper(str_replace('_', '/', $v)) : null;
        };

        return ['a' => $de((string) $c->from_type, $c->from_id), 'b' => $de((string) $c->to_type, $c->to_id)];
    }

    /**
     * Aviso si un extremo es APC y el otro UPC unidos DIRECTO (daña la férula y mete pérdida). #2839: si la forma
     * difiere (LC contra SC) la unión ya lleva un jumper híbrido y APC/UPC es normal → sin aviso. null si no hay problema.
     */
    public static function avisoPulido(?string $a, ?string $b): ?string
    {
        $p = fn (?string $x) => $x && str_contains($x, '/') ? strtoupper(explode('/', $x)[1]) : null;
        $f = fn (?string $x) => $x && str_contains($x, '/') ? strtoupper(explode('/', $x)[0]) : null;
        $pa = $p($a);
        $pb = $p($b);
        if ($f($a) && $f($b) && $f($a) !== $f($b)) {
            return null;
        }
        if ($pa && $pb && $pa !== $pb && in_array($pa, ['APC', 'UPC']) && in_array($pb, ['APC', 'UPC'])) {
            return "Los extremos no combinan: $a con $b (APC con UPC daña la férula y mete pérdida).";
        }

        return null;
    }

    /** #2839 — ¿esta unión necesita un jumper híbrido (formas distintas, p. ej. LC en el equipo y SC en el ODF)? */
    public static function requiereJumperHibrido(?string $a, ?string $b): bool
    {
        $f = fn (?string $x) => $x && str_contains($x, '/') ? strtoupper(explode('/', $x)[0]) : null;

        return $f($a) !== null && $f($b) !== null && $f($a) !== $f($b);
    }

    /** #2220 — solo para el aviso (no se guarda): un puerto óptico sin dato es APC. */
    private static function porDefecto(MapaRedDevicePortConnection $c, string $lado): ?string
    {
        if ((string) $c->{"{$lado}_type"} !== MapaRedDevicePort::class || ! $c->{"{$lado}_id"}) {
            return null;
        }
        $p = MapaRedDevicePort::withoutGlobalScopes()->with('device')->find($c->{"{$lado}_id"});
        $pulido = $p ? TipoConector::pulido($p->conector_tipo, $p->device?->type, $p->type, $p->transfer, (string) $p->name) : null;

        return $pulido ? 'SC/' . strtoupper($pulido) : null;
    }

    /** Edita largo manual, holgura, conectores, etiqueta, color y nota; si no se indican conectores toma los del puerto. */
    public static function guardar(MapaRedDevicePortConnection $c, array $d, ?float $trazoPx = null): array
    {
        $campos = array_intersect_key($d, array_flip(['largo_manual_m', 'holgura_m', 'conector_a', 'conector_b', 'etiqueta', 'color', 'nota']));
        $c->fill($campos);
        $puertos = self::conectoresDePuertos($c);
        $c->conector_a = $c->conector_a ?: $puertos['a'];
        $c->conector_b = $c->conector_b ?: $puertos['b'];
        $c->save();
        if (array_key_exists('holgura_m', $campos) || ! config('mapared.rejillas_visibles')) {
            self::recalcular($c, $trazoPx);
        }

        return self::datos($c->fresh());
    }

    /** Marca planeado|instalado; al instalar guarda quién y cuándo, al planear los limpia. */
    public static function marcar(MapaRedDevicePortConnection $c, string $estado, ?int $usuario): array
    {
        $c->estado = $estado;
        $c->instalado_por = $estado === 'instalado' ? $usuario : null;
        $c->instalado_at = $estado === 'instalado' ? now() : null;
        $c->save();

        return self::datos($c);
    }

    public static function datos(MapaRedDevicePortConnection $c): array
    {
        $a = $c->conector_a ?: self::conectoresDePuertos($c)['a'];
        $b = $c->conector_b ?: self::conectoresDePuertos($c)['b'];

        return [
            'id' => $c->id,
            'largo_calculado_m' => $c->largo_calculado_m,
            'holgura_m' => $c->holgura_m,
            'largo_manual_m' => $c->largo_manual_m,
            'largo_m' => $c->largo_manual_m ?? $c->largo_calculado_m,
            'conector_a' => $a,
            'conector_b' => $b,
            'aviso' => self::avisoPulido($a ?? self::porDefecto($c, 'from'), $b ?? self::porDefecto($c, 'to')),
            'color' => $c->color,
            'etiqueta' => $c->etiqueta,
            'nota' => $c->nota,
            'estado' => $c->estado ?: 'planeado',
            'instalado_por' => $c->instalado_por,
            'instalado_at' => $c->instalado_at,
        ];
    }
}
