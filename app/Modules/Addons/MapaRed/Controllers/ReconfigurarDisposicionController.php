<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Services\ReconfigurarDisposicionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #1674 (S8 de #1666) — interfaz de «Reconfigurar disposición» (solo redibujar).
 * Solo envuelve a ReconfigurarDisposicionService (S2): no duplica su lógica. La vista previa no escribe;
 * aplicar solo toca los ids confirmados y deshacer restaura el respaldo que devolvió aplicar.
 * Las escrituras llevan `mapa_red.escribe:contenido-site` en la ruta.
 */
class ReconfigurarDisposicionController extends Controller
{
    public function __construct(private ReconfigurarDisposicionService $svc)
    {
    }

    public function equipo(int $id): JsonResponse
    {
        $e = MapaRedDevice::findOrFail($id);

        return response()->json(['equipo' => $this->svc->propuesta($e)]);
    }

    public function site(int $site): JsonResponse
    {
        $equipos = $this->delSite($site)->map(function (MapaRedDevice $e) {
            $p = $this->svc->propuesta($e);
            $p['nombre'] = (string) ($e->name ?? '');
            $p['actual'] = array_intersect_key((array) $e->data, array_flip(ReconfigurarDisposicionService::CLAVES));

            return $p;
        })->values();

        return response()->json(['equipos' => $equipos]);
    }

    public function aplicar(Request $request): JsonResponse
    {
        $d = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'site' => ['nullable', 'integer'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $d['ids'])));
        $q = MapaRedDevice::whereIn('id', $ids)->whereIn('type', ReconfigurarDisposicionService::TIPOS);
        if (! empty($d['site'])) {
            $q->where('layer_id', (int) $d['site']);
        }
        $r = $this->svc->aplicar($q->orderBy('id')->get());

        return response()->json([
            'respaldo' => $r['archivo'] ? basename($r['archivo']) : null,
            'equipos' => $r['equipos'],
            'claves' => $this->claves(array_keys($r['equipos'])),
        ]);
    }

    public function deshacer(Request $request): JsonResponse
    {
        $d = $request->validate(['respaldo' => ['required', 'string', 'regex:/^disposicion-[0-9]{8}-[0-9]{6}(-[0-9]+)?\.json$/']]);
        $r = $this->svc->deshacer(storage_path('app/mapared/respaldos/'.$d['respaldo']));
        if ($r['error']) {
            return response()->json(['message' => $r['error']], 422);
        }

        return response()->json(['equipos' => $r['equipos'], 'claves' => $this->claves(array_keys($r['equipos']))]);
    }

    /** Las claves de disposición que quedaron en cada equipo (el formulario abierto las refresca con esto). */
    private function claves(array $ids): array
    {
        $out = [];
        foreach (MapaRedDevice::whereIn('id', $ids)->get() as $e) {
            $out[$e->id] = (object) array_intersect_key((array) $e->data, array_flip(ReconfigurarDisposicionService::CLAVES));
        }

        return $out;
    }

    private function delSite(int $site)
    {
        return MapaRedDevice::where('layer_id', $site)->whereIn('type', ReconfigurarDisposicionService::TIPOS)->orderBy('id')->get();
    }
}
