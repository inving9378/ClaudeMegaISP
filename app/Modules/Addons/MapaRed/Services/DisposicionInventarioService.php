<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Illuminate\Support\Facades\DB;

/**
 * #1667 (S1 de #1666) — inventario de SOLO LECTURA de routers, switches, organizadores/ODF y OLT.
 * Dice cómo se dibuja cada equipo hoy (mismas reglas que helper/placaRack.js) y cuántos datos cuelgan de sus
 * puertos (conexiones, hilos, zonas, mediciones). No escribe nada. Consultas por lotes (sin N+1).
 */
class DisposicionInventarioService
{
    public const TIPOS = ['router', 'switch', 'organizer', 'olt'];

    /** Mismas constantes que placaRack.js (MAX_SERVICIO, ODF_DENSO_DESDE). */
    private const MAX_SERVICIO = 4;

    private const ODF_DENSO_DESDE = 73;

    /** Tipo de puerto «principal» (de datos) por tipo de equipo, como separarPuertos(). */
    private const PRINCIPAL = ['olt' => 'out', 'router' => 'in', 'switch' => 'in'];

    /**
     * @return array<int, array<string, mixed>> un renglón por equipo (solo ids y números, sin nombres)
     */
    public function equipos(?string $tipo = null, ?int $site = null): array
    {
        $tipos = $tipo ? array_values(array_intersect(self::TIPOS, [$tipo])) : self::TIPOS;
        $devices = DB::table('mapared_devices')->whereIn('type', $tipos)
            ->when($site, fn ($q) => $q->where('layer_id', $site))
            ->orderBy('id')->get(['id', 'type', 'parent_id', 'alto_u', 'data']);
        if ($devices->isEmpty()) {
            return [];
        }
        $ids = $devices->pluck('id')->all();

        // Puertos de todos los equipos (un solo lote por bloques de ids).
        $puertos = [];
        foreach (array_chunk($ids, 1000) as $lote) {
            foreach (DB::table('mapared_devices_ports')->whereIn('device_id', $lote)->get(['id', 'device_id', 'name', 'type', 'zone', 'card']) as $p) {
                $puertos[$p->device_id][] = $p;
            }
        }
        $todosPuertos = array_merge([], ...array_values($puertos ?: [[]]));
        $idsPuertos = array_map(fn ($p) => (int) $p->id, $todosPuertos);

        $conectados = $this->idsDe('mapared_devices_ports_connections', $idsPuertos, function ($q, $lote) {
            return $q->where('from_type', MapaRedDevicePort::class)->whereIn('from_id', $lote);
        }, 'from_id')
            + $this->idsDe('mapared_devices_ports_connections', $idsPuertos, function ($q, $lote) {
                return $q->where('to_type', MapaRedDevicePort::class)->whereIn('to_id', $lote);
            }, 'to_id');
        $conHilo = $this->idsDe('mapared_asignaciones_hilo', $idsPuertos, fn ($q, $lote) => $q->whereIn('device_port_id', $lote), 'device_port_id');
        $conMedicion = $this->idsDe('mapared_mediciones_potencia', $idsPuertos, fn ($q, $lote) => $q->whereIn('puerto_id', $lote), 'puerto_id');

        $salida = [];
        foreach ($devices as $d) {
            $data = is_string($d->data) ? (json_decode($d->data, true) ?: []) : (array) $d->data;
            $ps = $puertos[$d->id] ?? [];
            $principal = self::PRINCIPAL[$d->type] ?? null;
            $datos = $principal ? array_values(array_filter($ps, fn ($p) => $p->type === $principal)) : array_values(array_filter($ps, fn ($p) => $p->type === 'in'));
            $otros = $principal ? count($ps) - count($datos) : 0;
            $contar = fn (array $set) => count(array_filter($ps, fn ($p) => isset($set[(int) $p->id])));

            $fila = [
                'id' => (int) $d->id,
                'tipo' => $d->type,
                'en_rack' => ! empty($d->parent_id)  /* dentro de un rack (con U guardada o por la disposición efectiva) */,
                'u' => $d->alto_u !== null ? (int) $d->alto_u : null,
                'puertos' => count($ps),
                'puertos_datos' => count($datos),
                'conectados' => $contar($conectados),
                'hilos' => $contar($conHilo),
                'con_zona' => count(array_filter($ps, fn ($p) => trim((string) $p->zone) !== '')),
                'con_mediciones' => $contar($conMedicion),
                'repetidos' => $this->repetidos($datos, $d->type === 'olt'),
            ];
            $fila += $this->dibujo($d->type, $data, count($datos), $otros, $datos);
            $salida[] = $fila;
        }

        return $salida;
    }

    /** Resumen por tipo (en el orden de TIPOS): sumas y conteo de «cómo se dibuja hoy». */
    public function resumen(array $equipos): array
    {
        $r = [];
        foreach (self::TIPOS as $t) {
            $g = array_values(array_filter($equipos, fn ($e) => $e['tipo'] === $t));
            if (! $g) {
                continue;
            }
            $dibujos = [];
            foreach ($g as $e) {
                $dibujos[$e['dibujo']] = ($dibujos[$e['dibujo']] ?? 0) + 1;
            }
            ksort($dibujos);
            $r[$t] = [
                'equipos' => count($g),
                'en_rack' => count(array_filter($g, fn ($e) => $e['en_rack'])),
                'puertos' => array_sum(array_column($g, 'puertos')),
                'conectados' => array_sum(array_column($g, 'conectados')),
                'hilos' => array_sum(array_column($g, 'hilos')),
                'con_zona' => array_sum(array_column($g, 'con_zona')),
                'con_mediciones' => array_sum(array_column($g, 'con_mediciones')),
                'config_nueva' => count(array_filter($g, fn ($e) => $e['config_nueva'])),
                'repetidos' => array_sum(array_column($g, 'repetidos')),
                'dibujos' => $dibujos,
            ];
        }

        return $r;
    }

    /** Cómo se dibuja hoy, con las reglas de placaRack.js (reglaBahias/separarPuertos/tarjetasDeOlt/cuadriculaDe). */
    private function dibujo(string $tipo, array $data, int $nDatos, int $nOtros, array $datos): array
    {
        if ($tipo === 'organizer') {
            $cols = (int) floor((float) ($data['columns'] ?? 0));
            if (! empty($data['cuadricula']) && $cols >= 1) {
                $filas = max(1, (int) floor((float) ($data['rows'] ?? 1)));
                $buffer = ! empty($data['buffer12']) && $cols === 12;

                return ['dibujo' => "cuadrícula {$cols}×{$filas}".($buffer ? ' +buffer' : ''), 'config_nueva' => true];
            }
            $dibujo = $nDatos <= 0 ? 'sin puertos' : ($nDatos <= 24 ? '1 bahía de 12' : ($nDatos >= self::ODF_DENSO_DESDE ? '2 bahías de 8' : '2 bahías'));

            return ['dibujo' => $dibujo, 'config_nueva' => false];
        }
        if ($tipo === 'olt') {
            $cards = is_array($data['service_cards'] ?? null) ? $data['service_cards'] : [];
            $desc = count(array_filter($cards, fn ($c) => ($c['order'] ?? null) === 'desc'));
            $primera = array_key_exists('primera_tarjeta', $data);
            $tarjetas = count(array_unique(array_map(fn ($p) => (int) ($p->card ?? 0), array_filter($datos, fn ($p) => ($p->card ?? null) !== null)))) ?: count($cards);

            return ['dibujo' => "chasis con {$tarjetas} tarjetas".($desc ? " ({$desc} «15 ← 0»)" : ''), 'config_nueva' => $desc > 0 || $primera, 'tarjetas' => $tarjetas, 'tarjetas_desc' => $desc, 'primera_tarjeta' => $primera ? (int) $data['primera_tarjeta'] : null];
        }
        // router / switch
        if (! empty($data['disposicion']) && is_array($data['disposicion'])) {
            return ['dibujo' => 'motor de disposición', 'config_nueva' => true];
        }

        return ['dibujo' => $nOtros > self::MAX_SERVICIO ? '1 bahía de 10 columnas (consola mezclada)' : '1 bahía de 10 columnas (consola aparte)', 'config_nueva' => false];
    }

    /** Cuántos números de puerto de datos se repiten (p. ej. SFP desde 01 junto al cobre 01-24). */
    private function repetidos(array $datos, bool $porTarjeta = false): int
    {
        $veces = [];
        foreach ($datos as $p) {
            if (preg_match('/(\d+)\s*$/', (string) $p->name, $m)) {
                $n = ($porTarjeta ? (int) ($p->card ?? 0).'/' : '').(int) $m[1]; // en una OLT cada tarjeta repite 00..15 a propósito
                $veces[$n] = ($veces[$n] ?? 0) + 1;
            }
        }

        return count(array_filter($veces, fn ($v) => $v > 1));
    }

    /** @return array<int,true> ids de `$col` presentes en `$tabla` para los puertos dados (por lotes). */
    private function idsDe(string $tabla, array $idsPuertos, callable $filtro, string $col): array
    {
        $r = [];
        foreach (array_chunk($idsPuertos, 1000) as $lote) {
            foreach ($filtro(DB::table($tabla), $lote)->distinct()->pluck($col) as $id) {
                $r[(int) $id] = true;
            }
        }

        return $r;
    }
}
