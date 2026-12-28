<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SoloLectura;
use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Services\CalificacionAtencion;
use App\Modules\Addons\Talento\Models\TalentoAsistenciaSemana;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRuleEvaluation;
use App\Modules\Addons\Talento\Services\AsistenciaSemanaService;
use App\Modules\Addons\Talento\Services\LlamadasAtendidasService;
use App\Modules\Addons\Talento\Services\PenaltyService;
use App\Modules\Addons\Talento\Support\Actor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Reglas de desempeño semanal por combinación de roles (piso/techo de
 * unidades por semana -> penalización sugerida / bono). `metric_type`
 * decide qué cuenta como "unidades" (ventas/prospectos, completados de
 * técnico, o pagos capturados de mostrador) — ver
 * TalentoWeeklyRuleEvaluationService::medirUnidades(). Ver
 * TalentoWeeklyRuleEvaluationService para el motor de evaluación real
 * (corrido por el comando talento:evaluar-reglas-semanales, domingos).
 */
class TalentoReglaDesempenoController extends Controller
{
    public function __construct(private PenaltyService $penaltyService) {}

    public function index()
    {
        return view('addon-talento::talento.reglas_desempeno');
    }

    // ── Reglas ───────────────────────────────────────────────────────────

    public function rulesIndex()
    {
        $this->authorize('talento.reglas_desempeno.view');
        return response()->json(
            TalentoWeeklyRule::with('penaltyType')->orderBy('name')->get()
        );
    }

    /**
     * Puestos que se pueden elegir en una regla (17-nov-2026): los roles de Administración que son puesto
     * (#923), con el nombre que se muestra en la ficha.
     */
    public function puestos()
    {
        $this->authorize('talento.reglas_desempeno.view');

        $fuera = [...TalentoColaborador::ROLES_QUE_NO_SON_PUESTO, SoloLectura::ROL];

        return response()->json(
            Role::where('guard_name', 'web')->whereNotIn('name', $fuera)->orderBy('name')->pluck('name')
                ->map(fn ($rol) => ['value' => $rol, 'label' => TalentoColaborador::nombrePuesto($rol)])
                ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
        );
    }

    /**
     * Para la sección «Atención al cliente» del formulario (25-dic): si hay una campaña «Calificación de atención»
     * activa en Campañas/Blaster y si esta persona puede verla o crearla. Sin ella solo cuentan las encuestas de tickets.
     */
    public function calificacion()
    {
        $this->authorize('talento.reglas_desempeno.view');
        if (! BlastCampanaJob::addonEncendido()) {
            return response()->json(['disponible' => false, 'campana' => null, 'puede_ver' => false, 'puede_crear' => false]);
        }
        $campana = CalificacionAtencion::activa();

        return response()->json([
            'disponible'  => true,
            'campana'     => $campana ? [
                'id' => $campana->id, 'nombre' => $campana->nombre,
                'horas' => CalificacionAtencion::normalizar($campana->calificacion)['horas'],
            ] : null,
            'puede_ver'   => auth()->user()->can('cobranza.view'),
            'puede_crear' => auth()->user()->can('cobranza.manage'),
        ]);
    }

    public function storeRule(Request $request)
    {
        $this->authorize('talento.reglas_desempeno.manage');
        $data = $this->validateRule($request);
        $rule = TalentoWeeklyRule::create($data + ['created_by' => auth()->id()]);
        return response()->json($rule->load('penaltyType'), 201);
    }

    public function updateRule(Request $request, int $id)
    {
        $this->authorize('talento.reglas_desempeno.manage');
        $rule = TalentoWeeklyRule::findOrFail($id);
        $data = $this->validateRule($request, $rule->id);
        $rule->update($data + ['updated_by' => auth()->id()]);
        return response()->json($rule->fresh('penaltyType'));
    }

    // ── Llamadas de los grupos de timbrado (29-nov-2026) ───────────────────

    /** Cuántos puntos vale hoy una llamada contestada, los últimos cambios y quiénes contestan. */
    public function llamadasConfig(LlamadasAtendidasService $llamadas)
    {
        $this->authorize('talento.reglas_desempeno.view');

        $historial = $llamadas->historialPuntos();
        $quienes = DB::getSchemaBuilder()->hasTable('voip_grupo_extension')
            ? DB::table('voip_grupo_extension as ge')->join('voip_extensiones as e', 'e.id', '=', 'ge.extension_id')
                ->whereNotNull('e.user_id')->distinct()->count('e.user_id')
            : 0;

        return response()->json([
            'puntos'      => $llamadas->puntosVigentes(),
            'por_omision' => LlamadasAtendidasService::PUNTOS_DEFECTO,
            'cambios'     => array_slice(array_reverse($historial), 0, 5),
            'contestan'   => $quienes,
        ]);
    }

    /** Desde ahora cada llamada vale lo que se guarde; las semanas de antes no cambian. */
    public function guardarLlamadasConfig(Request $request, LlamadasAtendidasService $llamadas)
    {
        $this->authorize('talento.reglas_desempeno.manage');

        $data = $request->validate([
            'puntos' => 'required|numeric|min:0|max:' . LlamadasAtendidasService::PUNTOS_MAX,
        ], [
            'puntos.required' => 'Escribe cuántos puntos vale cada llamada.',
            'puntos.numeric'  => 'Los puntos deben ser un número.',
            'puntos.min'      => 'Los puntos no pueden ser negativos.',
            'puntos.max'      => 'Una llamada puede valer hasta ' . (int) LlamadasAtendidasService::PUNTOS_MAX . ' puntos.',
        ]);

        $u = $request->user();
        $llamadas->guardarPuntos((float) $data['puntos'], (string) ($u->login_user ?? $u->id));

        return $this->llamadasConfig($llamadas);
    }

    private function validateRule(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'name'                      => 'required|string|max:150',
            'roles'                     => 'required|array|min:1',
            'roles.*'                   => 'string',
            'metric_type'               => 'required|in:ventas,tecnico,mostrador,calidad_senal,llamadas',
            // 17-nov-2026: la regla también pone el sueldo de la semana de su puesto (ver ReglaDePagoService).
            'base_salary'               => 'nullable|numeric|min:0',
            // 18-nov-2026: asistencia y puntualidad (ver AsistenciaSemanaService).
            'hora_entrada'              => 'nullable|date_format:H:i',
            'tolerancia_min'            => 'nullable|integer|min:0|max:180',
            'bono_asistencia'           => 'nullable|numeric|min:0',
            'bono_puntualidad'          => 'nullable|numeric|min:0',
            'descuento_retardo'         => 'nullable|numeric|min:0',
            // 18-nov-2026 (F2b): bono por instalación con buena potencia, propio del puesto.
            'bono_calidad'              => 'nullable|numeric|min:0',
            'calidad_max_db'            => 'nullable|numeric|min:0|max:50',
            // 18-nov-2026: castigo por potencia baja del cliente (rango bajo y fuera de rango), en dBm.
            'calidad_dbm_bajo'          => 'nullable|numeric|min:-40|max:-10',
            'descuento_calidad_bajo'    => 'nullable|required_with:calidad_dbm_bajo|numeric|min:0',
            'calidad_dbm_fuera'         => 'nullable|numeric|min:-40|max:-10',
            'descuento_calidad_fuera'   => 'nullable|required_with:calidad_dbm_fuera|numeric|min:0',
            // 18-nov-2026 (F2c): bono por la calidad del trabajo que califica el supervisor (1 a 5).
            'bono_calificacion'         => 'nullable|numeric|min:0',
            'calificacion_minima'       => 'nullable|required_with:bono_calificacion|numeric|min:1|max:5',
            // 23-nov-2026: bono por la atención al cliente (promedio de las encuestas de Mostrador, 1 a 5).
            'bono_atencion'             => 'nullable|numeric|min:0',
            'atencion_minima'           => 'nullable|required_with:bono_atencion|numeric|min:1|max:5',
            'max_loss_db'               => 'nullable|numeric|min:0|max:50',
            'min_prospects'             => 'nullable|integer|min:0',
            'min_sales'                 => 'nullable|integer|min:0',
            'penalty_type_id'           => 'nullable|integer|exists:talento_penalty_types,id',
            'bonus_prospects_threshold' => 'nullable|integer|min:0',
            'bonus_sales_threshold'     => 'nullable|integer|min:0',
            'bonus_amount'              => 'nullable|numeric|min:0',
            'active'                    => 'boolean',
        ]);

        $data['roles'] = TalentoWeeklyRule::normalizeRoles($data['roles']);

        // Una sola regla activa por combinación exacta de roles POR
        // metric_type — evita ambigüedad silenciosa en resolveRule() del
        // servicio (que ahora también filtra por metric_type). Desde que
        // existe calidad_senal como eje independiente, un mismo rol SÍ puede
        // tener una regla de cantidad Y otra de calidad a la vez — el
        // duplicado solo aplica dentro del mismo metric_type.
        $dup = TalentoWeeklyRule::active()
            ->where('metric_type', $data['metric_type'])
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->get()
            ->first(fn($r) => TalentoWeeklyRule::normalizeRoles($r->roles ?? []) === $data['roles']);

        // abort_if() evalúa su mensaje SIEMPRE (PHP evalúa argumentos antes de
        // llamar a la función), aunque la condición sea falsa — con $dup=null
        // (el caso normal, sin duplicado) ". $dup->name" tronaba con "Attempt
        // to read property name on null" incluso cuando SÍ se podía guardar.
        if ($dup) {
            abort(422, 'Ya existe una regla activa de "' . $data['metric_type'] . '" para esa combinación exacta de roles: "' . $dup->name . '".');
        }

        // Calidad de señal no paga sueldo. Y un puesto tiene un solo sueldo: si dos reglas activas de la
        // misma combinación lo pusieran (una de técnico y otra de mostrador), no se sabría cuál paga.
        $asistencia = ['hora_entrada', 'tolerancia_min', 'bono_asistencia', 'bono_puntualidad', 'descuento_retardo', 'bono_calidad', 'calidad_max_db',
            'calidad_dbm_bajo', 'descuento_calidad_bajo', 'calidad_dbm_fuera', 'descuento_calidad_fuera', 'bono_calificacion', 'calificacion_minima', 'bono_atencion', 'atencion_minima'];
        if ($data['metric_type'] === 'calidad_senal') {
            $data['base_salary'] = null;
            foreach ($asistencia as $campo) {
                $data[$campo] = null;
            }
        }
        // Los bonos y descuentos del puesto son parte de la regla que paga su semana.
        $traeBonos = collect(['bono_asistencia', 'bono_puntualidad', 'descuento_retardo', 'bono_calidad', 'bono_calificacion', 'bono_atencion', 'descuento_calidad_bajo', 'descuento_calidad_fuera'])->contains(fn ($c) => ($data[$c] ?? null) !== null);
        if ($traeBonos && ($data['base_salary'] ?? null) === null) {
            abort(422, 'Los bonos y descuentos del puesto van en la regla que pone su sueldo: captura también el sueldo.');
        }
        if (($data['calidad_dbm_bajo'] ?? null) !== null && ($data['calidad_dbm_fuera'] ?? null) !== null
            && (float) $data['calidad_dbm_fuera'] >= (float) $data['calidad_dbm_bajo']) {
            abort(422, 'El límite de «fuera de rango» va más abajo que el del rango bajo (por ejemplo -27 y -26).');
        }
        if ((($data['bono_puntualidad'] ?? null) !== null || ($data['descuento_retardo'] ?? null) !== null) && empty($data['hora_entrada'])) {
            abort(422, 'Para medir la puntualidad pon la hora de entrada.');
        }
        if (($data['base_salary'] ?? null) !== null && ($data['active'] ?? true)) {
            $otroSueldo = TalentoWeeklyRule::active()
                ->whereNotNull('base_salary')
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->get()
                ->first(fn ($r) => TalentoWeeklyRule::normalizeRoles($r->roles ?? []) === $data['roles']);
            if ($otroSueldo) {
                abort(422, 'Ese puesto ya tiene sueldo en la regla "' . $otroSueldo->name . '". Pon el sueldo en una sola regla.');
            }
        }

        return $data;
    }

    // ── Descuentos por retardos (18-nov-2026) ────────────────────────────

    /** Descuentos por retardos pendientes de confirmar: el personal ve todos; un supervisor, los de su equipo. */
    public function asistenciaPendientes()
    {
        $q = TalentoAsistenciaSemana::with(['colaborador.user', 'rule'])
            ->where('descuento_estado', 'pendiente')
            ->orderByDesc('week_start');
        if (! auth()->user()->can('talento.reglas_desempeno.view') && ! auth()->user()->can('talento.penalties.manage')) {
            $propio = Actor::for(auth()->user())->talento();
            abort_if(! $propio, 403);
            $q->whereIn('colaborador_id', $propio->subordinados()->pluck('id'));
        }

        return response()->json($q->limit(100)->get());
    }

    public function confirmarDescuentoAsistencia(int $id)
    {
        [$fila, $quien] = $this->descuentoAsistencia($id);

        return response()->json(app(AsistenciaSemanaService::class)->confirmarDescuento($fila, $quien));
    }

    public function descartarDescuentoAsistencia(int $id)
    {
        [$fila, $quien] = $this->descuentoAsistencia($id);

        return response()->json(app(AsistenciaSemanaService::class)->descartarDescuento($fila, $quien));
    }

    /** Mismo control que confirmarPenalizacion(): permiso de penalizaciones o supervisor directo. */
    private function descuentoAsistencia(int $id): array
    {
        $fila = TalentoAsistenciaSemana::findOrFail($id);
        if (! auth()->user()->can('talento.penalties.manage')) {
            $esSuSupervisor = Actor::for(auth()->user())->talento()?->subordinados()->where('id', $fila->colaborador_id)->exists();
            abort_unless($esSuSupervisor, 403, 'No tienes permiso para confirmar este descuento.');
        }
        $quien = $this->penaltyService->firmanteDe(auth()->user());
        abort_unless($quien, 422, 'No tienes perfil de colaborador.');

        return [$fila, $quien];
    }

    // ── Evaluaciones ─────────────────────────────────────────────────────

    /**
     * Antes exigía talento.reglas_desempeno.view (admin-only) sin excepción —
     * un supervisor real nunca tenía forma de ver las evaluaciones de SU
     * equipo, pese a que confirmarPenalizacion() sí le permite confirmarlas
     * (bug real encontrado 2026-10-13: un supervisor podía en teoría
     * confirmar, pero no tenía cómo enterarse de qué confirmar). Mismo
     * criterio "staff ve todo, el resto solo uno mismo + su equipo directo"
     * que ya usa TalentoWorkOrderController::data().
     */
    public function evaluationsIndex(Request $request)
    {
        $esStaff = auth()->user()->can('talento.reglas_desempeno.view')
            || auth()->user()->can('talento.penalties.manage');

        $q = TalentoWeeklyRuleEvaluation::with(['colaborador.user', 'rule', 'penaltyType'])
            ->orderByDesc('week_start');

        if (! $esStaff) {
            $miPropioColaborador = Actor::for(auth()->user())->talento();
            abort_if(! $miPropioColaborador, 403);

            $idsVisibles = $miPropioColaborador->subordinados()->pluck('id')
                ->push($miPropioColaborador->id)
                ->unique()
                ->values()
                ->all();
            $q->whereIn('colaborador_id', $idsVisibles);
        }

        if ($request->filled('outcome')) {
            $q->where('outcome', $request->outcome);
        }

        return response()->json($q->paginate(50));
    }

    /**
     * Confirma de verdad una penalización pendiente — reusa íntegro
     * PenaltyService::apply() (mismo cargo contable inmutable, mismo
     * guard de "solo un supervisor humano, nunca uno mismo") que ya usa
     * TalentoPenaltyController::applyPenalty(). Nunca se construye un
     * camino de dinero paralelo aquí.
     */
    public function confirmarPenalizacion(Request $request, int $evaluationId)
    {
        $eval = TalentoWeeklyRuleEvaluation::findOrFail($evaluationId);
        abort_unless($eval->outcome === 'penalty_pending', 422, 'Esta evaluación no tiene una penalización pendiente.');

        if (! auth()->user()->can('talento.penalties.manage')) {
            $esSuSupervisor = Actor::for(auth()->user())->talento()
                ?->subordinados()
                ->where('id', $eval->colaborador_id)
                ->exists();
            abort_unless($esSuSupervisor, 403, 'No tienes permiso para confirmar esta penalización.');
        }

        // Un admin/DESARROLLADOR real a menudo NO tiene su propia ficha de
        // colaborador (no es insólito — es exactamente el caso real
        // encontrado 2026-10-13: ni "Mi equipo" ni esto funcionaban para una
        // cuenta de sistema sin ficha propia). Atribuir a MEGAISP (mismo bot
        // de sistema que ya usa PaymentApplicationService::resolveSystemUserId()
        // para pagos automáticos) en vez de bloquear la acción — crea su
        // ficha "ligera" la primera vez si todavía no existe, idempotente.
        $applierColaborador = $this->penaltyService->firmanteDe(auth()->user());
        abort_unless($applierColaborador, 422, 'No tienes perfil de colaborador.');

        $notes = trim((string) $request->input('notes', ''));
        $penalty = $this->penaltyService->apply([
            'colaborador_id'  => $eval->colaborador_id,
            'penalty_type_id' => $eval->penalty_type_id,
            'amount'          => $eval->penalty_amount,
            'applied_by'      => $applierColaborador->id,
            'created_by'      => auth()->id(),
            // La cuota se incumplió en LA SEMANA EVALUADA, no necesariamente en la
            // que un supervisor se tarde en confirmarla — el débito debe caer en
            // esa liquidación, no en la de "hoy" (ver PenaltyService::apply()).
            'period_start'    => $eval->week_start->toDateString(),
            'period_end'      => $eval->week_end->toDateString(),
            'notes'           => $notes !== ''
                ? $notes
                : "Confirmado desde regla de desempeño semanal (semana {$eval->week_start->toDateString()}).",
        ]);

        $eval->update([
            'outcome'      => 'penalty_applied',
            'penalty_id'   => $penalty->id,
            'confirmed_by' => $applierColaborador->id,
            'confirmed_at' => now(),
        ]);

        return response()->json($eval->fresh(['penalty', 'confirmedBy']));
    }
}
