<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Illuminate\Support\Facades\DB;

/**
 * #2403 — liga en el mapa a los clientes con nomenclatura «limpia» (criterio de la simulación de #2346): pone al
 * cliente en la salida N del splitter de su caja NAP con la misma forma que deja el mapa al unir a mano
 * (equipo `client` bajo la charola → puerto `in` con el cliente → conexión splitter→cliente).
 * Solo dev; cada fila creada se devuelve para registrarla y poder revertir solo lo creado.
 */
class LigadoNomenclaturaService
{
    private const PORT = MapaRedDevicePort::class;

    /**
     * Clientes limpios (con ese estado), ordenados por id de fila de nomenclatura.
     *
     * @return array<int,array{fila:int,client_id:int,cmi:int,layer:int,n:int,salida_port:int,charola:?int,puerto_cliente:?int,equipo_cliente:?int}>
     */
    public function candidatos(string $estado = 'Activo'): array
    {
        $capas = DB::table('mapared_layers')->get(['id', 'dialog', 'classification'])->keyBy('id');
        $filas = DB::table('nomenclatures')->orderBy('id')->get(['id', 'name', 'client_id', 'mapared_layer_id'])->keyBy('id');
        $clientes = DB::table('clients')->get(['id', 'deleted_at'])->keyBy('id');
        $cmi = [];
        foreach (DB::table('client_main_information')->whereNull('deleted_at')->get(['id', 'client_id', 'estado']) as $c) {
            $cmi[(int) $c->client_id][] = $c;
        }
        $fichaDe = [];
        $fichasEnFila = [];
        foreach (DB::table('client_additional_information')->whereNull('deleted_at')->get(['client_id', 'box_nomenclator']) as $a) {
            $v = trim((string) $a->box_nomenclator);
            if ($v === '') {
                continue;
            }
            $fichaDe[(int) $a->client_id] = $v;
            if (ctype_digit($v)) {
                $fichasEnFila[(int) $v][(int) $a->client_id] = 1;
            }
        }

        $layers = DB::table('mapared_devices')->where('type', 'splitter')->whereNotNull('layer_id')->pluck('layer_id')
            ->merge(DB::table('mapared_caja_salidas')->pluck('layer_id'))->unique()->map(fn ($i) => (int) $i)->values();
        $puertos = [];
        foreach ($layers->chunk(100) as $lote) {
            $puertos += app(PuertoClienteService::class)->puertosDeCajas($lote->all());
        }
        $nSplit = [];
        $salidaPort = [];
        foreach (DB::table('mapared_devices as d')->join('mapared_devices_ports as p', 'p.device_id', '=', 'd.id')->where('d.type', 'splitter')->where('p.type', 'out')->get(['d.layer_id', 'd.id as did', 'p.id as pid', 'p.name']) as $r) {
            if (ctype_digit((string) $r->name)) {
                $nSplit[(int) $r->layer_id][(int) $r->name]['d'.$r->did] = 1;
                $salidaPort[(int) $r->layer_id][(int) $r->name] = (int) $r->pid;
            }
        }
        foreach (DB::table('mapared_caja_salidas')->get(['layer_id', 'splitter_id', 'salida']) as $r) {
            $nSplit[(int) $r->layer_id][(int) $r->salida]['c'.$r->splitter_id] = 1;
        }

        $enSalida = [];
        foreach ($puertos as $l => $ps) {
            foreach ($ps as $n => $ocs) {
                foreach ($ocs as $o) {
                    if ($o > 0) {
                        $enSalida[$o]["$l:$n"] = 1;
                    }
                }
            }
        }
        $unidos = [];
        foreach (DB::table('mapared_devices_ports_connections')->get(['from_type', 'from_id', 'to_type', 'to_id']) as $c) {
            foreach (['from', 'to'] as $s) {
                if ($c->{"{$s}_type"} === self::PORT) {
                    $unidos[(int) $c->{"{$s}_id"}] = 1;
                }
            }
        }
        $bandeja = [];
        $unidoCli = [];
        $portCli = [];
        foreach (DB::table('mapared_devices_ports as p')->leftJoin('mapared_devices as d', 'd.id', '=', 'p.device_id')->whereNotNull('p.client_id')
            ->get(['p.id', 'p.client_id', 'p.device_id', 'd.type', 'd.layer_id']) as $p) {
            if ($p->layer_id) {
                $bandeja[(int) $p->client_id][(int) $p->layer_id] = 1;
                $portCli[(int) $p->client_id][(int) $p->layer_id] = [(int) $p->id, (int) $p->device_id];
            }
            if (isset($unidos[(int) $p->id])) {
                $unidoCli[(int) $p->client_id] = 1;
            }
        }
        $filasDeCliente = [];
        $reclamo = [];
        foreach ($filas as $f) {
            if ($f->client_id === null) {
                continue;
            }
            $filasDeCliente[(int) $f->client_id][] = (int) $f->id;
            $n = PuertoClienteService::puertoDeNombre($f->name);
            if ($f->mapared_layer_id && $n !== null) {
                $reclamo[$f->mapared_layer_id.':'.$n]['c'.$f->client_id] = 1;
            }
        }
        foreach ($fichaDe as $cid => $v) {
            $f = ctype_digit($v) ? ($filas[(int) $v] ?? null) : null;
            if ($f && $f->client_id === null && $f->mapared_layer_id && ($n = PuertoClienteService::puertoDeNombre($f->name)) !== null) {
                $reclamo[$f->mapared_layer_id.':'.$n]['c'.$cid] = 1;
            }
        }
        $charolas = DB::table('mapared_devices')->where('type', 'charole')->orderBy('id')->get(['id', 'layer_id'])->groupBy('layer_id')->map(fn ($g) => (int) $g->first()->id);

        $limpio = function (object $f, int $cid, bool $deCatalogo) use ($capas, $clientes, $cmi, $puertos, $nSplit, $enSalida, $bandeja, $unidoCli, $reclamo, $fichaDe, $filasDeCliente, $fichasEnFila): ?array {
            $c = $clientes[$cid] ?? null;
            if (! $c || $c->deleted_at || empty($cmi[$cid]) || ! $f->mapared_layer_id) {
                return null;
            }
            $l = (int) $f->mapared_layer_id;
            $capa = $capas[$l] ?? null;
            if (! $capa || $capa->dialog !== 'service_box' || $capa->classification !== 'network') {
                return null;
            }
            $n = PuertoClienteService::puertoDeNombre($f->name);
            if ($n === null || empty($puertos[$l]) || ! isset($puertos[$l][$n]) || count($cmi[$cid]) > 1) {
                return null;
            }
            $yo = (int) $cmi[$cid][0]->id;
            $ocs = $puertos[$l][$n];
            if ($ocs || isset($enSalida[$yo]) || isset($unidoCli[$yo]) || array_diff(array_keys($bandeja[$yo] ?? []), [$l])) {
                return null;
            }
            if (count($nSplit[$l][$n] ?? []) > 1 || count($reclamo["$l:$n"] ?? []) > 1) {
                return null;
            }
            if ($deCatalogo) {
                if (count($filasDeCliente[$cid]) > 1 || ($fichaDe[$cid] ?? '') !== (string) $f->id) {
                    return null;
                }
            } elseif (! empty($filasDeCliente[$cid]) || count($fichasEnFila[(int) $f->id] ?? []) > 1) {
                return null;
            }

            return [$yo, $l, $n];
        };

        $out = [];
        $armar = function (object $f, int $cid, bool $deCatalogo) use ($limpio, $estado, $cmi, $salidaPort, $charolas, $portCli, &$out) {
            $r = $limpio($f, $cid, $deCatalogo);
            if (! $r || $cmi[$cid][0]->estado !== $estado) {
                return;
            }
            [$yo, $l, $n] = $r;
            $sp = $salidaPort[$l][$n] ?? null;
            if (! $sp) { // salida de «caja de servicio» sin puerto de equipo: se deja para revisión
                return;
            }
            $out[(int) $f->id] = [
                'fila' => (int) $f->id, 'client_id' => $cid, 'cmi' => $yo, 'layer' => $l, 'n' => $n, 'salida_port' => $sp,
                'charola' => $charolas[$l] ?? null,
                'puerto_cliente' => $portCli[$yo][$l][0] ?? null, 'equipo_cliente' => $portCli[$yo][$l][1] ?? null,
            ];
        };
        foreach ($filas as $f) {
            if ($f->client_id !== null) {
                $armar($f, (int) $f->client_id, true);
            }
        }
        foreach ($fichaDe as $cid => $v) {
            $f = ctype_digit($v) ? ($filas[(int) $v] ?? null) : null;
            if ($f && $f->client_id === null) {
                $armar($f, (int) $cid, false);
            }
        }
        ksort($out);

        return array_values($out);
    }

    /**
     * Liga un candidato (re-verificando que su salida y su cliente sigan libres) y devuelve lo creado.
     *
     * @return array{equipo:?int,puerto:?int,conexion:int,fila:int,cmi:int}|null  null = ya no era limpio
     */
    public function ligar(array $c): ?array
    {
        return DB::transaction(function () use ($c) {
            $salida = DB::table('mapared_devices_ports')->where('id', $c['salida_port'])->lockForUpdate()->first();
            $ocupada = DB::table('mapared_devices_ports_connections')->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('from_type', self::PORT)->where('from_id', $c['salida_port']))
                ->orWhere(fn ($w) => $w->where('to_type', self::PORT)->where('to_id', $c['salida_port'])))->exists();
            $yaEnSalida = DB::table('mapared_devices_ports')->where('client_id', $c['cmi'])->whereIn('id', DB::table('mapared_devices_ports_connections')->where('from_type', self::PORT)->pluck('to_id'))->exists();
            if (! $salida || $ocupada || $yaEnSalida) {
                return null;
            }
            $lat = DB::table('mapared_devices')->where('id', $salida->device_id)->value('lat');
            $lng = DB::table('mapared_devices')->where('id', $salida->device_id)->value('lng');
            $ahora = now();
            $equipo = $puerto = null;
            $puertoId = $c['puerto_cliente'];
            if (! $puertoId) {
                $y = (int) DB::table('mapared_devices')->where('layer_id', $c['layer'])->where('type', 'client')->max('position_y');
                $equipo = DB::table('mapared_devices')->insertGetId([
                    'name' => 'splitters_users', 'type' => 'client', 'orientation' => 'right', 'layer_id' => $c['layer'],
                    'parent_id' => $c['charola'], 'position_x' => 930, 'position_y' => $y + 40, 'color_splitter' => 'blanco',
                    'lat' => $lat, 'lng' => $lng, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
                $puerto = $puertoId = DB::table('mapared_devices_ports')->insertGetId([
                    'type' => 'in', 'orientation' => 'left', 'device_id' => $equipo, 'client_id' => $c['cmi'], 'connected' => 0, 'encendido' => 0,
                    'lat' => $lat, 'lng' => $lng, 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
            $conexion = DB::table('mapared_devices_ports_connections')->insertGetId([
                'from_type' => self::PORT, 'from_id' => $c['salida_port'], 'from_input' => 0, 'to_type' => self::PORT, 'to_id' => $puertoId, 'to_input' => 0,
                'from_element' => 'splitter-port-out-'.$c['salida_port'], 'to_element' => 'client-port-in-'.$puertoId,
                'connection_type' => 'port-to-port', 'type' => 'default', 'width' => 4, 'animate' => 'default', 'layer_id' => $c['layer'],
                'lat' => $lat, 'lng' => $lng, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);

            return ['equipo' => $equipo, 'puerto' => $puerto, 'conexion' => $conexion, 'fila' => $c['fila'], 'cmi' => $c['cmi']];
        });
    }

    /** Borra solo lo registrado (conexión, puerto y equipo creados por el ligado). @return int filas borradas */
    public function revertir(array $registro): int
    {
        return DB::transaction(function () use ($registro) {
            $n = DB::table('mapared_devices_ports_connections')->where('id', $registro['conexion'])->delete();
            if ($registro['puerto']) {
                $n += DB::table('mapared_devices_ports')->where('id', $registro['puerto'])->where('client_id', $registro['cmi'])->delete();
            }
            if ($registro['equipo']) {
                $n += DB::table('mapared_devices')->where('id', $registro['equipo'])->where('type', 'client')
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('mapared_devices_ports')->whereColumn('mapared_devices_ports.device_id', 'mapared_devices.id'))->delete();
            }

            return $n;
        });
    }
}
