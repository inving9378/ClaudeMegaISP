<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Optica\CatalogoOptico;
use App\Modules\Addons\MapaRed\Optica\PresupuestoOptico;

/**
 * Item #2810 (F1a de #2806) — servicio ÚNICO de la potencia de una caja: esperada (con desglose), real,
 * diferencia, semáforo y faltantes. Solo orquesta: la esperada sale de PresupuestoCajaService::presupuesto,
 * la lectura de los clientes de PotenciaCajaService (solo lo guardado, no consulta la OLT ni escribe) y los
 * umbrales/pérdidas del CatalogoOptico (config('mapared.optica')). Los respaldos típicos
 * (config('mapared.potencia_caja.respaldos')) solo entran si el catálogo no trae el dato.
 * Regla «sin dato»: lo que falta se lista en `faltantes`; jamás se rellena con ceros.
 */
class PotenciaCajaCalculoService
{
    /** concepto del paso del presupuesto → fila del desglose */
    private const GRUPOS = [
        'pon' => 'olt', 'latiguillo_olt' => 'olt',
        'troncal' => 'fibra',
        'empalme_caja' => 'empalmes', 'empalme_intermedio' => 'empalmes',
        'frontal_trasera' => 'conectores', 'fusion_pigtail' => 'conectores',
        'splitter' => 'splitters',
        'drop' => 'acometida',
    ];

    /** #3023 — resumen de la lectura de Rx (hora, origen, ONU apagadas) armado por clientes(). */
    private ?array $lectura = null;

    public function __construct(private PresupuestoCajaService $presupuesto, private PotenciaCajaService $potencia, private DeclaradoCajaService $declarado,
        private RutaLuzService $ruta, private PotenciaRutaService $potenciaRuta)
    {
    }

    /**
     * #3380 (F2 de #3377) — respaldo de la esperada con el MISMO cálculo de los nodos de la ruta que muestra el panel de la caja
     * (PotenciaRutaService/CalculadorPerdidas). Se usa cuando el presupuesto no pudo dar esperada (p. ej. un splitter sin relación
     * 1:N no genera paso en la caja). Devuelve esperada exacta o, si falta un dato, su cota (mejor caso) y un motivo con código fijo:
     * sin_camino_pon · caja_fuera_de_ruta · falta_splitter · tramo_sin_longitud · sin_catalogo.
     *
     * @return array{dbm:?float,exacta:?bool,cota_dbm:?float,motivo_codigo:?string,motivo:?string}
     */
    private function respaldoRuta(int $layerId, ?string $motivoPresupuesto): array
    {
        $r = ['dbm' => null, 'exacta' => null, 'cota_dbm' => null, 'motivo_codigo' => null, 'motivo' => $motivoPresupuesto];
        try {
            $pon = $this->ruta->haciaCaja($layerId, 1)['puertos_pon'][0] ?? null;
            if (! $pon) {
                return ['motivo_codigo' => 'sin_camino_pon', 'motivo' => $motivoPresupuesto ?? 'Ningún puerto PON alimenta esta caja.'] + $r;
            }
            $ids = array_flip(array_column($pon['camino'] ?? [], 'id'));
            $nodos = array_values(array_filter($this->potenciaRuta->desdePuertoPon((int) $pon['puerto_id'])['nodos'] ?? [], fn ($n) => isset($ids[$n['id']])));
            $nodo = collect($nodos)->first(fn ($n) => ($n['caja_id'] ?? null) === $layerId) ?? end($nodos) ?: null;
        } catch (\Throwable) {
            return ['motivo_codigo' => 'sin_catalogo', 'motivo' => 'No se pudo calcular la ruta de la caja.'] + $r;
        }
        if (! $nodo) {
            return ['motivo_codigo' => 'caja_fuera_de_ruta', 'motivo' => 'La caja no aparece en la ruta del puerto PON.'] + $r;
        }
        $b = $nodo['bajada'] ?? [];
        if (! empty($nodo['exacta']) && ($b['potencia_dbm'] ?? null) !== null) {
            return ['dbm' => (float) $b['potencia_dbm'], 'exacta' => true, 'motivo' => null] + $r;
        }
        $sup = implode(' ', $nodo['supuestos'] ?? []);
        $codigo = str_contains($sup, 'Splitter') ? 'falta_splitter' : (str_contains($sup, 'sin distancia') || str_contains($sup, 'sin longitud') ? 'tramo_sin_longitud' : 'sin_catalogo');
        $motivo = ['falta_splitter' => 'Falta la relación 1:N de un splitter de la ruta.', 'tramo_sin_longitud' => 'Un tramo de la ruta no tiene longitud.',
            'sin_catalogo' => 'Falta un dato del catálogo óptico.'][$codigo];

        return ['exacta' => false, 'cota_dbm' => isset($b['potencia_max_dbm']) ? (float) $b['potencia_max_dbm'] : null, 'motivo_codigo' => $codigo, 'motivo' => $motivo] + $r;
    }

    public function calcular(int $layerId): array
    {
        $p = $this->presupuesto->presupuesto($layerId);
        $cat = new CatalogoOptico(config('mapared.optica', []));
        $faltantes = [];

        $esperada = $p['esperada_dbm'] ?? null;
        $ext = ['origen' => 'presupuesto', 'exacta' => $esperada !== null ? ($p['exacta'] ?? true) : null, 'cota_dbm' => null, 'motivo_codigo' => null];
        if ($esperada === null) {
            $rr = $this->respaldoRuta($layerId, $p['motivo'] ?? null);
            $ext = ['origen' => 'ruta', 'exacta' => $rr['exacta'], 'cota_dbm' => $rr['cota_dbm'], 'motivo_codigo' => $rr['motivo_codigo']];
            if ($rr['dbm'] !== null) { // misma esperada que el panel de la caja: exacta, entra al cálculo normal
                $esperada = $rr['dbm'];
            } else {
                $faltantes[] = ['clave' => 'esperada', 'motivo' => $rr['motivo'] ?? 'No hay ruta PON → caja para calcular la esperada.', 'codigo' => $rr['motivo_codigo']];
            }
        }
        $pon = $p['pon'] ?? [];
        if (($pon['origen'] ?? 'catalogo') === 'catalogo') {
            $faltantes[] = ['clave' => 'potencia_olt', 'motivo' => 'Sin potencia del puerto PON (OLT ni captura): se usa la del catálogo.'];
        }
        foreach ($p['avisos'] ?? [] as $aviso) {
            $faltantes[] = ['clave' => 'ruta', 'motivo' => $aviso];
        }

        $this->lectura = null;
        [$mejor, $peor, $nClientes] = $this->clientes($layerId, $cat, $faltantes);

        $real = $mejor ? $mejor['real_dbm'] : null;
        $dif = ($real !== null && $esperada !== null) ? round($real - $esperada, 2) : null;
        $sem = null;
        if ($dif !== null) {
            $abs = abs($dif);
            $sem = $abs <= $cat->valor('desviacion_verde_db') ? 'verde' : ($abs <= $cat->valor('desviacion_ambar_db') ? 'ambar' : 'rojo');
        }

        return [
            'caja_id' => $layerId,
            'esperada_dbm' => $esperada,
            'esperada_exacta' => $ext['exacta'],
            'esperada_cota_dbm' => $ext['cota_dbm'],
            'esperada_origen' => $ext['origen'],
            'esperada_motivo' => $ext['motivo_codigo'],
            'desglose' => $this->desglose($p, $layerId),
            'real_dbm' => $real,
            'mejor_cliente' => $mejor,
            'peor_cliente' => $peor && $mejor && $peor['port_id'] !== $mejor['port_id'] ? $peor : null,
            'clientes_con_lectura' => $nClientes,
            'diferencia_db' => $dif,
            'semaforo' => $sem,
            'tolerancias_db' => ['verde' => $cat->valor('desviacion_verde_db'), 'ambar' => $cat->valor('desviacion_ambar_db')],
            'origen_olt' => ['puerto_id' => $pon['puerto_id'] ?? null, 'dbm' => $pon['dbm'] ?? null, 'origen' => $pon['origen'] ?? 'catalogo'],
            'lectura' => $this->lectura,
            'faltantes' => $faltantes,
            'declarado' => $this->contraDeclarado($p, $layerId, $mejor),
        ];
    }

    /** #3338 — declarado (manual, informativo) contra lo que recibe la ONT del mejor cliente. No cambia el semáforo. */
    private function contraDeclarado(array $p, int $layerId, ?array $mejor): array
    {
        $d = $this->declarado->desglose($p['pasos'] ?? [], $layerId);
        $margen = (float) config('mapared.potencia_caja.margen_declarado_db', 1.5);
        $ont = $mejor['rx_dbm'] ?? null;
        $dif = ($ont !== null && $d['total_dbm'] !== null) ? round($ont - $d['total_dbm'], 2) : null;

        return $d + ['ont_dbm' => $ont, 'diferencia_db' => $dif, 'margen_db' => $margen,
            'estado' => $dif === null ? null : (abs($dif) <= $margen ? 'dentro' : 'revisar')];
    }

    /** Pérdidas agrupadas hasta la entrada de la caja: su total = potencia inicial − esperada (el mismo de PresupuestoCajaService). */
    private function desglose(array $p, int $layerId): array
    {
        $filas = [];
        $teoricas = [];
        $cap = [];
        $det = ['fibra_m' => 0.0, 'fibra_db_km' => null, 'empalmes' => 0, 'conectores' => 0, 'splitters' => []];
        $nodo = null;
        foreach ($p['pasos'] ?? [] as $paso) {
            if ($nodo === null && ($paso['caja_id'] ?? null) === $layerId) {
                $nodo = $paso['nodo'];
            }
            if ($nodo !== null && $paso['nodo'] !== $nodo) {
                break;
            }
            $g = self::GRUPOS[$paso['concepto']] ?? $paso['concepto']; // concepto nuevo = fila extra, no se pierde
            $filas[$g] = round(($filas[$g] ?? 0) + (float) $paso['perdida_db'], 3);
            $teoricas[$g] = round(($teoricas[$g] ?? 0) + (float) ($paso['teorica_db'] ?? $paso['perdida_db']), 3);
            $cap[$g] ??= ['capturados' => 0, 'total' => 0];
            $cap[$g]['total']++;
            if (($paso['origen'] ?? null) === 'capturado') {
                $cap[$g]['capturados']++;
            }
            switch ($g) { // #2860: conteos para la ficha; no cambian ninguna pérdida
                case 'fibra':
                    $det['fibra_m'] += (float) ($paso['detalle']['longitud_m'] ?? 0);
                    $det['fibra_db_km'] ??= $paso['detalle']['atenuacion_db_km'] ?? null;
                    break;
                case 'empalmes':
                    $det['empalmes']++;
                    break;
                case 'conectores':
                    $det['conectores']++;
                    break;
                case 'splitters':
                    $det['splitters'][] = ['relacion' => $paso['detalle']['relacion'] ?? null, 'db' => round((float) $paso['perdida_db'], 3)];
                    break;
            }
        }
        $det['fibra_m'] = round($det['fibra_m'], 1);
        $total = round(array_sum($filas), 3);
        $totalTeorico = round(array_sum($teoricas), 3);
        $inicial = $p['potencia_inicial_dbm'] ?? null;
        // #3047: columnas «Teórico» (solo catálogo) y «Técnicos» (lo capturado; el resto cuenta con teoría = estimado). Solo cuentan los
        // conceptos que un técnico puede capturar; con 0 capturados el total técnico es estimado y no se califica.
        $capturables = array_intersect_key($cap, array_flip(['fibra', 'empalmes', 'conectores']));
        $nCap = array_sum(array_column($capturables, 'capturados'));

        return ['filas' => $filas, 'total_db' => $total, 'potencia_inicial_dbm' => $inicial, 'detalle' => $det,
            'teorico' => ['filas' => $teoricas, 'total_db' => $totalTeorico, 'total_dbm' => $inicial === null ? null : round($inicial - $totalTeorico, 2)],
            'tecnicos' => ['capturados' => $cap, 'n_capturados' => $nCap, 'estimado' => $nCap === 0,
                'total_dbm' => $inicial === null ? null : round($inicial - $total, 2)]];
    }

    /** #3023 — hora y origen de la lectura (vivo/guardada) y por qué faltan lecturas: sin ONU vs ONU apagada/LOS. */
    private function resumenLectura(int $layerId, array $lecturas): array
    {
        $hora = null;
        $sinOnu = 0;
        $apagadas = [];
        foreach ($lecturas as $f) {
            if ($f['leida_at'] && ($hora === null || $f['leida_at'] > $hora)) {
                $hora = $f['leida_at'];
            }
            if (! $f['tiene_onu']) {
                $sinOnu++;
            } elseif ($f['actual_dbm'] === null) {
                $e = $f['estado_onu'] ?: 'sin señal';
                $apagadas[$e] = ($apagadas[$e] ?? 0) + 1;
            }
        }
        $vivo = $this->potencia->ultimaLecturaVivo($layerId);
        $esVivo = $vivo && $hora && strtotime($hora) >= strtotime($vivo) - 60;

        return [
            'hora' => $hora,
            'origen' => $esVivo ? 'vivo' : 'guardada',
            'ultima_vivo_at' => $vivo,
            'enfriamiento_restante_seg' => $this->potencia->enfriamientoRestante($layerId),
            'sin_onu' => $sinOnu,
            'onu_sin_senal' => $apagadas,
        ];
    }

    /** @return array{0:?array,1:?array,2:int} mejor cliente (mayor Rx), peor cliente y cuántos tienen lectura */
    private function clientes(int $layerId, CatalogoOptico $cat, array &$faltantes): array
    {
        $puertos = MapaRedDevicePort::query()->whereNotNull('client_id')
            ->whereIn('device_id', fn ($q) => $q->select('id')->from('mapared_devices')->where('layer_id', $layerId))
            ->get();
        if ($puertos->isEmpty()) {
            $faltantes[] = ['clave' => 'clientes', 'motivo' => 'La caja no tiene clientes conectados.'];

            return [null, null, 0];
        }
        $lecturas = $this->potencia->lecturasGuardadas($puertos);
        $this->lectura = $this->resumenLectura($layerId, $lecturas);
        $drops = MapaRedDrop::where('caja_layer_id', $layerId)->whereIn('client_id', $puertos->pluck('client_id')->unique())
            ->get()->keyBy('client_id');

        $filas = [];
        foreach ($puertos as $puerto) {
            $rx = $lecturas[$puerto->id]['actual_dbm'] ?? null;
            if ($rx === null) {
                continue;
            }
            $aco = $this->acometida($drops->get($puerto->client_id), $cat);
            $filas[] = ['port_id' => $puerto->id, 'client_id' => $puerto->client_id, 'rx_dbm' => $rx,
                'acometida_db' => $aco['db'], 'acometida_origen' => $aco['origen'], 'real_dbm' => round($rx + $aco['db'], 2)];
        }
        if (! $filas) {
            $faltantes[] = ['clave' => 'lecturas', 'motivo' => 'Ningún cliente de la caja tiene lectura de Rx guardada.'];

            return [null, null, 0];
        }
        usort($filas, fn ($a, $b) => $b['rx_dbm'] <=> $a['rx_dbm']);
        $sinOnu = $this->lectura['sin_onu'] ?? 0;
        $apagadas = $this->lectura['onu_sin_senal'] ?? [];
        if ($sinOnu > 0) {
            $faltantes[] = ['clave' => 'clientes_sin_onu', 'motivo' => "{$sinOnu} puerto(s) con cliente sin ONU ligada."];
        }
        if ($apagadas) {
            $det = implode(', ', array_map(fn ($e, $n) => "{$n} {$e}", array_keys($apagadas), $apagadas));
            $faltantes[] = ['clave' => 'clientes_onu_sin_senal', 'motivo' => 'ONU sin señal (apagada o sin enlace): '.$det.'.'];
        }
        if ($filas[0]['acometida_origen'] !== 'medida') {
            $faltantes[] = ['clave' => 'acometida', 'motivo' => 'El mejor cliente no tiene metros de acometida: se usa la pérdida de drop del '.($filas[0]['acometida_origen']).'.'];
        }

        return [$filas[0], end($filas), count($filas)];
    }

    /** #2857: dB/km = 0.25 de la fibra (troncal_db_km del catálogo); 0.28 solo es respaldo si el catálogo no lo trae.
     * metros × dB/km + conectores si el drop tiene longitud; si no, drop_db del catálogo (o su respaldo). */
    private function acometida(?MapaRedDrop $drop, CatalogoOptico $cat): array
    {
        $resp = config('mapared.potencia_caja.respaldos', []);
        if ($drop && $drop->longitud_m !== null && (float) $drop->longitud_m > 0) {
            $dbkm = $this->valorOpt(fn () => $cat->valor('troncal_db_km'), $resp['fibra_db_km'] ?? null);
            $con = $this->valorOpt(fn () => $cat->conectorDb('apc'), $resp['conector_db'] ?? null);
            if ($dbkm !== null && $con !== null) {
                $n = (int) ($resp['conectores_acometida'] ?? 2);

                return ['db' => round((float) $drop->longitud_m * $dbkm / 1000 + $n * $con, 3), 'origen' => 'medida'];
            }
        }
        $d = $this->valorOpt(fn () => $cat->valor('drop_db'), null);

        return $d !== null ? ['db' => $d, 'origen' => 'catalogo'] : ['db' => (float) ($resp['drop_db'] ?? \App\Modules\Addons\MapaRed\Optica\CatalogoOptico::DROP_DB_FIJO), 'origen' => 'respaldo'];
    }

    private function valorOpt(callable $f, ?float $respaldo): ?float
    {
        try {
            return $f();
        } catch (\Throwable) {
            return $respaldo;
        }
    }
}
