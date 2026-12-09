<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use Exception;
use Illuminate\Database\Eloquent\Collection;

/**
 * #2337 — una conexión que rompe «un puerto, un cliente; un cliente, un puerto». Responde 409 sin guardar
 * nada. Lleva la conexión que ya ocupa el lugar para que la pantalla se ponga al día.
 */
class ConflictoClientePuerto extends Exception
{
    public const PUERTO_OCUPADO = 'puerto_ocupado';
    public const CLIENTE_OCUPADO = 'cliente_ocupado';

    public function __construct(
        public readonly string $codigo,
        string $mensaje,
        public readonly ?int $puertoId,
        public readonly int $clienteId,
        public readonly int $conflictoCon,
        public readonly ?int $layerId = null,
    ) {
        parent::__construct($mensaje);
    }

    public function datos(): array
    {
        return [
            'error_code' => $this->codigo,
            'message' => $this->getMessage(),
            'puerto_id' => $this->puertoId,
            'cliente_id' => $this->clienteId,
            'conflicto_con' => $this->conflictoCon,
        ];
    }

    /** Es una respuesta esperada de la pantalla, no un fallo que anotar en el log. */
    public function report(): void
    {
    }

    /**
     * Cambio con la forma de las respuestas «delta» (#1461): la conexión que ocupa el lugar, solo si es del
     * mismo elemento que se está editando.
     */
    public function cambio(): array
    {
        $conexion = MapaRedDevicePortConnection::where('layer_id', $this->layerId)->find($this->conflictoCon);
        if ($conexion) {
            // Igual que respuestaDelta(): los puertos calculan element_id/device_type con su equipo.
            $coleccion = new Collection([$conexion]);
            $coleccion->loadMorph('from', [MapaRedDevicePort::class => ['device']]);
            $coleccion->loadMorph('to', [MapaRedDevicePort::class => ['device']]);
        }

        return ['delta' => true, 'connections' => $conexion ? [$conexion] : [], 'removed' => [], 'cuts' => [], 'ports' => []];
    }

    public function render($request)
    {
        return response()->json($this->datos() + ['cambio' => $this->cambio()], 409);
    }
}
