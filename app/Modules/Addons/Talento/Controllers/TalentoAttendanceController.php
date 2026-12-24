<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoAsistenciaSemana;
use App\Modules\Addons\Talento\Models\TalentoAttendance;
use App\Modules\Addons\Talento\Models\TalentoAusencia;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoShiftExtension;
use App\Modules\Addons\Talento\Services\AttendanceService;
use App\Modules\Addons\Talento\Services\OrigenDeMarcaService;
use App\Modules\Addons\Talento\Support\Actor;
use Illuminate\Http\Request;

class TalentoAttendanceController extends Controller
{
    public function __construct(private AttendanceService $service) {}

    public function index()
    {
        $this->authorize('talento.attendance.view');
        return view('addon-talento::talento.asistencia');
    }

    /**
     * Qué asistencia puede ver quien pregunta. null = todo (sin filtro).
     *
     * Ve todo solo quien gestiona asistencias (Actor::gestionaAsistencias). talento.attendance.view NO basta:
     * el rol TECNICO lo tiene para abrir SU propio historial, y con él veía la entrada y la
     * ubicación de todos (2026-10-20: "el técnico debe ver únicamente lo de su usuario";
     * mismo motivo ya anotado en TalentoMobileEquipoController::asistencia()). El resto ve lo
     * suyo y lo de su equipo directo. Sin ficha de colaborador → 403, como antes.
     */
    private function colaboradoresVisibles(): ?\Illuminate\Support\Collection
    {
        $actor = Actor::for(auth()->user());
        if ($actor->gestionaAsistencias()) {
            return null;
        }
        $col = $actor->talento();
        abort_unless($col, 403);

        return $col->subordinados()->pluck('id')->push($col->id);
    }

    /** El mapa en vivo sí lo ve completo quien ve la lista de personal: Mostrador lo usa para ubicar a los técnicos. */
    private function colaboradoresEnMapa(): ?\Illuminate\Support\Collection
    {
        return auth()->user()->can('talento.employees.view') ? null : $this->colaboradoresVisibles();
    }

    public function data(Request $request)
    {
        $visibles = $this->colaboradoresVisibles();

        $q = TalentoAttendance::with(['colaborador.user', 'site'])
            ->when($visibles, fn($q, $ids) => $q->whereIn('colaborador_id', $ids))
            ->when($request->colaborador_id, fn($q, $v) => $q->where('colaborador_id', $v))
            ->when($request->search, function ($q, $v) {
                // Cada palabra debe estar en el nombre, los apellidos o el usuario.
                foreach (array_filter(explode(' ', trim((string) $v))) as $palabra) {
                    $como = '%' . addcslashes($palabra, '%_\\') . '%';
                    $q->whereHas('colaborador.user', fn ($u) => $u->where(fn ($w) => $w->where('name', 'like', $como)
                        ->orWhere('father_last_name', 'like', $como)->orWhere('mother_last_name', 'like', $como)->orWhere('login_user', 'like', $como)));
                }
            })
            ->when($request->status,         fn($q, $v) => $q->where('status', $v))
            ->when($request->flagged,        fn($q) => $q->where('check_in_flagged', true))
            ->when($request->from,           fn($q, $v) => $q->where('check_in_at', '>=', $v))
            ->when($request->to,             fn($q, $v) => $q->where('check_in_at', '<=', $v . ' 23:59:59'))
            ->orderBy('check_in_at', 'desc')
            ->paginate($request->per_page ?? 30);
        $origen = app(OrigenDeMarcaService::class);
        $sitios = $origen->sitios();
        $q->getCollection()->each(fn ($a) => $a->setAttribute('desde_donde', $origen->describir($a, $sitios)));

        return response()->json($q);
    }

    public function show($id)
    {
        $visibles = $this->colaboradoresVisibles();

        $att = TalentoAttendance::with(['colaborador.user', 'site', 'workOrder', 'extensions'])->findOrFail($id);
        abort_if($visibles && ! $visibles->contains($att->colaborador_id), 403);

        // Last known ping
        $lastPing = $att->pings()->latest('recorded_at')->first();
        $att->last_ping = $lastPing;
        $origen = app(OrigenDeMarcaService::class);
        $att->setAttribute('desde_donde', $origen->describir($att, $origen->sitios()));

        return response()->json($att);
    }

    // ── App endpoints (check-in / check-out / ping) ──────────────────────────

    /**
     * POST /talento/api/asistencia/check-in
     * Called by mobile app.
     */
    public function checkIn(Request $request)
    {
        $this->authorize('talento.attendance.checkin');

        $data = $request->validate([
            'colaborador_id'  => 'required|exists:talento_colaboradores,id',
            'latitude'        => 'required|numeric|between:-90,90',
            'longitude'       => 'required|numeric|between:-180,180',
            'accuracy_m'      => 'nullable|numeric|min:0',
            'work_order_id'   => 'nullable|exists:talento_work_orders,id',
        ]);

        $result = $this->service->checkIn(
            $data['colaborador_id'],
            (float)$data['latitude'],
            (float)$data['longitude'],
            isset($data['accuracy_m']) ? (float)$data['accuracy_m'] : null,
            $data['work_order_id'] ?? null,
            'gps',
            app(OrigenDeMarcaService::class)->de($request)
        );

        $code = $result['status'] === 'already_open' ? 200 : 201;
        return response()->json($result, $code);
    }

    /**
     * POST /talento/api/asistencia/check-out
     */
    public function checkOut(Request $request)
    {
        $this->authorize('talento.attendance.checkin');

        $data = $request->validate([
            'colaborador_id' => 'required|exists:talento_colaboradores,id',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
        ]);

        $result = $this->service->checkOut(
            $data['colaborador_id'],
            isset($data['latitude']) ? (float)$data['latitude'] : null,
            isset($data['longitude']) ? (float)$data['longitude'] : null
        );

        return response()->json($result);
    }

    /**
     * POST /talento/api/asistencia/ping
     * High-frequency; only persists when attendance is open.
     */
    public function ping(Request $request)
    {
        $this->authorize('talento.attendance.checkin');

        $data = $request->validate([
            'colaborador_id' => 'required|exists:talento_colaboradores,id',
            'latitude'       => 'required|numeric|between:-90,90',
            'longitude'      => 'required|numeric|between:-180,180',
            'accuracy_m'     => 'nullable|numeric|min:0',
            'battery'        => 'nullable|integer|between:0,100',
            'recorded_at'    => 'nullable|date',
        ]);

        // Cada quien manda su ubicación; la de otra persona, solo quien gestiona asistencias.
        abort_unless(
            Actor::for(auth()->user())->talento()?->id === (int) $data['colaborador_id'] || auth()->user()->can('talento.attendance.manage'),
            403, 'Solo puedes enviar tu propia ubicación.'
        );

        $ping = $this->service->storePing(
            $data['colaborador_id'],
            (float)$data['latitude'],
            (float)$data['longitude'],
            isset($data['accuracy_m']) ? (float)$data['accuracy_m'] : null,
            $data['battery'] ?? null,
            $data['recorded_at'] ?? null
        );

        return response()->json(['stored' => $ping !== null]);
    }

    // ── Admin endpoints ───────────────────────────────────────────────────────

    /**
     * Update day_type or notes (supervisor classification).
     */
    public function updateAdmin(Request $request, $id)
    {
        $this->authorize('talento.attendance.manage');

        $att = TalentoAttendance::findOrFail($id);

        $data = $request->validate([
            'day_type' => 'sometimes|in:worked,no_work_company,absent',
            'notes'    => 'nullable|string',
            'status'   => 'sometimes|in:open,closed,flagged',
        ]);

        $att->update($data);
        return response()->json($att);
    }

    // ── Shift extension ───────────────────────────────────────────────────────

    public function addExtension(Request $request, $id)
    {
        $this->authorize('talento.attendance.checkin');

        $att = TalentoAttendance::findOrFail($id);

        $data = $request->validate([
            'minutes'         => 'required|integer|min:1|max:480',
            'reason_category' => 'required|in:overtime,emergency,client_request,other',
            'reason_text'     => 'nullable|string|max:500',
        ]);

        $ext = TalentoShiftExtension::create([
            'attendance_id'   => $att->id,
            'minutes'         => $data['minutes'],
            'reason_category' => $data['reason_category'],
            'reason_text'     => $data['reason_text'] ?? null,
            'created_by'      => auth()->id(),
        ]);

        // Advance expected_end_at if set
        if ($att->expected_end_at) {
            $att->update(['expected_end_at' => $att->expected_end_at->addMinutes($data['minutes'])]);
        }

        return response()->json(['extension' => $ext, 'expected_end_at' => $att->fresh()->expected_end_at]);
    }

    // ── Live location data ────────────────────────────────────────────────────

    /**
     * Current location + today's route for a collaborator (for admin map).
     */
    public function liveLocation($colaboradorId)
    {
        $this->authorize('talento.location.view');

        TalentoColaborador::findOrFail($colaboradorId);
        $visibles = $this->colaboradoresEnMapa();
        abort_if($visibles && ! $visibles->contains((int) $colaboradorId), 403);

        $attendance = TalentoAttendance::where('colaborador_id', $colaboradorId)
            ->whereIn('status', ['open', 'flagged'])
            ->latest('check_in_at')
            ->first();

        if (!$attendance) {
            return response()->json(['status' => 'not_checked_in', 'pings' => []]);
        }

        $pings = $attendance->pings()
            ->select('latitude', 'longitude', 'accuracy_m', 'battery', 'recorded_at')
            ->get();

        $lastPing = $pings->last();

        // Optionally attach fleet vehicle position if collaborator has active assignment
        $vehiclePos = null;
        $fleetAssignment = \Illuminate\Support\Facades\DB::table('fleet_assignments')
            ->where('user_id', \Illuminate\Support\Facades\DB::table('talento_colaboradores')
                ->where('id', $colaboradorId)->value('user_id'))
            ->whereNull('until')
            ->whereNull('deleted_at')
            ->first();

        if ($fleetAssignment) {
            $vehiclePos = \Illuminate\Support\Facades\DB::table('fleet_positions as p')
                ->join('fleet_devices as d', 'd.id', '=', 'p.device_id')
                ->where('d.vehicle_id', $fleetAssignment->vehicle_id)
                ->whereNull('p.deleted_at')
                ->orderBy('p.recorded_at', 'desc')
                ->select('p.lat', 'p.lng', 'p.speed', 'p.recorded_at')
                ->first();
        }

        return response()->json([
            'status'        => 'checked_in',
            'attendance_id' => $attendance->id,
            'check_in_at'   => $attendance->check_in_at,
            'expected_end_at'=> $attendance->expected_end_at,
            'flagged'       => $attendance->check_in_flagged,
            'last_ping'     => $lastPing,
            'pings'         => $pings,
            'vehicle_position' => $vehiclePos,
        ]);
    }

    /**
     * Live status of all checked-in collaborators (for fleet-style map).
     */
    public function liveAll()
    {
        $this->authorize('talento.location.view');
        $visibles = $this->colaboradoresEnMapa();

        $openAttendances = TalentoAttendance::with('colaborador.user')
            ->whereIn('status', ['open', 'flagged'])
            ->when($visibles, fn($q, $ids) => $q->whereIn('colaborador_id', $ids))
            ->get();

        $result = $openAttendances->map(function ($att) {
            $lastPing = $att->pings()->latest('recorded_at')->first(['latitude', 'longitude', 'recorded_at', 'battery']);
            return [
                'colaborador_id'   => $att->colaborador_id,
                'name'             => $att->colaborador?->user?->name,
                'attendance_id'    => $att->id,
                'check_in_at'      => $att->check_in_at,
                'expected_end_at'  => $att->expected_end_at,
                'flagged'          => $att->check_in_flagged,
                'last_ping'        => $lastPing,
            ];
        });

        return response()->json($result);
    }

    // ── Ausencias justificadas y resumen semanal (18-nov-2026, F2 de la regla por puesto) ────────────

    /**
     * Ausencias de una persona (colaborador_id) o los días no laborables de la empresa (empresa=1).
     * Mismo alcance que la lista de asistencia: quien la gestiona ve todo; los demás, lo suyo y lo de su equipo.
     * Los días de la empresa los ve cualquiera que llegue aquí.
     */
    public function ausencias(Request $request)
    {
        $q = TalentoAusencia::query()->orderByDesc('desde');
        if ($request->boolean('empresa')) {
            $q->whereNull('colaborador_id');
        } else {
            $colaboradorId = (int) $request->input('colaborador_id');
            abort_unless($colaboradorId, 422, 'Falta la persona.');
            $visibles = $this->colaboradoresVisibles();
            abort_if($visibles && ! $visibles->contains($colaboradorId), 403);
            $q->where('colaborador_id', $colaboradorId);
        }

        return response()->json($q->limit(100)->get());
    }

    public function guardarAusencia(Request $request)
    {
        $this->authorize('talento.attendance.manage');

        $data = $request->validate([
            'tipo'           => 'required|in:' . implode(',', array_keys(TalentoAusencia::TIPOS)),
            'colaborador_id' => 'nullable|required_unless:tipo,no_laborable|exists:talento_colaboradores,id',
            'desde'          => 'required|date',
            'hasta'          => 'required|date|after_or_equal:desde',
            'con_goce'       => 'boolean',
            'notas'          => 'nullable|string|max:500',
        ], [
            'colaborador_id.required_unless' => 'Elige a la persona.',
            'hasta.after_or_equal'           => 'La fecha final no puede ser antes de la inicial.',
        ]);
        abort_if(\Carbon\Carbon::parse($data['desde'])->diffInDays($data['hasta']) > 366, 422, 'Registra como máximo un año a la vez.');

        // El día no laborable es de la empresa: para todos y con sueldo.
        if ($data['tipo'] === 'no_laborable') {
            $data['colaborador_id'] = null;
            $data['con_goce'] = true;
        }

        return response()->json(TalentoAusencia::create($data + ['con_goce' => true]), 201);
    }

    public function borrarAusencia($id)
    {
        $this->authorize('talento.attendance.manage');
        TalentoAusencia::findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }

    /** Asistencia y puntualidad de las últimas semanas de pago ya calculadas de una persona. */
    public function semanas(Request $request)
    {
        $colaboradorId = (int) $request->input('colaborador_id');
        abort_unless($colaboradorId, 422, 'Falta la persona.');
        $visibles = $this->colaboradoresVisibles();
        abort_if($visibles && ! $visibles->contains($colaboradorId), 403);

        return response()->json(
            TalentoAsistenciaSemana::where('colaborador_id', $colaboradorId)->orderByDesc('week_start')->limit(8)->get()
        );
    }
}
