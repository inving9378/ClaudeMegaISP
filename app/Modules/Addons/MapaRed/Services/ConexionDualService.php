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

    /**
     * #3057 — conecta UN solo lado (A o B) de un puerto dual a un puerto libre de ODF, independiente del otro lado.
     * Decisión de esquema: sin migración; el lado ya vive en `data.dual.lado` (mismo contrato que `conectar`),
     * y el `par` se reutiliza si el otro lado ya está conectado.
     *
     * @throws ValidationException
     */
    public function conectarLado(int $layerId, int $puertoId, int $odfId, string $lado): MapaRedDevicePortConnection
    {
        if (! in_array($lado, ['A', 'B'], true)) {
            $this->falla('El lado debe ser A o B.');
        }
        if ($puertoId === $odfId) {
            $this->falla('El puerto de ODF debe ser distinto al del equipo.');
        }

        return DB::transaction(function () use ($layerId, $puertoId, $odfId, $lado) {
            $ids = [$puertoId, $odfId];
            sort($ids);
            $puertos = MapaRedDevicePort::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($puertos->count() !== 2) {
                $this->falla('Alguno de los puertos no existe.');
            }
            $equipo = $puertos[$puertoId];
            $odf = $puertos[$odfId];
            if ($equipo->transceiver_modo !== 'dual') {
                $this->falla('El puerto no tiene un transceiver dual: conéctalo con una sola línea.');
            }
            $esPuerto = fn ($c, $id) => ($c->from_id === $id && $c->from_type === MapaRedDevicePort::class)
                || ($c->to_id === $id && $c->to_type === MapaRedDevicePort::class);
            $conexiones = MapaRedDevicePortConnection::where(function ($q) use ($ids) {
                $q->where(fn ($w) => $w->where('from_type', MapaRedDevicePort::class)->whereIn('from_id', $ids))
                    ->orWhere(fn ($w) => $w->where('to_type', MapaRedDevicePort::class)->whereIn('to_id', $ids));
            })->get();
            if ($conexiones->contains(fn ($c) => $esPuerto($c, $odfId))) {
                $this->falla("El puerto {$odf->name} del ODF ya está ocupado.");
            }
            $delEquipo = $conexiones->filter(fn ($c) => $esPuerto($c, $puertoId));
            if ($delEquipo->contains(fn ($c) => ($c->data['dual']['lado'] ?? null) === $lado)) {
                $this->falla("El lado {$lado} del puerto ya tiene una conexión.");
            }
            if ($delEquipo->contains(fn ($c) => ! isset($c->data['dual']['lado']))) {
                $this->falla('El puerto ya tiene una conexión simple.');
            }
            $par = $delEquipo->first()->data['dual']['par'] ?? (string) \Illuminate\Support\Str::uuid();
            $conector = fn (MapaRedDevicePort $p) => $p->conector_forma_efectiva . '/' . $p->pulido_efectivo;

            return MapaRedDevicePortConnection::forceCreate([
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
        });
    }

    /**
     * #3292 — PUT que mueve una línea dual. El extremo del ODF se mueve solo (los lados son independientes, #3057);
     * el del SFP arrastra al otro lado del par, para no dejar media conexión en el puerto anterior. Va dentro de
     * la transacción de quien llama.
     *
     * @return array `from_element`/`to_element` que debe llevar la línea movida
     *
     * @throws ValidationException
     */
    public function moverPar(MapaRedDevicePortConnection $conexion, array $fila): array
    {
        $esSfpDual = fn (?MapaRedDevicePort $p) => $p?->transceiver_modo === 'dual' && $p->device?->type !== 'organizer';
        $puerto = fn ($tipo, $id) => $tipo === MapaRedDevicePort::class ? MapaRedDevicePort::with('device')->find($id) : null;
        $elementos = [];
        foreach (['from', 'to'] as $extremo) {
            $anterior = $puerto($conexion->{"{$extremo}_type"}, $conexion->{"{$extremo}_id"});
            $nuevo = $puerto($fila["{$extremo}_type"] ?? null, $fila["{$extremo}_id"] ?? null);
            if ($anterior && $nuevo && $anterior->id === $nuevo->id) {
                continue;
            }
            if (! $esSfpDual($anterior)) {
                if ($esSfpDual($nuevo)) {
                    $this->falla('Un SFP dual solo se conecta a dos puertos de un ODF (A y B).');
                }
                continue;
            }
            if (! $esSfpDual($nuevo)) {
                $this->falla('Una conexión dual solo se puede mover a otro puerto SFP dual.');
            }
            if (MapaRedDevicePortConnection::where(fn ($q) => $q->where('from_type', MapaRedDevicePort::class)->where('from_id', $nuevo->id))
                ->orWhere(fn ($q) => $q->where('to_type', MapaRedDevicePort::class)->where('to_id', $nuevo->id))->exists()) {
                $this->falla('El puerto ya tiene una conexión.');
            }
            $elementos["{$extremo}_element"] = $nuevo->element_id;
            MapaRedDevicePortConnection::where('id', '!=', $conexion->id)
                ->where('data->dual->par', data_get($conexion->data, 'dual.par'))
                ->where("{$extremo}_type", MapaRedDevicePort::class)->where("{$extremo}_id", $anterior->id)
                ->get()->each->update(["{$extremo}_id" => $nuevo->id, "{$extremo}_element" => $nuevo->element_id]);
        }

        return $elementos;
    }

    private function falla(string $mensaje): never
    {
        throw ValidationException::withMessages(['puerto' => $mensaje]);
    }
}
