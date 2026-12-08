<?php

namespace App\Modules\Addons\CobranzaBlaster\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Services\EstadisticasCampanas;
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
 */
class DashboardController extends Controller
{
    public const RESULTADOS = EstadisticasCampanas::RESULTADOS;

    public function __construct(private EstadisticasCampanas $estadisticas)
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
        $todos    = $this->estadisticas->intentos($desde, $hasta);
        $intentos = $elegidas ? $todos->whereIn('campana_id', $elegidas)->values() : $todos;

        // En el rango: cuántas marcó cada campaña (con o sin filtro, para poder elegirlas).
        $enRango = $todos->countBy('campana_id');
        $campanas = $campanas->map(fn ($c) => $c + ['en_rango' => (int) ($enRango[$c['id']] ?? 0)]);

        // Se muestran las elegidas; sin filtro, las que marcaron en el rango y las activas.
        $visibles = $campanas->filter(fn ($c) => $elegidas
            ? in_array($c['id'], $elegidas, true)
            : ($c['en_rango'] > 0 || $c['estado'] === 'activa'))
            ->sortByDesc(fn ($c) => sprintf('%09d|%09d', $c['en_rango'], $c['id']))
            ->values();

        return response()->json([
            'desde'       => $desde->toDateString(),
            'hasta'       => $hasta->toDateString(),
            'central'     => $this->estadisticas->centralDisponible(),
            'campanas'    => $campanas->values(),
            'elegidas'    => $elegidas,
            'resumen'     => EstadisticasCampanas::resumen($intentos),
            'por_campana' => EstadisticasCampanas::porCampana(
                $intentos,
                $visibles->all(),
                $this->estadisticas->estadoActual($visibles->pluck('id')->all())
            ),
            'por_dia'     => EstadisticasCampanas::porDia($intentos, $desde, $hasta),
            'por_hora'    => EstadisticasCampanas::porHora($intentos),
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
        $intentos = $this->estadisticas->intentos($desde, $hasta);
        if ($elegidas) {
            $intentos = $intentos->whereIn('campana_id', $elegidas);
        }
        if ($request->filled('buscar')) {
            $intentos = EstadisticasCampanas::buscar($intentos, (string) $request->get('buscar'));
        }

        $clientes = EstadisticasCampanas::porCliente($intentos);
        $cuentas = [
            'todos'          => $clientes->count(),
            'contestaron'    => $clientes->where('contesto', true)->count(),
            'no_contestaron' => $clientes->where('contesto', false)->count(),
        ];
        // La columna «Saldo» se ve en todos los filtros o en ninguno.
        $conSaldo = $clientes->contains(fn ($c) => $c['saldo'] !== null && $c['saldo'] > 0);
        if ($request->get('contesto') === 'si') {
            $clientes = $clientes->where('contesto', true);
        } elseif ($request->get('contesto') === 'no') {
            $clientes = $clientes->where('contesto', false);
        }

        $porPagina = min(100, max(10, (int) $request->get('por_pagina', 25)));
        $total     = $clientes->count();
        $pagina    = min(max(1, (int) $request->get('pagina', 1)), max(1, (int) ceil($total / $porPagina)));

        return response()->json([
            'total'      => $total,
            'pagina'     => $pagina,
            'por_pagina' => $porPagina,
            'cuentas'    => $cuentas,
            'con_saldo'  => $conSaldo,
            'clientes'   => $clientes->values()->slice(($pagina - 1) * $porPagina, $porPagina)->values(),
        ]);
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
        $intentos = $this->estadisticas->intentos($desde, $hasta);

        if ($elegidas) {
            $intentos = $intentos->whereIn('campana_id', $elegidas);
        }
        if (in_array($request->get('resultado'), self::RESULTADOS, true)) {
            $intentos = $intentos->where('resultado', $request->get('resultado'));
        } elseif ($request->get('resultado') === 'no_contestadas') {
            $intentos = $intentos->whereIn('resultado', ['no_contesto', 'ocupado', 'fallida']);
        }
        if ($request->boolean('marco_1')) {
            $intentos = $intentos->where('marco_1', true);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->get('dia'))) {
            $dia = $request->get('dia');
            $intentos = $intentos->filter(fn ($i) => str_starts_with($i['inicio'], $dia));
        }
        if ($request->boolean('con_grabacion')) {
            $intentos = $intentos->whereNotNull('grabacion');
        }
        if ($request->filled('buscar')) {
            $intentos = EstadisticasCampanas::buscar($intentos, (string) $request->get('buscar'));
        }

        $porPagina = min(100, max(10, (int) $request->get('por_pagina', 25)));
        $total     = $intentos->count();
        $pagina    = min(max(1, (int) $request->get('pagina', 1)), max(1, (int) ceil($total / $porPagina)));
        $puedeEscuchar = $this->puedeEscuchar();
        $maxIntentos = $campanas->pluck('max_intentos', 'id');

        return response()->json([
            'total'      => $total,
            'pagina'     => $pagina,
            'por_pagina' => $porPagina,
            'llamadas'   => $intentos->values()->slice(($pagina - 1) * $porPagina, $porPagina)->values()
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
