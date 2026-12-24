<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\CajaOrdenesService;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #3231/#3232 — comentarios del Historial de la caja (servicio o empalme). Comenta quien puede editar esa
 * caja según su tipo; cada quien cambia solo los suyos.
 */
class CajaComentarioController extends Controller
{
    public function store(Request $request, CajaOrdenesService $ordenes, int $layerId)
    {
        $tipo = $this->exigirEdicion($request, $layerId);
        $d = $request->validate($this->reglas() + ['orden' => 'nullable|string|max:30']);

        $orden = null;
        if (! empty($d['orden'])) {
            abort_unless($request->user()->can('talento.work_orders.view'), 403);
            $orden = $ordenes->referencias($layerId, $request->user())->get($d['orden']);
            abort_if($orden === null, 422, 'Esa orden no está ligada a esta caja.');
        }

        $id = DB::table(CajaOrdenesService::COMENTARIOS)->insertGetId([
            'layer_id' => $layerId,
            'caja_tipo' => $tipo,
            'orden_origen' => $orden['origen'] ?? null,
            'orden_id' => $orden['id'] ?? null,
            'fecha' => $d['fecha'],
            'texto' => trim($d['texto']),
            'usuario_id' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    public function update(Request $request, int $layerId, int $id)
    {
        $this->propio($request, $layerId, $id);
        $d = $request->validate($this->reglas());
        DB::table(CajaOrdenesService::COMENTARIOS)->where('id', $id)
            ->update(['fecha' => $d['fecha'], 'texto' => trim($d['texto']), 'updated_at' => now()]);

        return response()->json(['id' => $id]);
    }

    /** Quitar = marcar como retirado con quién y cuándo; la fila nunca se borra. */
    public function destroy(Request $request, int $layerId, int $id)
    {
        $this->propio($request, $layerId, $id);
        DB::table(CajaOrdenesService::COMENTARIOS)->where('id', $id)
            ->update(['retirado_at' => now(), 'retirado_por' => $request->user()->id]);

        return response()->json(['id' => $id]);
    }

    private function reglas(): array
    {
        return ['texto' => 'required|string|max:2000', 'fecha' => 'required|date_format:Y-m-d'];
    }

    /** El grupo de la ruta admite editores de cualquiera de las dos cajas; aquí se exige el de ESTA. */
    private function exigirEdicion(Request $request, int $layerId): string
    {
        $tipo = MapaRedLayer::query()->whereKey($layerId)->value('dialog');
        abort_unless(in_array($tipo, ['service_box', CajaOrdenesService::EMPALME], true), 404);
        abort_unless(PermisoEscritura::puede($request->user(), ["maps_{$tipo}_edit"]), 403, PermisoEscritura::MENSAJE);

        return $tipo;
    }

    private function propio(Request $request, int $layerId, int $id): void
    {
        $this->exigirEdicion($request, $layerId);
        $c = DB::table(CajaOrdenesService::COMENTARIOS)->where('id', $id)->where('layer_id', $layerId)->first();
        abort_if($c === null || $c->retirado_at !== null, 404);
        abort_unless((int) $c->usuario_id === (int) $request->user()->id, 403, 'Solo puedes cambiar tus propios comentarios.');
    }
}
