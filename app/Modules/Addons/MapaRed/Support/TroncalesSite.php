<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedRejilla;
use App\Modules\Addons\MapaRed\Models\MapaRedRutaRejilla;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #1400 (M-S4) — troncales del site: rutas persistidas por M-S2 (#1438: las que no tienen entrada salen como «sin entrada» con aviso) que nacen de una entrada y llegan al
 * puerto de un equipo. Todo en 5 consultas por site (sin N+1), sin tocar el resto del lienzo.
 * Cara de la troncal = `vista` del puerto de llegada ('frente' | 'atras'); sin esa columna, 'frente'.
 */
class TroncalesSite
{
    public const CARAS = ['frente', 'atras'];

    /** @return array<int,array<string,mixed>> */
    public static function listar(int $site, ?string $cara = null): array
    {
        $rutas = MapaRedRutaRejilla::where('layer_id', $site)->orderBy('id')->get();
        if ($rutas->isEmpty()) {
            return [];
        }
        $entradas = MapaRedSiteEntrada::where('layer_id', $site)->get()->keyBy('id');
        $rejillas = MapaRedRejilla::where('layer_id', $site)->get(['id', 'nombre', 'puntos'])->keyBy('id');
        $conexiones = DB::table('mapared_devices_ports_connections')->whereIn('id', $rutas->pluck('connection_id'))->get(['id', 'to_id'])->keyBy('id');

        $conVista = Schema::hasColumn('mapared_devices_ports', 'vista');
        $puertos = DB::table('mapared_devices_ports')->whereIn('id', $conexiones->pluck('to_id')->filter())
            ->get(array_merge(['id', 'name', 'device_id'], $conVista ? ['vista'] : []))->keyBy('id');
        $equipos = DB::table('mapared_devices')->whereIn('id', $puertos->pluck('device_id')->filter())->get(['id', 'name', 'parent_id'])->keyBy('id');
        $racks = DB::table('mapared_devices')->whereIn('id', $equipos->pluck('parent_id')->filter())->get(['id', 'name'])->keyBy('id');

        $salida = [];
        foreach ($rutas as $r) {
            $puerto = $puertos[$conexiones[$r->connection_id]->to_id ?? 0] ?? null;
            $laCara = $conVista && $puerto && ($puerto->vista ?? null) === 'atras' ? 'atras' : 'frente';
            if ($cara && $cara !== $laCara) {
                continue;
            }
            $equipo = $puerto ? ($equipos[$puerto->device_id] ?? null) : null;
            $rack = $equipo ? ($racks[$equipo->parent_id] ?? null) : null;
            $entrada = $entradas[$r->entrada_id] ?? null;
            $tramos = [];
            foreach ($r->rejillas ?? [] as $rid) {
                if ($g = $rejillas[$rid] ?? null) {
                    $tramos[] = ['id' => $g->id, 'nombre' => $g->nombre, 'largo_px' => EnrutadorRejillas::largo($g->puntos ?? [])];
                }
            }
            $salida[] = [
                'connection_id' => $r->connection_id,
                'entrada' => $entrada ? ['id' => $entrada->id, 'nombre' => $entrada->nombre, 'cable_id' => $entrada->cable_id] : null,
                'sin_entrada' => ! $entrada,
                'aviso' => $entrada ? null : 'Sin entrada: vincula esta troncal a una entrada del site.',
                'cara' => $laCara,
                'rack' => $rack ? ['id' => $rack->id, 'nombre' => $rack->name] : null,
                'equipo' => $equipo ? ['id' => $equipo->id, 'nombre' => $equipo->name] : null,
                'puerto' => $puerto ? ['id' => $puerto->id, 'nombre' => $puerto->name] : null,
                'rejillas' => $tramos,
                'puntos' => $r->puntos,
                'largo_px' => (int) $r->largo_px,
            ];
        }

        return $salida;
    }
}
