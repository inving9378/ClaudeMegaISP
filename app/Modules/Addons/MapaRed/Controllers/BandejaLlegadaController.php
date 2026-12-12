<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedAsignacionHilo;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use App\Modules\Addons\MapaRed\Support\AsignacionesHilo;
use App\Modules\Addons\MapaRed\Support\CaraPuerto;
use App\Modules\Addons\MapaRed\Support\ConexionEntradaException;
use App\Modules\Addons\MapaRed\Support\ConexionEntradaSite;
use App\Modules\Addons\MapaRed\Support\TroncalesOrganizador;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #2779 (F1b de #2766) — endpoints de la «bandeja de llegada»: conectar un buffer completo (12 hilos en una fila libre del
 * ODF) o un hilo a cualquier puerto libre, desconectar y editar la pérdida de fusión (0.10 dB por omisión).
 * Capa fina sobre ConexionEntradaSite / AsignacionesHilo (sin tablas ni permisos nuevos): detrás de la llave
 * `mapared.bandeja_llegada_habilitada` (OFF = 404) y del permiso existente `mapa_red_trazar`.
 */
class BandejaLlegadaController extends Controller
{
    public const PERDIDA_POR_OMISION = 0.10;
    private const FILA = 12;
    private const REGLA_PERDIDA = ['nullable', 'numeric', 'between:0,5'];

    private function entrar(int $site): void
    {
        abort_unless(config('mapared.bandeja_llegada_habilitada'), 404);
        abort_unless(auth()->user()?->can('mapa_red_trazar'), 403, 'No autorizado.');
        MapaRedLayer::findOrFail($site);
    }

    /** Conecta un buffer completo a una fila libre de 12 puertos traseros. Todo o nada; si hay ocupados, los lista. */
    public function conectarBuffer(Request $request, int $site): JsonResponse
    {
        $this->entrar($site);
        $d = $request->validate([
            'cable_id' => ['nullable', 'integer', 'exists:mapared_cables,id'], 'entrada_id' => ['nullable', 'integer'],
            'tubo' => ['required', 'integer', 'min:1'], 'equipo_id' => ['required', 'integer', 'exists:mapared_devices,id'],
            'puerto_inicial_id' => ['nullable', 'integer'], 'perdida_db' => self::REGLA_PERDIDA,
        ]);
        $cable = $this->cable($site, $d);
        $perdida = array_key_exists('perdida_db', $d) ? $d['perdida_db'] : self::PERDIDA_POR_OMISION;
        if (! CaraPuerto::esOrganizador((string) DB::table('mapared_devices')->where('id', $d['equipo_id'])->value('type'))) {
            return response()->json(['message' => CaraPuerto::AVISO_EQUIPO], 422);
        }
        $filas = CaraPuerto::traseros((int) $d['equipo_id'])->chunk(self::FILA)->map->values();
        $inicio = $d['puerto_inicial_id'] ?? null;
        if ($inicio === null) {
            $libre = $filas->first(fn ($f) => $f->count() === self::FILA && ! $this->ocupados($f->pluck('id'))->count());
            if (! $libre) {
                return response()->json(['message' => 'El equipo no tiene una fila libre de doce puertos.', 'ocupados' => []], 422);
            }
            $inicio = $libre->first()->id;
        } else {
            $fila = $filas->first(fn ($f) => $f->first()->id === (int) $inicio);
            if ($fila && ($ocupados = $this->ocupados($fila->pluck('id')))->count()) { // q2: rechaza y dice cuáles
                return response()->json(['message' => 'La fila tiene puertos ocupados. No se conectó nada.',
                    'ocupados' => $fila->whereIn('id', $ocupados->keys())->map(fn ($p) => ['id' => $p->id, 'nombre' => $p->name])->values()], 422);
            }
        }

        try {
            $r = DB::transaction(function () use ($site, $cable, $d, $inicio, $perdida) {
                $r = ConexionEntradaSite::conectar($site, $cable, (int) $d['equipo_id'], (int) $d['tubo'], null, (int) $inicio, $d['entrada_id'] ?? null, auth()->id(), false, true);
                $this->guardarPerdida($site, array_column($r['pares'], 'hilo_id'), $perdida);

                return $r;
            });
        } catch (ConexionEntradaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($r + ['perdida_db' => $perdida]);
    }

    /** Conecta un hilo a un puerto trasero libre (el indicado o, sin indicar, el primero libre). */
    public function conectarHilo(Request $request, int $site): JsonResponse
    {
        $this->entrar($site);
        $d = $request->validate([
            'hilo_id' => ['required', 'integer', 'exists:mapared_hilos,id'], 'entrada_id' => ['nullable', 'integer'],
            'equipo_id' => ['required', 'integer', 'exists:mapared_devices,id'], 'puerto_id' => ['nullable', 'integer'],
            'perdida_db' => self::REGLA_PERDIDA,
        ]);
        $cable = (int) DB::table('mapared_hilos')->where('id', $d['hilo_id'])->value('cable_id');
        $perdida = array_key_exists('perdida_db', $d) ? $d['perdida_db'] : self::PERDIDA_POR_OMISION;
        if (! empty($d['puerto_id']) && $this->ocupados(collect([(int) $d['puerto_id']]))->count()) {
            return response()->json(['message' => 'Ese puerto está ocupado.', 'ocupados' => [(int) $d['puerto_id']]], 422);
        }

        try {
            $r = DB::transaction(function () use ($site, $cable, $d, $perdida) {
                $r = ConexionEntradaSite::conectar($site, $cable, (int) $d['equipo_id'], null, (int) $d['hilo_id'], $d['puerto_id'] ?? null, $d['entrada_id'] ?? null, auth()->id());
                $this->guardarPerdida($site, [(int) $d['hilo_id']], $perdida);

                return $r;
            });
        } catch (ConexionEntradaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($r + ['perdida_db' => $perdida]);
    }

    /** Desconecta hilos (libera puerto y fusión; el hilo no se borra). Deshacer 6 s como en el resto. */
    public function desconectar(Request $request, int $site): JsonResponse
    {
        $this->entrar($site);
        $d = $request->validate(['hilo_ids' => ['required', 'array', 'min:1'], 'hilo_ids.*' => ['integer']]);
        $n = AsignacionesHilo::desasignar($site, $d['hilo_ids'], auth()->id(), $token);

        return response()->json(['desconectados' => $n, 'deshacer' => $token]);
    }

    /** Edita la pérdida de fusión: a varios hilos (los 12 de un buffer) o a uno; null = sin medir. */
    public function perdida(Request $request, int $site): JsonResponse
    {
        $this->entrar($site);
        $d = $request->validate(['hilo_ids' => ['required', 'array', 'min:1'], 'hilo_ids.*' => ['integer'], 'perdida_db' => ['present', ...self::REGLA_PERDIDA]]);
        $n = $this->guardarPerdida($site, $d['hilo_ids'], $d['perdida_db']);

        return response()->json(['actualizados' => $n, 'perdida_db' => $d['perdida_db'] === null ? null : round((float) $d['perdida_db'], 2)]);
    }

    private function guardarPerdida(int $site, array $hiloIds, $db): int
    {
        $n = 0;
        foreach ($hiloIds as $h) {
            $n += AsignacionesHilo::fusion($site, (int) $h, $db === null ? null : (float) $db, auth()->id()) ? 1 : 0;
        }

        return $n;
    }

    /** @return \Illuminate\Support\Collection puertos ocupados (id => id) entre los dados */
    private function ocupados($ids)
    {
        return MapaRedAsignacionHilo::whereIn('device_port_id', $ids)->pluck('device_port_id', 'device_port_id')
            ->union(collect(TroncalesOrganizador::puertosConHilo($ids)));
    }

    /** Cable de entrada: el indicado o el ya registrado en la entrada (q5). */
    private function cable(int $site, array $d): int
    {
        if (! empty($d['cable_id'])) {
            return (int) $d['cable_id'];
        }
        $e = MapaRedSiteEntrada::where('layer_id', $site)->find($d['entrada_id'] ?? 0);
        abort_if(! $e || ! $e->cable_id, 422, 'Indica el cable o una entrada con cable registrado.');

        return (int) $e->cable_id;
    }
}
