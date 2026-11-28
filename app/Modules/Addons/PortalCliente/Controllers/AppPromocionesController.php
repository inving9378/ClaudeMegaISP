<?php

namespace App\Modules\Addons\PortalCliente\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\PortalCliente\Models\AppPromocion;
use App\Modules\Addons\PortalCliente\Services\AparienciaImagenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Lo que lee la app de clientes al abrir (25-nov-2026): las promociones vigentes y sus imágenes. Público, sin sesión:
 * son promociones para cualquiera y no llevan datos de clientes. Una imagen solo se sirve mientras su promoción esté
 * vigente.
 */
class AppPromocionesController extends Controller
{
    public function lista(Request $request): JsonResponse
    {
        $base = rtrim($request->url(), '/');

        return response()->json([
            'promociones' => AppPromocion::vigentes()->with('imagen')->get()
                ->filter(fn (AppPromocion $p) => $p->imagen !== null)
                ->map(fn (AppPromocion $p) => [
                    'id'         => $p->id,
                    'titulo'     => $p->titulo,
                    'texto'      => $p->texto,
                    'enlace'     => $p->enlace,
                    'al_abrir'   => $p->al_abrir,
                    'imagen_url' => "{$base}/imagen/{$p->imagen->uuid}",
                ])->values(),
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
