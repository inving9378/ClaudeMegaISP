<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #2392 (Nomenclatura F4, 3/3) — paso aparte: anota el dueño (`nomenclatures.client_id`) de clientes que YA están
 * unidos en el mapa al puerto correcto de su caja. No toca el mapa: solo escribe `nomenclatures.client_id` y deja
 * cada fila en `mapared_ligado_registro` (accion `dueno_anotado`), que revierte `mapared:ligar-clientes-revertir`.
 *
 * Elegible: fila del catálogo sin dueño, en caja NAP de Red, nombre «…:N»; la ficha de UN cliente vigente (una sola
 * ficha principal) apunta a esa fila; el puerto de cliente de ese cliente en la caja está unido a la salida N de un
 * splitter de la misma caja; nadie más reclama la fila y el cliente no es dueño de otra fila.
 */
class AnotarDuenoCatalogoService
{
    /** @return array<int,array{fila:int,client_id:int,caja:int,puerto:int}> por fila */
    public function candidatos(): array
    {
        $capas = DB::table('mapared_layers')->where('dialog', 'service_box')->where('classification', 'network')->pluck('id')->flip();
        $filas = DB::table('nomenclatures')->whereNotNull('mapared_layer_id')->whereNull('client_id')->get(['id', 'name', 'mapared_layer_id'])->keyBy('id');
        $clientes = DB::table('clients')->whereNull('deleted_at')->pluck('id')->flip();
        $cmi = [];
        foreach (DB::table('client_main_information')->whereNull('deleted_at')->get(['id', 'client_id']) as $c) {
            $cmi[(int) $c->client_id][] = (int) $c->id;
        }
        $duenos = DB::table('nomenclatures')->whereNotNull('client_id')->pluck('client_id')->flip();
        $fichas = DB::table('client_additional_information')->whereNull('deleted_at')->pluck('box_nomenclator', 'client_id')
            ->map(fn ($v) => trim((string) $v))->filter(fn ($v) => $v !== '' && ctype_digit($v));
        $porFila = array_count_values($fichas->all());

        // Pares (puerto de salida de splitter, puerto de cliente) unidos en el mapa, sin importar el sentido.
        $salidaDe = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.type', 'splitter')->where('p.type', 'out')->get(['p.id', 'p.name', 'd.layer_id'])->keyBy('id');
        $clienteDe = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->whereNotNull('p.client_id')->get(['p.id', 'p.client_id', 'd.layer_id'])->keyBy('id');
        $unidos = []; // "cmi:caja" => [puertos N]
        foreach (DB::table('mapared_devices_ports_connections')->where('from_type', MapaRedDevicePort::class)->where('to_type', MapaRedDevicePort::class)
            ->get(['from_id', 'to_id']) as $c) {
            foreach ([[$c->from_id, $c->to_id], [$c->to_id, $c->from_id]] as [$a, $b]) {
                $s = $salidaDe[$a] ?? null;
                $k = $clienteDe[$b] ?? null;
                if ($s && $k && (int) $s->layer_id === (int) $k->layer_id) {
                    $unidos[$k->client_id.':'.$s->layer_id][] = (int) $s->name;
                }
            }
        }

        $out = [];
        foreach ($fichas as $cid => $v) {
            $f = $filas[(int) $v] ?? null;
            $n = $f ? PuertoClienteService::puertoDeNombre($f->name) : null;
            if (! $f || $n === null || ! isset($capas[$f->mapared_layer_id]) || ! isset($clientes[$cid]) || count($cmi[$cid] ?? []) !== 1
                || isset($duenos[$cid]) || ($porFila[$v] ?? 0) !== 1) {
                continue;
            }
            $unidoA = array_unique($unidos[$cmi[$cid][0].':'.$f->mapared_layer_id] ?? []);
            if ($unidoA !== [$n]) {
                continue;
            }
            $out[(int) $f->id] = ['fila' => (int) $f->id, 'client_id' => (int) $cid, 'caja' => (int) $f->mapared_layer_id, 'puerto' => $n];
        }
        ksort($out);

        return $out;
    }

    /** @return array{lote:string,anotados:int} */
    public function aplicar(array $candidatos): array
    {
        $ref = (string) Str::uuid();
        $n = 0;
        foreach ($candidatos as $c) {
            DB::transaction(function () use ($c, $ref, &$n) {
                $ok = DB::table('nomenclatures')->where('id', $c['fila'])->whereNull('client_id')->update(['client_id' => $c['client_id'], 'updated_at' => now()]);
                if (! $ok) {
                    return;
                }
                DB::table('mapared_ligado_registro')->insert(['lote' => $ref, 'accion' => 'dueno_anotado', 'tabla' => 'nomenclatures', 'fila_id' => $c['fila'],
                    'client_id' => $c['client_id'], 'caja_layer_id' => $c['caja'], 'puerto' => $c['puerto'],
                    'antes' => json_encode(['client_id' => null]), 'despues' => json_encode(['client_id' => $c['client_id']]),
                    'created_at' => now(), 'updated_at' => now()]);
                $n++;
            });
        }

        return ['lote' => $ref, 'anotados' => $n];
    }
}
