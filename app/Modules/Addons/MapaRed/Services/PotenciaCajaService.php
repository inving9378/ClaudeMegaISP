<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Models\ClientMainInformation;
use App\Modules\Addons\GestionRed\Models\OltOnu;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Services\OLTsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Item #1235 — potencia por cliente y de la caja de servicio (NAP con clientes directo al splitter).
 *
 * "Potencia del cliente" = lo que RECIBE la ONU (bajada, olt_onus.signal_1490), decisión de Irving.
 * La ONU de un puerto se halla por olt_onus.client_id = client_main_information.client_id; si no
 * hay, el cliente va "sin ONU" y nunca se inventa un valor.
 */
class PotenciaCajaService
{
    /**
     * Decisión de Irving (2026-11-09): potencia de la caja = cliente más débil + 1 dB
     * (−22 → −21): la acometida y los conectores le restan al cliente, no a la caja.
     */
    public const MARGEN_CAJA_DB = 1.0;

    /** Tope de consultas en vivo por apertura (cuida el presupuesto de la API de SmartOLT). */
    private const MAX_LECTURAS_VIVO = 40;

    /** #3023 — enfriamiento de la lectura en vivo por caja (seg): la OLT/SmartOLT necesita tiempo y el presupuesto es compartido. */
    public const ENFRIAMIENTO_SEG = 120;

    public function __construct(private ?OLTsService $olts = null)
    {
    }

    /** #3023 — ISO8601 de la última lectura en vivo hecha para la caja (caché, 1 día) o null. */
    public function ultimaLecturaVivo(int $layerId): ?string
    {
        return Cache::get($this->claveUltima($layerId));
    }

    /** #3023 — segundos que faltan para poder pedir otra lectura en vivo de la caja (0 = ya se puede). */
    public function enfriamientoRestante(int $layerId): int
    {
        $ts = Cache::get($this->claveEnfriamiento($layerId));

        return $ts ? max(0, self::ENFRIAMIENTO_SEG - (time() - (int) $ts)) : 0;
    }

    private function claveUltima(int $layerId): string
    {
        return "mapared:potencia-vivo-ultima:{$layerId}";
    }

    private function claveEnfriamiento(int $layerId): string
    {
        return "mapared:potencia-vivo-enfriamiento:{$layerId}";
    }

    public function calcular(int $layerId, bool $enVivo = true): array
    {
        // #3525 — fase 1: solo se lee lo almacenado salvo que el interruptor de lectura en vivo esté encendido.
        if (! config('mapared.potencia_lectura_vivo', false)) {
            $enVivo = false;
        }

        // #3023 — enfriamiento + candado por caja: dentro de los 2 min o con otra lectura en curso se usa lo guardado.
        $candado = null;
        $enEnfriamiento = false;
        if ($enVivo) {
            if ($this->enfriamientoRestante($layerId) > 0) {
                $enVivo = false;
                $enEnfriamiento = true;
            } else {
                $candado = Cache::lock("mapared:potencia-vivo-candado:{$layerId}", 120);
                if (! $candado->get()) {
                    $candado = null;
                    $enVivo = false;
                    $enEnfriamiento = true;
                }
            }
        }

        try {
            return $this->calcularInterno($layerId, $enVivo, $enEnfriamiento);
        } finally {
            if ($candado) {
                $candado->release();
            }
        }
    }

    private function calcularInterno(int $layerId, bool $enVivo, bool $enEnfriamiento): array
    {
        $puertos = MapaRedDevicePort::query()
            ->whereNotNull('client_id')
            ->whereIn('device_id', function ($q) use ($layerId) {
                $q->select('id')->from('mapared_devices')->where('layer_id', $layerId);
            })
            ->get();

        [$clientes, $onus] = $this->fichasYOnus($puertos);

        $consultas = 0;
        $filas = [];

        foreach ($puertos as $puerto) {
            $cmi = $clientes[$puerto->client_id] ?? null;
            $onu = $cmi && $cmi->client_id ? $onus->get($cmi->client_id) : null;
            $enVivoFila = false;

            if ($onu && $enVivo && $onu->unique_external_id && $consultas < self::MAX_LECTURAS_VIVO) {
                $consultas++;
                $enVivoFila = $this->leerEnVivo($onu);
                $onu = $onu->fresh() ?? $onu;
            }

            $inicial = $this->capturarInicial($puerto, $this->bajada($onu), $enVivoFila || !$enVivo);

            $filas[] = $this->fila($puerto, $onu, $inicial, $enVivoFila);
        }

        if ($consultas > 0) {
            Cache::put($this->claveEnfriamiento($layerId), time(), self::ENFRIAMIENTO_SEG);
            Cache::put($this->claveUltima($layerId), now()->toIso8601String(), 86400);
        }

        $lecturas = array_filter(array_column($filas, 'actual_dbm'), fn ($v) => $v !== null);
        $minimo = $lecturas ? min($lecturas) : null;
        // #2790 — referencia de la caja en pantalla: la lectura más alta (mejor cliente).
        $maximo = $lecturas ? max($lecturas) : null;

        $contar = fn (array $f) => count(array_unique(array_column($f, 'client_id')));

        return [
            'potencia_caja_dbm' => $minimo !== null ? round($minimo + self::MARGEN_CAJA_DB, 2) : null,
            'cliente_mas_debil_dbm' => $minimo,
            'cliente_mas_fuerte_dbm' => $maximo,
            'margen_db' => self::MARGEN_CAJA_DB,
            // #2435 — respaldo de la vista Banderas: potencia registrada a la salida del splitter (de la caja), sin inventar nada.
            'salida_splitter_dbm' => $this->salidaSplitter($layerId),
            'con_lectura' => $contar(array_filter($filas, fn ($f) => $f['actual_dbm'] !== null)),
            // #2058 — hay una fila por puerto (tarjeta y drop del mismo cliente): los totales cuentan CLIENTES.
            'sin_onu' => $contar(array_filter($filas, fn ($f) => !$f['tiene_onu'])),
            'total_clientes' => $contar($filas),
            'en_enfriamiento' => $enEnfriamiento,
            'enfriamiento_restante_seg' => $this->enfriamientoRestante($layerId),
            'clientes' => $filas,
        ];
    }

    private function salidaSplitter(int $layerId): ?float
    {
        $v = \App\Modules\Addons\MapaRed\Models\MapaRedLayer::query()->whereKey($layerId)->value('potencia_instalacion_dbm');

        return $v !== null ? round((float) $v, 2) : null;
    }

    /**
     * #2320 — la última lectura GUARDADA de cada puerto con cliente, con la misma forma que `clientes` de `calcular`.
     * Solo lee: no consulta la OLT ni captura la toma inicial.
     *
     * @return array<int,array<string,mixed>> por id de puerto
     */
    public function lecturasGuardadas(Collection $puertos): array
    {
        [$clientes, $onus] = $this->fichasYOnus($puertos);

        return $puertos->mapWithKeys(function ($puerto) use ($clientes, $onus) {
            $cmi = $clientes[$puerto->client_id] ?? null;
            $onu = $cmi && $cmi->client_id ? $onus->get($cmi->client_id) : null;
            $inicial = $puerto->potencia_inicial_dbm !== null ? (float) $puerto->potencia_inicial_dbm : null;

            return [$puerto->id => $this->fila($puerto, $onu, $inicial, false)];
        })->all();
    }

    /** @return array{0:Collection,1:Collection} fichas por id y ONUs por número de cliente */
    private function fichasYOnus(Collection $puertos): array
    {
        $clientes = ClientMainInformation::whereIn('id', $puertos->pluck('client_id')->unique()->values())
            ->get(['id', 'client_id'])->keyBy('id');

        // #2058 — la ONU de cada cliente en UNA consulta (la de lectura más reciente).
        $onus = OltOnu::whereIn('client_id', $clientes->pluck('client_id')->filter()->unique()->values())
            ->orderByDesc('last_synced_at')->get()->unique('client_id')->keyBy('client_id');

        return [$clientes, $onus];
    }

    private function bajada(?OltOnu $onu): ?float
    {
        return $onu && $onu->signal_1490 !== null && is_numeric($onu->signal_1490)
            ? round((float) $onu->signal_1490, 2) : null;
    }

    private function fila(MapaRedDevicePort $puerto, ?OltOnu $onu, ?float $inicial, bool $enVivo): array
    {
        $actual = $this->bajada($onu);

        return [
            'port_id' => $puerto->id,
            'client_id' => $puerto->client_id,
            'tiene_onu' => $onu !== null,
            // #3023 — estado de la ONU en SmartOLT (Online, Offline, Power fail, LOS) para distinguir «sin ONU» de «ONU apagada».
            'estado_onu' => $onu?->status,
            // #3025 — id y subida de la ONU para guardar la captura antes/después.
            'onu_id' => $onu?->id,
            'tx_dbm' => $onu && $onu->signal_1310 !== null && is_numeric($onu->signal_1310) ? round((float) $onu->signal_1310, 2) : null,
            'actual_dbm' => $actual,
            'inicial_dbm' => $inicial,
            'diferencia_db' => ($actual !== null && $inicial !== null) ? round($actual - $inicial, 2) : null,
            'en_vivo' => $enVivo,
            'leida_at' => $onu?->last_synced_at ? (string) $onu->last_synced_at : null,
        ];
    }

    /** Corrección manual de la toma inicial (mismo criterio que la potencia de instalación de la NAP). */
    public function corregirInicial(int $portId, ?float $dbm): MapaRedDevicePort
    {
        $puerto = MapaRedDevicePort::findOrFail($portId);
        $puerto->potencia_inicial_dbm = $dbm;
        $puerto->potencia_inicial_at = $dbm !== null ? now() : null;
        $puerto->save();

        return $puerto;
    }

    private function leerEnVivo(OltOnu $onu): bool
    {
        try {
            $olts = $this->olts ?? app(OLTsService::class);
            $r = $olts->syncSignal($onu->unique_external_id);

            return (bool) ($r['success'] ?? false);
        } catch (\Throwable $e) {
            // Presupuesto agotado o API caída: se cae a la última lectura guardada.
            Log::info('[PotenciaCajaService] Sin lectura en vivo, uso la guardada', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** La primera lectura real se guarda una sola vez y nunca se pisa sola. */
    private function capturarInicial(MapaRedDevicePort $puerto, ?float $actual, bool $permitir): ?float
    {
        if ($puerto->potencia_inicial_dbm === null && $actual !== null && $permitir) {
            try {
                $puerto->potencia_inicial_dbm = $actual;
                $puerto->potencia_inicial_at = now();
                $puerto->save();
            } catch (\Throwable $e) {
                Log::warning('[PotenciaCajaService] No se pudo guardar la toma inicial', ['port_id' => $puerto->id, 'error' => $e->getMessage()]);
            }
        }

        return $puerto->potencia_inicial_dbm !== null ? (float) $puerto->potencia_inicial_dbm : null;
    }
}
