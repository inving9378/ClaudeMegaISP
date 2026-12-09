<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\CajaEmpalmesService;
use App\Modules\Addons\MapaRed\Support\ConflictoCaja;
use App\Modules\Addons\MapaRed\Support\PermisoCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #2013 (tramo c de #2010) — API de empalmes, charolas, splitters y corte de la caja. Permisos: los existentes de PermisoCaja
 * (empalme = fusión, charola, splitter, corte, entrada); lectura = mapa_red.caja.view. Candado de escritura `caja-servicio`.
 */
class CajaEmpalmesController extends Controller
{
    public function __construct(private CajaEmpalmesService $s)
    {
    }

    public function completa(int $layerId): JsonResponse
    {
        // #2169: los umbrales de calidad del empalme viajan con la lectura que ya pide la caja.
        return $this->r(fn () => $this->s->completa($layerId) + [
            'calidad_empalme_db' => config('mapared.calidad_empalme_db'),
            'perdida_splitter_db' => config('mapared.caja_servicio.perdida_splitter_db'),
            'caja_empalme' => config('mapared.caja_empalme'), // #2318: qué enseña la ventana de la caja de empalme
            'caja_servicio_vista_banderas' => (bool) config('mapared.caja_servicio.vista_banderas'), // #2432
            'caja_servicio_mostrar_derivacion' => (bool) config('mapared.caja_servicio.mostrar_derivacion'), // #2454
            'caja_ir_otro_extremo' => (bool) config('mapared.ir_otro_extremo'), // #2455
            'caja_zoom' => (bool) config('mapared.caja_zoom'), // #2456
        ]);
    }

    /** #2455 — cajas vecinas de cada entrada sobre su cable (botón «Ir al otro extremo»). Solo con la clave encendida. */
    public function otrosExtremos(int $layerId): JsonResponse
    {
        abort_unless((bool) config('mapared.ir_otro_extremo'), 404);

        return response()->json(['entradas' => app(\App\Modules\Addons\MapaRed\Support\OtrosExtremosCaja::class)->deCaja($layerId)]);
    }

    public function sugerir(Request $q, int $layerId): JsonResponse
    {
        return $this->r(fn () => $this->s->sugerir($layerId, $q->query()));
    }

    public function crear(Request $q, int $layerId): JsonResponse
    {
        return $this->r(fn () => $this->s->crearEmpalme($layerId, $q->all()), 'fusionar', 201);
    }

    public function editar(Request $q, int $layerId, int $id): JsonResponse
    {
        return $this->r(fn () => $this->s->editarEmpalme($layerId, $id, $q->all()), 'fusionar');
    }

    public function borrar(Request $q, int $layerId, int $id): JsonResponse
    {
        return $this->r(fn () => $this->s->borrarEmpalme($layerId, $id), 'fusion-deshacer');
    }

    public function emparejarBuffer(Request $q, int $layerId): JsonResponse
    {
        return $this->r(fn () => $this->s->emparejarBuffer($layerId, $q->all()), 'fusionar', 201);
    }

    public function charola(Request $q, int $layerId): JsonResponse
    {
        return $this->r(fn () => $this->s->crearCharola($layerId, $q->all()), 'charola-crear', 201);
    }

    public function splitter(Request $q, int $layerId): JsonResponse
    {
        return $this->r(fn () => $this->s->crearSplitter($layerId, $q->all()), 'splitter-crear', 201);
    }

    public function corte(Request $q, int $layerId): JsonResponse
    {
        return $this->r(fn () => $this->s->marcarCorte($layerId, $q->all()), 'corte-marcar');
    }

    public function cable(Request $q, int $layerId): JsonResponse
    {
        return $this->r(fn () => $this->s->agregarCable($layerId, $q->all()), 'entrada-troncal', 201);
    }

    private function r(callable $f, ?string $accion = null, int $ok = 200): JsonResponse
    {
        if ($accion !== null) {
            abort_unless(PermisoCaja::puede(request()->user(), PermisoCaja::ACCIONES[$accion]), 403, PermisoCaja::MENSAJE);
        }
        try {
            return response()->json($f(), $ok);
        } catch (ConflictoCaja $e) {
            return response()->json(['message' => $e->getMessage()], $e->http);
        }
    }
}
