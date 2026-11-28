<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Support\Facades\DB;

/**
 * Item #1629 (cajas F-B) — ficha de caja de SOLO LECTURA sobre el modelo VIEJO.
 *
 * Reutiliza el caminador de F1 (RutaLuzService::haciaCaja) sin modificarlo: el nivel de la caja NO es
 * mapared_layers.level (zoom), se infiere por la profundidad de sus splitters en el camino desde el PON.
 * Si no hay camino al PON, el nivel es «sin determinar» (no se adivina).
 */
class FichaCajaService
{
    public const SIN_DETERMINAR = 'sin determinar';

    public function __construct(private RutaLuzService $ruta)
    {
    }

    public function ficha(int $layerId): array
    {
        $capa = DB::table('mapared_layers')->where('id', $layerId)->first(['id', 'type', 'dialog', 'text', 'codigo_qr']);
        if (! $capa || $capa->type !== 'marker') {
            return ['caja_id' => $layerId, 'existe' => false, 'motivo' => 'La caja no existe en el mapa.'];
        }
        $tipo = match ($capa->dialog) {
            'junction_box' => 'mufa_empalme', 'service_box' => 'nap', 'site' => 'site', default => 'otro',
        };

        $luz = $this->ruta->haciaCaja($layerId);
        $ponPorFibra = $splittersCamino = $fibrasEntrada = [];
        foreach ($luz['puertos_pon'] as $pon) {
            foreach ($pon['camino'] as $nd) {
                if ($nd['tipo'] === 'splitter' && $nd['caja_id'] === $layerId) {
                    $splittersCamino[$nd['puerto_id']] ??= ['nivel' => $nd['nivel'], 'relacion' => $nd['relacion'], 'pons' => []];
                    $splittersCamino[$nd['puerto_id']]['pons'][] = $pon['puerto_id'];
                }
                if ($nd['tipo'] === 'tramo' && $nd['fibra_id']) {
                    $fibrasEntrada[(int) $nd['fibra_id']] = true;
                }
            }
        }

        $dispositivos = DB::table('mapared_devices')->where('layer_id', $layerId)->orderBy('id')->get(['id', 'name', 'type']);
        $porDisp = [];
        if ($dispositivos->isNotEmpty()) {
            foreach (DB::table('mapared_devices_ports')->whereIn('device_id', $dispositivos->pluck('id'))->orderBy('id')->get(['id', 'device_id', 'type']) as $p) {
                $porDisp[$p->device_id][] = $p;
            }
        }

        $puertos = $this->puertos($dispositivos->pluck('id')->all());

        $splitters = [];
        $niveles = [];
        foreach ($dispositivos->where('type', 'splitter') as $d) {
            $ps = $porDisp[$d->id] ?? [];
            $entrada = collect($ps)->firstWhere('type', 'in');
            $camino = $entrada ? ($splittersCamino[$entrada->id] ?? null) : null;
            $nivel = $camino['nivel'] ?? null;
            if ($nivel) {
                $niveles[] = (int) substr($nivel, 1);
            }
            $salidas = count(array_filter($ps, fn ($p) => $p->type === 'out'));
            $splitters[] = [
                'device_id' => (int) $d->id,
                'nombre' => $d->name,
                'relacion' => $salidas > 0 ? '1:'.$salidas : null,
                'nivel' => $nivel ?? self::SIN_DETERMINAR,
                'razon' => $nivel
                    ? 'Es el splitter n.º '.substr($nivel, 1).' en el camino desde el puerto PON.'
                    : 'Sin camino conocido hasta un puerto PON (cadena incompleta); no se infiere nivel.',
            ];
        }
        sort($niveles);
        $niveles = array_values(array_unique($niveles));

        [$estado, $nivelCaja] = match (true) {
            $splitters === [] => ['empalme', 'N0 (sin splitter)'],
            $niveles === [] => ['sin_clasificar', self::SIN_DETERMINAR],
            default => [implode('+', array_map(fn ($n) => 'N'.$n, $niveles)), 'N'.$niveles[0]],
        };

        $uniones = DB::table('mapared_devices_ports_connections')->where('layer_id', $layerId)->get(['from_type', 'from_id', 'to_type', 'to_id']);
        $F = MapaRedFiber::class;
        $idsFibra = [];
        $fusiones = [];
        foreach ($uniones as $u) {
            foreach ([[$u->from_type, $u->from_id], [$u->to_type, $u->to_id]] as [$t, $i]) {
                if ($t === $F) {
                    $idsFibra[(int) $i] = true;
                }
            }
            if ($u->from_type === $F && $u->to_type === $F) {
                $fusiones[] = ['hilo_a' => (int) $u->from_id, 'hilo_b' => (int) $u->to_id];
            }
        }
        $cortes = DB::table('mapared_fibers_cut')->where('layer_id', $layerId)->get(['fiber_id', 'state']);
        foreach ($cortes as $c) {
            $idsFibra[(int) $c->fiber_id] = true;
        }
        $hilos = DB::table('mapared_fibers')->whereIn('id', array_keys($idsFibra))->get(['id', 'buffer', 'number', 'color', 'fiber_id'])->keyBy('id');
        $hilo = fn (int $id) => ($h = $hilos[$id] ?? null) ? [
            'hilo_id' => $id, 'cable_id' => $h->fiber_id ? (int) $h->fiber_id : null,
            'tubo' => $h->buffer, 'numero' => $h->number !== null ? (int) $h->number : null, 'color' => $h->color,
        ] : ['hilo_id' => $id];

        // #1651: un mismo hilo físico (cable+tubo+número) puede tener dos filas/conexiones; se lista una sola vez.
        $entradas = $salidas = $vistos = [];
        foreach (array_keys($idsFibra) as $id) {
            $h = $hilo($id);
            $clave = isset($h['cable_id'], $h['numero']) ? $h['cable_id'].'|'.($h['tubo'] ?? '').'|'.$h['numero'] : 'id'.$id;
            $lado = isset($fibrasEntrada[$id]) ? 'e' : 's';
            if (isset($vistos[$lado.$clave])) {
                continue;
            }
            $vistos[$lado.$clave] = true;
            if ($lado === 'e') {
                $entradas[] = $h;
            } else {
                $salidas[] = $h;
            }
        }

        return [
            'caja_id' => $layerId,
            'existe' => true,
            'etiqueta' => $capa->text ?: null,
            'tipo' => $tipo,
            'codigo_qr' => $capa->codigo_qr ?: null,
            'nivel' => $nivelCaja,
            'estado_nivel' => $estado,
            'puertos' => $puertos,
            'bandejas' => $dispositivos->where('type', 'charole')->map(fn ($d) => ['device_id' => (int) $d->id, 'nombre' => $d->name])->values()->all(),
            'splitters' => $splitters,
            'hilos_entrada' => $entradas,
            'hilos_salida' => $salidas,
            'fusiones' => array_map(fn ($f) => ['a' => $hilo($f['hilo_a']), 'b' => $hilo($f['hilo_b'])], $fusiones),
            'cortes' => $cortes->map(fn ($c) => $hilo((int) $c->fiber_id) + ['estado' => $c->state])->all(),
            'alimentada_por' => array_map(fn ($p) => ['puerto_id' => $p['puerto_id'], 'origen' => $p['origen'], 'etiqueta' => $this->etiquetaPon($p['origen'])], $luz['puertos_pon']),
            'truncado' => $luz['truncado'],
            'aviso' => RutaLuzService::AVISO,
        ];
    }

    /**
     * #1652 — puertos de salida (splitter «out» y «drop_out») de la caja y cuántos tienen una unión. Aditivo.
     */
    private function puertos(array $deviceIds): array
    {
        if ($deviceIds === []) {
            return ['total' => 0, 'ocupados' => 0, 'libres' => 0];
        }
        $ids = DB::table('mapared_devices_ports')->whereIn('device_id', $deviceIds)->whereIn('type', ['out', 'drop_out'])->pluck('id')->all();
        if ($ids === []) {
            return ['total' => 0, 'ocupados' => 0, 'libres' => 0];
        }
        $P = \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class;
        $usados = DB::table('mapared_devices_ports_connections')
            ->where(fn ($q) => $q->where('from_type', $P)->whereIn('from_id', $ids))
            ->orWhere(fn ($q) => $q->where('to_type', $P)->whereIn('to_id', $ids))
            ->get(['from_type', 'from_id', 'to_type', 'to_id']);
        $set = array_flip($ids);
        $ocupados = [];
        foreach ($usados as $u) {
            if ($u->from_type === $P && isset($set[$u->from_id])) {
                $ocupados[$u->from_id] = true;
            }
            if ($u->to_type === $P && isset($set[$u->to_id])) {
                $ocupados[$u->to_id] = true;
            }
        }

        return ['total' => count($ids), 'ocupados' => count($ocupados), 'libres' => count($ids) - count($ocupados)];
    }

    /** #1651: «OLT <equipo> · tarjeta X / puerto Y» (solo nombres de equipo, nunca clientes). */
    private function etiquetaPon(?array $o): ?string
    {
        if (! $o) {
            return null;
        }
        $partes = ['OLT '.($o['olt'] ?: 's/n')];
        $tp = array_filter([($o['tarjeta'] ?? '') !== '' && $o['tarjeta'] !== null ? 'tarjeta '.$o['tarjeta'] : null, ($o['puerto'] ?? '') !== '' && $o['puerto'] !== null ? 'puerto '.$o['puerto'] : null]);

        return implode(' · ', array_filter([$partes[0], $tp ? implode(' / ', $tp) : null]));
    }
}
