<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2840 (F4b de #2824) — conexión de un puerto SFP dual a DOS puertos del ODF (A y B).
 *
 * Aditivo: no cambia la ocupación; cada línea es una conexión puerto→puerto normal, así que el ODF
 * ya muestra ambos puertos ocupados. Un puerto simple sigue conectándose con el flujo de siempre (una línea).
 * Las dos filas comparten `data.dual = {par, lado}` y llevan el color del pulido del extremo ODF de su línea.
 */
class ConexionDualService
{
    public const COLOR_PULIDO = ['APC' => '#22c55e', 'UPC' => '#3b82f6'];

    /**
     * @return MapaRedDevicePortConnection[] [A, B]
     *
     * @throws ValidationException
     */
    public function conectar(int $layerId, int $puertoId, int $odfAId, int $odfBId): array
    {
        if ($odfAId === $odfBId) {
            $this->falla('Los puertos A y B del ODF deben ser distintos.');
        }

        return DB::transaction(function () use ($layerId, $puertoId, $odfAId, $odfBId) {
            $ids = [$puertoId, $odfAId, $odfBId];
            sort($ids);
            $puertos = MapaRedDevicePort::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($puertos->count() !== 3) {
                $this->falla('Alguno de los puertos no existe.');
            }
            $equipo = $puertos[$puertoId];
            if ($equipo->transceiver_modo !== 'dual') {
                $this->falla('El puerto no tiene un transceiver dual: conéctalo con una sola línea.');
            }
            $ocupados = MapaRedDevicePortConnection::where(function ($q) use ($ids) {
                $q->where(fn ($w) => $w->where('from_type', MapaRedDevicePort::class)->whereIn('from_id', $ids))
                    ->orWhere(fn ($w) => $w->where('to_type', MapaRedDevicePort::class)->whereIn('to_id', $ids));
            })->get();
            foreach ([$odfAId, $odfBId] as $odf) {
                if ($ocupados->contains(fn ($c) => ($c->from_id === $odf && $c->from_type === MapaRedDevicePort::class) || ($c->to_id === $odf && $c->to_type === MapaRedDevicePort::class))) {
                    $this->falla("El puerto {$puertos[$odf]->name} del ODF ya está ocupado.");
                }
            }
            if ($ocupados->contains(fn ($c) => ($c->from_id === $puertoId && $c->from_type === MapaRedDevicePort::class) || ($c->to_id === $puertoId && $c->to_type === MapaRedDevicePort::class))) {
                $this->falla('El puerto ya tiene una conexión.');
            }

            $par = (string) \Illuminate\Support\Str::uuid();
            $filas = [];
            foreach (['A' => $odfAId, 'B' => $odfBId] as $lado => $odfId) {
                $odf = $puertos[$odfId];
                $conector = fn (MapaRedDevicePort $p) => $p->conector_forma_efectiva . '/' . $p->pulido_efectivo;
                $filas[] = MapaRedDevicePortConnection::forceCreate([
                    'layer_id' => $layerId,
                    'from_type' => MapaRedDevicePort::class,
                    'from_id' => $puertoId,
                    'to_type' => MapaRedDevicePort::class,
                    'to_id' => $odfId,
                    'from_element' => $equipo->element_id,
                    'to_element' => $odf->element_id,
                    'color' => self::COLOR_PULIDO[$odf->pulido_efectivo],
                    'conector_a' => $conector($equipo),
                    'conector_b' => $conector($odf),
                    'data' => ['dual' => ['par' => $par, 'lado' => $lado]],
                ]);
            }

            return $filas;
        });
    }

    private function falla(string $mensaje): never
    {
        throw ValidationException::withMessages(['puerto' => $mensaje]);
    }
}
