<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Support\Red\SoloLectura;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * #1702 (S7) — pestaña «Zona y clientes» de la Caja de servicio. Lecturas por FuenteDatosOlt (ONUs por OLT,
 * una consulta por OLT con caché corta, nunca una por cliente) y la hora de la lectura.
 *
 * Regla de caída: «Caída completa» SOLO si todos los clientes activos tienen lectura y todos están fuera de
 * línea. Si la fuente falla o no devuelve lecturas, NO se declara caída: se avisa con la hora de la última
 * lectura buena (o «sin lectura»).
 *
 * «Encender» solo REGISTRA la orden (MapaRedHistorial + activity_log). No existe un flujo de activación
 * reutilizable en Clientes/OLT que sea seguro desde aquí, así que nada se escribe en OLT, MikroTik ni SmartOLT;
 * con la red en solo lectura el aviso lo dice.
 */
class ZonaCajaService
{
    public const CACHE_SEGUNDOS = 60;

    private const OFFLINE = ['offline', 'power fail', 'los', 'dying gasp'];

    public function __construct(private FuenteDatosOlt $fuente, private MedicionesPotenciaService $mediciones)
    {
    }

    public function zona(int $layerId): array
    {
        $filas = DB::table('mapared_devices_ports as p')
            ->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->leftJoin('client_main_information as c', 'c.id', '=', 'p.client_id')
            ->where('d.layer_id', $layerId)->where('d.type', 'client')->whereNotNull('p.client_id')
            ->orderBy('d.name')
            ->get(['p.id as puerto_id', 'p.client_id', 'd.id as device_id', 'd.name as nomenclatura',
                'c.client_id as cliente_olt', 'c.name', 'c.father_last_name', 'c.estado']);

        [$onus, $leidaAt, $fuenteOk] = $this->lecturas();
        $esperadas = $filas->isEmpty() ? ['puertos' => []] : $this->esperadasSeguras($layerId);

        $clientes = [];
        foreach ($filas as $f) {
            $onu = $f->cliente_olt !== null ? ($onus[(int) $f->cliente_olt] ?? null) : null; // olt_onus.client_id = cmi.client_id
            $estadoOnu = $onu ? (in_array(mb_strtolower((string) $onu['estado']), self::OFFLINE, true) ? 'offline' : 'online') : 'sin_lectura';
            $esp = $esperadas['puertos'][(int) $f->puerto_id] ?? null;
            $med = $onu['rx_dbm'] ?? null;
            $clientes[] = [
                'puerto_id' => (int) $f->puerto_id,
                'cliente_id' => (int) $f->client_id,
                'device_id' => (int) $f->device_id,
                'nomenclatura' => $f->nomenclatura,
                'nombre' => trim($f->name.' '.$f->father_last_name) ?: null,
                'servicio' => mb_strtolower((string) $f->estado) ?: null,
                'onu' => $onu['onu'] ?? null,
                'onu_estado' => $estadoOnu,
                'medida_dbm' => $med,
                'esperada_dbm' => $esp,
                'alerta' => $estadoOnu === 'offline' || ($med !== null && MedicionesPotenciaService::fueraDeRango($med)),
            ];
        }

        $activos = array_values(array_filter($clientes, fn ($c) => $c['servicio'] === 'activo'));
        $conLectura = array_values(array_filter($activos, fn ($c) => $c['onu_estado'] !== 'sin_lectura'));
        $offline = count(array_filter($conLectura, fn ($c) => $c['onu_estado'] === 'offline'));
        $enLinea = count($conLectura) - $offline;
        $rx = array_values(array_filter(array_column($clientes, 'medida_dbm'), fn ($v) => $v !== null));

        return [
            'caja_id' => $layerId,
            'caida' => $this->caida(count($activos), count($conLectura), $offline, $fuenteOk),
            'resumen' => [
                'clientes' => count($clientes),
                'activos' => count($activos),
                'inactivos' => count($clientes) - count($activos),
                'en_linea' => $enLinea,
                'fuera_de_linea' => $offline,
                'con_alerta' => count(array_filter($clientes, fn ($c) => $c['alerta'])),
                'potencia_min' => $rx ? round(min($rx), 2) : null,
                'potencia_prom' => $rx ? round(array_sum($rx) / count($rx), 2) : null,
                'potencia_max' => $rx ? round(max($rx), 2) : null,
            ],
            'clientes' => $clientes,
            'leida_at' => $leidaAt,
            'fuente_ok' => $fuenteOk,
        ];
    }

    /** @return array{estado:string, mensaje:string} estado: completa | parcial | sin_lectura */
    public function caida(int $activos, int $conLectura, int $offline, bool $fuenteOk): array
    {
        if (! $fuenteOk || $activos === 0 || $conLectura < $activos) {
            return ['estado' => 'sin_lectura', 'mensaje' => 'Sin lectura completa de la OLT: no se declara caída.'];
        }
        if ($offline === $activos) {
            return ['estado' => 'completa', 'mensaje' => 'Caída completa de la zona'];
        }

        return ['estado' => 'parcial', 'mensaje' => 'Sin caída completa: '.($activos - $offline).' de '.$activos.' activos en línea'];
    }

    /**
     * Encender = registrar la orden. No escribe en la red.
     *
     * @return array{registrada:bool, solo_lectura:bool, mensaje:string}
     */
    public function encender(int $layerId, int $clienteId): array
    {
        $valido = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.layer_id', $layerId)->where('d.type', 'client')->where('p.client_id', $clienteId)->exists();
        if (! $valido) {
            return ['registrada' => false, 'solo_lectura' => false, 'mensaje' => 'El cliente no está en esta caja.'];
        }

        MapaRedHistorial::registrarEdicion('caja_servicio', $layerId, 'orden_encender', null, ['cliente_id' => $clienteId]);
        if (function_exists('activity')) {
            activity('mapared')->withProperties(['caja_id' => $layerId, 'cliente_id' => $clienteId])->log('Orden de encender servicio y ONU (solo registro)');
        }
        $ro = SoloLectura::activo();

        return [
            'registrada' => true,
            'solo_lectura' => $ro,
            'mensaje' => $ro
                ? 'Orden registrada. La red está en solo lectura: no se activó nada en la OLT.'
                : 'Orden registrada. La activación en la OLT se hace por el flujo de Clientes/OLT.',
        ];
    }

    /** Cajas de servicio donde está el cliente (`client_main_information.id`), para «Ver caja». */
    public function cajasDeCliente(int $clienteId): array
    {
        return DB::table('mapared_devices_ports as p')
            ->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->join('mapared_layers as l', 'l.id', '=', 'd.layer_id')
            ->where('p.client_id', $clienteId)->where('d.type', 'client')
            ->orderBy('l.id')->distinct()->get(['l.id as layer_id', 'l.text as etiqueta'])
            ->map(fn ($c) => ['layer_id' => (int) $c->layer_id, 'etiqueta' => $c->etiqueta])->all();
    }

    /** @return array{0:array<int,array>,1:?string,2:bool} ONUs por cliente, hora de lectura, fuente sana. */
    private function lecturas(): array
    {
        $clave = 'mapared:zona-caja:onus:'.$this->fuente->origen();
        $c = Cache::get($clave);
        if (! is_array($c)) {
            try {
                $mapa = [];
                foreach ($this->fuente->olts() as $olt) {
                    foreach ($this->fuente->onus((int) $olt['id']) as $o) {
                        if (! empty($o['cliente_id'])) {
                            $mapa[(int) $o['cliente_id']] ??= $o;
                        }
                    }
                }
                $c = ['onus' => $mapa, 'leida_at' => now()->toIso8601String()];
                Cache::put($clave, $c, self::CACHE_SEGUNDOS);
            } catch (Throwable $e) {
                return [[], null, false];
            }
        }

        return [$c['onus'], $c['leida_at'], true];
    }

    private function esperadasSeguras(int $layerId): array
    {
        try {
            return $this->mediciones->esperadas($layerId);
        } catch (Throwable $e) {
            return ['puertos' => []];
        }
    }
}
