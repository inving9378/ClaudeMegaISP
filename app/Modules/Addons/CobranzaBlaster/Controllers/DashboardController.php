<?php

namespace App\Modules\Addons\CobranzaBlaster\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Services\CalificacionAtencion;
use App\Modules\Addons\CobranzaBlaster\Services\EstadisticasCampanas;
use App\Modules\Addons\CobranzaBlaster\Services\TableroCampanas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Campañas/Blaster → Dashboard. Desde el 4-dic (pedido de Irving) es de campañas: cuántas llamadas
 * hizo cada campaña, cuántas se contestaron y cuántas no, a cuántos clientes se llegó, a qué hora
 * contestan más, cada campaña con su color y por rango de fechas. Antes (24-nov) listaba todas las
 * llamadas de la central, que es lo que ya muestra VoIP → Dashboard.
 *
 * Los números salen de EstadisticasCampanas (bitácora de las llamadas de campaña); la duración y las
 * grabaciones, del CDR de la central. Escuchar pide voip.grabaciones.escuchar.
 *
 * 6-dic (pedido de Irving): cada campaña tiene su página («Ver» en la lista de Campañas, se abre en
 * otra pestaña) con el mismo tablero fijo en ella; los clientes que contestaron y los que no, y lo
 * que costó cada llamada, aquí y en el Dashboard general.
 *
 * 12-dic (decisión de Irving, auditoría #6): filtrar, contar y paginar lo hace la base de datos
 * (TableroCampanas); antes se traían a memoria todos los intentos del rango (hasta 366 días). Las
 * respuestas son las mismas de antes.
 */
class DashboardController extends Controller
{
    public const RESULTADOS = EstadisticasCampanas::RESULTADOS;

    public function __construct(private EstadisticasCampanas $estadisticas, private TableroCampanas $tablero)
    {
    }

    public function index()
    {
        if (! auth()->user()->can('cobranza.view')) {
            abort(403);
        }

        return view('addon-cobranza-blaster::dashboard.index', [
            'puedeEscuchar' => $this->puedeEscuchar(),
        ]);
    }

    /** La página de una campaña: el tablero fijo en ella, desde que se creó. */
    public function campana(int $id)
    {
        if (! auth()->user()->can('cobranza.view')) {
            abort(403);
        }
        $c = CobranzaCampana::findOrFail($id);   // las eliminadas no (SoftDeletes)

        return view('addon-cobranza-blaster::dashboard.campana', [
            'puedeEscuchar' => $this->puedeEscuchar(),
            'campana'       => [
                'id'     => (int) $c->id,
                'nombre' => (string) $c->nombre,
                'color'  => (int) ($c->color ?: 1),
                'desde'  => $c->created_at?->toDateString(),
                // 25-dic: el promedio de una de «Calificación de atención», de todo lo que lleva (no del rango).
                'calificaciones' => $c->esCalificacion() ? (CalificacionAtencion::resumenPorCampana([(int) $c->id])[(int) $c->id] ?? ['n' => 0, 'promedio' => null]) : null,
            ],
        ]);
    }

    /** Resumen, cada campaña, por día y por hora del rango (de las campañas elegidas o de todas). */
    public function data(Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.view')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        [$desde, $hasta] = $this->rango($request);
        $campanas = $this->estadisticas->campanas();
        $elegidas = $this->elegidas($request, $campanas);
        // En «campanas», cuántas marcó cada una en el rango (con o sin filtro, para poder elegirlas);
        // en «por_campana», las elegidas o, sin filtro, las que marcaron en el rango y las activas.
        $t = $this->tablero->tablero($desde, $hasta, $campanas, $elegidas);

        return response()->json([
            'desde'       => $desde->toDateString(),
            'hasta'       => $hasta->toDateString(),
            'central'     => $this->estadisticas->centralDisponible(),
            'campanas'    => $t['campanas'],
            'elegidas'    => $elegidas,
            'resumen'     => $t['resumen'],
            'por_campana' => $t['por_campana'],
            'por_dia'     => $t['por_dia'],
            'por_hora'    => $t['por_hora'],
            'tarifa'      => $this->estadisticas->tarifa(),
            'puede_tarifa' => auth()->user()->can('cobranza.configure'),
        ]);
    }

    /**
     * Los clientes del rango, uno por campaña: los que contestaron y los que no (6-dic), con lo que
     * hablaron y lo que costaron sus llamadas. Filtros: contesto=si|no, buscar; paginado.
     */
    public function clientes(Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.view')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        [$desde, $hasta] = $this->rango($request);
        $elegidas = $this->elegidas($request, $this->estadisticas->campanas());

        // Las cuentas de los tres filtros y «con_saldo» (la columna «Saldo» se ve en todos los
        // filtros o en ninguno) no dependen de contesto=si|no; la página sí.
        return response()->json($this->tablero->clientes(
            $desde,
            $hasta,
            $elegidas,
            $request->filled('buscar') ? (string) $request->get('buscar') : '',
            in_array($request->get('contesto'), ['si', 'no'], true) ? $request->get('contesto') : null,
            (int) $request->get('pagina', 1),
            min(100, max(10, (int) $request->get('por_pagina', 25)))
        ));
    }

    /** Las llamadas (intentos) del rango, con filtros y paginadas, para revisarlas y escucharlas. */
    public function llamadas(Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.view')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        [$desde, $hasta] = $this->rango($request);
        $campanas = $this->estadisticas->campanas();
        $elegidas = $this->elegidas($request, $campanas);

        $r = $this->tablero->llamadas($desde, $hasta, $elegidas, [
            'resultado'     => $request->get('resultado'),
            'marco_1'       => $request->boolean('marco_1'),
            'dia'           => $request->get('dia'),
            'con_grabacion' => $request->boolean('con_grabacion'),
            'buscar'        => $request->filled('buscar') ? (string) $request->get('buscar') : '',
        ], (int) $request->get('pagina', 1), min(100, max(10, (int) $request->get('por_pagina', 25))));
        $puedeEscuchar = $this->puedeEscuchar();
        $maxIntentos = $campanas->pluck('max_intentos', 'id');

        return response()->json([
            'total'      => $r['total'],
            'pagina'     => $r['pagina'],
            'por_pagina' => $r['por_pagina'],
            'llamadas'   => collect($r['llamadas'])
                ->map(function (array $i) use ($puedeEscuchar, $maxIntentos) {
                    $i['de_intentos'] = (int) ($maxIntentos[$i['campana_id']] ?? 1);
                    $i['tiene_grabacion'] = $i['grabacion'] !== null;
                    if (! $puedeEscuchar) {
                        $i['grabacion'] = null;   // sin permiso no viaja el id para pedirla
                    }
                    unset($i['llamada_id']);

                    return $i;
                }),
        ]);
    }

    // ── Apoyo ─────────────────────────────────────────────────────────────────

    private function puedeEscuchar(): bool
    {
        return auth()->user()->can('voip.grabaciones.escuchar') && Route::has('voip.grabaciones.show');
    }

    /** Campañas elegidas (`campanas=3,5`), solo las que existen; [] = todas. */
    private function elegidas(Request $request, Collection $campanas): array
    {
        $pedidas = $request->get('campanas');
        $pedidas = is_array($pedidas) ? $pedidas : explode(',', (string) $pedidas);
        $existen = $campanas->pluck('id')->all();

        return array_values(array_intersect($existen, array_map('intval', array_filter($pedidas, 'is_numeric'))));
    }

    /** @return array{0: Carbon, 1: Carbon} rango pedido; por omisión los últimos 7 días, máximo MAX_DIAS */
    private function rango(Request $request): array
    {
        try {
            $hasta = $request->filled('hasta') ? Carbon::parse($request->get('hasta'))->endOfDay() : now()->endOfDay();
            $desde = $request->filled('desde') ? Carbon::parse($request->get('desde'))->startOfDay() : $hasta->copy()->subDays(6)->startOfDay();
        } catch (\Throwable $e) {
            $hasta = now()->endOfDay();
            $desde = $hasta->copy()->subDays(6)->startOfDay();
        }

        if ($desde->gt($hasta)) {
            [$desde, $hasta] = [$hasta->copy()->startOfDay(), $desde->copy()->endOfDay()];
        }
        if ($desde->diffInDays($hasta) >= EstadisticasCampanas::MAX_DIAS) {
            $desde = $hasta->copy()->subDays(EstadisticasCampanas::MAX_DIAS - 1)->startOfDay();
        }

        return [$desde, $hasta];
    }
}
