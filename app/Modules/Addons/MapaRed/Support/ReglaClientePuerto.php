<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2337 — regla del servidor «un puerto, un cliente; un cliente, un puerto».
 *
 * Puerto de cliente = puerto con `client_id` que no es la tira de la bandeja (`drop_out`). Las conexiones que
 * no tocan uno quedan como estaban (fusiones, latiguillos, organizadores…).
 *
 * Uso, SIEMPRE dentro de una transacción: bloquear() con todas las filas antes de cualquier otra lectura (en
 * REPEATABLE READ la primera lectura normal fija la foto: debe ocurrir ya con el candado) y luego revisar()
 * cada fila justo antes de insertarla.
 */
class ReglaClientePuerto
{
    private const PUERTOS = 'mapared_devices_ports';
    private const CONEXIONES = 'mapared_devices_ports_connections';

    /** Candado de fila (FOR UPDATE) sobre los puertos, sus clientes y los hilos que tocan a un cliente. */
    public function bloquear(array $filas): void
    {
        $puertos = $hilos = [];
        foreach ($filas as $fila) {
            foreach (['from', 'to'] as $lado) {
                $extremo = $this->extremo($fila, $lado);
                if ($extremo['tipo'] === MapaRedDevicePort::class) {
                    $puertos[$extremo['id']] = $extremo['id'];
                } elseif ($extremo['tipo'] === MapaRedFiber::class) {
                    $hilos[$extremo['id']] = $extremo['id'];
                }
            }
        }
        if (! $puertos) {
            return; // sin puertos no hay cliente que cuidar
        }
        sort($puertos);
        $leidos = DB::table(self::PUERTOS)->whereIn('id', $puertos)->orderBy('id')->lockForUpdate()->get(['id', 'client_id', 'type']);
        $clientes = $leidos->filter(fn ($p) => $this->esDeCliente($p))->pluck('client_id')->unique()->sort()->values();
        if ($clientes->isEmpty()) {
            return;
        }
        DB::table(self::PUERTOS)->whereIn('client_id', $clientes)->orderBy('id')->lockForUpdate()->get(['id']);
        if ($hilos) {
            DB::table((new MapaRedFiber())->getTable())->whereIn('id', $hilos)->orderBy('id')->lockForUpdate()->get(['id']);
        }
    }

    /**
     * @param array $fila     atributos de la conexión que se quiere guardar
     * @param ?int  $exceptoId conexión que se está editando (no choca consigo misma)
     *
     * @throws ConflictoClientePuerto
     */
    public function revisar(array $fila, ?int $exceptoId = null): void
    {
        $layerId = isset($fila['layer_id']) ? (int) $fila['layer_id'] : null;
        foreach ([['from', 'to'], ['to', 'from']] as [$ladoCliente, $ladoOtro]) {
            $cliente = $this->puertoDeCliente($this->extremo($fila, $ladoCliente));
            if (! $cliente) {
                continue;
            }
            $suyos = DB::table(self::PUERTOS)->where('client_id', $cliente->client_id)->where('type', '!=', 'drop_out')->pluck('id')->all();
            $ocupada = $this->conexionesQueTocan(MapaRedDevicePort::class, $suyos, $exceptoId)->orderBy('id')->first(['id']);
            if ($ocupada) {
                throw new ConflictoClientePuerto(ConflictoClientePuerto::CLIENTE_OCUPADO, 'El cliente ya está ligado a otro puerto.',
                    (int) $cliente->id, (int) $cliente->client_id, (int) $ocupada->id, $layerId);
            }
            $this->revisarDestino($this->extremo($fila, $ladoOtro), $layerId, $exceptoId);
        }
    }

    /**
     * #3291 — un SFP dual no admite línea simple: entra solo por /connections/dual y /connections/dual/lado.
     * Aparte de revisar() a propósito: restaurar() debe poder deshacer filas simples antiguas. No mira `data`,
     * así que un `data.dual` mandado en la petición no salta la regla. El puerto de un organizador (ODF) no cuenta.
     *
     * @throws ValidationException
     */
    public function rechazarSfpDual(array $fila): void
    {
        $ids = [];
        foreach (['from', 'to'] as $lado) {
            $extremo = $this->extremo($fila, $lado);
            if ($extremo['tipo'] === MapaRedDevicePort::class) {
                $ids[] = $extremo['id'];
            }
        }
        $esDual = $ids && DB::table(self::PUERTOS . ' as p')
            ->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->whereIn('p.id', $ids)->where('d.type', '!=', 'organizer')
            ->whereRaw("TRIM(p.transceiver) = 'dual'")
            ->exists();
        if ($esDual) {
            throw ValidationException::withMessages(['puerto' => 'Un SFP dual solo se conecta a dos puertos de un ODF (A y B).']);
        }
    }

    /** El puerto (o la entrada del hilo) al que se quiere llevar un cliente no debe tener ya otro. */
    private function revisarDestino(array $destino, ?int $layerId, ?int $exceptoId): void
    {
        $consulta = $this->conexionesQueTocan($destino['tipo'], [$destino['id']], $exceptoId);
        if ($destino['tipo'] === MapaRedFiber::class) {
            $consulta->where('layer_id', $layerId);
        }
        foreach ($consulta->orderBy('id')->get() as $c) {
            foreach ([['from', 'to'], ['to', 'from']] as [$aqui, $alla]) {
                if (! $this->es((array) $c, $aqui, $destino)) {
                    continue;
                }
                $ocupante = $this->puertoDeCliente($this->extremo((array) $c, $alla));
                if (! $ocupante) {
                    continue;
                }
                $esPuerto = $destino['tipo'] === MapaRedDevicePort::class;
                $nombre = $esPuerto ? DB::table(self::PUERTOS)->where('id', $destino['id'])->value('name') : null;
                $mensaje = $esPuerto ? trim("El puerto {$nombre}") . ' ya tiene un cliente.' : 'Ese hilo ya tiene un cliente.';

                throw new ConflictoClientePuerto(ConflictoClientePuerto::PUERTO_OCUPADO, $mensaje,
                    $esPuerto ? $destino['id'] : null, (int) $ocupante->client_id, (int) $c->id, $layerId);
            }
        }
    }

    private function extremo(array $fila, string $lado): array
    {
        return [
            'tipo' => $fila["{$lado}_type"] ?? null,
            'id' => (int) ($fila["{$lado}_id"] ?? 0),
            'entrada' => $fila["{$lado}_input"] ?? null,
        ];
    }

    private function es(array $conexion, string $lado, array $destino): bool
    {
        $extremo = $this->extremo($conexion, $lado);

        return $extremo['tipo'] === $destino['tipo'] && $extremo['id'] === $destino['id']
            && ($destino['tipo'] !== MapaRedFiber::class || (int) $extremo['entrada'] === (int) $destino['entrada']);
    }

    private function puertoDeCliente(array $extremo): ?object
    {
        if ($extremo['tipo'] !== MapaRedDevicePort::class) {
            return null;
        }
        $puerto = DB::table(self::PUERTOS)->where('id', $extremo['id'])->first(['id', 'client_id', 'type']);

        return $puerto && $this->esDeCliente($puerto) ? $puerto : null;
    }

    private function esDeCliente(object $puerto): bool
    {
        return $puerto->client_id !== null && $puerto->type !== 'drop_out';
    }

    private function conexionesQueTocan(?string $tipo, array $ids, ?int $exceptoId)
    {
        return DB::table(self::CONEXIONES)
            ->when($exceptoId, fn ($q) => $q->where('id', '!=', $exceptoId))
            ->where(fn ($q) => $q
                ->where(fn ($a) => $a->where('from_type', $tipo)->whereIn('from_id', $ids))
                ->orWhere(fn ($b) => $b->where('to_type', $tipo)->whereIn('to_id', $ids)));
    }
}
