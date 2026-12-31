<?php

namespace App\Modules\Addons\GestionRed\Controllers\OLTs;

use App\Http\Controllers\Controller;
use App\Modules\Addons\GestionRed\Models\OltAccion;
use App\Modules\Addons\GestionRed\Olt\ServicioOlt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Endpoints de las pantallas de OLTs sobre el servicio propio de MegaISP (#2074). */
class OltServicioController extends Controller
{
    public function __construct(private readonly ServicioOlt $servicio) {}

    public function onus(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'filtros' => 'nullable|array',
            'buscar' => 'nullable|string|max:100',
            'orden' => 'nullable|string|max:30',
            'descendente' => 'nullable|boolean',
            'pagina' => 'nullable|integer|min:1',
            'por_pagina' => 'nullable|integer|min:1|max:100',
        ]);

        return response()->json($this->servicio->listarOnus(
            $datos['filtros'] ?? [],
            $datos['buscar'] ?? null,
            $datos['orden'] ?? 'nombre',
            (bool) ($datos['descendente'] ?? false),
            (int) ($datos['pagina'] ?? 1),
            (int) ($datos['por_pagina'] ?? 20),
        ));
    }

    /** ONUs por autorizar, de la copia local (nunca consulta al origen). */
    public function desconfiguradas(Request $request): JsonResponse
    {
        $datos = $request->validate(['olt' => 'nullable|integer', 'buscar' => 'nullable|string|max:100']);

        return response()->json($this->servicio->desconfiguradas(
            isset($datos['olt']) ? (int) $datos['olt'] : null,
            $datos['buscar'] ?? null,
        ));
    }

    public function tablero(Request $request): JsonResponse
    {
        $olt = $request->validate(['olt' => 'nullable|integer'])['olt'] ?? null;

        return response()->json($this->servicio->tablero($olt ? (int) $olt : null));
    }

    public function opciones(Request $request, string $lista): JsonResponse
    {
        $filtros = $request->validate(['filtros' => 'nullable|array'])['filtros'] ?? [];

        try {
            return response()->json($this->servicio->opcionesFiltro($lista, $filtros));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function ficha(int $id): JsonResponse
    {
        return response()->json($this->servicio->ficha($id));
    }

    /** Actualiza las ONUs desde el origen después de responder, una a la vez cada cinco minutos. */
    public function sincronizar(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('sync_from_api'), 403, 'No autorizado.');
        $datos = $request->validate(['olt' => 'nullable|integer', 'parte' => 'nullable|in:onus,sin_configurar']);
        $olt = $datos['olt'] ?? null;
        $parte = $datos['parte'] ?? 'onus';

        $candado = 'olts:sincronizar-'.$parte;
        if (! Cache::add($candado, true, now()->addMinutes(5))) {
            return response()->json(['iniciada' => false, 'mensaje' => 'Ya hay una actualización reciente en curso.']);
        }

        $servicio = $this->servicio;
        dispatch(function () use ($servicio, $parte, $olt, $candado) {
            try {
                $resultado = $servicio->sincronizar($parte, $olt);
                if (! $resultado->ok) {
                    \Log::warning('olts: la actualización de ONUs falló', ['mensaje' => $resultado->mensaje]);
                }
            } finally {
                Cache::forget($candado);
            }
        })->afterResponse();

        return response()->json(['iniciada' => true, 'mensaje' => 'Actualización iniciada. La tabla se refresca sola.']);
    }

    public function reiniciar(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()?->can('onu_reboot'), 403, 'No autorizado.');

        return $this->accion($this->servicio->solicitarAccion(
            'reiniciar', $this->servicio->ficha($id), [], $request->user()->id
        ));
    }

    public function cambiarPerfil(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()?->can('onu_edit'), 403, 'No autorizado.');
        $datos = $request->validate([
            'perfil_subida' => 'required|string|max:100',
            'perfil_bajada' => 'required|string|max:100',
        ]);

        return $this->accion($this->servicio->solicitarAccion(
            'cambiar_perfil', $this->servicio->ficha($id), $datos, $request->user()->id
        ));
    }

    public function estadoAccion(int $id): JsonResponse
    {
        return $this->accion(OltAccion::findOrFail($id));
    }

    private function accion(OltAccion $accion): JsonResponse
    {
        return response()->json($accion->only(['id', 'tipo', 'estado', 'intentos', 'mensaje']));
    }
}
