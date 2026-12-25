<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Services\MapaCampoService;
use App\Modules\Addons\Talento\Services\PuntosHorasService;
use App\Modules\Addons\Talento\Services\TrayectosService;
use App\Modules\Addons\Talento\Support\Actor;
use App\Modules\Addons\Talento\Support\HechoEn;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * 2-dic-2026 (jefe de planta externa): trayectos de un punto a otro (app) y el resumen del día por persona (web).
 * La lógica vive en TrayectosService.
 */
class TalentoTrayectosController extends Controller
{
    public function __construct(private TrayectosService $trayectos) {}

    /** POST /talento/api/trayectos/iniciar {desde_tarea_id?, lat?, lng?} */
    public function iniciar(Request $request)
    {
        $colaborador = $this->colaborador($request);
        $data = $request->validate([
            'desde_tarea_id' => 'nullable|integer',
            'lat'            => 'nullable|numeric|between:-90,90',
            'lng'            => 'nullable|numeric|between:-180,180',
        ]);
        // 25-dic-2026 (planta externa): en la comida no corre; sigue solo al regresar de comer.
        abort_if(TrayectosService::cuentaTodoElDia($colaborador) && $this->trayectos->comiendo($colaborador, HechoEn::de($request) ?? now()), 422,
            'Estás en tu comida: el trayecto sigue solo al darle «Regresar de comer».');
        $t = $this->trayectos->iniciar($colaborador, $data['desde_tarea_id'] ?? null, $data['lat'] ?? null, $data['lng'] ?? null, HechoEn::de($request));
        abort_unless($t, 422, 'Los trayectos todavía no están disponibles.');

        return response()->json(['trayecto' => $this->trayectos->actual((int) $colaborador->user_id)], 201);
    }

    /** POST /talento/api/trayectos/terminar {lat?, lng?} — llegó y no va a iniciar una orden (p. ej. a la oficina). */
    public function terminar(Request $request)
    {
        $colaborador = $this->colaborador($request);
        $data = $request->validate(['lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180']);
        // 25-dic-2026 (planta externa): «la única forma en que no debe contar es que se cierre el día».
        abort_if(TrayectosService::cuentaTodoElDia($colaborador), 422,
            'En planta externa el trayecto se detiene solo: al darle «Iniciar» en tu siguiente orden o al terminar tu día.');
        $this->trayectos->terminarAbierto((int) $colaborador->user_id, HechoEn::de($request), 'manual', null, $data['lat'] ?? null, $data['lng'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** GET /talento/api/trayectos/actual */
    public function actual(Request $request)
    {
        return response()->json(['trayecto' => $this->trayectos->actual((int) $this->colaborador($request)->user_id)]);
    }

    /**
     * GET /talento/api/recorridos/productividad?fecha=&colaborador_id= — el día de cada persona (web, jefe y administración).
     * 7-dic-2026: con desde y hasta (hasta 31 días), la suma de esos días por persona con eficiencia y calidad (rango()).
     * La app del jefe usa la misma, en GET /talento/api/tiempos/equipo.
     */
    public function productividad(Request $request)
    {
        $user = $request->user();
        abort_unless(self::veTiempos($user), 403, 'No tienes permiso para ver los tiempos del personal.');
        $data = $request->validate([
            'fecha'          => 'nullable|date',
            'desde'          => 'nullable|date|required_with:hasta',
            'hasta'          => 'nullable|date|required_with:desde|after_or_equal:desde',
            'colaborador_id' => 'nullable|integer',
        ]);
        if (isset($data['desde'])) {
            [$desde, $hasta] = [Carbon::parse($data['desde']), Carbon::parse($data['hasta'])];
            abort_if($desde->diffInDays($hasta) > 30, 422, 'Elige como máximo 31 días.');

            return response()->json([
                'desde'    => $desde->toDateString(),
                'hasta'    => $hasta->toDateString(),
                'personas' => $this->trayectos->rango($desde, $hasta, $data['colaborador_id'] ?? null),
            ]);
        }
        $dia = isset($data['fecha']) ? Carbon::parse($data['fecha']) : today();

        return response()->json([
            'fecha'    => $dia->toDateString(),
            'personas' => $this->trayectos->productividad($dia, $data['colaborador_id'] ?? null),
        ]);
    }

    /**
     * GET /talento/api/tiempos/mio — 7-dic-2026 (jefe de planta externa): lo que la persona ve junto a «Iniciar mi día» y
     * al terminarlo: hoy y lo que va de la semana (lunes a hoy), horas en órdenes y en traslados.
     */
    public function mio(Request $request)
    {
        $c = $this->colaborador($request);
        $hoy = collect($this->trayectos->productividad(today(), $c->id))->first();
        $semana = collect($this->trayectos->rango(today()->startOfWeek(Carbon::MONDAY), today(), $c->id))->first();
        $solo = fn (?array $p) => $p ? [
            'jornada_min'   => $p['jornada_min'],
            'ordenes_min'   => $p['ordenes_min'],
            'trayectos_min' => $p['trayectos_min'],
            'otros_min'     => $p['otros_min'],
        ] : null;

        // 17-dic-2026: y sus puntos por horas de la semana de pago contra la meta (para «Mi semana» de la app).
        $p = collect(app(PuntosHorasService::class)->semana(null, $c->id)['personas'])->first();
        $puntos = [
            'puntos'          => $p['puntos'] ?? 0.0,
            'por_validar'     => $p['por_validar'] ?? 0.0,
            'meta'            => app(PuntosHorasService::class)->meta(),
            'faltan'          => $p['faltan'] ?? app(PuntosHorasService::class)->meta(),
            'horas_ahorradas' => $p['horas_ahorradas'] ?? 0.0,
        ];

        return response()->json(['hoy' => $solo($hoy), 'semana' => $solo($semana), 'puntos' => $puntos]);
    }

    /**
     * GET /talento/api/recorridos/puntos-semana?semana=AAAA-MM-DD (web) y GET /talento/api/tiempos/puntos (app del jefe).
     * 17-dic-2026 (jefe de planta externa): los puntos por horas de la semana de pago por persona, contra la meta
     * (46 h desde 2027), con lo por validar y las horas ahorradas (PuntosHorasService). Solo mide, no paga.
     */
    public function puntos(Request $request, PuntosHorasService $puntos)
    {
        abort_unless(self::veTiempos($request->user()), 403, 'No tienes permiso para ver los tiempos del personal.');
        $data = $request->validate(['semana' => 'nullable|date', 'colaborador_id' => 'nullable|integer']);
        $en = isset($data['semana']) ? Carbon::parse($data['semana'])->setTime(12, 0) : null;

        return response()->json($puntos->semana($en, $data['colaborador_id'] ?? null) + [
            'puede_cambiar_meta' => (bool) $request->user()->can('talento.work_orders.manage'),
        ]);
    }

    /** PUT /talento/api/recorridos/puntos-semana/meta {meta} — la meta de puntos (horas) por semana. */
    public function guardarMeta(Request $request, PuntosHorasService $puntos)
    {
        abort_unless($request->user()?->can('talento.work_orders.manage'), 403, 'Solo quien administra órdenes cambia la meta.');
        $data = $request->validate(['meta' => 'required|numeric|min:1|max:168'], [
            'meta.min' => 'La meta es de al menos 1 punto.',
            'meta.max' => 'La meta no puede pasar de 168 puntos (las horas de una semana).',
        ]);

        return response()->json(['meta' => $puntos->guardarMeta((float) $data['meta'])]);
    }

    /** Quien ve los tiempos de todo el personal: el jefe que revisa las carpetas o quien administra órdenes. */
    public static function veTiempos($user): bool
    {
        return $user && ($user->can(MapaCampoService::PERMISO_REVISAR) || $user->can('talento.work_orders.manage'));
    }

    private function colaborador(Request $request): TalentoColaborador
    {
        $c = Actor::for($request->user())->talento();
        abort_unless($c && $c->status === 'active' && $c->user_id, 403, 'Sin perfil de colaborador activo.');

        return $c;
    }
}
