<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaCalculoService;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaService;
use App\Modules\Addons\MapaRed\Services\PotenciaCapturaService;
use Illuminate\Http\Request;

/** Item #1235 — potencia por cliente y de la caja de servicio. */
class PotenciaCajaController extends Controller
{
    public function __construct(private PotenciaCajaService $service)
    {
    }

    public function show(Request $request, int $layerId)
    {
        return response()->json(
            $this->service->calcular($layerId, !$request->boolean('sin_vivo'))
        );
    }

    /** Item #2809 — esperada (con desglose), real, diferencia, semáforo y faltantes. Solo lectura. */
    public function calculo(PotenciaCajaCalculoService $calculo, int $layerId)
    {
        return response()->json($calculo->calcular($layerId));
    }

    /**
     * Item #3059 — estado del halo de potencia por caja para el mapa, en lote (ids=1,2,3; máx. 300).
     * Reutiliza el semáforo de PotenciaCajaCalculoService (tolerancias del catálogo óptico): verde→en_rango,
     * ámbar→atencion, rojo→fuera_de_rango, sin dato→sin_lectura. Solo lectura, cacheado 5 min por caja.
     */
    public function halo(Request $request, PotenciaCajaCalculoService $calculo)
    {
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->take(300)->values();
        $mapa = ['verde' => 'en_rango', 'ambar' => 'atencion', 'rojo' => 'fuera_de_rango'];
        $estados = [];
        foreach ($ids as $id) {
            $estados[$id] = \Illuminate\Support\Facades\Cache::remember("mapared:halo-potencia:{$id}", 300, function () use ($calculo, $id, $mapa) {
                try {
                    return $mapa[$calculo->calcular($id)['semaforo'] ?? ''] ?? 'sin_lectura';
                } catch (\Throwable $e) {
                    return 'sin_lectura';
                }
            });
        }

        return response()->json(['estados' => (object) $estados]);
    }

    /** Item #2874 — historial trimestral (primera medición + una por trimestre) de la caja. Solo lectura. */
    public function historialTrimestral(\App\Modules\Addons\MapaRed\Services\PotenciaHistorialTrimestralService $historial, int $layerId)
    {
        return response()->json($historial->serie($layerId));
    }

    /** Item #3074 — Rx mensual (promedio/mín/máx y por cliente) de las capturas ya guardadas. Solo lectura. */
    public function historialMensual(PotenciaCapturaService $capturas, int $layerId)
    {
        return response()->json($capturas->mensual($layerId));
    }

    /** #3025 — encola «Guardar antes/después»: lectura en cola + captura. Responde 202 con el token de seguimiento. */
    public function capturar(Request $request, PotenciaCapturaService $capturas, int $layerId)
    {
        $data = $request->validate(['tipo' => 'required|in:' . implode(',', PotenciaCapturaService::TIPOS)]);
        $token = $capturas->encolar($layerId, $data['tipo'], $request->user()?->id);

        return response()->json(['token' => $token, 'estado' => 'en_cola'], 202);
    }

    /** #3025 — estado de una captura encolada (polling de la pantalla). */
    public function estadoCaptura(PotenciaCapturaService $capturas, int $layerId, string $token)
    {
        $estado = $capturas->estado($token);
        abort_if(($estado['layer_id'] ?? $layerId) !== $layerId, 404);

        return response()->json($estado);
    }

    /** #3025 — últimas capturas de la caja. Solo lectura. */
    public function capturas(PotenciaCapturaService $capturas, int $layerId)
    {
        return response()->json($capturas->listar($layerId));
    }

    /**
     * Items #3071/#3231 — historial de la caja: órdenes y comentarios por fecha. Sin permiso nuevo: las órdenes
     * exigen el de ver órdenes de Talento; comentar, el de editar la caja.
     */
    public function ordenes(Request $request, \App\Modules\Addons\MapaRed\Services\CajaOrdenesService $ordenes, int $layerId)
    {
        $puede = (bool) $request->user()?->can('talento.work_orders.view');
        $permisoCaja = $ordenes->tipoCaja($layerId) === \App\Modules\Addons\MapaRed\Services\CajaOrdenesService::EMPALME
            ? 'maps_junction_box_edit' : 'maps_service_box_edit';

        return response()->json($ordenes->listar($layerId, $request->user(), max(1, (int) $request->query('page', 1)), 20, $puede) + [
            'sin_permiso' => ! $puede,
            'puede_comentar' => \App\Modules\Addons\MapaRed\Support\PermisoEscritura::puede(
                $request->user(), [$permisoCaja]),
        ]);
    }

    /**
     * #3256 — fotos de las órdenes ligadas, solo lectura. Exige los permisos que ya hay para ver órdenes y
     * sus fotos; sin ellos no sale ninguna.
     */
    public function fotosOrdenes(Request $request, \App\Modules\Addons\MapaRed\Services\CajaFotosOrdenesService $fotos, \App\Modules\Addons\MapaRed\Services\CajaOrdenesService $ordenes, int $layerId)
    {
        abort_unless(in_array($ordenes->tipoCaja($layerId), ['service_box', $ordenes::EMPALME], true), 404);
        $u = $request->user();
        if (! $u?->can('talento.work_orders.view') || ! $u->can('talento.media.view')) {
            return response()->json(['sin_permiso' => true, 'total' => 0, 'total_fotos' => 0, 'datos' => []]);
        }

        return response()->json($fotos->listar($layerId, $u, max(1, (int) $request->query('page', 1))) + ['sin_permiso' => false]);
    }

    /** #3026 — comparativa antes/después por cliente (última captura de cada tipo). Solo lectura. */
    public function comparativa(PotenciaCapturaService $capturas, int $layerId)
    {
        return response()->json($capturas->comparar($layerId));
    }

    /** #3073 — capturas de la caja como tarjetas para la pestaña Evidencias (permiso de ver el mapa). */
    public function tarjetasEvidencias(PotenciaCapturaService $capturas, int $layerId)
    {
        return response()->json($capturas->tarjetas($layerId));
    }

    public function corregirInicial(Request $request, int $portId)
    {
        $data = $request->validate(['potencia_inicial_dbm' => 'nullable|numeric|between:-50,0']);
        $puerto = $this->service->corregirInicial($portId, $data['potencia_inicial_dbm'] ?? null);

        return response()->json(['id' => $puerto->id, 'potencia_inicial_dbm' => $puerto->potencia_inicial_dbm]);
    }
}
