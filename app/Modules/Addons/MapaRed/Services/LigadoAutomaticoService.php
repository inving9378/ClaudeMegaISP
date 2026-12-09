<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Models\Nomenclature;
use App\Modules\Addons\MapaRed\Controllers\ConnectionsController;
use App\Modules\Addons\MapaRed\Controllers\ServiceBoxController;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Support\ConflictoClientePuerto;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * #2345 — al asignar la nomenclatura (caja NAP y puerto) a un cliente, lo liga en el mapa a ese puerto del
 * splitter. No tiene guardado propio: usa «agregar cliente a la caja» (ServiceBoxController) y la conexión de
 * siempre (ConnectionsController::store, con la regla «un puerto, un cliente» de #2337). Todo queda en
 * `mapared_ligados_automaticos`. Con `mapared.ligado_automatico_nomenclatura` apagado no consulta ni escribe nada.
 */
class LigadoAutomaticoService
{
    public const TABLA = 'mapared_ligados_automaticos';
    private const CONEXIONES = 'mapared_devices_ports_connections';
    private const PORT = MapaRedDevicePort::class;

    public function __construct(private PuertoClienteService $mapa)
    {
    }

    public static function activo(): bool
    {
        return (bool) config('mapared.ligado_automatico_nomenclatura');
    }

    /**
     * Llamar DESPUÉS de guardar al cliente (fuera de su transacción): un fallo aquí nunca deshace la ficha.
     * `$nueva` = la nomenclatura se acaba de asignar; sin eso solo se reintenta lo que quedó pendiente.
     *
     * @return ?string aviso para quien captura cuando no se pudo ligar
     */
    public function alAsignar(Nomenclature $fila, int $clientId, bool $nueva): ?string
    {
        // #2463: el drop (caja → domicilio) es independiente del ligado en el mapa; nunca lanza.
        if ($fila->mapared_layer_id) {
            app(DropAutomaticoService::class)->alLigar($clientId, (int) $fila->mapared_layer_id, (int) $fila->id);
        }
        if (! self::activo()) {
            return null;
        }
        try {
            $layerId = (int) $fila->mapared_layer_id;
            $n = PuertoClienteService::puertoDeNombre($fila->name);
            $pendiente = DB::table(self::TABLA)->where('client_id', $clientId)->where('nomenclatura_id', $fila->id)
                ->where('estado', 'pendiente')->exists();
            if ((! $nueva && ! $pendiente) || $n === null || ! $this->esNap($layerId)) {
                return null;
            }
            $base = ['client_id' => $clientId, 'layer_id' => $layerId, 'puerto' => $n, 'nomenclatura_id' => $fila->id,
                'origen' => 'automatico', 'user_id' => auth()->id()];
            if (! $this->puedeEditar()) {
                return $this->pendiente($base, 'No tienes permiso para editar la caja en el mapa.');
            }
            try {
                $motivo = DB::transaction(fn () => $this->ligar($base), 3);
            } catch (ConflictoClientePuerto $e) {
                $motivo = $e->getMessage();
            }

            return $motivo === null ? null : $this->pendiente($base, $motivo);
        } catch (\Throwable $e) {
            report($e);

            return 'No se pudo ligar el cliente en el mapa. Lígalo desde la caja.';
        }
    }

    /** El cliente dejó esa nomenclatura: sus pendientes ya no aplican y lo ligado que ya no existe queda «liberado». */
    public function alQuitar(int $nomenclaturaId, int $clientId): void
    {
        if (! self::activo()) {
            return;
        }
        $filas = DB::table(self::TABLA)->where('client_id', $clientId)->where('nomenclatura_id', $nomenclaturaId)
            ->whereIn('estado', ['pendiente', 'ligado'])->get();
        foreach ($filas as $f) {
            if ($f->estado === 'pendiente') {
                $this->cerrar((int) $f->id, 'descartado');
            } elseif (! DB::table(self::CONEXIONES)->where('id', $f->connection_id)->exists()) {
                $this->cerrar((int) $f->id, 'liberado');
            }
        }
    }

    /**
     * Revierte los ligados automáticos vigentes. Solo toca la conexión que sigue exactamente como se creó: si se
     * quitó, movió o editó a mano, se deja. Sin `$aplicar` solo dice qué haría.
     *
     * @param  array{ids?:int[],client_id?:int}  $filtro
     * @return array<int,array{id:int,client_id:int,layer_id:int,puerto:int,accion:string}>
     */
    public function deshacer(array $filtro = [], bool $aplicar = false): array
    {
        $filas = DB::table(self::TABLA)->where('estado', 'ligado')->where('origen', 'automatico')
            ->when(! empty($filtro['ids']), fn ($q) => $q->whereIn('id', $filtro['ids']))
            ->when(! empty($filtro['client_id']), fn ($q) => $q->where('client_id', $filtro['client_id']))
            ->orderByDesc('id')->get();
        $out = [];
        foreach ($filas as $f) {
            $accion = DB::transaction(function () use ($f, $aplicar) {
                $c = DB::table(self::CONEXIONES)->where('id', $f->connection_id)->lockForUpdate()->first();
                if (! $c) {
                    if ($aplicar) {
                        $this->cerrar((int) $f->id, 'liberado');
                    }

                    return 'ya no estaba';
                }
                if (! $this->intacta($c, $f)) {
                    return 'cambiada a mano: se deja';
                }
                if ($aplicar) {
                    app(ConnectionsController::class)->destroy($c->id);
                    $this->quitarCreado(json_decode($f->creado ?? '[]', true) ?: []);
                    $this->cerrar((int) $f->id, 'deshecho');
                    Log::info('MapaRed: ligado automático deshecho', ['ligado' => (array) $f, 'user_id' => auth()->id()]);
                }

                return $aplicar ? 'deshecho' : 'se desharía';
            });
            $out[] = ['id' => (int) $f->id, 'client_id' => (int) $f->client_id, 'layer_id' => (int) $f->layer_id,
                'puerto' => (int) $f->puerto, 'accion' => $accion];
        }

        return $out;
    }

    /** Dentro de una transacción. @return ?string motivo por el que no se ligó (null = ligado o ya lo estaba) */
    private function ligar(array $base): ?string
    {
        ['client_id' => $clientId, 'layer_id' => $layerId, 'puerto' => $n] = $base;
        // Primeras lecturas con candado: dos capturas del mismo cliente o puerto se forman en fila.
        $cmi = DB::table('client_main_information')->where('client_id', $clientId)->orderBy('id')->lockForUpdate()->value('id');
        if (! $cmi) {
            return 'El cliente no tiene ficha para ponerlo en el mapa.';
        }
        $salidas = DB::table('mapared_devices as d')->join('mapared_devices_ports as p', 'p.device_id', '=', 'd.id')
            ->where('d.layer_id', $layerId)->where('d.type', 'splitter')->where('p.type', 'out')->orderBy('p.id')
            ->lockForUpdate()->get(['p.id', 'p.name', 'd.parent_id'])
            ->filter(fn ($p) => ctype_digit((string) $p->name) && (int) $p->name === $n)->values();

        $ocupantes = $this->mapa->puertosDeCajas([$layerId])[$layerId][$n] ?? [];
        $mios = $this->mapa->idsEnMapa($clientId);
        if (array_diff($ocupantes, $mios)) {
            return "El puerto {$n} ya está ocupado en el mapa.";
        }
        if ($ocupantes) {
            return null; // ya está ligado a ese puerto: no se duplica
        }
        if (DB::table('mapared_caja_salidas')->whereIn('cliente_id', $mios)->exists()) {
            return 'El cliente ya está ligado a otro puerto.';
        }
        if ($salidas->count() !== 1) {
            return $salidas->isEmpty()
                ? "La caja no tiene un splitter con el puerto {$n} en «Equipos y puertos»."
                : "La caja tiene varios splitters con el puerto {$n}: hay que elegirlo en el mapa.";
        }
        $salida = $salidas->first();

        $tarjeta = $this->tarjetaDe($mios);
        if ($tarjeta && (int) $tarjeta->layer_id !== $layerId) {
            if (! $this->retirarTarjetaPropia($clientId, $tarjeta)) {
                return 'El cliente ya está puesto en otra caja del mapa.';
            }
            $tarjeta = null;
        }
        if ($tarjeta && (int) $tarjeta->parent_id !== (int) $salida->parent_id) {
            return 'El cliente está en otra charola de la caja.';
        }
        // Si la tarjeta ya la había puesto un ligado automático, el nuevo renglón hereda lo creado (para Deshacer).
        $creado = $tarjeta ? ($this->creadoPrevio($clientId, $tarjeta)[1] ?? []) : [];
        if (! $tarjeta) {
            $drop = DB::table('mapared_devices')->where('layer_id', $layerId)->where('type', 'drop')->value('id');
            $acometida = DB::table('mapared_devices_ports')->where('client_id', $cmi)->where('type', 'drop_out')->exists();
            app(ServiceBoxController::class)->addClients(
                new Request(['clients' => [(int) $cmi], 'parent_id' => $salida->parent_id]), $layerId);
            $tarjeta = $this->tarjetaDe([(int) $cmi]);
            $creado = array_filter([
                'device_id' => (int) $tarjeta->device_id,
                'drop_port_id' => $acometida ? null : (int) DB::table('mapared_devices_ports')->where('client_id', $cmi)->where('type', 'drop_out')->value('id'),
                'drop_device_id' => $drop ? null : (int) DB::table('mapared_devices')->where('layer_id', $layerId)->where('type', 'drop')->value('id'),
            ]);
        }

        // Los mismos datos que arma la pantalla (getAttributesConnection) para una unión puerto a puerto.
        $respuesta = app(ConnectionsController::class)->store(new Request([
            'from_id' => (int) $salida->id, 'from_type' => self::PORT, 'from_element' => "splitter-port-out-{$salida->id}", 'from_input' => 0,
            'to_id' => (int) $tarjeta->id, 'to_type' => self::PORT, 'to_element' => "client-port-in-{$tarjeta->id}", 'to_input' => 0,
            'connection_type' => 'port-to-port', 'layer_id' => $layerId, 'data' => null,
        ]))->getData(true);

        DB::table(self::TABLA)->where('client_id', $clientId)->where('estado', 'pendiente')
            ->update(['estado' => 'descartado', 'cerrado_at' => now(), 'cerrado_por' => auth()->id(), 'updated_at' => now()]);
        DB::table(self::TABLA)->insert($base + [
            'estado' => 'ligado', 'connection_id' => $respuesta['connections'][0]['id'], 'splitter_port_id' => $salida->id,
            'cliente_port_id' => $tarjeta->id, 'creado' => $creado ? json_encode($creado) : null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return null;
    }

    private function pendiente(array $base, string $motivo): string
    {
        DB::transaction(function () use ($base, $motivo) {
            DB::table(self::TABLA)->where('client_id', $base['client_id'])->where('estado', 'pendiente')
                ->where('nomenclatura_id', '!=', $base['nomenclatura_id'])
                ->update(['estado' => 'descartado', 'cerrado_at' => now(), 'cerrado_por' => auth()->id(), 'updated_at' => now()]);
            DB::table(self::TABLA)->updateOrInsert(
                ['client_id' => $base['client_id'], 'nomenclatura_id' => $base['nomenclatura_id'], 'estado' => 'pendiente'],
                $base + ['motivo' => mb_substr($motivo, 0, 255), 'created_at' => now(), 'updated_at' => now()],
            );
        });

        return "Quedó pendiente de ligar en el mapa: {$motivo}";
    }

    private function cerrar(int $id, string $estado): void
    {
        DB::table(self::TABLA)->where('id', $id)
            ->update(['estado' => $estado, 'cerrado_at' => now(), 'cerrado_por' => auth()->id(), 'updated_at' => now()]);
    }

    /** Solo cajas NAP (caja de servicio) en Red. */
    private function esNap(int $layerId): bool
    {
        return $layerId > 0 && DB::table('mapared_layers')->where('id', $layerId)->where('dialog', 'service_box')
            ->where('classification', 'network')->exists();
    }

    /** El mismo control que la pantalla: entrar al mapa y editar la caja de servicio. */
    private function puedeEditar(): bool
    {
        $u = auth()->user();

        return $u && ($u->isAdmin() || ($u->can('mapa_red_view')
            && PermisoEscritura::puede($u, PermisoEscritura::permisosDelGrupo('caja-servicio'))));
    }

    /** Puerto de la tarjeta de cliente puesta en alguna caja. */
    private function tarjetaDe(array $idsMapa): ?object
    {
        return DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->whereIn('p.client_id', $idsMapa)->where('p.type', 'in')->where('d.type', 'client')->orderBy('p.id')
            ->first(['p.id', 'p.device_id', 'd.layer_id', 'd.parent_id']);
    }

    /** Cambio de caja: la tarjeta de la caja anterior se quita solo si la puso este ligado y ya está suelta. */
    private function retirarTarjetaPropia(int $clientId, object $tarjeta): bool
    {
        if ($this->tieneConexiones((int) $tarjeta->id)) {
            return false;
        }
        $previo = $this->creadoPrevio($clientId, $tarjeta);
        if (! $previo) {
            return false;
        }
        $this->quitarCreado($previo[1]);
        if (in_array($previo[0]->estado, ['ligado', 'pendiente'], true)) {
            $this->cerrar((int) $previo[0]->id, 'liberado');
        }

        return true;
    }

    /** @return ?array{0:object,1:array} el renglón que creó esa tarjeta y lo que creó */
    private function creadoPrevio(int $clientId, object $tarjeta): ?array
    {
        return DB::table(self::TABLA)->where('client_id', $clientId)->where('cliente_port_id', $tarjeta->id)
            ->whereNotNull('creado')->orderByDesc('id')->get()
            ->map(fn ($f) => [$f, json_decode($f->creado, true) ?: []])
            ->first(fn ($par) => (int) ($par[1]['device_id'] ?? 0) === (int) $tarjeta->device_id);
    }

    private function intacta(object $c, object $f): bool
    {
        return (int) $c->layer_id === (int) $f->layer_id
            && $c->from_type === self::PORT && (int) $c->from_id === (int) $f->splitter_port_id
            && $c->to_type === self::PORT && (int) $c->to_id === (int) $f->cliente_port_id
            && in_array($c->data, [null, 'null'], true);
    }

    private function tieneConexiones(int $puertoId): bool
    {
        return DB::table(self::CONEXIONES)->where(fn ($q) => $q
            ->where(fn ($a) => $a->where('from_type', self::PORT)->where('from_id', $puertoId))
            ->orWhere(fn ($b) => $b->where('to_type', self::PORT)->where('to_id', $puertoId)))->exists();
    }

    /** Quita de la bandeja solo lo que creó el ligado, y solo si nadie lo volvió a usar. */
    private function quitarCreado(array $creado): void
    {
        if (empty($creado['device_id'])) {
            return;
        }
        $puertos = DB::table('mapared_devices_ports')->where('device_id', $creado['device_id'])->pluck('id');
        if ($puertos->contains(fn ($id) => $this->tieneConexiones((int) $id))) {
            return;
        }
        DB::table('mapared_devices_ports')->whereIn('id', $puertos)->delete();
        DB::table('mapared_devices')->where('id', $creado['device_id'])->where('type', 'client')->delete();
        if (! empty($creado['drop_port_id'])) {
            DB::table('mapared_devices_ports')->where('id', $creado['drop_port_id'])->where('type', 'drop_out')->delete();
        }
        if (! empty($creado['drop_device_id'])) {
            DB::table('mapared_devices')->where('id', $creado['drop_device_id'])->where('type', 'drop')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('mapared_devices_ports')->whereColumn('mapared_devices_ports.device_id', 'mapared_devices.id'))
                ->delete();
        }
    }
}
