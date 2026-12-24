<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Models\Nomenclature;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * #2331 — «un puerto, un cliente; un cliente, un puerto» del splitter de una caja: qué puertos existen y quién
 * los ocupa en el mapa y liberar el puerto de un cliente. La validación al unir es de #2337.
 *
 * Los clientes del mapa son `client_main_information.id` (NO `clients.id`). Lee los dos modelos de splitter:
 * equipos y puertos (`mapared_devices*`) y caja de servicio (`mapared_caja_salidas`).
 */
class PuertoClienteService
{
    private const PORT = MapaRedDevicePort::class;
    private const CONEXIONES = 'mapared_devices_ports_connections';
    /** Ocupante que no es un cliente (hilo, otro splitter, reserva…). */
    private const OTRO = 0;

    /**
     * Salidas de splitter de cada caja. Varios splitters con la misma salida se juntan: «:N» no distingue entre
     * ellos, así que el puerto N solo cuenta como libre si lo está en todos.
     *
     * @param  int[]  $layerIds
     * @return array<int,array<int,int[]>>  caja => puerto N => ocupantes (vacío = libre; 0 = no es cliente)
     */
    public function puertosDeCajas(array $layerIds): array
    {
        $out = [];
        if (! $layerIds) {
            return $out;
        }
        $puertos = DB::table('mapared_devices as d')->join('mapared_devices_ports as p', 'p.device_id', '=', 'd.id')
            ->whereIn('d.layer_id', $layerIds)->where('d.type', 'splitter')->where('p.type', 'out')
            ->get(['d.layer_id', 'p.id', 'p.name']);
        $otros = $this->extremosOpuestos($puertos->pluck('id')->all());
        $idsOtros = collect($otros)->flatten(1)->filter(fn ($e) => $e[0] === self::PORT)->pluck(1)->all();
        $clientes = $idsOtros ? DB::table('mapared_devices_ports')->whereIn('id', $idsOtros)->whereNotNull('client_id')->pluck('client_id', 'id') : collect();

        foreach ($puertos as $p) {
            if (! ctype_digit((string) $p->name)) {
                continue;
            }
            $n = (int) $p->name;
            $out[(int) $p->layer_id][$n] ??= [];
            foreach ($otros[(int) $p->id] ?? [] as [$tipo, $id]) {
                $out[(int) $p->layer_id][$n][] = $tipo === self::PORT ? (int) ($clientes[$id] ?? self::OTRO) : self::OTRO;
            }
        }
        foreach (DB::table('mapared_caja_salidas')->whereIn('layer_id', $layerIds)->get(['layer_id', 'salida', 'estado', 'cliente_id']) as $s) {
            $out[(int) $s->layer_id][(int) $s->salida] ??= [];
            if ($s->estado !== 'libre') {
                $out[(int) $s->layer_id][(int) $s->salida][] = (int) ($s->cliente_id ?: self::OTRO);
            }
        }

        return $out;
    }

    /** Ids con los que el mapa identifica a un cliente (`clients.id`). @return int[] */
    public function idsEnMapa(int $clientId): array
    {
        return DB::table('client_main_information')->where('client_id', $clientId)->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** Puerto N de una nomenclatura «…:N»; null si no termina en un puerto simple (p. ej. cascada «:6.1»). */
    public static function puertoDeNombre(?string $nombre): ?int
    {
        return preg_match('/:\s*(\d+)\s*$/', (string) $nombre, $m) ? (int) $m[1] : null;
    }

    /**
     * El cliente deja de tener la nomenclatura: se desconecta del puerto N de esa caja (sigue en la bandeja).
     * Sin permiso para editar la caja en el mapa no se toca nada y se devuelve el aviso.
     */
    public function alQuitarNomenclatura(Nomenclature $anterior, int $clientId): ?string
    {
        $aviso = $this->liberarAlQuitar($anterior, $clientId);
        app(LigadoAutomaticoService::class)->alQuitar((int) $anterior->id, $clientId); // #2345

        return $aviso;
    }

    private function liberarAlQuitar(Nomenclature $anterior, int $clientId): ?string
    {
        $layerId = (int) $anterior->mapared_layer_id;
        $n = self::puertoDeNombre($anterior->name);
        $ids = $this->idsEnMapa($clientId);
        if (! $layerId || $n === null || ! $ids || ! in_array(true, array_map(fn ($i) => in_array($i, $this->puertosDeCajas([$layerId])[$layerId][$n] ?? [], true), $ids), true)) {
            return null;
        }
        if (auth()->user() && ! PermisoEscritura::puede(auth()->user(), PermisoEscritura::permisosDelGrupo('caja-servicio'))) {
            return "El cliente sigue conectado al puerto {$n} en el mapa: no tienes permiso para editar la caja.";
        }
        $this->liberarPuerto($layerId, $n, $ids);

        return null;
    }

    /** Desconecta a esos clientes del puerto N de la caja; no los saca de la caja. Devuelve lo liberado. */
    public function liberarPuerto(int $layerId, int $n, array $idsMapa, ?bool $retirarCable = null): int
    {
        return DB::transaction(function () use ($layerId, $n, $idsMapa, $retirarCable) {
            $salidas = DB::table('mapared_devices as d')->join('mapared_devices_ports as p', 'p.device_id', '=', 'd.id')
                ->where('d.layer_id', $layerId)->where('d.type', 'splitter')->where('p.type', 'out')
                ->get(['p.id', 'p.name'])->filter(fn ($p) => ctype_digit((string) $p->name) && (int) $p->name === $n)->pluck('id')->all();
            $delCliente = DB::table('mapared_devices_ports')->whereIn('client_id', $idsMapa)->pluck('id')->all();
            $conexiones = $this->conexionesDe($salidas)->filter(function ($c) use ($delCliente) {
                return ($c->from_type === self::PORT && in_array($c->from_id, $delCliente))
                    || ($c->to_type === self::PORT && in_array($c->to_id, $delCliente));
            });
            $this->borrarConexiones($conexiones);

            return $conexiones->count() + $this->liberarSalidasDeCaja(
                DB::table('mapared_caja_salidas')->where('layer_id', $layerId)->where('salida', $n)->whereIn('cliente_id', $idsMapa)->get(),
                $retirarCable
            );
        });
    }

    /**
     * El cliente se borra del sistema: sale del mapa (conexiones, su equipo de bandeja, su acometida y las salidas
     * de caja de servicio). Llamar ANTES de borrar `client_main_information`.
     *
     * @return array<string,int>
     */
    public function retirarCliente(int $clientId): array
    {
        $ids = $this->idsEnMapa($clientId);
        if (! $ids) {
            return [];
        }

        return DB::transaction(function () use ($ids) {
            $puertos = DB::table('mapared_devices_ports')->whereIn('client_id', $ids)->get(['id', 'device_id']);
            $conexiones = $this->conexionesDe($puertos->pluck('id')->all());
            $this->borrarConexiones($conexiones);
            DB::table('mapared_devices_ports')->whereIn('id', $puertos->pluck('id'))->delete();
            $equipos = DB::table('mapared_devices')->whereIn('id', $puertos->pluck('device_id')->filter()->unique())->where('type', 'client')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('mapared_devices_ports')->whereColumn('mapared_devices_ports.device_id', 'mapared_devices.id'))
                ->delete();
            $salidas = $this->liberarSalidasDeCaja(DB::table('mapared_caja_salidas')->whereIn('cliente_id', $ids)->get());
            $geo = DB::table('mapared_ports')->whereIn('client_id', $ids)->update(['client_id' => null]);

            return array_filter([
                'MAPA conexiones quitadas' => $conexiones->count(),
                'MAPA puertos de cliente quitados' => $puertos->count(),
                'MAPA equipos de cliente quitados' => $equipos,
                'MAPA salidas de caja liberadas' => $salidas,
                'LIBERADA mapared_ports' => $geo,
            ]);
        });
    }

    /**
     * #2429 (drop A2): `$retirarCable=false` deja el cable (el drop de la salida no se borra y su fila en
     * `mapared_drops` pasa a estado 'dejado', conservando la longitud). `true` lo retira. Sin decirlo (#3106) manda
     * `mapared.liberar_deja_drop`: encendido, se deja.
     */
    private function liberarSalidasDeCaja($salidas, ?bool $retirarCable = null): int
    {
        $bandera = DropDomicilioService::liberarDejaDrop();
        $retirarCable ??= ! $bandera;
        foreach ($salidas as $s) {
            if (! $retirarCable) {
                app(DropDomicilioService::class)->alLiberarSalida($s);
            } else {
                if ($bandera) {
                    app(DropDomicilioService::class)->alLiberarSalida($s, MapaRedDrop::RETIRADO);
                }
                if ($s->drop_id) {
                    DB::table('mapared_devices')->where('id', $s->drop_id)->where('type', 'drop')->delete();
                }
            }
            DB::table('mapared_caja_salidas')->where('id', $s->id)
                ->update(['estado' => 'libre', 'cliente_id' => null, 'drop_id' => null, 'updated_at' => now()]);
        }

        return count($salidas);
    }

    /** Conexiones (en cualquier sentido) de esos puertos. */
    private function conexionesDe(array $puertoIds)
    {
        if (! $puertoIds) {
            return collect();
        }

        return DB::table(self::CONEXIONES)->where(function ($q) use ($puertoIds) {
            $q->where(fn ($w) => $w->where('from_type', self::PORT)->whereIn('from_id', $puertoIds))
                ->orWhere(fn ($w) => $w->where('to_type', self::PORT)->whereIn('to_id', $puertoIds));
        })->get();
    }

    /** @return array<int,array<int,array{0:string,1:int}>>  puerto => extremos a los que está unido */
    private function extremosOpuestos(array $puertoIds): array
    {
        $out = [];
        $buscados = array_flip(array_map('intval', $puertoIds));
        foreach ($this->conexionesDe($puertoIds) as $c) {
            if ($c->from_type === self::PORT && isset($buscados[(int) $c->from_id])) {
                $out[(int) $c->from_id][] = [$c->to_type, (int) $c->to_id];
            }
            if ($c->to_type === self::PORT && isset($buscados[(int) $c->to_id])) {
                $out[(int) $c->to_id][] = [$c->from_type, (int) $c->from_id];
            }
        }

        return $out;
    }

    /** Borra las conexiones, reabre el corte de los hilos y deja la fila en el log para poder reponerla. */
    private function borrarConexiones($conexiones): void
    {
        if ($conexiones->isEmpty()) {
            return;
        }
        foreach ($conexiones as $c) {
            foreach (['from', 'to'] as $lado) {
                if ($c->{"{$lado}_type"} === MapaRedFiber::class) {
                    DB::table('mapared_fibers_cut')->where('layer_id', $c->layer_id)->where('fiber_id', $c->{"{$lado}_id"})
                        ->where('current_input', $c->{"{$lado}_input"})->update(['state' => 'open']);
                }
            }
        }
        DB::table(self::CONEXIONES)->whereIn('id', $conexiones->pluck('id'))->delete();
        Log::info('MapaRed: conexiones quitadas al liberar el puerto de un cliente', [
            'user_id' => auth()->id(), 'filas' => $conexiones->map(fn ($c) => (array) $c)->values()->all(),
        ]);
    }
}
