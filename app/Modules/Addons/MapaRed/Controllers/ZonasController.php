<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #1615 — zonas por puerto PON. Cada puerto PON («out») de una OLT es una zona; se guarda en
 * mapared_devices_ports.zone (columna que ya existía) como prefijo + número («Z12»). El código del site
 * (distrito) y el prefijo viven en data.zonas del site; la etiqueta completa («S1Z12») se arma al mostrarla.
 * La zona es única por site (sin importar mayúsculas); uplink/WAN y consola no llevan zona. Las zonas
 * guardadas no se renumeran solas: la propuesta (en la pantalla) solo se aplica al pedirla.
 */
class ZonasController extends Controller
{
    private const FORMATO = '/^[A-Za-z]{1,5}[0-9]{1,4}$/';

    /** Puertos PON de las OLT de un site. */
    private function puertosPon(int $siteId)
    {
        return MapaRedDevicePort::query()
            ->where('type', 'out')
            ->whereIn('device_id', MapaRedDevice::query()->where('layer_id', $siteId)->where('type', 'olt')->select('id'));
    }

    private function error(string $mensaje): JsonResponse
    {
        return response()->json(['message' => $mensaje], 422);
    }

    /** PUT /mapa-red/api/device-ports/{id}/zona — fija o quita la zona de UN puerto PON. */
    public function puerto(Request $request, int $portId): JsonResponse
    {
        $data = $request->validate(['zona' => ['nullable', 'string', 'max:12', 'regex:' . self::FORMATO]]);
        $port = MapaRedDevicePort::findOrFail($portId);
        $equipo = MapaRedDevice::find($port->device_id);
        if (! $equipo || $equipo->type !== 'olt' || $port->type !== 'out') {
            return $this->error('Solo los puertos PON de una OLT llevan zona (uplink, WAN y consola no).');
        }
        $zona = isset($data['zona']) && $data['zona'] !== '' ? strtoupper($data['zona']) : null;
        if ($zona !== null && $this->puertosPon((int) $equipo->layer_id)->where('id', '<>', $port->id)->whereRaw('UPPER(zone) = ?', [$zona])->exists()) {
            return $this->error("La zona {$zona} ya está en otro puerto de este site.");
        }
        $antes = $port->zone;
        if ($antes !== $zona) {
            $port->zone = $zona;
            $port->save();
            MapaRedHistorial::registrarEdicion(MapaRedDevicePort::class, $port->id, 'zone', $antes, $zona);
        }

        return response()->json(['id' => $port->id, 'zone' => $port->zone]);
    }

    /**
     * POST /mapa-red/api/layers/{site}/zonas — aplica varias zonas a la vez (proponer faltantes o
     * reproponer, siempre con vista previa y confirmación en la pantalla). Valida que cada puerto sea PON
     * de una OLT de ESTE site y que ninguna zona nueva quede repetida en el site.
     */
    public function lote(Request $request, int $siteId): JsonResponse
    {
        MapaRedLayer::query()->where('id', $siteId)->where('dialog', 'site')->firstOrFail();
        $data = $request->validate([
            'asignaciones' => 'required|array|min:1|max:2000',
            'asignaciones.*.port_id' => 'required|integer',
            'asignaciones.*.zona' => ['required', 'string', 'max:12', 'regex:' . self::FORMATO],
        ]);
        $nuevas = [];
        foreach ($data['asignaciones'] as $a) {
            $nuevas[(int) $a['port_id']] = strtoupper($a['zona']);
        }
        $puertos = $this->puertosPon($siteId)->get(['id', 'zone'])->keyBy('id');
        $ajenos = array_values(array_diff(array_keys($nuevas), $puertos->keys()->all()));
        if ($ajenos) {
            return $this->error('Hay puertos que no son PON de una OLT de este site (' . implode(', ', array_slice($ajenos, 0, 10)) . ').');
        }
        // Resultado final del site: lo guardado con lo nuevo encima. Solo bloquean las zonas NUEVAS repetidas
        // (repetidas viejas entre puertos que no se tocan se avisan en la pantalla, no impiden guardar).
        $final = $puertos->map(fn ($p) => $p->zone ? strtoupper($p->zone) : null)->all();
        foreach ($nuevas as $id => $z) {
            $final[$id] = $z;
        }
        $conteo = array_count_values(array_filter($final));
        $repetidas = array_values(array_unique(array_filter($nuevas, fn ($z) => ($conteo[$z] ?? 0) > 1)));
        if ($repetidas) {
            return $this->error('Zonas repetidas en el site: ' . implode(', ', array_slice($repetidas, 0, 10)) . '.');
        }
        $cambiados = 0;
        DB::transaction(function () use ($nuevas, $puertos, &$cambiados) {
            foreach ($nuevas as $id => $z) {
                $antes = $puertos[$id]->zone;
                if ($antes === $z) {
                    continue;
                }
                MapaRedDevicePort::query()->whereKey($id)->update(['zone' => $z]);
                MapaRedHistorial::registrarEdicion(MapaRedDevicePort::class, $id, 'zone', $antes, $z);
                $cambiados++;
            }
        });

        return response()->json(['site_id' => $siteId, 'cambiados' => $cambiados, 'zonas' => $this->puertosPon($siteId)->pluck('zone', 'id')]);
    }

    /** PUT /mapa-red/api/layers/{site}/zonas-config — código del site (distrito) y prefijo de zona. */
    public function config(Request $request, int $siteId): JsonResponse
    {
        $site = MapaRedLayer::query()->where('id', $siteId)->where('dialog', 'site')->firstOrFail();
        $data = $request->validate([
            'codigo' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'prefijo' => ['required', 'string', 'max:5', 'regex:/^[A-Za-z]+$/'],
        ]);
        $d = is_array($site->data) ? $site->data : [];
        $d['zonas'] = [
            'codigo' => isset($data['codigo']) && $data['codigo'] !== '' ? strtoupper($data['codigo']) : null,
            'prefijo' => strtoupper($data['prefijo']),
        ];
        $site->data = $d;
        $site->save();

        return response()->json(['site_id' => $siteId, 'zonas' => $d['zonas']]);
    }
}
