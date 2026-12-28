<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Services\AvanceContraReglaService;
use App\Modules\Addons\Talento\Services\CalificacionLlamadasService;
use App\Modules\Addons\Talento\Services\RendimientoMostradorService;
use App\Modules\Addons\Talento\Support\PayWeek;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Talento › Rendimiento de Mostrador (21-dic-2026): llamadas, pagos, tickets y calificación de cada quien.
 * Solo lectura. Escuchar una grabación pide además voip.grabaciones.escuchar (la sirve el módulo de VoIP).
 * Cada persona viene medida contra la regla de su puesto en Reglas de desempeño (AvanceContraReglaService).
 */
class TalentoMostradorController extends Controller
{
    private const PERMISO = 'talento.mostrador.view';

    /** Tope del rango: el mismo del historial de llamadas de VoIP. */
    public const MAX_DIAS = 93;

    public function __construct(private RendimientoMostradorService $rendimiento) {}

    public function index()
    {
        $this->authorize(self::PERMISO);

        return view('addon-talento::talento.mostrador');
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorize(self::PERMISO);
        [$desde, $hasta, $periodo] = $this->periodo($request);

        // Aparte y después: vuelve a leer la central, y la pantalla no tiene que esperar por eso.
        if ($request->boolean('comparar')) {
            return response()->json($this->rendimiento->tramoAnterior($desde, $hasta));
        }

        return response()->json([
            'periodo'      => $periodo,
            // Para llevar a Reglas de desempeño solo a quien puede abrirla.
            'puede_reglas' => $request->user()->can('talento.reglas_desempeno.view'),
        ] + $this->rendimiento->resumen($desde, $hasta, $periodo['clave']));
    }

    /** Lo de una persona día por día y sus llamadas, por páginas. */
    public function persona(Request $request, int $userId): JsonResponse
    {
        $this->authorize(self::PERMISO);
        $request->validate([
            'cuales' => 'nullable|in:contestadas,perdidas,salientes,calificadas',
            'pagina' => 'nullable|integer|min:1',
        ]);
        [$desde, $hasta, $periodo] = $this->periodo($request);

        $todas = $this->rendimiento->llamadas($desde, $hasta);
        // Solo quien sale en la lista: el permiso no es para ver los pagos de cualquier usuario del sistema.
        abort_unless($this->rendimiento->saleEnLaLista($userId, $todas ?? collect()), 404);
        $calificaciones = app(CalificacionLlamadasService::class);
        $cuales    = $request->input('cuales');
        // Solo una llamada que contestó se puede calificar.
        $suyas     = $cuales === 'calificadas'
            ? $calificaciones->soloCalificadas(RendimientoMostradorService::deLaPersona($todas ?? collect(), $userId, RendimientoMostradorService::LLAMADAS_CONTESTADAS))
            : RendimientoMostradorService::deLaPersona($todas ?? collect(), $userId, $cuales);
        $porPagina = 25;
        $paginas  = max(1, (int) ceil($suyas->count() / $porPagina));
        $pagina   = min($paginas, max(1, (int) $request->input('pagina')));
        $enPagina = $suyas->slice(($pagina - 1) * $porPagina, $porPagina)->values();
        $notas    = $calificaciones->deSusLlamadas($userId, $enPagina);
        $escucha  = $request->user()->can('voip.grabaciones.escuchar');
        // La misma ficha que la fila de la lista (RendimientoMostradorService: la más reciente si hubiera dos).
        $ficha    = TalentoColaborador::where('user_id', $userId)->orderByDesc('id')->value('id');

        return response()->json([
            'periodo'  => $periodo,
            'total'    => $suyas->count(),
            'pagina'   => $pagina,
            'paginas'  => $paginas,
            'llamadas' => $enPagina->map(fn (array $l) => [
                'id'         => $l['id'],
                'inicio'     => $l['inicio'],
                'direccion'  => $l['direccion'],
                'estado'     => $l['estado'],
                'numero'     => $l['numero'],
                'cliente_id' => $l['cliente_id'],
                'cliente'    => $l['cliente'],
                'segundos'   => $l['segundos'],
                'espera'     => $l['espera'],
                'mensaje'    => $l['mensaje'],
                'calificacion' => $notas[(string) $l['id']],   // lo que marcó el cliente en la llamada automática
                'grabada'    => $l['grabacion'] !== null,
                'grabacion'  => $escucha ? $l['grabacion'] : null,   // sin permiso no viaja el id para pedirla
            ]),
            // Lo que decidió el cierre de cada semana con su regla, de la más reciente hacia atrás.
            'semanas'  => $ficha ? app(AvanceContraReglaService::class)->semanasDe($ficha, $hasta) : [],
        ] + $this->rendimiento->diasDe($userId, $desde, $hasta, $todas));
    }

    /**
     * ?periodo=semana (de pago, la de «Mi dinero») | semana_anterior | rango con ?desde&hasta (días completos).
     *
     * @return array{0: Carbon, 1: Carbon, 2: array<string, mixed>}
     */
    private function periodo(Request $request): array
    {
        $datos = $request->validate([
            'periodo' => 'nullable|in:semana,semana_anterior,rango',
            'desde'   => 'required_if:periodo,rango|nullable|date_format:Y-m-d',
            'hasta'   => 'required_if:periodo,rango|nullable|date_format:Y-m-d|after_or_equal:desde',
        ], [
            'desde.required_if'    => 'Elige desde qué día.',
            'hasta.required_if'    => 'Elige hasta qué día.',
            'hasta.after_or_equal' => 'La fecha final no puede ser antes que la inicial.',
            'date_format'          => 'La fecha no es válida.',
        ]);
        $clave = $datos['periodo'] ?? 'semana';

        if ($clave === 'rango') {
            $desde = Carbon::parse($datos['desde'])->startOfDay();
            $hasta = Carbon::parse($datos['hasta'])->endOfDay();
            if ($desde->diffInDays($hasta) >= self::MAX_DIAS) {
                abort(422, 'Elige un rango de ' . self::MAX_DIAS . ' días o menos.');
            }
        } else {
            $w     = $clave === 'semana' ? PayWeek::current() : PayWeek::lastCompleted();
            // HistorialLlamadasService pide Illuminate\Support\Carbon; PayWeek entrega Carbon\Carbon (#2371).
            $desde = Carbon::parse($w['start_instant']);
            $hasta = Carbon::parse($w['end_instant']);
        }

        return [$desde, $hasta, [
            'clave' => $clave,
            'desde' => $desde->toDateTimeString(),
            'hasta' => $hasta->toDateTimeString(),
        ]];
    }
}
