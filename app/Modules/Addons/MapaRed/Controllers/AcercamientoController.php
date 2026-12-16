<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedCuarto;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoModelo;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Services\MaterialSiteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;

/**
 * #1401 (M-S5) — datos del «acercamiento» a un equipo, en UNA sola petición: el equipo, su rack
 * con los vecinos en orden de U (para anterior/siguiente), sus puertos y las conexiones que los
 * tocan con el otro extremo ya resuelto (sin consultas por conexión). Solo lectura.
 */
class AcercamientoController extends Controller
{
    public function show(int $site, int $device): JsonResponse
    {
        $equipo = MapaRedDevice::where('layer_id', $site)->where('id', $device)->firstOrFail();
        $rack = $equipo->parent_id ? MapaRedDevice::find($equipo->parent_id, ['id', 'name', 'capacidad_u']) : null;

        $vecinos = $rack
            ? MapaRedDevice::where('layer_id', $site)->where('parent_id', $rack->id)
                ->orderByRaw('rack_u IS NULL, rack_u')->orderBy('id')
                ->get(['id', 'name', 'type', 'rack_u', 'alto_u'])
            : collect([$equipo->only(['id', 'name', 'type', 'rack_u', 'alto_u'])]);

        $puertos = MapaRedDevicePort::with('device:id,type')->where('device_id', $equipo->id)->orderBy('id')->get();
        $ids = $puertos->pluck('id');

        $conexiones = $ids->isEmpty() ? collect() : MapaRedDevicePortConnection::query()
            ->where(function ($q) use ($ids) {
                $q->where(fn ($w) => $w->where('from_type', MapaRedDevicePort::class)->whereIn('from_id', $ids))
                    ->orWhere(fn ($w) => $w->where('to_type', MapaRedDevicePort::class)->whereIn('to_id', $ids));
            })->get();

        // Otro extremo: puertos y sus equipos, en dos consultas para todas las conexiones.
        $otros = $conexiones->flatMap(fn ($c) => [
            $c->from_type === MapaRedDevicePort::class ? $c->from_id : null,
            $c->to_type === MapaRedDevicePort::class ? $c->to_id : null,
        ])->filter()->unique()->diff($ids)->values();
        $otrosPuertos = $otros->isEmpty() ? collect() : MapaRedDevicePort::whereIn('id', $otros)->get(['id', 'name', 'device_id'])->keyBy('id');
        $nombres = $otrosPuertos->isEmpty() ? collect() : MapaRedDevice::whereIn('id', $otrosPuertos->pluck('device_id')->unique())->pluck('name', 'id');

        // Largo real: ruta por rejilla (largo_px) × escala del cuarto; una consulta para todas las conexiones.
        // #2044: con las rejillas ocultas manda el trazo por pasillos, que mide el lienzo; aquí va el largo manual
        // (respaldo) más la escala y la holgura para que la pantalla calcule.
        $porRejillas = (bool) config('mapared.rejillas_visibles');
        $cuarto = MapaRedCuarto::where('layer_id', $site)->first(['metros_por_px', 'holgura_m']);
        $escala = $cuarto?->metros_por_px;
        $largos = ! $porRejillas || $conexiones->isEmpty() ? collect() : DB::table('mapared_rutas_rejilla')
            ->whereIn('connection_id', $conexiones->pluck('id'))->pluck('largo_px', 'connection_id');

        // Extremo de fibra (tubo e hilo): una consulta para las fibras de todas las conexiones.
        $idsFibra = $conexiones->flatMap(fn ($c) => [
            $c->from_type === MapaRedFiber::class ? $c->from_id : null,
            $c->to_type === MapaRedFiber::class ? $c->to_id : null,
        ])->filter()->unique()->values();
        $fibras = $idsFibra->isEmpty() ? collect() : MapaRedFiber::whereIn('id', $idsFibra)->get(['id', 'buffer', 'number'])->keyBy('id');

        $lista = $conexiones->map(function ($c) use ($ids, $otrosPuertos, $nombres, $escala, $largos, $fibras, $porRejillas, $cuarto) {
            $propioEsFrom = $c->from_type === MapaRedDevicePort::class && $ids->contains($c->from_id);
            $propio = $propioEsFrom ? $c->from_id : $c->to_id;
            $otroId = $propioEsFrom ? $c->to_id : $c->from_id;
            $otroEsPuerto = ($propioEsFrom ? $c->to_type : $c->from_type) === MapaRedDevicePort::class;
            $otro = $otroEsPuerto ? $otrosPuertos->get($otroId) : null;
            $fibra = $fibras->get($propioEsFrom ? ($c->to_type === MapaRedFiber::class ? $c->to_id : null) : ($c->from_type === MapaRedFiber::class ? $c->from_id : null));
            $px = $largos->get($c->id);

            return [
                'id' => $c->id,
                'puerto_id' => $propio,
                'color' => $c->color,
                'largo_m' => $porRejillas ? (($px !== null && $escala) ? round((float) $px * (float) $escala, 2) : null) : $c->largo_manual_m,
                'largo_manual_m' => $c->largo_manual_m,
                'holgura_m' => $c->holgura_m ?? $cuarto?->holgura_m,
                'tubo' => $fibra?->buffer,
                'hilo' => $fibra?->number,
                'visible' => (bool) ($c->visible ?? true),
                'destino' => $otro ? trim(($nombres[$otro->device_id] ?? '') . ' · ' . $otro->name, ' ·') : ($otroEsPuerto ? null : 'Fibra'),
            ];
        })->values();

        // #1534 — por puerto (trasero): tubo, hilo, entrada de origen y estado de la asignación. Una consulta.
        $asignaciones = (! $ids->isEmpty() && Schema::hasTable('mapared_asignaciones_hilo'))
            ? DB::table('mapared_asignaciones_hilo as a')
                ->leftJoin('mapared_hilos as h', 'h.id', '=', 'a.hilo_id')
                ->leftJoin('mapared_cables as c', 'c.id', '=', 'a.cable_id')
                ->leftJoin('mapared_site_entradas as e', 'e.id', '=', 'a.entrada_id')
                ->whereIn('a.device_port_id', $ids)
                ->get(['a.device_port_id', 'a.estado', 'h.buffer', 'h.numero', 'c.nombre as cable', 'e.nombre as entrada'])
                ->keyBy('device_port_id')
            : collect();

        $modelo = $equipo->modelo_id ? MapaRedEquipoModelo::find($equipo->modelo_id, ['id', 'nombre', 'imagen_frontal', 'imagen_trasera']) : null;
        $conectorPorPuerto = $puertos->pluck('conector_tipo', 'id');
        $lista = $lista->map(fn ($c) => $c + ['conector' => $conectorPorPuerto[$c['puerto_id']] ?? null]);

        // Precios de M-S6 (mismo catálogo): sin precio vigente = null, fuera del total.
        $precios = DB::table('mapared_material_precios')->where('vigente', true)->whereNotNull('precio_unitario')->pluck('precio_unitario', 'clave');
        $claves = MaterialSiteService::CONECTORES;
        $conteo = [];
        foreach ($lista as $c) {
            $k = $this->normaliza($c['conector']);
            $conteo[$k] = ($conteo[$k] ?? 0) + 1;
        }
        $material = [];
        $total = 0.0;
        foreach ($conteo as $k => $n) {
            $clave = $claves[$k] ?? null;
            $pu = $clave ? ($precios[$clave] ?? null) : null;
            $sub = $pu === null ? null : round($n * (float) $pu, 2);
            $total += $sub ?? 0;
            $material[] = ['concepto' => $k ?: 'Sin conector', 'cantidad' => $n, 'precio_unitario' => $pu === null ? null : (float) $pu, 'subtotal' => $sub];
        }
        $metros = round((float) $lista->sum(fn ($c) => (float) ($c['largo_m'] ?? 0)), 2);

        return response()->json([
            'escala_trazo_m_px' => $porRejillas ? null : $escala,
            'equipo' => $equipo->only(['id', 'name', 'type', 'rack_u', 'alto_u', 'data']),
            'modelo' => $modelo ? ['nombre' => $modelo->nombre, 'imagen_frontal' => $modelo->imagen_frontal, 'imagen_trasera' => $modelo->imagen_trasera] : null,
            'material' => ['lineas' => $material, 'metros' => $metros, 'total' => round($total, 2)],
            'rack' => $rack,
            'vecinos' => $vecinos,
            'puertos' => $puertos->map(fn ($p) => [
                'asignacion' => ($a = $asignaciones->get($p->id)) ? [
                    'tubo' => $a->buffer !== null ? (int) $a->buffer : null, 'hilo' => $a->numero !== null ? (int) $a->numero : null,
                    'cable' => $a->cable, 'entrada' => $a->entrada, 'estado' => $a->estado,
                ] : null,
                'id' => $p->id, 'name' => $p->name, 'type' => $p->type, 'card' => $p->card, 'zone' => $p->zone,
                'connected' => (bool) $p->connected, 'encendido' => (bool) $p->encendido, 'note' => $p->note, 'transfer_type' => $p->transfer_type, 'transfer' => $p->transfer,
                'conector' => $p->conector_tipo, 'transceiver' => $p->transceiver,
                'vista' => $p->vista ?: 'frente',
                'pos_x' => $p->pos_x === null ? null : (float) $p->pos_x, 'pos_y' => $p->pos_y === null ? null : (float) $p->pos_y,
            ])->values(),
            'conexiones' => $lista,
        ]);
    }

    private function normaliza(?string $t): string
    {
        // #3062: «SC/APC/DUAL» cuenta como su conector base (SC/APC).
        return preg_replace('#/DUAL$#', '', strtoupper(str_replace([' ', '-', '_'], ['', '/', '/'], trim((string) $t))));
    }
}
