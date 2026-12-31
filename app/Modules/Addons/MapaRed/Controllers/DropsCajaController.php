<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\DropDomicilioService;
use App\Modules\Addons\MapaRed\Support\PermisoCaja;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * #3149 — los drops en pantalla: folio de etiqueta en la caja y reporte de drops instalados sin cliente.
 * Solo códigos, conteos y metros: ni nombres ni identificadores de cliente salen de aquí.
 */
class DropsCajaController extends Controller
{
    private const PERMISO_FOLIO = 'mapa_red.caja.salida.editar';

    private const MOTIVOS = [
        'folio_muy_largo' => 'El folio admite máximo 40 caracteres.',
        'folio_en_uso' => 'Ese folio ya está en uso en esta caja',
        'sin_caja' => 'Este drop no está ligado a una caja.',
    ];

    public function index(Request $request, int $layerId): JsonResponse
    {
        $salidas = DB::table('mapared_caja_salidas')->where('layer_id', $layerId)->pluck('salida', 'id');
        $drops = MapaRedDrop::where(fn ($q) => $q->where('caja_layer_id', $layerId)
            ->orWhere(fn ($w) => $w->whereNull('caja_layer_id')->whereIn('salida_id', $salidas->keys())))
            ->orderBy('id')->get();

        return response()->json([
            // La ruta del folio exige además editar cajas: el campo solo se abre si el guardado va a pasar.
            'puede_editar' => PermisoCaja::puede($request->user(), self::PERMISO_FOLIO)
                && PermisoEscritura::puede($request->user(), PermisoEscritura::permisosDelGrupo('caja-servicio')),
            'drops' => $drops->map(fn (MapaRedDrop $d) => [
                'id' => $d->id,
                'salida' => $salidas[$d->salida_id] ?? null,
                'estado' => $d->estado,
                'folio' => $d->folio_etiqueta,
                'historial' => collect($d->folio_historial ?? [])->reverse()->values()->map(fn (array $h) => [
                    'fecha' => $h['fecha'] ?? null,
                    'estado' => $h['estado'] ?? null,
                    'folio' => $h['folio'] ?? null,
                    'servicio' => empty($h['enlace_servicio_id']) ? null : "SRV-{$h['enlace_servicio_id']}",
                ]),
            ]),
        ]);
    }

    public function folio(Request $request, int $dropId, DropDomicilioService $servicio): JsonResponse
    {
        abort_unless(PermisoCaja::puede($request->user(), self::PERMISO_FOLIO), 403, PermisoCaja::MENSAJE);
        $data = $request->validate(['folio' => 'nullable|string|max:40']);
        $drop = MapaRedDrop::findOrFail($dropId);
        $r = $servicio->asignarFolio($drop, $data['folio'] ?? null);
        if (! $r['ok']) {
            return response()->json(['message' => self::MOTIVOS[$r['motivo']] ?? 'No se pudo guardar el folio.'], 422);
        }

        return response()->json(['folio' => $drop->folio_etiqueta]);
    }

    public function sinCliente(DropDomicilioService $servicio): JsonResponse
    {
        return response()->json(['filas' => $servicio->reporteDejados()]);
    }

    public function pantallaSinCliente(): View
    {
        return view('addon-mapa-red::drops-sin-cliente');
    }
}
