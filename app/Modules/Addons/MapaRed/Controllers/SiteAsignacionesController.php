<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use App\Modules\Addons\MapaRed\Support\AsignacionesHilo;
use App\Modules\Addons\MapaRed\Support\ConexionEntradaException;
use App\Modules\Addons\MapaRed\Support\ConexionEntradaSite;
use App\Modules\Addons\MapaRed\Support\EntradasSite;
use App\Modules\Addons\MapaRed\Support\TroncalesOrganizador;
use App\Modules\Addons\MapaRed\Support\Latiguillos;
use App\Modules\Addons\MapaRed\Support\LineasDucto;
use App\Modules\Addons\MapaRed\Support\TroncalesCercanas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #1438 (M-S8 F1) — asignación hilo→puerto del site. Lectura bajo demanda con mapa_red_view;
 * escritura con `mapa_red.escribe:contenido-site` (sin permisos nuevos).
 */
class SiteAsignacionesController extends Controller
{
    /** #2044 — largo en px del trazo por pasillos, medido por el lienzo. */
    private const REGLA_TRAZO = ['nullable', 'numeric', 'min:0', 'max:1000000'];

    public function index(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['entrada_id' => ['nullable', 'integer'], 'equipo_id' => ['nullable', 'integer']]);

        return response()->json(AsignacionesHilo::listar($site, $d['entrada_id'] ?? null, $d['equipo_id'] ?? null));
    }

    public function resumen(Request $request, int $site): JsonResponse
    {
        $this->site($site);

        return response()->json(AsignacionesHilo::resumen($site, $request->integer('entrada_id') ?: null));
    }

    /** #1903 — troncales cercanas (<= radio, por defecto 200 m) a las coordenadas del site. */
    public function troncalesCercanas(Request $request, int $site): JsonResponse
    {
        $layer = $this->site($site);
        $d = $request->validate(['radio_m' => ['nullable', 'integer', 'min:1']]);
        $c = is_array($layer->coords) ? $layer->coords : [];
        $lat = $layer->lat ?? ($c['lat'] ?? null);
        $lng = $layer->lng ?? ($c['lng'] ?? null);
        abort_if(! is_numeric($lat) || ! is_numeric($lng), 422, 'El site no tiene coordenadas.');
        $radio = min($d['radio_m'] ?? TroncalesCercanas::radioPorDefecto(), TroncalesCercanas::radioMaximo());

        return response()->json(['radio_m' => $radio, 'sitio' => [(float) $lat, (float) $lng], 'troncales' => TroncalesCercanas::listar((float) $lat, (float) $lng, $radio)]);
    }

    public function historial(Request $request, int $site): JsonResponse
    {
        $this->site($site);

        return response()->json(['historial' => AsignacionesHilo::historial($site, $request->integer('hilo_id') ?: null)]);
    }

    /** Conectar/desconectar un cable a la entrada (ODF): fija o limpia `cable_id` de la entrada. */
    public function conectarEntrada(Request $request, int $site, int $entrada): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['cable_id' => ['nullable', 'integer', 'exists:mapared_cables,id']]);
        $e = MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entrada);
        $e->update(['cable_id' => $d['cable_id'] ?? null]);

        return response()->json(['entrada' => $e->fresh()]);
    }

    /** Asigna cable completo, un tubo o un hilo. `aplicar=false` (por defecto) = vista previa. */
    public function asignar(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $request->validate([
            'cable_id' => ['required', 'integer', 'exists:mapared_cables,id'],
            'equipo_id' => ['required', 'integer', 'exists:mapared_devices,id'],
            'tubo' => ['nullable', 'integer', 'min:1'], 'hilo_id' => ['nullable', 'integer'],
            'entrada_id' => ['nullable', 'integer'], 'puerto_inicial_id' => ['nullable', 'integer'],
            'aplicar' => ['nullable', 'boolean'],
        ]);

        return response()->json(AsignacionesHilo::asignar($site, $d['cable_id'], $d['equipo_id'], $d['tubo'] ?? null,
            $d['hilo_id'] ?? null, $d['entrada_id'] ?? null, $request->user()?->id, (bool) ($d['aplicar'] ?? false), $d['puerto_inicial_id'] ?? null));
    }

    public function desasignar(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['hilo_ids' => ['required', 'array', 'min:1'], 'hilo_ids.*' => ['integer']]);

        $n = AsignacionesHilo::desasignar($site, $d['hilo_ids'], $request->user()?->id, $token);

        return response()->json(['desasignados' => $n, 'deshacer' => $token, 'deshacer_segundos' => AsignacionesHilo::DESHACER_SEGUNDOS]);
    }

    /** #2178 — captura (o quita, con null) la pérdida de la fusión de un hilo colocado. */
    public function fusion(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['hilo_id' => ['required', 'integer'], 'perdida_db' => ['present', 'nullable', 'numeric', 'between:0,5']]);
        $db = $d['perdida_db'] === null ? null : (float) $d['perdida_db'];
        if (! AsignacionesHilo::fusion($site, (int) $d['hilo_id'], $db, $request->user()?->id)) {
            return response()->json(['message' => 'Ese hilo no está colocado en un puerto de este site.'], 404);
        }

        return response()->json(['hilo_id' => (int) $d['hilo_id'], 'perdida_db' => $db === null ? null : round($db, 2)]);
    }

    /** Marca instalado/planeado por hilo(s), tubo, cable o puertos (fila). */
    public function marcar(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $request->validate([
            'estado' => ['required', 'in:planeado,instalado'],
            'hilo_ids' => ['nullable', 'array'], 'hilo_ids.*' => ['integer'],
            'puerto_ids' => ['nullable', 'array'], 'puerto_ids.*' => ['integer'],
            'cable_id' => ['nullable', 'integer'], 'tubo' => ['nullable', 'integer'],
            'nota' => ['nullable', 'string', 'max:255'],
        ]);
        if (empty($d['hilo_ids']) && empty($d['puerto_ids']) && empty($d['cable_id'])) {
            return response()->json(['message' => 'Indica hilos, puertos o un cable.'], 422);
        }
        $n = AsignacionesHilo::marcar($site, $d['estado'], $d, $request->user()?->id, $d['nota'] ?? null, $token);

        return response()->json(['actualizados' => $n, 'resumen' => AsignacionesHilo::resumen($site), 'deshacer' => $token, 'deshacer_segundos' => AsignacionesHilo::DESHACER_SEGUNDOS]);
    }

    /** #1481 — Deshacer (6 s, un solo uso, solo quien hizo la acción) de asignar/desasignar/marcar. */
    public function deshacer(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['token' => ['required', 'string', 'size:32']]);
        $n = AsignacionesHilo::deshacer($site, $d['token'], $request->user()?->id);
        if ($n === null) {
            return response()->json(['message' => 'El Deshacer venció o ya se usó.'], 410);
        }

        return response()->json(['revertidos' => $n, 'resumen' => AsignacionesHilo::resumen($site)]);
    }

    /** #1953 — qué puertos traseros ocuparía la punta soltada en `puerto_inicial_id` (verde/rojo). No escribe. */
    public function previsualizarConexion(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $this->reglasConexion($request);

        return response()->json(ConexionEntradaSite::previsualizar($d['cable_id'], $d['equipo_id'], $d['tubo'] ?? null, $d['hilo_id'] ?? null, $d['puerto_inicial_id'] ?? null, (bool) ($d['solo_completos'] ?? false)));
    }

    /** #1953 — conecta consecutivo desde el puerto soltado; si no cabe, 422 y no cambia nada. */
    public function conectarTrasero(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $this->reglasConexion($request);
        try {
            $r = ConexionEntradaSite::conectar($site, $d['cable_id'], $d['equipo_id'], $d['tubo'] ?? null, $d['hilo_id'] ?? null, $d['puerto_inicial_id'] ?? null, $d['entrada_id'] ?? null, $request->user()?->id, (bool) ($d['solo_completos'] ?? false), (bool) ($d['fila_completa'] ?? false));
        } catch (ConexionEntradaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($r + ['resumen' => AsignacionesHilo::resumen($site)]);
    }

    /** #1953 — Deshacer la última conexión trasera de quien la hizo (persistente, queda en el historial). */
    public function deshacerConexionTrasera(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $n = ConexionEntradaSite::deshacer($site, $request->user()?->id);
        if ($n === null) {
            return response()->json(['message' => 'No hay una conexión tuya que deshacer.'], 404);
        }

        return response()->json(['revertidos' => $n, 'resumen' => AsignacionesHilo::resumen($site)]);
    }

    private function reglasConexion(Request $request): array
    {
        return $request->validate([
            'cable_id' => ['required', 'integer', 'exists:mapared_cables,id'],
            'equipo_id' => ['required', 'integer', 'exists:mapared_devices,id'],
            'puerto_inicial_id' => ['nullable', 'integer'],
            'tubo' => ['nullable', 'integer', 'min:1'], 'hilo_id' => ['nullable', 'integer'],
            'entrada_id' => ['nullable', 'integer'],
            'solo_completos' => ['nullable', 'boolean'], // #2036
            'fila_completa' => ['nullable', 'boolean'], // #2175
        ]);
    }

    /** #1478 — entradas con cable, tubos (color) e hilos asignados/instalados. */
    public function entradas(int $site): JsonResponse
    {
        $this->site($site);

        $org = TroncalesOrganizador::delSite($site);

        return response()->json(['entradas' => EntradasSite::detalle($site), 'troncales_organizador' => $org['troncales'], 'avisos' => $org['avisos']]);
    }

    /** #2067 — tramos ducto → puerto que dibuja el lienzo (lienzo y mapa viejo). Solo lectura. */
    public function lineasDucto(int $site): JsonResponse
    {
        $this->site($site);

        return response()->json(LineasDucto::delSite($site));
    }

    /** #1478 — propone (sin guardar) la ruta por rejillas hacia un equipo; devuelve sus puertos traseros. */
    public function proponerRuta(Request $request, int $site, int $entrada): JsonResponse
    {
        $this->site($site);
        MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entrada);
        $d = $request->validate(['equipo_id' => ['required', 'integer', 'exists:mapared_devices,id'], ...$this->reglasPuntos()]);

        return response()->json([
            'puertos_traseros' => EntradasSite::puertosTraseros($d['equipo_id']),
            'ruta' => EntradasSite::proponer($site, $d['desde'], $d['hasta']),
        ]);
    }

    /** #1478 — guarda la ruta de una conexión ligada a la entrada, con su largo. */
    public function guardarRuta(Request $request, int $site, int $entrada): JsonResponse
    {
        $this->site($site);
        MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entrada);
        $d = $request->validate(['connection_id' => ['required', 'integer', 'exists:mapared_devices_ports_connections,id'], ...$this->reglasPuntos()]);

        return response()->json(EntradasSite::guardar($site, $entrada, $d['connection_id'], $d['desde'], $d['hasta']));
    }

    /**
     * #1499 — datos del latiguillo (largo, conectores con aviso APC/UPC, estado). Recalcula el largo desde su trazo.
     * #2044: con las rejillas ocultas el trazo llega del lienzo (`trazo_px`) y esta lectura no lo guarda.
     */
    public function latiguillo(Request $request, int $site, int $conexion): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['trazo_px' => self::REGLA_TRAZO]);
        $c = Latiguillos::recalcular(Latiguillos::conexion($site, $conexion), $d['trazo_px'] ?? null, (bool) config('mapared.rejillas_visibles'));

        return response()->json(Latiguillos::datos($c));
    }

    /** #1499 — guarda largo manual/holgura/conectores/etiqueta/color/nota. */
    public function guardarLatiguillo(Request $request, int $site, int $conexion): JsonResponse
    {
        $this->site($site);
        $d = $request->validate([
            'largo_manual_m' => ['nullable', 'numeric', 'min:0', 'max:99999'], 'holgura_m' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'conector_a' => ['nullable', 'in:' . implode(',', Latiguillos::CONECTORES)], 'conector_b' => ['nullable', 'in:' . implode(',', Latiguillos::CONECTORES)],
            'etiqueta' => ['nullable', 'string', 'max:120'], 'color' => ['nullable', 'string', 'max:30'], 'nota' => ['nullable', 'string', 'max:2000'],
            'trazo_px' => self::REGLA_TRAZO,
        ]);

        return response()->json(Latiguillos::guardar(Latiguillos::conexion($site, $conexion), $d, $d['trazo_px'] ?? null));
    }

    /** #1499 — marca planeado/instalado (quién y cuándo). */
    public function marcarLatiguillo(Request $request, int $site, int $conexion): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['estado' => ['required', 'in:' . implode(',', Latiguillos::ESTADOS)]]);

        return response()->json(Latiguillos::marcar(Latiguillos::conexion($site, $conexion), $d['estado'], $request->user()?->id));
    }

    private function reglasPuntos(): array
    {
        return ['desde.x' => ['required', 'integer'], 'desde.y' => ['required', 'integer'], 'hasta.x' => ['required', 'integer'], 'hasta.y' => ['required', 'integer']];
    }

    private function site(int $id): MapaRedLayer
    {
        $layer = MapaRedLayer::findOrFail($id);
        abort_if($layer->dialog !== 'site', 404, 'Solo los sites tienen asignaciones.');

        return $layer;
    }
}
