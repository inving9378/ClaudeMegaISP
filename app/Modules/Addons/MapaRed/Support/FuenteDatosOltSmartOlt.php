<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt;
use Illuminate\Support\Facades\DB;

/**
 * #1608 — FuenteDatosOlt alimentada por SmartOLT: lee SOLO las tablas locales que sincroniza el módulo OLTs
 * (olts, olt_cards, olt_pon_ports, olt_onus). No llama a SmartOLT ni a ninguna OLT.
 */
class FuenteDatosOltSmartOlt implements FuenteDatosOlt
{
    public function origen(): string
    {
        return 'smartolt';
    }

    public function olts(): array
    {
        return DB::table('olts')->orderBy('name')->get(['id', 'name', 'olt_hardware_version'])
            ->map(fn ($o) => ['id' => (int) $o->id, 'nombre' => (string) $o->name, 'modelo' => $o->olt_hardware_version])
            ->all();
    }

    public function olt(int $oltId): ?array
    {
        $o = DB::table('olts')->where('id', $oltId)->first(['id', 'name', 'olt_hardware_version']);

        return $o ? ['id' => (int) $o->id, 'nombre' => (string) $o->name, 'modelo' => $o->olt_hardware_version] : null;
    }

    public function tarjetasPon(int $oltId): array
    {
        // Tarjeta PON = slot que tiene puertos PON sincronizados; su tipo sale de olt_cards.
        $slots = DB::table('olt_pon_ports')->where('olt_id', $oltId)->distinct()->orderBy('board')->pluck('board')->map(fn ($s) => (int) $s);
        $cards = DB::table('olt_cards')->where('olt_id', $oltId)->get(['slot', 'type', 'real_type', 'ports', 'status'])->keyBy(fn ($c) => (int) $c->slot);

        return $slots->map(function ($s) use ($cards) {
            $c = $cards->get($s);

            return [
                'slot' => $s,
                'tipo' => $c ? ($c->real_type ?: $c->type) : null,
                'puertos' => $c && is_numeric($c->ports) ? (int) $c->ports : null,
                'estado' => $c->status ?? null,
            ];
        })->values()->all();
    }

    public function puertosPon(int $oltId): array
    {
        return DB::table('olt_pon_ports')->where('olt_id', $oltId)->orderBy('board')->orderBy('pon_port')
            ->get(['board', 'pon_port', 'operational_status', 'onus_count', 'online_onus_count', 'tx_power'])
            ->map(fn ($p) => [
                'slot' => (int) $p->board,
                'puerto' => (int) $p->pon_port,
                'estado' => $p->operational_status,
                'onus' => $p->onus_count !== null ? (int) $p->onus_count : null,
                'onus_en_linea' => $p->online_onus_count !== null ? (int) $p->online_onus_count : null,
                // #2087 — la sincronización guarda «6.96 dBm» (texto con unidad); «-» o vacío = sin dato.
                'tx_dbm' => preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*(?:dBm)?\s*$/i', (string) $p->tx_power, $m) ? (float) $m[1] : null,
            ])->all();
    }

    public function onus(int $oltId, ?int $slot = null, ?int $puerto = null): array
    {
        return DB::table('olt_onus')->where('olt_id', $oltId)
            ->when($slot !== null, fn ($q) => $q->where('board', $slot))
            ->when($puerto !== null, fn ($q) => $q->where('port', $puerto))
            ->orderBy('board')->orderBy('port')
            ->get(['sn', 'board', 'port', 'onu', 'status', 'signal_1490', 'client_id'])
            ->map(fn ($o) => [
                'sn' => $o->sn,
                'slot' => (int) $o->board,
                'puerto' => (int) $o->port,
                'onu' => $o->onu,
                'estado' => $o->status,
                'rx_dbm' => is_numeric($o->signal_1490) ? (float) $o->signal_1490 : null,
                'cliente_id' => $o->client_id !== null ? (int) $o->client_id : null,
            ])->all();
    }
}
