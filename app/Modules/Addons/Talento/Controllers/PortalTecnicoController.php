<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Services\InventoryService;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEmployeeDocument;
use App\Modules\Addons\Talento\Models\TalentoEmployeeDocumentSignature;
use App\Modules\Addons\Talento\Models\TalentoFund;
use App\Modules\Addons\Talento\Models\TalentoLedgerEntry;
use App\Modules\Addons\Talento\Models\TalentoLiquidation;
use App\Modules\Addons\Talento\Models\TalentoLoan;
use App\Modules\Addons\Talento\Services\AcuseReopeningService;
use App\Modules\Addons\Talento\Services\AttendanceService;
use App\Modules\Addons\Talento\Services\CompensacionService;
use App\Modules\Addons\Talento\Services\LiquidationService;
use App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService;
use App\Modules\Addons\Talento\Services\SignatureService;
use App\Modules\Addons\Talento\Services\TemplateRenderService;
use App\Modules\Addons\Talento\Support\Actor;
use App\Modules\Addons\Talento\Support\PayWeek;
use App\Modules\Addons\Talento\Support\SignatureImageInput;
use App\Modules\Addons\Talento\Support\SignatureMetadata;
use App\Modules\Addons\Talento\Support\SignatureSlotStatus;
use App\Modules\Addons\Tickets\Services\MisTicketsService;
use App\Modules\Core\ModuleManager\Services\ModuleManagerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Portal de Colaborador — endpoints self-scoped del módulo Talento.
 *
 * El shell PWA aparte se retiró el 2026-10-23: todo vive en la ficha de Talento de cada
 * persona, como pestañas (Mi día, Mi dinero, Mis prospectos, Mi equipo). Estos endpoints
 * siguen siendo la fuente de esas pestañas, con la misma capa de servicios que /talento/api.
 */
class PortalTecnicoController extends Controller
{
    /**
     * Antes servía el shell del Portal; ahora lleva a «Mi día» de la propia ficha (quien la tiene)
     * o a Talento. Así no se rompen los accesos guardados ni la app instalada en el celular.
     */
    public function index(Request $request)
    {
        $colaborador = $this->currentActor($request)->talento();

        return redirect($colaborador ? "/talento/colaborador/{$colaborador->id}?tab=mi_dia" : '/talento');
    }

    /**
     * Service worker de baja: quien instaló el Portal como app conserva el worker viejo, que al
     * revisar actualizaciones recibe este, borra el caché del Portal y se da de baja solo.
     */
    public function serviceWorker()
    {
        $js = <<<'JS'
// Talento Portal — retirado (2026-10-23). Limpia el caché del Portal y se da de baja.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('talento-portal-')).map((k) => caches.delete(k))))
      .then(() => self.registration.unregister())
      .then(() => self.clients.matchAll({ type: 'window' }))
      .then((clients) => clients.forEach((c) => c.navigate(c.url)))
  );
});
JS;

        return Response::make($js, 200, [
            'Content-Type'            => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed'  => '/talento/portal/',
            'Cache-Control'           => 'no-cache',
        ]);
    }

    // ── Mi día: asistencia (check-in / checkout geocercado) ────────────────────

    /**
     * Estado de asistencia de hoy. Misma consulta que el API móvil (asistenciaHoy):
     * último registro del colaborador con check_in_at de hoy.
     */
    public function asistenciaHoy(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        // Prioriza un turno ABIERTO (cualquier fecha): AttendanceService::checkIn bloquea
        // sobre cualquier asistencia abierta sin importar el día, así que la UI debe
        // reflejar ese mismo estado (caso "olvidó cerrar el turno de ayer").
        $abierta = DB::table('talento_attendances')
            ->where('colaborador_id', $colaborador->id)
            ->whereNull('check_out_at')
            ->orderByDesc('id')
            ->first();

        // Si no hay turno abierto, muestra el último registro de HOY (turno ya cerrado hoy).
        $registro = $abierta ?: DB::table('talento_attendances')
            ->where('colaborador_id', $colaborador->id)
            ->whereDate('check_in_at', now()->toDateString())
            ->orderByDesc('id')
            ->first();

        if (! $registro) {
            return response()->json(['check_in_at' => null, 'check_out_at' => null]);
        }

        $staleDay = $abierta && substr((string) $registro->check_in_at, 0, 10) !== now()->toDateString();

        return response()->json([
            'id'           => $registro->id,
            'check_in_at'  => $registro->check_in_at,
            'check_out_at' => $registro->check_out_at,
            'geocerca'     => $this->siteName($registro->check_in_site_id),
            'flagged'      => (bool) $registro->check_in_flagged,
            'flag_reason'  => $registro->check_in_flag_reason,
            'a_mano'       => ($registro->check_in_location_source ?? 'gps') !== 'gps',
            'stale_day'    => $staleDay,
        ]);
    }

    /**
     * Check-in geocercado. Delega en AttendanceService::checkIn (validación de
     * geocerca en servidor + flag por precisión > 100 m / fuera de cerca, sin
     * bloquear). El navegador solo manda lat/lng/accuracy_m; si no pudo dar la ubicación, la persona
     * escribe dónde está y llega location_source = manual_address (2026-10-29).
     */
    public function checkin(Request $request)
    {
        $data = $request->validate([
            'lat'             => 'required|numeric',
            'lng'             => 'required|numeric',
            'accuracy'        => 'nullable|numeric',
            'wo_id'           => 'nullable|integer',
            'location_source' => 'nullable|string|in:gps,manual_address',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $res = app(AttendanceService::class)->checkIn(
            $colaborador->id,
            (float) $data['lat'],
            (float) $data['lng'],
            isset($data['accuracy']) ? (float) $data['accuracy'] : null,
            $data['wo_id'] ?? null,
            $data['location_source'] ?? 'gps'
        );

        $att = $res['attendance'] ?? null;
        if ($att && ! $att->relationLoaded('site')) {
            $att->load('site');
        }

        return response()->json([
            'status'      => $res['status'],                       // ok | flagged | already_open
            'check_in_at' => $att?->check_in_at,
            'geocerca'    => $att?->site?->name,
            'flagged'     => (bool) ($att?->check_in_flagged),
            'flag_reason' => $att?->check_in_flag_reason,
        ], $res['status'] === 'already_open' ? 200 : 201);
    }

    /** Checkout del registro abierto de hoy. Delega en AttendanceService::checkOut. */
    public function checkout(Request $request)
    {
        $data = $request->validate([
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $res = app(AttendanceService::class)->checkOut(
            $colaborador->id,
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null
        );

        if ($res['status'] === 'no_open_attendance') {
            return response()->json(['message' => 'Sin check-in activo para cerrar.'], 422);
        }

        return response()->json([
            'status'       => 'ok',
            'check_out_at' => $res['attendance']?->check_out_at,
        ]);
    }

    // ── Mi día: OTs del día ────────────────────────────────────────────────────

    /**
     * OTs del día del colaborador. Delega en OrdenTrabajoUnifiedService::summaryForHoy,
     * que mezcla talento_work_orders + tasks. Cada tarjeta trae el discriminador de
     * origen ('origen' => work_order|task) para que el detalle (Sub-paso 3) opere
     * contra la tabla correcta y no dé 404.
     */
    public function otsHoy(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $ots = app(OrdenTrabajoUnifiedService::class)->summaryForHoy($colaborador->id);

        return response()->json(['data' => $ots]);
    }

    /**
     * GET /talento/portal/mis-tareas?estado=&desde=&hasta=&page= — UNI-T N3.1 (#2190). Siempre las del
     * usuario de la sesión: cualquier user_id/colaborador_id del request se ignora.
     */
    public function misTareas(Request $request)
    {
        abort_unless(config('unificacion.interruptores.mi_espacio_listas_n3'), 404);

        if (! $this->resolveColaborador($request)) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $filtros = $request->validate([
            'estado'   => 'nullable|in:pending,in_progress,completed,validated',
            'desde'    => 'nullable|date_format:Y-m-d',
            'hasta'    => 'nullable|date_format:Y-m-d' . ($request->filled('desde') ? '|after_or_equal:desde' : ''),
            'page'     => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ], [
            'estado.in'            => 'Estado no válido.',
            'desde.date_format'    => 'La fecha inicial no es válida.',
            'hasta.date_format'    => 'La fecha final no es válida.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
        ]);

        $lista = app(OrdenTrabajoUnifiedService::class)->misTareas(
            $request->user()->id, $filtros, (int) ($filtros['per_page'] ?? 20), (int) ($filtros['page'] ?? 1)
        );

        $abre = $this->puedeAbrirRuta($request->user(), '/scheduling/task/editar/{id}');
        $lista['data'] = $lista['data']->map(
            fn (array $t) => $t + ['url' => $abre ? "/scheduling/task/editar/{$t['id']}" : null]
        );

        return response()->json($lista);
    }

    /**
     * GET /talento/portal/mis-tickets?estado=&desde=&hasta=&page= — UNI-T N3.2 (#2191). Los asignados
     * al usuario de la sesión o creados por él; cualquier user_id/colaborador_id del request se ignora.
     * Sin fechas en la petición, devuelve los creados en los últimos 30 días.
     */
    public function misTickets(Request $request)
    {
        abort_unless(config('unificacion.interruptores.mi_espacio_listas_n3'), 404);
        abort_unless(app(ModuleManagerService::class)->isActive('addon-tickets'), 404);

        if (! $this->resolveColaborador($request)) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $filtros = $request->validate([
            'estado'   => ['nullable', Rule::in(MisTicketsService::ESTADOS)],
            'desde'    => 'nullable|date_format:Y-m-d',
            'hasta'    => 'nullable|date_format:Y-m-d' . ($request->filled('desde') ? '|after_or_equal:desde' : ''),
            'page'     => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ], [
            'estado.in'            => 'Estado no válido.',
            'desde.date_format'    => 'La fecha inicial no es válida.',
            'hasta.date_format'    => 'La fecha final no es válida.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
        ]);

        if (empty($filtros['desde']) && empty($filtros['hasta'])) {
            $filtros['desde'] = now()->subDays(30)->toDateString();
        }

        $lista = app(MisTicketsService::class)->listar(
            $request->user()->id, $filtros, (int) ($filtros['per_page'] ?? 20), (int) ($filtros['page'] ?? 1)
        );

        $abre = $this->puedeAbrirRuta($request->user(), '/tickets/ver/{id}');
        $lista['data'] = $lista['data']->map(
            fn (array $t) => $t + ['url' => $abre ? "/tickets/ver/{$t['id']}" : null]
        );

        return response()->json($lista + [
            'desde' => $filtros['desde'] ?? null,
            'hasta' => $filtros['hasta'] ?? null,
        ]);
    }

    /** Mismo criterio que CheckRoutePermission para la pantalla del registro (el propio ya pasa su control por registro). */
    private function puedeAbrirRuta(\App\Models\User $user, string $ruta): bool
    {
        if ($user->isAdmin() || $user->isDevelopment() || $user->isSuperAdmin()) {
            return true;
        }

        $queAbren = collect(config('route_permission'))
            ->filter(fn ($rutas) => in_array($ruta, $rutas, true))
            ->keys();

        return $user->getAllPermissions()->pluck('name')->intersect($queAbren)->isNotEmpty();
    }

    // ── Acuses reabiertos pendientes de re-firma (notificación in-app, item #9990818) ──────────

    /**
     * POST /talento/portal/ot/task/{id}/reprogramar — el técnico mueve SU orden a otro día y dice por
     * qué (item #1158). El motivo queda en el historial de la orden.
     */
    public function reprogramarOt(Request $request, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $data = $request->validate([
            'fecha'  => 'required|date',
            'motivo' => 'required|string|min:5|max:500',
        ], [
            'fecha.required'  => 'Elige el nuevo día.',
            'motivo.required' => 'Escribe por qué se mueve la orden.',
            'motivo.min'      => 'Escribe por qué se mueve la orden.',
        ]);

        $r = app(OrdenTrabajoUnifiedService::class)->reprogramarPropia($id, $colaborador->id, $data['fecha'], $data['motivo'], auth()->id());
        if (! $r['ok']) {
            return response()->json(['message' => $r['mensaje']], $r['codigo']);
        }

        return response()->json($r);
    }

    /**
     * Item roadmap #9990818 (q3 de #9990806, ya aprobada por Irving: notificación in-app +
     * badge al iniciar sesión). SOLO LECTURA, self-scoped por Actor. Reusa
     * AcuseReopeningService::pendientesDeRefirma() (fuente única de la regla, sin duplicarla) —
     * NO expone acción de re-firma aquí: esa capacidad de autoservicio para el colaborador (fuera
     * de la ficha admin de RH) no existe todavía en el Portal, es una pieza aparte si se decide
     * construirla.
     */
    public function reaperturasPendientes(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['count' => 0, 'items' => []]);
        }

        $items = app(AcuseReopeningService::class)->pendientesDeRefirma($colaborador->id);

        return response()->json([
            'count' => $items->count(),
            'items' => $items,
        ]);
    }

    // ── Detalle de OT ───────────────────────────────────────────────────────

    /**
     * Detalle de una OT del colaborador (por {origen, id}). Delega en
     * OrdenTrabajoUnifiedService::detail (que auto-resuelve WO/task y ya scopea por
     * colaborador). Devuelve la OT, la evidencia existente, el checklist de evidencia
     * requerida (con flags de dBm/firma y estado subido) y el estado de firmas.
     */
    public function otDetalle(Request $request, string $origen, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $detalle = app(OrdenTrabajoUnifiedService::class)->detail($id, $colaborador->id);
        if (! $detalle) {
            return response()->json(['message' => 'OT no encontrada.'], 404);
        }

        $origenReal   = $detalle['origen']; // work_order | task (autoridad del servicio)
        $subidos      = collect($detalle['evidencias'])->pluck('type_id')->map(fn ($v) => (int) $v)->unique();
        $firmas       = app(SignatureService::class)->signerTypesFor($origenReal, $id);
        $hayFirmaClie = in_array('client', $firmas, true);

        // Handoff a activaciones (E2): existe fila en talento_work_order_activations.
        $handoff = DB::table('talento_work_order_activations')
            ->where($origenReal === 'task' ? 'tarea_id' : 'work_order_id', $id)
            ->exists();

        // Flags por tipo de evidencia requerido (dBm / firma / justificación / varias).
        $reqIds = collect($detalle['evidencias_requeridas'])->pluck('id')->map(fn ($v) => (int) $v)->all();
        $flags  = DB::table('talento_evidence_types')
            ->whereIn('id', $reqIds ?: [0])
            ->get(['id', 'es_lectura_dbm', 'es_firma', 'permite_varias', 'requiere_justificacion'])
            ->keyBy('id');

        $checklist = collect($detalle['evidencias_requeridas'])->map(function ($r) use ($subidos, $flags, $hayFirmaClie) {
            $id  = (int) $r->id;
            $f   = $flags[$id] ?? null;
            $esFirma = (bool) ($f->es_firma ?? $r->es_firma ?? false);
            // Un requisito de firma se satisface con la firma del cliente (signature-pad)
            // o con media de ese tipo; el resto, sólo con media subida.
            $subido = $subidos->contains($id) || ($esFirma && $hayFirmaClie);
            return [
                'evidence_type_id'      => $id,
                'nombre'                => $r->nombre,
                'es_firma'              => $esFirma,
                'es_lectura_dbm'        => (bool) ($f->es_lectura_dbm ?? false),
                'permite_varias'        => (bool) ($f->permite_varias ?? false),
                'requiere_justificacion'=> (bool) ($f->requiere_justificacion ?? false),
                'subido'                => $subido,
            ];
        })->values();

        return response()->json([
            'ot' => [
                'id'           => $detalle['id'],
                'folio'        => $detalle['folio'],
                'origen'       => $origenReal,
                'tipo'         => $detalle['tipo'],
                'status'       => $detalle['status'],
                'cliente'      => $detalle['cliente'],
                'direccion'    => $detalle['direccion'],
                'telefono'     => $detalle['telefono'],
                'es_prospecto' => $detalle['es_prospecto'] ?? false,
                'notas'        => $detalle['notas'] ?? null,
                'nota_tecnico' => $detalle['nota_tecnico'] ?? null,
                'scheduled_at' => $detalle['scheduled_at'] ?? null,
            ],
            'evidencias' => $detalle['evidencias'],
            'checklist'  => $checklist,
            // #1202: campos de la plantilla que se capturan al cerrar y materiales usados (o null).
            'plantilla'  => $detalle['plantilla'] ?? null,
            'firmas'     => [
                'technician' => in_array('technician', $firmas, true),
                'client'     => $hayFirmaClie,
            ],
            'handoff'    => $handoff,
        ]);
    }

    /**
     * E2 — Aceptar OT y handoff a activaciones (diferido).
     *
     * NO invoca FieldFlowService::accept (state-machine WO-only). Con la OT completada
     * y AMBAS firmas (técnico + cliente) verificadas por tarea_id/work_order_id, registra
     * la fila en talento_work_order_activations como artefacto de handoff y deja la OT
     * "en espera de activación". NO dispara confirmActivation (le toca a activaciones).
     * Idempotente: no duplica la fila de activación.
     */
    public function aceptarOt(Request $request, string $origen, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $detalle = app(OrdenTrabajoUnifiedService::class)->detail($id, $colaborador->id);
        if (! $detalle) {
            return response()->json(['message' => 'OT no encontrada.'], 404);
        }
        if ($detalle['status'] !== 'completed') {
            return response()->json(['message' => 'La OT debe estar completada para aceptar.', 'status_code' => 422], 422);
        }

        $origenReal = $detalle['origen'];
        $firmas     = app(SignatureService::class)->signerTypesFor($origenReal, $id);
        if (! in_array('technician', $firmas, true)) {
            return response()->json(['message' => 'Falta la firma del técnico.'], 422);
        }
        if (! in_array('client', $firmas, true)) {
            return response()->json(['message' => 'Falta la firma del cliente.'], 422);
        }

        $fkCol = $origenReal === 'task' ? 'tarea_id' : 'work_order_id';
        $exists = DB::table('talento_work_order_activations')->where($fkCol, $id)->exists();
        if (! $exists) {
            DB::table('talento_work_order_activations')->insert([
                $fkCol         => $id,
                'requested_at' => now(),
                'created_at'   => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'handoff' => true,
            'message' => 'OT completada y firmada — en espera de activación.',
        ]);
    }

    // ── Iniciar / Completar ─────────────────────────────────────────────────

    /** Inicia la OT (pending → in_progress). Delega en el servicio. */
    public function iniciarOt(Request $request, string $origen, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }
        $res = app(OrdenTrabajoUnifiedService::class)->iniciar($id, $colaborador->id);
        return response()->json($res, $res['success'] ? 200 : ($res['status_code'] ?? 422));
    }

    /**
     * Completa la OT. El servicio gatea evidencia obligatoria + umbral dBm; si faltan,
     * responde 422 con el mensaje y la lista de faltantes (no cierra la OT).
     */
    public function completarOt(Request $request, string $origen, int $id)
    {
        $data = $request->validate(['nota_tecnico' => 'nullable|string|max:2000']);
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }
        $res = app(OrdenTrabajoUnifiedService::class)->completar($id, $colaborador->id, $data);
        return response()->json($res, $res['success'] ? 200 : ($res['status_code'] ?? 422));
    }

    /** #1202: datos de la plantilla que se capturan al cerrar (campos y materiales usados). */
    public function guardarDatosCierre(Request $request, string $origen, int $id)
    {
        $request->validate(['datos' => 'nullable|array', 'checklist' => 'nullable|array']);
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }
        $res = app(OrdenTrabajoUnifiedService::class)->guardarDatosCierre(
            $id, $colaborador->id, (array) $request->input('datos', []), (array) $request->input('checklist', []), (int) auth()->id()
        );

        return response()->json(
            $res['success'] ? ['plantilla' => $res['data']] : collect($res)->except(['success', 'status_code'])->all(),
            $res['success'] ? 200 : ($res['status_code'] ?? 422)
        );
    }

    // ── Evidencia anti-fraude ─────────────────────────────────────────────────

    /**
     * Sube evidencia capturada en vivo. El servidor QUEMA la marca de agua (GD:
     * técnico + timestamp de servidor + coords + precisión) sobre la imagen antes de
     * persistirla, sella server_captured_at y delega en subirEvidencia con
     * source='portal_web'. El GPS llega como campos del form (no EXIF). El watermark
     * del cliente es sólo preview; la evidencia sale watermarkeada del servidor.
     */
    public function subirEvidenciaOt(Request $request, string $origen, int $id)
    {
        $data = $request->validate([
            'foto'             => 'required|image|max:8192',
            'evidence_type_id' => 'required|integer',
            'lat'              => 'required|numeric|between:-90,90',
            'lng'              => 'required|numeric|between:-180,180',
            'accuracy'         => 'nullable|numeric|min:0',
            'potencia_dbm'     => 'nullable|numeric|between:-60,10',
            'justificacion'    => 'nullable|string|max:1000',
            'client_uuid'      => 'nullable|string|max:36',
            'is_mock_location' => 'nullable|boolean',
            'origen_captura'   => 'nullable|in:camara,galeria',
            'longitud_onda_nm' => 'nullable|in:1490,1310',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $file = $request->file('foto');

        // Marca de agua autoritativa del servidor (GD). No bloquea si la imagen no es
        // decodificable; el resto del anti-fraude (cámara viva, GPS de form, timestamp
        // de servidor) sigue vigente.
        $tecnico = $colaborador->user?->name ?: ('Colaborador #' . $colaborador->id);
        $acc     = isset($data['accuracy']) ? round((float) $data['accuracy']) : null;
        $this->quemarWatermark($file->getRealPath(), [
            'Talento Meganet - ' . $tecnico,
            now()->format('Y-m-d H:i:s') . ' (servidor)',
            'GPS ' . round((float) $data['lat'], 6) . ', ' . round((float) $data['lng'], 6)
                . ($acc !== null ? ' +-' . $acc . 'm' : ''),
        ]);

        $payload = [
            'evidence_type_id' => (int) $data['evidence_type_id'],
            'lat'              => (float) $data['lat'],
            'lng'              => (float) $data['lng'],
            'accuracy'         => $data['accuracy'] ?? null,
            'potencia_dbm'     => $data['potencia_dbm'] ?? null,
            'justificacion'    => $data['justificacion'] ?? null,
            'client_uuid'      => $data['client_uuid'] ?? null,
            'is_mock_location' => (bool) ($data['is_mock_location'] ?? false),
            'origen_captura'   => $data['origen_captura'] ?? null,
            'longitud_onda_nm' => $data['longitud_onda_nm'] ?? null,
            'source'           => 'portal_web',
        ];

        $res = app(OrdenTrabajoUnifiedService::class)
            ->subirEvidencia($id, $colaborador->id, $payload, $file, (int) $request->user()->id);

        return response()->json($res, $res['success'] ? 201 : ($res['status_code'] ?? 422));
    }

    // ── Firmas (técnico / cliente) ────────────────────────────────────────────

    /**
     * Guarda la firma (técnico o cliente) por {origen, id} vía SignatureService, que
     * escribe en talento_work_order_signatures por tarea_id/work_order_id. El origen
     * autoritativo lo resuelve el servicio (findLight, que además scopea por colaborador
     * → ownership). Re-firmar sobreescribe (UNIQUE por signer_type).
     */
    public function guardarFirma(Request $request, string $origen, int $id)
    {
        $data = $request->validate([
            'signer_type'    => 'required|in:technician,client',
            'signature_data' => 'required|string',
            'lat'            => 'nullable|numeric|between:-90,90',
            'lng'            => 'nullable|numeric|between:-180,180',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
        }

        $light = app(OrdenTrabajoUnifiedService::class)->findLight($id, $colaborador->id);
        if (! $light) {
            return response()->json(['message' => 'OT no encontrada.'], 404);
        }
        $origenReal = $light->is_task ? 'task' : 'work_order';

        app(SignatureService::class)->store(
            $origenReal,
            $id,
            $data['signer_type'],
            $data['signature_data'],
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null,
            null,
            (int) $request->user()->id
        );

        return response()->json(['ok' => true, 'signer_type' => $data['signer_type']], 201);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** Quema una barra semitransparente con líneas de texto al pie de la imagen (GD). */
    private function quemarWatermark(string $path, array $lineas): void
    {
        if (! function_exists('imagecreatefromjpeg')) {
            return;
        }
        $img = @imagecreatefromjpeg($path) ?: @imagecreatefrompng($path);
        if (! $img) {
            return; // no bloquea el flujo si no se puede decodificar
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $lineH = 18;
        $barH  = $lineH * count($lineas) + 12;

        $overlay = imagecreatetruecolor($w, $barH);
        $black   = imagecolorallocate($overlay, 0, 0, 0);
        imagefilledrectangle($overlay, 0, 0, $w, $barH, $black);
        imagecopymerge($img, $overlay, 0, max(0, $h - $barH), 0, 0, $w, $barH, 50);

        $white = imagecolorallocate($img, 255, 255, 255);
        $y = $h - $barH + 6;
        foreach ($lineas as $ln) {
            // La fuente built-in es Latin-1; transliteramos acentos para no ensuciar.
            $txt = @iconv('UTF-8', 'ASCII//TRANSLIT', (string) $ln) ?: (string) $ln;
            imagestring($img, 3, 8, $y, $txt, $white);
            $y += $lineH;
        }

        imagejpeg($img, $path, 88);
        imagedestroy($img);
        imagedestroy($overlay);
    }

    private function siteName(?int $siteId): ?string
    {
        if (! $siteId) {
            return null;
        }
        return DB::table('talento_work_sites')->where('id', $siteId)->value('name');
    }

    // ── "Mi dinero" (Bloque 2) — wrappers GET self-scoped, SOLO LECTURA ─────────────────
    // Resuelven el colaborador por la sesión (auth), derivan la ventana con PayWeek (la MISMA
    // con la que se le paga) y delegan en el backend existente. Cero cálculo/agregación en el
    // front: los subtotales, el neto y "pagado" se calculan/agrupan aquí (server-side).

    /** Ventana PayWeek del período pedido (?period_start=YYYY-MM-DD); default = semana vigente. */
    private function dineroWindow(Request $request): array
    {
        $ps = $request->query('period_start');
        return $ps
            ? PayWeek::boundsFor(Carbon::parse($ps)->copy()->addDay())
            : PayWeek::current();
    }

    /**
     * "Mi calidad" (Fase 1 del dashboard por rol, llamada Irving 2026-10-08)
     * — garantías/calidad del PROPIO técnico. Wrapper self-scoped sobre
     * DashboardService::calidadTecnico(), que a su vez reusa
     * dailyProduction() (el mismo origen de datos que ya grafica el admin en
     * TalentoDashboard.vue) — cero cálculo nuevo, solo resumido para una
     * tarjeta. El colaborador SIEMPRE se resuelve por el Actor de la
     * sesión — nadie puede pedir los datos de otro por esta ruta.
     */
    public function miCalidad(Request $request, \App\Modules\Addons\Talento\Services\DashboardService $service)
    {
        $this->authorize('talento.warranty.view');
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);

        $dias = (int) ($request->query('dias', 180));
        $data = $service->calidadTecnico($col->id, $dias);

        // Fase 4 (2026-10-08/09) — "a dónde debo ir hoy" solo para técnico de
        // track externa; de planta no viaja a clientes, no paga el query extra.
        $data['es_externo'] = $this->currentActor($request)->esTecnicoExterno();
        if ($data['es_externo']) {
            $data['mapa'] = $service->mapaTecnico($col->id);
        }

        // Fase 3 (2026-10-13) — faltaba en técnico: el motor de reglas ya
        // mide 'tecnico' (TalentoWeeklyRuleEvaluationService), pero nadie lo
        // exponía aquí (solo misVentas() lo tenía). Mismo método genérico
        // que ya usa vendedor, sin duplicar lógica.
        $data['regla_desempeno'] = $service->reglaDesempeno($col->id);

        return response()->json($data);
    }

    /**
     * "Mi progreso" del Mostrador (Fase 3 del dashboard por rol). Self-scoped
     * por auth()->id() — DashboardService::progresoMostrador() filtra por
     * payments.add_by/tickets.assigned_to, no por colaborador_id, pero igual
     * se exige tener ficha activa (mismo candado que miCalidad()).
     */
    public function miProgresoMostrador(Request $request, \App\Modules\Addons\Talento\Services\DashboardService $service)
    {
        $this->authorize('payments_capture_manage');
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);

        $dias = (int) ($request->query('dias', 30));
        $data = $service->progresoMostrador(auth()->id(), $dias);

        // Fase 3 (2026-10-13) — mismo hueco que técnico: el motor ya mide
        // 'mostrador', faltaba exponerlo aquí.
        $data['regla_desempeno'] = $service->reglaDesempeno($col->id);

        return response()->json($data);
    }

    /**
     * "Mi equipo" (Fase 5 del dashboard por rol) — pedido directo de
     * Irving: el admin ve a su equipo, el super admin ve a todos. El
     * candado real (supervisor_id forzado, o rol super-admin) vive en
     * Actor::esSuperAdminTalento()/tieneEquipo() (gate del nav) +
     * DashboardService::equipoProgreso() (el propio query ignora
     * cualquier id que no sea el del actor en sesión).
     */
    public function miEquipoProgreso(Request $request, \App\Modules\Addons\Talento\Services\DashboardService $service)
    {
        $actor   = $this->currentActor($request);
        $col     = $actor->talento();
        $verTodo = $actor->esSuperAdminTalento();
        // El super admin ve a todos aunque no tenga ficha propia (los admins de hoy no la
        // tienen y la sección les salía en blanco); el supervisor sí la necesita, porque su
        // equipo se resuelve por supervisor_id.
        if (! $col && ! $verTodo) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);

        abort_unless($verTodo || $actor->tieneEquipo(), 403, 'No tienes equipo a tu cargo.');

        $dias = (int) ($request->query('dias', 30));
        return response()->json($service->equipoProgreso($col?->id, $verTodo, $dias));
    }

    /**
     * Penalizaciones del equipo (2026-10-20). El supervisor no tenía pantalla para
     * confirmar las penalizaciones de su equipo: la API lo permitía, pero el único botón
     * estaba en /talento/reglas-desempeno, que es de admin. "Por confirmar" son las
     * evaluaciones semanales en penalty_pending; "recientes", las ya aplicadas de los
     * últimos 60 días con su estado. Supervisor = solo sus subordinados directos (nunca
     * él mismo); super admin = todos, igual que "Mi equipo".
     */
    public function equipoPenalizaciones(Request $request)
    {
        $actor = $this->currentActor($request);
        $ids = null;
        if (! $actor->esSuperAdminTalento()) {
            abort_unless($actor->tieneEquipo(), 403, 'No tienes equipo a tu cargo.');
            $ids = $actor->talento()->subordinados()->pluck('id');
        }
        $nombre = fn ($col) => trim(($col?->user?->name ?? '') . ' ' . ($col?->user?->father_last_name ?? '')) ?: '—';

        $porConfirmar = \App\Modules\Addons\Talento\Models\TalentoWeeklyRuleEvaluation::with(['colaborador.user', 'rule', 'penaltyType'])
            ->where('outcome', 'penalty_pending')
            ->when($ids, fn ($q, $v) => $q->whereIn('colaborador_id', $v))
            ->orderByDesc('week_start')
            ->limit(100)
            ->get()
            ->map(fn ($e) => [
                'id'           => $e->id,
                'colaborador'  => $nombre($e->colaborador),
                'regla'        => $e->rule?->name,
                'metric_type'  => $e->rule?->metric_type,
                'week_start'   => $e->week_start?->toDateString(),
                'week_end'     => $e->week_end?->toDateString(),
                'unidades'     => $e->sales_count,
                'prospectos'   => $e->prospects_count,
                'piso'         => $e->rule?->min_sales,
                'tipo'         => $e->penaltyType?->name,
                'monto'        => (float) ($e->penalty_amount ?? 0),
            ]);

        $recientes = \App\Modules\Addons\Talento\Models\TalentoPenalty::with(['colaborador.user', 'penaltyType', 'appliedByColaborador.user', 'appeal'])
            ->when($ids, fn ($q, $v) => $q->whereIn('colaborador_id', $v))
            ->where('created_at', '>=', now()->subDays(60))
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn ($p) => [
                'id'          => $p->id,
                'colaborador' => $nombre($p->colaborador),
                'tipo'        => $p->penaltyType?->name,
                'monto'       => (float) $p->amount,
                'status'      => $p->status,
                'aplicado_por'=> $nombre($p->appliedByColaborador),
                'fecha'       => $p->created_at?->toDateString(),
            ]);

        return response()->json([
            'ver_todo'      => $ids === null,
            'por_confirmar' => $porConfirmar,
            'recientes'     => $recientes,
        ]);
    }

    /** Confirmar desde el portal = el mismo camino que la pantalla de admin (mismo cargo, mismas reglas). */
    public function equipoConfirmarPenalizacion(Request $request, int $id)
    {
        return app(TalentoReglaDesempenoController::class)->confirmarPenalizacion($request, $id);
    }

    /** 1. Cuenta corriente: ledger del período AGRUPADO POR CONCEPTO + neto (server-side). */
    public function dineroCuenta(Request $request)
    {
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);
        $w = $this->dineroWindow($request);

        $cuenta = app(CompensacionService::class)->cuentaCorriente($col->id, $w);

        $etapas = app(CompensacionService::class)->etapas($col->id, $w);

        return response()->json(array_merge([
            'period_start'  => $w['period_start'],
            'period_end'    => $w['period_end'],
            'regime'        => $w['regime'],
        ], $cuenta, $etapas ? ['etapas' => $etapas] : []));
    }

    /** 2. Desglose: cuota, valor por unidad, unidades, sobreproducción (reusa LiquidationService::breakdown). */
    public function dineroDesglose(Request $request)
    {
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);
        $w = $this->dineroWindow($request);

        return response()->json(app(LiquidationService::class)->breakdown($col->id, $w));
    }

    /** 3. Fondo de ahorro: acumulado, objetivo, aporte semanal, authorized, progreso (reusa modelo/accessors). */
    public function dineroFondo(Request $request)
    {
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);
        $w = $this->dineroWindow($request);

        return response()->json(self::fondoDe($col->id, $w));
    }

    /** Fondos de ahorro de un colaborador en una semana. Lo usa también la app (TalentoMobileEquipoController). */
    public static function fondoDe(int $colaboradorId, array $w): array
    {
        $fondos = TalentoFund::where('colaborador_id', $colaboradorId)->get()->map(fn ($f) => [
            'purpose'          => $f->purpose,
            'accumulated'      => round((float) $f->accumulated, 2),
            'target'           => round((float) $f->target_amount, 2),
            'weekly_deduction' => round((float) $f->weekly_deduction, 2),
            'authorized'       => (bool) $f->authorized,
            'status'           => $f->status,
            'progress_pct'     => $f->progressPct(),
            'weeks_remaining'  => $f->weeksRemaining(),
        ])->values();

        // Aporte del período (asientos fund_contribution del ledger en esta ventana).
        $aportePeriodo = round((float) TalentoLedgerEntry::where('colaborador_id', $colaboradorId)
            ->where('concept', 'fund_contribution')
            ->where('period_start', $w['period_start'])->where('period_end', $w['period_end'])
            ->sum('amount'), 2);

        return [
            'period_start'   => $w['period_start'],
            'period_end'     => $w['period_end'],
            'fondos'         => $fondos,
            'aporte_periodo' => $aportePeriodo,
            'naturaleza'     => 'ahorro recuperable, no penalización',
        ];
    }

    /** 4. Préstamos (SOLO LECTURA): original, saldo, pagado (server-side), repago semanal. */
    public function dineroPrestamos(Request $request)
    {
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);
        $w = $this->dineroWindow($request);

        return response()->json(self::prestamosDe($col->id, $w));
    }

    /** Préstamos de un colaborador y su abono de la semana. Lo usa también la app (TalentoMobileEquipoController). */
    public static function prestamosDe(int $colaboradorId, array $w): array
    {
        $prestamos = TalentoLoan::where('colaborador_id', $colaboradorId)->get()->map(fn ($l) => [
            'reason'           => $l->reason,
            'amount'           => round((float) $l->amount, 2),                          // original
            'balance'          => round((float) $l->balance, 2),                         // saldo pendiente
            'paid'             => round((float) $l->amount - (float) $l->balance, 2),    // PAGADO (server-side)
            'repayment_weekly' => round((float) $l->repayment_weekly, 2),
            'status'           => $l->status,
            'weeks_remaining'  => $l->weeksRemaining(),
        ])->values();

        // Repago del período (asientos loan_repayment del ledger en esta ventana).
        $repagoPeriodo = round((float) TalentoLedgerEntry::where('colaborador_id', $colaboradorId)
            ->where('concept', 'loan_repayment')
            ->where('period_start', $w['period_start'])->where('period_end', $w['period_end'])
            ->sum('amount'), 2);

        return [
            'period_start'   => $w['period_start'],
            'period_end'     => $w['period_end'],
            'prestamos'      => $prestamos,
            'repago_periodo' => $repagoPeriodo,
            'solo_consulta'  => true,
        ];
    }

    /**
     * Mi material — custodia de equipos del colaborador (SOLO LECTURA, self-scoped por Actor).
     *
     * Reusa el backend de Inventario (InventoryService sobre inventory_item_stocks / inventory_movements).
     * El user_id sale del Actor (resolveColaborador → colaborador->user_id), JAMÁS de un {id} de URL → IDOR cerrado.
     * ⚠️ El "valor de reposición" es INFORMATIVO (costo de referencia del equipo), NO un adeudo: hoy NO existe
     *    vínculo custodia→nómina, nada se descuenta. (El cobro por material solo ocurre en finiquito, SettlementService.)
     */
    public function material(Request $request)
    {
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);
        $userId = $col->user_id;

        $inv = new InventoryService();

        $itemView = function ($item): array {
            if (! $item) return ['equipo' => '—', 'tipo' => null, 'categoria' => null, 'serie' => null];

            return [
                'equipo'    => $item->name,
                'tipo'      => optional($item->inventory_item_type)->name,
                'categoria' => optional($item->inventory_item_type)->categoria, // herramienta | material | null
                'serie'     => $item->serial_number_enable ? $item->serial_number : null,
            ];
        };

        // 1. En custodia (aceptados, stock > 0). valor_reposicion = costo de referencia, INFORMATIVO.
        $enCustodia = $inv->getItemsAcceptedByUser($userId)
            ->load('inventory_item.inventory_item_type')
            ->filter(fn ($s) => (float) $s->current_stock > 0)
            ->map(fn ($s) => array_merge($itemView($s->inventory_item), [
                'cantidad'         => (int) $s->current_stock,
                'condicion'        => $s->condition,
                'valor_reposicion' => round((float) $s->unit_cost, 2),
                'fecha_asignacion' => optional($s->created_at)->toDateTimeString(),
                'estado'           => 'en_custodia',
            ]))->values();

        // 2. Pendientes de aceptar (movimientos de Entrada en estado pending).
        $pendientes = $inv->getItemsPendingByUser($userId)
            ->load('inventory_item.inventory_item_type')
            ->map(fn ($m) => array_merge($itemView($m->inventory_item), [
                'cantidad'         => (int) $m->quantity,
                'fecha_asignacion' => optional($m->created_at)->toDateTimeString(),
                'estado'           => 'pendiente_aceptar',
            ]))->values();

        // 3. Historial de movimientos (Salida del colaborador = devolución).
        $historial = $inv->getLastActionsByUser($userId)
            ->load('inventory_item.inventory_item_type')
            ->map(fn ($m) => array_merge($itemView($m->inventory_item), [
                'tipo_movimiento' => $m->type,        // Entrada | Salida
                'cantidad'        => (int) $m->quantity,
                'estado_mov'      => $m->status,       // accepted | pending | rejected
                'descripcion'     => $m->description,
                'fecha'           => optional($m->created_at)->toDateTimeString(),
            ]))->values();

        return response()->json([
            'en_custodia'        => $enCustodia,
            'pendientes_aceptar' => $pendientes,
            'historial'          => $historial,
            'nota_valor'         => 'El valor de reposición es informativo (costo de referencia del equipo). No es un adeudo ni se descuenta.',
            'solo_consulta'      => true,
        ]);
    }

    /**
     * Mis prospectos — prospectos CRM del colaborador vendedor (SOLO LECTURA, self-scoped por Actor).
     *
     * Reusa el backend de Vendedores/CRM (crm_lead_information.owner_id = users.id, NO sellers.id —
     * mismo criterio que TalentoVentasController y Seller::getSales()), sin duplicar tablas ni
     * reimplementar el almacenamiento (política de servicios únicos del sistema). El user_id sale
     * del Actor (currentActor->seller()->user_id), JAMÁS de un {id} de URL → IDOR cerrado (a
     * diferencia de ProspectController::getById($id) en Vendedores, que sí lo recibe de la URL).
     */
    public function prospectos(Request $request)
    {
        $seller = $this->currentActor($request)->seller();
        if (! $seller) return response()->json(['error' => 'Sin perfil de vendedor.'], 403);

        $prospectos = DB::table('crm_main_information')
            ->join('crm_lead_information', 'crm_main_information.crm_id', '=', 'crm_lead_information.crm_id')
            ->where('crm_lead_information.owner_id', $seller->user_id)
            ->select(
                'crm_main_information.crm_id',
                'crm_main_information.name',
                'crm_main_information.father_last_name',
                'crm_main_information.mother_last_name',
                'crm_main_information.email',
                'crm_main_information.phone',
                'crm_main_information.phone2',
                'crm_main_information.address',
                'crm_lead_information.crm_status',
                'crm_lead_information.score',
                'crm_lead_information.source',
                'crm_lead_information.last_contacted',
                'crm_lead_information.instalation_date',
                'crm_lead_information.created_at'
            )
            ->orderByDesc('crm_lead_information.created_at')
            ->get();

        return response()->json([
            'prospectos'    => $prospectos,
            'solo_consulta' => true,
        ]);
    }

    // ── Mis documentos (expediente) — self-scoped por Actor (item #9990813) ────────────────────
    // Reusa el mismo cálculo de estado de firma que la ficha admin (SignatureSlotStatus::describir,
    // extraída de TalentoEmployeeDocumentController::resolveEstadoFirma() SIN tocar ese controller
    // ya aprobado) y la misma validación de imagen de firma (SignatureImageInput::resolve()).

    private const FIRMA_DISK_PREFIX = 'private/talento/firmas/';

    /** Lista los documentos del colaborador autenticado: pendientes de firma primero, luego firmados. */
    public function documentos(Request $request)
    {
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);

        $documentos = TalentoEmployeeDocument::where('colaborador_id', $col->id)
            ->with(['template:id,name,tipo,requires_signature', 'template.signatureSlots'])
            ->orderBy('id')
            ->get(['id', 'colaborador_id', 'template_id', 'status', 'generated_at', 'signed_at', 'signature_method', 'rendered_html']);

        $firmasPorDoc = TalentoEmployeeDocumentSignature::whereIn('employee_document_id', $documentos->pluck('id'))
            ->get()
            ->groupBy('employee_document_id');

        $documentos = $documentos->map(function (TalentoEmployeeDocument $doc) use ($firmasPorDoc) {
            return $this->documentoResumen($doc, $firmasPorDoc->get($doc->id) ?? collect());
        });

        $ordenados = $documentos->sortBy([
            ['pendiente_firma', 'desc'],
            ['generated_at', 'desc'],
        ])->values();

        return response()->json(['data' => $ordenados]);
    }

    /** Detalle de un documento propio. 404 si docId no pertenece al colaborador (anti-IDOR). */
    public function documentoDetalle(Request $request, $docId)
    {
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);

        $doc = TalentoEmployeeDocument::where('colaborador_id', $col->id)
            ->where('id', $docId)
            ->with(['template:id,name,tipo,requires_signature', 'template.signatureSlots'])
            ->first();
        if (! $doc) return response()->json(['message' => 'Documento no encontrado.'], 404);

        $firmas = TalentoEmployeeDocumentSignature::where('employee_document_id', $doc->id)->get();

        return response()->json($this->documentoResumen($doc, $firmas) + [
            'pdf_url' => "/talento/portal/documentos/{$doc->id}/pdf",
        ]);
    }

    /**
     * Descarga/visualiza el documento ya generado (mismo camino que
     * TalentoEmployeeDocumentController::show(): reinyecta el CSS actual sobre el HTML congelado
     * en BD — no hay generador de PDF real en el módulo, el documento es HTML listo para
     * abrir/imprimir desde el navegador).
     */
    public function documentoPdf(Request $request, $docId)
    {
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);

        $documento = TalentoEmployeeDocument::where('colaborador_id', $col->id)
            ->where('id', $docId)
            ->first();
        if (! $documento) return response()->json(['message' => 'Documento no encontrado.'], 404);

        $html = app(TemplateRenderService::class)->reinjectCurrentCss($documento->rendered_html);

        return response($html, 200)->header('Content-Type', 'text/html');
    }

    /**
     * Firma/acusa un documento propio. Reusa SignatureImageInput::resolve() para decodificar y
     * validar la imagen (misma regla que el endpoint admin) y escribe en
     * talento_employee_document_signatures con la MISMA metadata legal (item #9990805) que
     * TalentoEmployeeDocumentController::sign() — no se toca ese controller, se recalcula aquí con
     * SignatureMetadata (extraída para este fin).
     *
     * Anti-escalada: si la plantilla declara slots, el colaborador SOLO puede firmar el/los suyo(s)
     * (firmante_tipo = 'colaborador') — el slot 'empresa/admin' sigue siendo exclusivo de la ficha
     * admin (TalentoEmployeeDocumentController::sign()), nunca queda accesible por autoservicio.
     */
    public function firmarDocumento(Request $request, $docId)
    {
        $col = $this->resolveColaborador($request);
        if (! $col) return response()->json(['error' => 'Sin perfil de colaborador activo.'], 403);

        $documento = TalentoEmployeeDocument::where('colaborador_id', $col->id)
            ->where('id', $docId)
            ->with('template.signatureSlots')
            ->first();
        if (! $documento) return response()->json(['message' => 'Documento no encontrado.'], 404);

        $slots = $documento->template->signatureSlots ?? collect();
        $slotKey = null;

        if ($slots->isNotEmpty()) {
            $request->validate(['slot_key' => 'required|string']);
            $slotKey = $request->input('slot_key');
            $slot = $slots->firstWhere('key', $slotKey);
            abort_unless($slot, 422, 'El slot de firma indicado no existe en esta plantilla.');
            abort_unless($slot->firmante_tipo === 'colaborador', 403, 'Este recuadro de firma no corresponde al colaborador.');
        }

        $imagen = SignatureImageInput::resolve($request);
        $trazos = $imagen['metodo'] === 'drawn' ? $request->input('trazos') : null;
        $urlBase = "/talento/portal/documentos/{$documento->id}/firma";

        $path = self::FIRMA_DISK_PREFIX . "{$col->id}/{$documento->id}_" . ($slotKey ? "{$slotKey}_" : '') . time() . '.' . $imagen['extension'];
        Storage::disk('local')->put($path, $imagen['binario']);

        if ($slotKey) {
            $firma = TalentoEmployeeDocumentSignature::firstOrNew([
                'employee_document_id' => $documento->id,
                'slot_key' => $slotKey,
            ]);
            $anterior = $firma->signature_path;
            $firma->fill([
                'signature_path' => $path,
                'signed_at' => now(),
                'signed_by' => $request->user()->id,
                'signature_method' => $imagen['metodo'],
                'hash_documento' => hash('sha256', $documento->rendered_html ?? ''),
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'dispositivo' => SignatureMetadata::dispositivo($request->userAgent()),
                'trazos' => $trazos,
                'geolocalizacion' => SignatureMetadata::geolocalizacion($request->input('geolocalizacion')),
            ])->save();

            if ($anterior && $anterior !== $path && Storage::disk('local')->exists($anterior)) {
                Storage::disk('local')->delete($anterior);
            }

            return response()->json([
                'id' => $documento->id,
                'slot_key' => $slotKey,
                'signed_at' => $firma->signed_at,
                'signature_method' => $firma->signature_method,
                'signature_url' => "{$urlBase}?slot_key={$slotKey}",
            ]);
        }

        $anterior = $documento->signature_path;
        $documento->update([
            'signature_path' => $path,
            'signed_at' => now(),
            'signed_by' => $request->user()->id,
            'signature_method' => $imagen['metodo'],
        ]);

        if ($anterior && $anterior !== $path && Storage::disk('local')->exists($anterior)) {
            Storage::disk('local')->delete($anterior);
        }

        return response()->json([
            'id' => $documento->id,
            'signed_at' => $documento->signed_at,
            'signature_method' => $documento->signature_method,
            'signature_url' => $urlBase,
        ]);
    }

    /** Shape compartido de resumen de documento (lista y detalle), construido con SignatureSlotStatus::describir(). */
    private function documentoResumen(TalentoEmployeeDocument $doc, $firmasDocColeccion): array
    {
        $urlBase = "/talento/portal/documentos/{$doc->id}/firma";
        [$statusFirma, $signatureSlots] = SignatureSlotStatus::describir($doc, $urlBase, $firmasDocColeccion);

        return [
            'id' => $doc->id,
            'template_id' => $doc->template_id,
            'nombre' => $doc->template->name,
            'tipo' => $doc->template->tipo ?? null,
            'status' => $doc->status,
            'status_efectivo' => $statusFirma['pendiente_firma'] ? 'pendiente' : $doc->status,
            'generated_at' => $doc->generated_at,
            'requiere_firma' => $statusFirma['requiere_firma'],
            'firmado' => $statusFirma['firmado'],
            'pendiente_firma' => $statusFirma['pendiente_firma'],
            'signed_at' => $statusFirma['signed_at'],
            'signature_slots' => $signatureSlots,
        ];
    }

    /** Actor del portal — resuelto y cacheado UNA vez por request (punto único de identidad). */
    private ?Actor $portalActor = null;

    private function currentActor(Request $request): Actor
    {
        return $this->portalActor ??= Actor::for($request->user());
    }

    /**
     * Colaborador Talento del usuario autenticado. Repuntado al Actor (DRY): los ~16 call-sites de
     * los Bloques 1-2 siguen usando resolveColaborador() sin cambios; el resolver es el Actor.
     */
    private function resolveColaborador(Request $request): ?TalentoColaborador
    {
        return $this->currentActor($request)->talento();
    }
}
