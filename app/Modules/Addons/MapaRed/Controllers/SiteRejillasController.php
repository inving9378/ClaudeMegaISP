<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedCable;
use App\Modules\Addons\MapaRed\Models\MapaRedHilo;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedRejilla;
use App\Modules\Addons\MapaRed\Models\MapaRedRutaRejilla;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use App\Modules\Addons\MapaRed\Support\EnrutadorRejillas;
use App\Modules\Addons\MapaRed\Support\FiberColorScheme;
use App\Modules\Addons\MapaRed\Support\RutaManual;
use App\Modules\Addons\MapaRed\Support\RutaRejilla;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #1398 (M-S2) — entradas de fibra y rejillas (canalización) de un site, y la ruta persistida de los
 * cables por las rejillas. Escritura con `mapa_red.escribe:contenido-site` (en la ruta).
 * Genérico: no depende de quién sea el cliente ni de datos reales.
 */
class SiteRejillasController extends Controller
{
    /** Todo lo del site en una sola petición: entradas (con tubos), rejillas (largo y cables) y rutas. */
    public function index(int $site): JsonResponse
    {
        $this->site($site);

        return response()->json($this->panorama($site));
    }

    public function guardarEntrada(Request $request, int $site, ?int $entrada = null): JsonResponse
    {
        $this->site($site);
        $d = $request->validate([
            'nombre' => [$entrada ? 'sometimes' : 'nullable', 'string', 'max:40'],
            'lado' => ['sometimes', 'in:' . implode(',', MapaRedSiteEntrada::LADOS)],
            'posicion' => ['sometimes', 'integer', 'min:0', 'max:20000'],
            'tipo' => ['sometimes', 'in:' . implode(',', MapaRedSiteEntrada::TIPOS)],
            'cable_id' => ['nullable', 'integer', 'exists:mapared_cables,id'],
            'troncal' => ['nullable', 'string', 'max:120'],
            'notas' => ['nullable', 'string', 'max:2000'],
        ]);
        // #1561: al crear desde el lienzo, el cable se resuelve aquí por el nombre de la troncal (solo si es único y no está ya ligado en el site).
        $troncal = trim((string) ($d['troncal'] ?? ''));
        unset($d['troncal']);
        if (! $entrada && $troncal !== '' && empty($d['cable_id'])) {
            $cables = MapaRedCable::whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower($troncal)])->pluck('id');
            if ($cables->count() === 1 && ! MapaRedSiteEntrada::where('layer_id', $site)->where('cable_id', $cables->first())->exists()) {
                $d['cable_id'] = $cables->first();
            }
            if (empty($d['nombre'])) {
                $d['nombre'] = mb_substr($troncal, 0, 40);
            }
        }
        $modelo = $entrada ? MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entrada) : new MapaRedSiteEntrada(['layer_id' => $site]);
        if (! $entrada && empty($d['nombre'])) {
            $d['nombre'] = 'E' . (MapaRedSiteEntrada::where('layer_id', $site)->count() + 1);
        }
        $modelo->fill($d)->save();

        return response()->json($this->panorama($site), $entrada ? 200 : 201);
    }

    public function borrarEntrada(Request $request, int $site, int $entrada): JsonResponse
    {
        $this->site($site);
        MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entrada);
        // #1983: con cables hay que elegir mover o quitar; los hilos se desconectan en transacción y con Deshacer.
        $d = $request->validate(['accion' => ['nullable', 'in:mover,quitar'], 'destino_id' => ['nullable', 'integer']]);
        $r = \App\Modules\Addons\MapaRed\Support\EntradasCables::borrarEntrada($site, $entrada, $d['accion'] ?? null, $d['destino_id'] ?? null, $request->user()?->id);

        return response()->json($this->panorama($site) + ['desconectados' => $r['desconectados'], 'deshacer' => $r['token'],
            'deshacer_segundos' => \App\Modules\Addons\MapaRed\Support\AsignacionesHilo::DESHACER_SEGUNDOS]);
    }

    public function guardarRejilla(Request $request, int $site, ?int $rejilla = null): JsonResponse
    {
        $this->site($site);
        $d = $request->validate([
            'nombre' => [$rejilla ? 'sometimes' : 'nullable', 'string', 'max:60'],
            'puntos' => [$rejilla ? 'sometimes' : 'required_without:tramos', 'array', 'min:2', 'max:200'],
            'puntos.*.x' => ['required', 'integer', 'min:0', 'max:20000'],
            'puntos.*.y' => ['required', 'integer', 'min:0', 'max:20000'],
            'tramos' => ['sometimes', 'array', 'min:1', 'max:200'], // #1985: tramos {a,b} horizontales o verticales, con snap a 5
            'tramos.*.a.x' => ['required', 'numeric', 'min:0', 'max:20000'], 'tramos.*.a.y' => ['required', 'numeric', 'min:0', 'max:20000'],
            'tramos.*.b.x' => ['required', 'numeric', 'min:0', 'max:20000'], 'tramos.*.b.y' => ['required', 'numeric', 'min:0', 'max:20000'],
            'ancho_cm' => ['sometimes', 'integer', 'min:5', 'max:200'],
            'ancho_px' => ['sometimes', 'integer', 'min:10', 'max:400'],
            'capacidad' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notas' => ['nullable', 'string', 'max:2000'],
        ]);
        if (isset($d['puntos'])) {
            $d['puntos'] = array_map(fn ($p) => ['x' => (int) $p['x'], 'y' => (int) $p['y']], array_values($d['puntos']));
            if (! EnrutadorRejillas::esOrtogonal($d['puntos'])) {
                return response()->json(['message' => 'La rejilla solo puede tener tramos horizontales o verticales.'], 422);
            }
        }
        if (isset($d['tramos'])) {
            $d['tramos'] = array_map(fn ($t) => [
                'a' => ['x' => RutaRejilla::ajustar($t['a']['x']), 'y' => RutaRejilla::ajustar($t['a']['y'])],
                'b' => ['x' => RutaRejilla::ajustar($t['b']['x']), 'y' => RutaRejilla::ajustar($t['b']['y'])],
            ], array_values($d['tramos']));
            foreach ($d['tramos'] as $t) {
                if (! RutaRejilla::tramoValido($t)) {
                    return response()->json(['message' => 'Cada tramo de la rejilla debe ser horizontal o vertical y de largo mayor que cero.'], 422);
                }
            }
        }
        $modelo = $rejilla ? MapaRedRejilla::where('layer_id', $site)->findOrFail($rejilla) : new MapaRedRejilla(['layer_id' => $site]);
        if (! $rejilla && empty($d['nombre'])) {
            $d['nombre'] = 'Rejilla ' . (MapaRedRejilla::where('layer_id', $site)->count() + 1);
        }
        if (! $rejilla && ! isset($d['puntos'])) { // `puntos` es NOT NULL: con tramos nuevos queda el primer tramo como trazo
            $d['puntos'] = [$d['tramos'][0]['a'], $d['tramos'][0]['b']];
        }
        DB::transaction(function () use ($modelo, $d, $site) {
            $modelo->fill($d)->save();
            if (array_intersect_key($d, array_flip(['puntos', 'tramos', 'ancho_cm']))) {
                $this->recalcular($site); // una rejilla nueva o cambiada puede acortar rutas de otros cables
            }
        });

        return response()->json($this->panorama($site), $rejilla ? 200 : 201);
    }

    /** Borrar una rejilla recalcula las rutas que la usaban. */
    public function borrarRejilla(int $site, int $rejilla): JsonResponse
    {
        $this->site($site);
        DB::transaction(function () use ($site, $rejilla) {
            MapaRedRejilla::where('layer_id', $site)->findOrFail($rejilla)->delete();
            $this->recalcular($site);
        });

        return response()->json($this->panorama($site));
    }

    /**
     * Enruta y guarda cables: [{connection_id, desde:{x,y}, hasta:{x,y}, desde_rack?:{x,y,w,h}, hasta_rack?:{x,y,w,h}, entrada_id?}].
     * Los extremos los mide la pantalla (para una entrada del site, `desde` es su punto en la pared, #1983).
     * Se enrutan TODOS los cables del site juntos para repartir carriles. Si ninguna rejilla conecta, la ruta
     * queda `pendiente` (con aviso) y `puntos` en BD queda null: la pantalla cae al trazado de siempre.
     */
    public function enrutar(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $request->validate([
            'cables' => ['required', 'array', 'max:2000'],
            'cables.*.connection_id' => ['required', 'integer'],
            'cables.*.desde.x' => ['required', 'integer'], 'cables.*.desde.y' => ['required', 'integer'],
            'cables.*.hasta.x' => ['required', 'integer'], 'cables.*.hasta.y' => ['required', 'integer'],
            'cables.*.desde_rack' => ['nullable', 'array'], 'cables.*.hasta_rack' => ['nullable', 'array'],
            'cables.*.desde_rack.x' => ['required_with:cables.*.desde_rack', 'integer'], 'cables.*.desde_rack.y' => ['required_with:cables.*.desde_rack', 'integer'],
            'cables.*.desde_rack.w' => ['required_with:cables.*.desde_rack', 'integer', 'min:1'], 'cables.*.desde_rack.h' => ['required_with:cables.*.desde_rack', 'integer', 'min:1'],
            'cables.*.hasta_rack.x' => ['required_with:cables.*.hasta_rack', 'integer'], 'cables.*.hasta_rack.y' => ['required_with:cables.*.hasta_rack', 'integer'],
            'cables.*.hasta_rack.w' => ['required_with:cables.*.hasta_rack', 'integer', 'min:1'], 'cables.*.hasta_rack.h' => ['required_with:cables.*.hasta_rack', 'integer', 'min:1'],
            'cables.*.entrada_id' => ['nullable', 'integer'],
        ]);
        DB::transaction(function () use ($d, $site) {
            foreach ($d['cables'] as $c) {
                $fila = MapaRedRutaRejilla::firstOrNew(['connection_id' => (int) $c['connection_id']]);
                if ($fila->manual && ($fila->desde != $c['desde'] || $fila->hasta != $c['hasta'])) {
                    $fila->manual = false; // #1987: si se movió un equipo, la ruta manual ya no encaja: vuelve a automática
                }
                $fila->fill(['layer_id' => $site, 'desde' => $c['desde'], 'hasta' => $c['hasta'],
                    'desde_rack' => $c['desde_rack'] ?? null, 'hasta_rack' => $c['hasta_rack'] ?? null,
                    'entrada_id' => $c['entrada_id'] ?? $fila->entrada_id])->save();
            }
            $this->recalcular($site);
        });
        $pedidos = array_map(fn ($c) => (int) $c['connection_id'], $d['cables']);

        return response()->json(['rutas' => MapaRedRutaRejilla::where('layer_id', $site)->whereIn('connection_id', $pedidos)->orderBy('connection_id')->get()->map(fn ($r) => $this->rutaJson($r))->values()]);
    }

    /** Vuelve a rutear TODOS los cables del site (juntos, para repartir carriles) con las rejillas de hoy. */
    private function recalcular(int $site): void
    {
        $filas = MapaRedRutaRejilla::where('layer_id', $site)->orderBy('connection_id')->get();
        if ($filas->isEmpty()) {
            return;
        }
        $rejillas = $this->rejillasParaRuta($site);
        $cables = [];
        foreach ($filas as $f) {
            if ($f->manual && $f->puntos) { // #1987: la ruta manual conserva sus dobleces; se recalcula su largo y sus tramos fuera
                $f->fill(['largo_px' => RutaRejilla::largoPuntos($f->puntos), 'largo_cm' => RutaRejilla::largoPuntos($f->puntos),
                    'tramos_fuera' => RutaManual::tramosFuera($f->puntos, $rejillas)])->save();
                continue;
            }
            $cables[$f->connection_id] = ['desde' => $f->desde, 'hasta' => $f->hasta, 'desde_rack' => $f->desde_rack, 'hasta_rack' => $f->hasta_rack];
        }
        $rutas = RutaRejilla::lote($cables, $rejillas);
        foreach ($filas as $f) {
            if (! isset($rutas[$f->connection_id])) {
                continue;
            }
            $r = $rutas[$f->connection_id];
            $f->fill([
                'rejillas' => $r['rejillas'], 'puntos' => $r['pendiente'] ? null : $r['puntos'], 'largo_px' => $r['pendiente'] ? 0 : $r['largo_px'],
                'punto_entrada' => $r['punto_entrada'], 'punto_salida' => $r['punto_salida'], 'largo_cm' => $r['pendiente'] ? 0 : $r['largo_cm'],
                'suelto_ini_cm' => $r['suelto_ini_cm'], 'suelto_fin_cm' => $r['suelto_fin_cm'], 'pendiente' => $r['pendiente'], 'aviso' => $r['aviso'],
                'tramos_fuera' => $r['pendiente'] ? 0 : RutaManual::tramosFuera($r['puntos'], $rejillas),
            ])->save();
        }
    }

    private function rutaJson(MapaRedRutaRejilla $r): array
    {
        return ['connection_id' => $r->connection_id, 'entrada_id' => $r->entrada_id, 'rejillas' => $r->rejillas ?? [], 'puntos' => $r->puntos, 'largo_px' => $r->largo_px,
            'pendiente' => (bool) $r->pendiente, 'aviso' => $r->aviso, 'punto_entrada' => $r->punto_entrada, 'punto_salida' => $r->punto_salida,
            'desde' => $r->desde, 'hasta' => $r->hasta, 'largo_cm' => $r->largo_cm, 'suelto_ini_cm' => $r->suelto_ini_cm, 'suelto_fin_cm' => $r->suelto_fin_cm,
            'manual' => (bool) $r->manual, 'tramos_fuera' => (int) $r->tramos_fuera];
    }

    /** #1987 — guarda la ruta ajustada a mano de un cable (dobleces arrastrados). Los extremos no se mueven. */
    public function guardarRutaManual(Request $request, int $site, int $conexion): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['puntos' => ['required', 'array', 'min:2', 'max:200'], 'puntos.*.x' => ['required', 'integer'], 'puntos.*.y' => ['required', 'integer']]);
        $fila = MapaRedRutaRejilla::where('layer_id', $site)->where('connection_id', $conexion)->firstOrFail();
        $puntos = array_map(fn ($p) => ['x' => (int) $p['x'], 'y' => (int) $p['y']], array_values($d['puntos']));
        if (! RutaManual::valida($puntos)) {
            return response()->json(['message' => 'La ruta solo puede tener tramos horizontales o verticales.'], 422);
        }
        $ref = $fila->puntos ?? [];
        if ($ref && ($puntos[0] != $ref[0] || end($puntos) != end($ref))) {
            return response()->json(['message' => 'Los extremos de la ruta (los equipos) no se pueden mover.'], 422);
        }
        $largo = RutaRejilla::largoPuntos($puntos);
        $fila->fill(['puntos' => $puntos, 'largo_px' => $largo, 'largo_cm' => $largo, 'manual' => true, 'pendiente' => false,
            'tramos_fuera' => RutaManual::tramosFuera($puntos, $this->rejillasParaRuta($site))])->save();

        return response()->json($this->panorama($site));
    }

    /** #1987 — «Ruta automática»: quita lo manual y vuelve al camino más corto. */
    public function rutaAutomatica(int $site, int $conexion): JsonResponse
    {
        $this->site($site);
        DB::transaction(function () use ($site, $conexion) {
            MapaRedRutaRejilla::where('layer_id', $site)->where('connection_id', $conexion)->firstOrFail()->fill(['manual' => false])->save();
            $this->recalcular($site);
        });

        return response()->json($this->panorama($site));
    }

    private function rejillasParaRuta(int $site): array
    {
        return MapaRedRejilla::where('layer_id', $site)->get(['id', 'puntos', 'tramos', 'ancho_cm'])
            ->map(fn ($r) => ['id' => $r->id, 'puntos' => $r->puntos, 'tramos' => $r->tramos, 'ancho_cm' => $r->ancho_cm])->all();
    }

    private function site(int $id): MapaRedLayer
    {
        $layer = MapaRedLayer::findOrFail($id);
        abort_if($layer->dialog !== 'site', 404, 'Solo los sites tienen entradas y rejillas.');

        return $layer;
    }

    private function panorama(int $site): array
    {
        $entradas = MapaRedSiteEntrada::where('layer_id', $site)->orderBy('id')->get();
        $cables = $entradas->pluck('cable_id')->filter()->unique();
        $hilos = $cables->isEmpty() ? collect() : MapaRedHilo::whereIn('cable_id', $cables)->get(['cable_id', 'buffer', 'numero', 'estado'])->groupBy('cable_id');
        $nombres = $cables->isEmpty() ? collect() : MapaRedCable::whereIn('id', $cables)->pluck('nombre', 'id');

        $rutas = MapaRedRutaRejilla::where('layer_id', $site)->get();
        $porRejilla = [];
        foreach ($rutas as $r) {
            foreach ($r->rejillas ?? [] as $rid) {
                $porRejilla[$rid] = ($porRejilla[$rid] ?? 0) + 1;
            }
        }

        return [
            'rejillas_visibles' => (bool) config('mapared.rejillas_visibles'), // #2043: la pantalla decide con esto
            'entradas' => $entradas->map(function ($e) use ($hilos, $nombres) {
                $tubos = [];
                foreach (($hilos[$e->cable_id] ?? collect())->groupBy('buffer') as $buffer => $hs) {
                    $color = FiberColorScheme::posicion((int) $buffer)['fibra'];
                    $tubos[] = ['tubo' => (int) $buffer, 'color' => $color['nombre'], 'hex' => $color['hex'],
                        'hilos' => $hs->count(), 'ocupados' => $hs->where('estado', 'asignado')->count()];
                }

                return $e->toArray() + ['cable' => $nombres[$e->cable_id] ?? null, 'tubos' => $tubos];
            })->values(),
            'rejillas' => MapaRedRejilla::where('layer_id', $site)->orderBy('id')->get()->map(function ($r) use ($porRejilla) {
                $tramos = RutaRejilla::tramosDe($r->toArray());
                $largoCm = RutaRejilla::largoCm($tramos);

                return $r->toArray() + [
                    'tramos_efectivos' => $tramos, // los suyos o, si es vieja, los de su trazo `puntos`
                    'largo_px' => EnrutadorRejillas::largo($r->puntos ?? []),
                    'largo_cm' => $largoCm,
                    'largo_m' => round($largoCm / 100, 2),
                    'capacidad_cables' => RutaRejilla::capacidad((int) $r->ancho_cm),
                    'cables' => $porRejilla[$r->id] ?? 0,
                ];
            })->values(),
            'rutas' => $rutas->map(fn ($r) => $this->rutaJson($r))->values(),
        ];
    }
}
