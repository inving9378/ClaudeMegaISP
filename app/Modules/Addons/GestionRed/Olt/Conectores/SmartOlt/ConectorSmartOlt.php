<?php

namespace App\Modules\Addons\GestionRed\Olt\Conectores\SmartOlt;

use App\Modules\Addons\GestionRed\Models\Olt;
use App\Modules\Addons\GestionRed\Models\OltOnu;
use App\Modules\Addons\GestionRed\Olt\Contratos\ConectorOlt;
use App\Modules\Addons\GestionRed\Olt\Contratos\VocabularioOlt;
use App\Modules\Addons\GestionRed\Olt\ResultadoOlt;
use App\Services\OLTsService;
use App\Support\Red\SoloLectura;

/**
 * Conector de SmartOLT por API. Se apoya en OLTsService (presupuesto de llamadas por hora,
 * credenciales del Hub y escritura de la copia local).
 */
class ConectorSmartOlt implements ConectorOlt
{
    /** Nombre en MegaISP => parámetro de «onu/authorize_onu». */
    private const CAMPOS_AUTORIZAR = [
        'olt' => 'olt_id',
        'tipo_pon' => 'pon_type',
        'tarjeta' => 'board',
        'puerto' => 'port',
        'numero_serie' => 'sn',
        'tipo' => 'onu_type',
        'nombre' => 'name',
        'id_externo' => 'onu_external_id',
        'modo' => 'onu_mode',
        'zona' => 'zone',
        'vlan' => 'vlan',
        'svlan' => 'svlan',
        'cvlan' => 'cvlan',
        'caja' => 'odb',
        'puerto_caja' => 'odb_port',
        'direccion' => 'address_or_comment',
        'perfil_subida' => 'upload_speed_profile_name',
        'perfil_bajada' => 'download_speed_profile_name',
    ];

    private const MODOS = ['enrutador' => 'Routing', 'puente' => 'Bridging'];

    private VocabularioSmartOlt $vocabulario;

    public function __construct(private readonly OLTsService $api)
    {
        $this->vocabulario = new VocabularioSmartOlt();
    }

    public function nombre(): string
    {
        return 'SmartOLT';
    }

    public function vocabulario(): VocabularioOlt
    {
        return $this->vocabulario;
    }

    public function puedeEscribir(): bool
    {
        return ! SoloLectura::activo();
    }

    public function sincronizar(string $parte, ?int $oltId = null): ResultadoOlt
    {
        $respuesta = match ($parte) {
            'temperaturas' => $this->api->syncTemperatures(),
            'senales' => $this->api->syncOnusSignals(),
            'estados' => $this->api->syncOnusStatus(),
            'sin_configurar' => $this->api->syncUnconfiguredOnus($oltId),
            'interrupciones' => $this->sincronizarInterrupciones(),
            'onus' => $this->sincronizarOnus($oltId),
            default => throw new \InvalidArgumentException("Parte de sincronización desconocida: {$parte}"),
        };

        return $this->resultado($respuesta);
    }

    public function estadoConexion(): array
    {
        return ['ok' => $this->api->wasConnectionOk(), 'error' => $this->api->getConnectionError()];
    }

    public function reiniciarSeguimientoConexion(): void
    {
        $this->api->resetConnectionTracking();
    }

    public function reiniciar(OltOnu $onu): ResultadoOlt
    {
        if (! $onu->unique_external_id) {
            return ResultadoOlt::fallo('La ONU no tiene ID externo.');
        }

        return $this->resultado($this->api->rebootONU($onu->unique_external_id));
    }

    public function cambiarPerfil(OltOnu $onu, array $datos): ResultadoOlt
    {
        if (! $onu->unique_external_id) {
            return ResultadoOlt::fallo('La ONU no tiene ID externo.');
        }

        return $this->resultado($this->api->updateSpeedProfile($onu->unique_external_id, [
            'upload_speed_profile_name' => $datos['perfil_subida'],
            'download_speed_profile_name' => $datos['perfil_bajada'],
        ]));
    }

    public function autorizar(array $datos): ResultadoOlt
    {
        $parametros = $this->parametrosAutorizar($datos);
        $respuesta = $this->api->registerOnu($parametros);
        if (! ($respuesta['success'] ?? false)) {
            return $this->resultado($respuesta);
        }

        // La ONU ya quedó autorizada: si el detalle falla, la copia se completa en la siguiente sincronización.
        $detalle = $this->api->getOnuDetailsByExternalId($parametros['onu_external_id'] ?? $parametros['sn']);
        $copia = ($detalle['success'] ?? false) ? $this->api->getNormalizedData($detalle['onu_details']) : [];

        return ResultadoOlt::exito('ONU autorizada.', $copia);
    }

    public function parametrosAutorizar(array $datos): array
    {
        $parametros = [];
        foreach (self::CAMPOS_AUTORIZAR as $propio => $externo) {
            if (isset($datos[$propio]) && $datos[$propio] !== '') {
                $parametros[$externo] = $datos[$propio];
            }
        }
        if (isset($parametros['onu_mode'])) {
            $parametros['onu_mode'] = self::MODOS[$parametros['onu_mode']] ?? $parametros['onu_mode'];
        }

        return $parametros;
    }

    private function sincronizarOnus(?int $oltId): array
    {
        $olts = $oltId ? Olt::whereKey($oltId)->get() : Olt::all();
        foreach ($olts as $olt) {
            $respuesta = $olt->syncOnus();
            if (! ($respuesta['success'] ?? false)) {
                return $respuesta;
            }
        }

        return ['success' => true];
    }

    private function sincronizarInterrupciones(): array
    {
        foreach (Olt::all() as $olt) {
            $olt->syncInterruptionsPons();
        }

        return ['success' => true];
    }

    /** Se reintenta lo que no llegó a SmartOLT (red, presupuesto, error 5xx), no un rechazo suyo. */
    private function resultado(array $respuesta): ResultadoOlt
    {
        if ($respuesta['success'] ?? false) {
            return ResultadoOlt::exito();
        }
        $codigo = $respuesta['status_code'] ?? null;
        $mensaje = $respuesta['message'] ?? $respuesta['error'] ?? $respuesta['messag'] ?? 'SmartOLT no respondió.';

        return ResultadoOlt::fallo((string) $mensaje, $codigo === null || $codigo >= 500 || $codigo === 429);
    }
}
