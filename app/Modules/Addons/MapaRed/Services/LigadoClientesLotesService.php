<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Support\ConflictoClientePuerto;
use App\Modules\Addons\MapaRed\Support\ReglaClientePuerto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #2390 (Nomenclatura F4, 1/3) — selecciona clientes con asignación limpia (criterio de la simulación #2346) y,
 * solo si se pide aplicar, los une al puerto de su caja por la misma regla «un puerto, un cliente» que el mapa
 * (#2337). Cada fila creada o cambiada queda en `mapared_ligado_registro` para poder revertirla.
 *
 * Limpio: cliente vigente con una ficha principal · fila del catálogo ligada a una caja NAP en Red · nombre «…:N» ·
 * la salida N existe en un solo splitter y nadie la ocupa · el cliente no ocupa otra salida ni está unido a otra
 * cosa · nadie más reclama el puerto · catálogo y ficha no se contradicen.
 */
class LigadoClientesLotesService
{
    public const TOPE_LOTE = 50;

    /**
     * @return array<int,array{fila:int,client_id:int,cmi:int,caja:int,puerto:int,estado:string,dueno:bool,en_caja:bool}>  limpios, por fila
     */
    public function limpios(): array
    {
        $capas = DB::table('mapared_layers')->where('dialog', 'service_box')->where('classification', 'network')->pluck('id')->flip();
        $filas = DB::table('nomenclatures')->whereNotNull('mapared_layer_id')->orderBy('id')->get(['id', 'name', 'client_id', 'mapared_layer_id']);
        $clientes = DB::table('clients')->whereNull('deleted_at')->pluck('id')->flip();
        $cmi = [];
        foreach (DB::table('client_main_information')->whereNull('deleted_at')->get(['id', 'client_id', 'estado']) as $c) {
            $cmi[(int) $c->client_id][] = $c;
        }
        $fichaDe = DB::table('client_additional_information')->whereNull('deleted_at')->pluck('box_nomenclator', 'client_id')->map(fn ($v) => trim((string) $v))->all();
        $filasDeCliente = DB::table('nomenclatures')->whereNotNull('client_id')->select('client_id', DB::raw('count(*) n'))->groupBy('client_id')->pluck('n', 'client_id')->all();
        $fichasEnFila = array_count_values(array_filter($fichaDe, fn ($v) => $v !== '' && ctype_digit($v)));

        $cajas = $capas->keys()->map(fn ($i) => (int) $i)->all();
        $puertos = [];
        foreach (array_chunk($cajas, 100) as $lote) {
            $puertos += app(PuertoClienteService::class)->puertosDeCajas($lote);
        }
        $nSplit = [];
        foreach (DB::table('mapared_devices as d')->join('mapared_devices_ports as p', 'p.device_id', '=', 'd.id')
            ->where('d.type', 'splitter')->where('p.type', 'out')->get(['d.layer_id', 'd.id', 'p.name']) as $r) {
            if (ctype_digit((string) $r->name)) {
                $nSplit[(int) $r->layer_id][(int) $r->name]['d'.$r->id] = 1;
            }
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
            foreach (['from', 'to'] as $lado) {
                if ($c->{"{$lado}_type"} === MapaRedDevicePort::class) {
                    $unidos[(int) $c->{"{$lado}_id"}] = 1;
                }
            }
        }
        $unidoCli = $bandeja = [];
        foreach (DB::table('mapared_devices_ports as p')->leftJoin('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->whereNotNull('p.client_id')->get(['p.id', 'p.client_id', 'd.layer_id']) as $p) {
            if ($p->layer_id) {
                $bandeja[(int) $p->client_id][(int) $p->layer_id] = 1;
            }
            if (isset($unidos[(int) $p->id])) {
                $unidoCli[(int) $p->client_id] = 1;
            }
        }
        $reclamo = [];
        foreach ($filas as $f) {
            $n = PuertoClienteService::puertoDeNombre($f->name);
            if ($f->client_id !== null && $n !== null) {
                $reclamo[$f->mapared_layer_id.':'.$n]['c'.$f->client_id] = 1;
            }
        }
        foreach ($fichaDe as $cid => $v) {
            $f = ctype_digit($v) ? $filas->firstWhere('id', (int) $v) : null;
            if ($f && $f->client_id === null && ($n = PuertoClienteService::puertoDeNombre($f->name)) !== null) {
                $reclamo[$f->mapared_layer_id.':'.$n]['c'.$cid] = 1;
            }
        }
        $filasPorId = $filas->keyBy('id');

        // Candidatos: filas con cliente (catálogo) y fichas que apuntan a una fila sin dueño.
        $cand = [];
        foreach ($filas as $f) {
            if ($f->client_id !== null) {
                $cand[(int) $f->id] = [$f, (int) $f->client_id, false];
            }
        }
        foreach ($fichaDe as $cid => $v) {
            $f = ctype_digit($v) ? ($filasPorId[(int) $v] ?? null) : null;
            if ($f && $f->client_id === null) {
                $cand[(int) $f->id] = [$f, (int) $cid, true];
            }
        }
        ksort($cand);

        $out = [];
        foreach ($cand as [$f, $cid, $sinDueno]) {
            $l = (int) $f->mapared_layer_id;
            $n = PuertoClienteService::puertoDeNombre($f->name);
            if (! isset($clientes[$cid]) || empty($cmi[$cid]) || count($cmi[$cid]) > 1 || ! isset($capas[$l]) || $n === null || ! isset($puertos[$l][$n])) {
                continue;
            }
            $yo = (int) $cmi[$cid][0]->id;
            $ocs = $puertos[$l][$n];
            $otras = array_diff(array_keys($enSalida[$yo] ?? []), ["$l:$n"]);
            if ($ocs || $otras || isset($unidoCli[$yo]) || array_diff(array_keys($bandeja[$yo] ?? []), [$l])
                || count($nSplit[$l][$n] ?? []) > 1 || count($reclamo["$l:$n"] ?? []) > 1) {
                continue;
            }
            if ($sinDueno) {
                if (! empty($filasDeCliente[$cid]) || ($fichasEnFila[(string) $f->id] ?? 0) > 1) {
                    continue;
                }
            } elseif (($filasDeCliente[$cid] ?? 0) > 1 || ($fichaDe[$cid] ?? '') !== (string) $f->id) {
                continue;
            }
            $out[(int) $f->id] = ['fila' => (int) $f->id, 'client_id' => $cid, 'cmi' => $yo, 'caja' => $l, 'puerto' => $n,
                'estado' => (string) $cmi[$cid][0]->estado, 'dueno' => $sinDueno, 'en_caja' => isset($bandeja[$yo][$l])];
        }

        return $out;
    }

    /**
     * Filtra por estado y exclusiones y toma el lote pedido (1 = primero). El tamaño nunca pasa de TOPE_LOTE salvo
     * que se pida explícitamente.
     *
     * @param  array  $limpios
     * @param  int[]  $excluir     clients.id a dejar fuera
     * @return array{lote:array,total:int,lotes:int,tamano:int}
     */
    public function seleccionar(array $limpios, int $tamano, int $numero, array $excluir = [], bool $bloqueados = false, bool $inactivos = false, bool $sinTope = false): array
    {
        $tamano = max(1, $sinTope ? $tamano : min($tamano, self::TOPE_LOTE));
        $permitidos = ['activo'];
        $bloqueados && $permitidos[] = 'bloqueado';
        $inactivos && $permitidos[] = 'inactivo';
        $validos = array_values(array_filter($limpios, fn ($c) => in_array(mb_strtolower($c['estado']), $permitidos, true)
            && ! in_array($c['client_id'], $excluir, true)));
        $numero = max(1, $numero);

        return ['lote' => array_slice($validos, ($numero - 1) * $tamano, $tamano), 'total' => count($validos),
            'lotes' => (int) ceil(count($validos) / $tamano), 'tamano' => $tamano];
    }

    /**
     * Une cada cliente del lote al puerto N de su caja (un registro por fila escrita). Un choque con la regla o un
     * cliente sin equipo en la bandeja de la caja se salta y se informa; nada queda a medias por fila.
     *
     * Con $ponerEnCaja, al cliente sin equipo en la bandeja se le crea primero (equipo «client» + puerto de entrada con
     * client_id = ficha, como lo guarda el mapa) y queda registrado para revertirlo (#2399).
     *
     * @return array{lote:string,unidos:int,omitidos:array<int,string>,puestos:int}
     */
    public function aplicar(array $lote, bool $ponerEnCaja = false): array
    {
        $ref = (string) Str::uuid();
        $unidos = 0;
        $omitidos = [];
        $puestos = 0;
        foreach ($lote as $c) {
            try {
                $r = DB::transaction(function () use ($c, $ref, $ponerEnCaja, &$puestos) {
                    $antes = $this->entradaEnCaja($c);
                    if (! $antes && $ponerEnCaja && $this->hayDondeUnir($c)) {
                        $this->ponerEnCaja($c, $ref);
                        $puestos++;
                    }

                    return $this->unir($c, $ref);
                });
            } catch (ConflictoClientePuerto $e) {
                $r = 'conflicto: '.$e->getMessage();
            }
            $r === true ? $unidos++ : $omitidos[$c['fila']] = $r;
        }

        return ['lote' => $ref, 'unidos' => $unidos, 'omitidos' => $omitidos, 'puestos' => $puestos];
    }

    /**
     * #2461 — umbral de Irving: PARAR si las filas omitidas (choque o ambigüedad) pasan del 5 % del lote.
     *
     * @return array{pasa:bool,pct:float}
     */
    public static function veredictoOmitidos(int $tamanoLote, int $omitidos, float $umbralPct = 5.0): array
    {
        $pct = $tamanoLote > 0 ? round($omitidos * 100 / $tamanoLote, 2) : 0.0;

        return ['pasa' => $pct <= $umbralPct, 'pct' => $pct];
    }

    /**
     * #2461 — umbral de Irving: REVERTIR el lote si algo de esto quedó mal. Solo lee.
     *
     * @param  array<int,array>  $lote  las filas elegidas (como las da seleccionar())
     * @return string[]  problemas de integridad; vacío = sano
     */
    public function integridadLote(string $ref, array $lote): array
    {
        $p = [];
        $unidos = DB::table('mapared_ligado_registro')->where('lote', $ref)->where('accion', 'conexion_creada')->pluck('client_id')->all();
        foreach ($lote as $c) {
            if (in_array((int) $c['client_id'], array_map('intval', $unidos), true) && mb_strtolower($c['estado']) === 'activo'
                && ! DB::table('nomenclatures')->where('id', $c['fila'])->exists()) {
                $p[] = "cliente {$c['client_id']} (Activo) quedó sin nomenclatura (fila {$c['fila']})";
            }
        }
        $con = DB::table('mapared_ligado_registro')->where('lote', $ref)->where('accion', 'conexion_creada')->get(['fila_id', 'client_id']);
        foreach ($con as $r) {
            $x = DB::table('mapared_devices_ports_connections')->where('id', $r->fila_id)->first(['from_id', 'to_id']);
            if (! $x) {
                continue;
            }
            foreach ([$x->from_id, $x->to_id] as $pid) {
                if (! DB::table('mapared_devices_ports')->where('id', $pid)->exists()) {
                    $p[] = "conexión {$r->fila_id}: apunta al puerto inexistente {$pid}";
                }
            }
            $n = DB::table('mapared_devices_ports_connections')->where(fn ($q) => $q->where('from_id', $x->from_id)->orWhere('to_id', $x->from_id))->count();
            if ($n > 1) {
                $p[] = "conexión {$r->fila_id}: la salida del splitter {$x->from_id} tiene {$n} conexiones";
            }
            $cmi = DB::table('mapared_devices_ports')->where('id', $x->to_id)->value('client_id');
            $esperado = collect($lote)->firstWhere('client_id', (int) $r->client_id)['cmi'] ?? null;
            if ($cmi !== null && $esperado !== null && (int) $cmi !== (int) $esperado) {
                $p[] = "conexión {$r->fila_id}: el puerto {$x->to_id} es de otro cliente ({$cmi})";
            }
        }

        return $p;
    }

    private function entradaEnCaja(array $c)
    {
        return DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('p.client_id', $c['cmi'])->where('d.layer_id', $c['caja'])->where('p.type', '!=', 'drop_out')->orderBy('p.id')->value('p.id');
    }

    /** La salida N del splitter de la caja existe (no se crea equipo para algo que luego no se podría unir). */
    private function hayDondeUnir(array $c): bool
    {
        return DB::table('mapared_devices as d')->join('mapared_devices_ports as p', 'p.device_id', '=', 'd.id')
            ->where('d.layer_id', $c['caja'])->where('d.type', 'splitter')->where('p.type', 'out')->where('p.name', (string) $c['puerto'])->exists();
    }

    /** Equipo «client» con su puerto de entrada en la bandeja de la caja, con la forma que guarda el mapa. */
    private function ponerEnCaja(array $c, string $ref): void
    {
        $now = now();
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'splitters_users', 'type' => 'client', 'layer_id' => $c['caja'],
            'orientation' => 'left', 'color_splitter' => 'blanco', 'position_x' => 20, 'position_y' => 20, 'created_at' => $now, 'updated_at' => $now]);
        $port = DB::table('mapared_devices_ports')->insertGetId(['name' => null, 'type' => 'in', 'orientation' => 'left', 'device_id' => $dev,
            'client_id' => $c['cmi'], 'created_at' => $now, 'updated_at' => $now]);
        $this->registrar($ref, 'equipo_creado', 'mapared_devices', $dev, $c, null, ['port_id' => $port]);
    }

    /** @return true|string  true si unió; texto del motivo si se omitió */
    private function unir(array $c, string $ref)
    {
        $entrada = $this->entradaEnCaja($c);
        if (! $entrada) {
            return 'sin_poner_en_caja';
        }
        $salida = DB::table('mapared_devices as d')->join('mapared_devices_ports as p', 'p.device_id', '=', 'd.id')
            ->where('d.layer_id', $c['caja'])->where('d.type', 'splitter')->where('p.type', 'out')->where('p.name', (string) $c['puerto'])->value('p.id');
        if (! $salida) {
            return 'salida_inexistente';
        }
        $fila = [
            'from_type' => MapaRedDevicePort::class, 'from_id' => (int) $salida, 'from_input' => 0, 'from_element' => 'splitter-port-out-'.$salida,
            'to_type' => MapaRedDevicePort::class, 'to_id' => (int) $entrada, 'to_input' => 0, 'to_element' => 'client-port-in-'.$entrada,
            'connection_type' => 'port-to-port', 'type' => 'default', 'width' => 4, 'animate' => 'default', 'layer_id' => $c['caja'],
        ];
        $regla = new ReglaClientePuerto();
        $regla->bloquear([$fila]);
        $regla->revisar($fila);
        $id = DB::table('mapared_devices_ports_connections')->insertGetId($fila + ['created_at' => now(), 'updated_at' => now()]);
        $this->registrar($ref, 'conexion_creada', 'mapared_devices_ports_connections', $id, $c, null, ['from_id' => $salida, 'to_id' => $entrada]);
        if ($c['dueno']) {
            DB::table('nomenclatures')->where('id', $c['fila'])->whereNull('client_id')->update(['client_id' => $c['client_id'], 'updated_at' => now()]);
            $this->registrar($ref, 'dueno_anotado', 'nomenclatures', $c['fila'], $c, ['client_id' => null], ['client_id' => $c['client_id']]);
        }
        // #2463 F2: el drop (caja → domicilio) entra al mismo lote; solo se registra si nació aquí (para revertirlo).
        $drop = app(DropAutomaticoService::class)->alLigar((int) $c['client_id'], (int) $c['caja'], (int) $c['fila'], $ref);
        if ($drop && $drop->wasRecentlyCreated) {
            $this->registrar($ref, 'drop_creado', 'mapared_drops', (int) $drop->id, $c, null, ['client_id' => $c['client_id']]);
        }

        return true;
    }

    private function registrar(string $ref, string $accion, string $tabla, int $filaId, array $c, ?array $antes, ?array $despues): void
    {
        DB::table('mapared_ligado_registro')->insert(['lote' => $ref, 'accion' => $accion, 'tabla' => $tabla, 'fila_id' => $filaId,
            'client_id' => $c['client_id'], 'caja_layer_id' => $c['caja'], 'puerto' => $c['puerto'],
            'antes' => $antes ? json_encode($antes) : null, 'despues' => $despues ? json_encode($despues) : null,
            'created_at' => now(), 'updated_at' => now()]);
    }
}
