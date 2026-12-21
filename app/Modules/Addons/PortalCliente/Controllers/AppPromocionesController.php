<?php

namespace App\Modules\Addons\PortalCliente\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\PortalCliente\Models\AppPromocion;
use App\Modules\Addons\PortalCliente\Services\AparienciaImagenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Lo que lee la app de clientes al abrir (25-nov-2026): las promociones vigentes y generales, y sus imágenes. Público,
 * sin sesión: son promociones para cualquiera y no llevan datos de clientes. Una imagen solo se sirve mientras su promoción esté
 * vigente.
 */
class AppPromocionesController extends Controller
{
    public function lista(Request $request): JsonResponse
    {
        // Sin sesión solo salen las generales (19-dic-2026): las de un segmento, estado de pago o servicio las recibe
        // la app 2.0 por /portal/api/app con la sesión del cliente.
        return response()->json([
            'promociones' => AppPromocion::vigentes()->with('imagen')->get()
                ->filter(fn (AppPromocion $p) => $p->imagen !== null && $p->esGeneral())
                ->map(fn (AppPromocion $p) => collect($p->paraApp())->except('general')->all())
                ->values(),
        ])->header('Cache-Control', 'public, max-age=300');
    }

    public function imagen(string $uuid, AparienciaImagenService $imagenes)
    {
        abort_unless(Str::isUuid($uuid), 404);
        $promocion = AppPromocion::vigentes()->whereHas('imagen', fn ($q) => $q->where('uuid', $uuid))->with('imagen')->first();
        abort_unless($promocion, 404);

        return $imagenes->respuesta($promocion->imagen, true);
    }
}
