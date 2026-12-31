<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Modules\Addons\MapaRed\Services\OrdenDesdeMapaService;
use Illuminate\Validation\ValidationException;
use App\Modules\Addons\MapaRed\Services\DropOrdenService;
use App\Http\Controllers\Controller;
use App\Http\Traits\NotificationTrait;
use App\Models\Project;
use App\Models\Task;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrder;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderChecklistItem;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderData;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderTemplate;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\CajaTrabajadaService;
use App\Modules\Addons\Talento\Services\AgendaOrdenesService;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use App\Modules\Addons\Talento\Services\AvisoOrdenColaborador;
use App\Modules\Addons\Talento\Services\ChoqueAgendaOrdenes;
use App\Modules\Addons\Talento\Services\EvaluacionHallazgosService;
use App\Modules\Addons\Talento\Services\GarantiaResponsableService;
use App\Modules\Addons\Talento\Services\CorreccionEvidenciasService;
use App\Modules\Addons\Talento\Services\CorreccionOrdenValidadaService;
use App\Modules\Addons\Talento\Services\IncidenciasOrdenService;
use App\Modules\Addons\Talento\Services\OrdenPendienteService;
use App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService;
use App\Modules\Addons\Talento\Support\Actor;
use App\Modules\Addons\Talento\Support\EsquemaCamposOrden;
use App\Modules\Addons\Talento\Support\OrdenEquipo;
use App\Modules\Addons\Talento\Support\AsignacionEquipo;
use App\Modules\Addons\Talento\Support\AreaColaborador;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Services\EquiposService;
use App\Modules\Addons\Talento\Support\OrdenReferencia;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use App\Modules\Addons\Talento\Services\CalificacionTrabajoService;

class TalentoWorkOrderController extends Controller
{
    use NotificationTrait;

    /**
     * #1915 (S4.1): ids de talento_colaboradores cuyas órdenes puede ver/tocar el usuario actual.
     * null = todas (rol alto); [] = ninguna. Todo sale de AlcanceSupervisionService vía AlcanceOrdenesService.
     */
    private function idsColaboradoresVisibles(): ?array
    {
        return app(AlcanceOrdenesService::class)->colaboradorIdsVisibles(auth()->user());
    }

    /**
     * 403 si la orden (por id o referencia) es de alguien fuera del equipo del usuario. Con $paraValidar
     * cuenta solo su equipo: Mostrador ve y gestiona las órdenes de todos (3-dic-2026), pero validar,
     * calificar y las correcciones le tocan al supervisor del técnico.
     */
    private function abortarSiOrdenAjena($id, bool $paraValidar = false): void
    {
        $ids = $paraValidar
            ? app(AlcanceOrdenesService::class)->colaboradorIdsDelEquipo(auth()->user())
            : $this->idsColaboradoresVisibles();
        if ($ids === null) {
            return;
        }
        [$ordenId, $origen] = $this->ref($id);
        $data = $this->unified->showForAdmin($ordenId, $origen, true);
        if (! $data) {
            return; // el 404 lo da el flujo normal
        }
        abort_unless(
            ($data['colaborador_id'] ?? null) !== null && in_array((int) $data['colaborador_id'], $ids, true),
            403,
            'Esa orden no es de tu equipo.'
        );
    }

    /** Limita una consulta de talento_colaboradores al equipo del usuario (rol alto: todos; sin equipo: nadie). */
    private function limitarAlEquipo($query): void
    {
        $ids = $this->idsColaboradoresVisibles();
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }
    }

    /** 403 si el colaborador al que se asigna/mueve una orden no es del equipo del usuario. */
    private function abortarSiColaboradorAjeno($colaboradorId): void
    {
        $ids = $this->idsColaboradoresVisibles();
        abort_unless($ids === null || in_array((int) $colaboradorId, $ids, true), 403, 'Ese colaborador no es de tu equipo.');
    }

    // Mapeo tipo_id → project_id para tareas campo (Capa 6 refinará con lógica dinámica).
    // Item #1200: solo es respaldo de los 5 tipos viejos; manda talento_work_order_types.project_id.
    // Se retira en #1206 (los ids de dev y prod no coinciden). Público desde #1225: editar el tipo de
    // una orden pendiente mueve el proyecto igual que al crearla.
    public const TYPE_PROJECT_MAP = [
        1 => 2,  // Instalación nueva → INSTALACIONES
        2 => 5,  // Soporte/reparación → REPARACION
        3 => 3,  // Cambio de equipo → ORDEN DE SERVICIO
        4 => 4,  // Reubicación → CAMBIO DE DOMICILIO
        5 => 9,  // Baja/retiro → Planta Externa Garantias
    ];

    public function __construct(
        private OrdenTrabajoUnifiedService $unified,
        private AvisoOrdenColaborador $avisos,
        private EvaluacionHallazgosService $evaluacion,
    ) {}

    public function index()
    {
        $this->authorize('talento.work_orders.view');
        return view('addon-talento::talento.ordenes');
    }

    public function data(Request $request)
    {
        $this->authorize('talento.work_orders.view');

        // #2222: orden por columna con los mismos parámetros que Clientes (order; dir 1 = descendente).
        $request->validate([
            'order' => ['nullable', Rule::in(OrdenTrabajoUnifiedService::ORDEN_COLUMNAS)],
            'dir'   => ['nullable', 'in:0,1'],
        ], [
            'order.in' => 'No se puede ordenar por esa columna.',
        ]);

        $filtros = $request->only(['colaborador_id', 'status', 'type_id', 'from', 'to', 'search', 'prospecto', 'order', 'dir']);

        // #1225: "Ver eliminadas" — solo quien puede eliminar órdenes.
        if ($request->boolean('eliminadas')) {
            $this->authorize('talento.ordenes.eliminar');
            $filtros['eliminadas'] = true;
        }

        $idsVisibles = $this->idsColaboradoresVisibles();
        if ($idsVisibles !== null) {
            if (! empty($filtros['colaborador_id'])) {
                // Pidió un colaborador puntual: debe ser de su equipo (o uno mismo).
                abort_unless(in_array((int) $filtros['colaborador_id'], $idsVisibles, true), 403);
            } elseif (empty($idsVisibles)) {
                // Sin equipo: lista vacía (listForAdmin con [] no filtraría nada).
                return response()->json(['data' => [], 'total' => 0, 'con_incidencia' => 0, 'correcciones_por_revisar' => 0, 'por_validar' => 0]);
            } else {
                // Lista global sin filtro: forzada al equipo — nunca "todos".
                $filtros['colaborador_id'] = $idsVisibles;
            }
        }

        $result = $this->unified->listForAdmin(
            $filtros,
            max(1, (int)($request->per_page ?? 25)),
            (int)($request->query('page', 1))
        );

        // #1326: cuántas órdenes de las que ve esperan atención por una incidencia (botón de la bandeja).
        $result['con_incidencia'] = empty($filtros['eliminadas'])
            ? $this->unified->listForAdmin(['colaborador_id' => $filtros['colaborador_id'] ?? null, 'status' => 'incidencia'], 1, 1)['total']
            : 0;
        // #1286: correcciones que el técnico ya envió y esperan revisión.
        $result['correcciones_por_revisar'] = empty($filtros['eliminadas'])
            ? $this->unified->listForAdmin(['colaborador_id' => $filtros['colaborador_id'] ?? null, 'status' => 'correccion_revisar'], 1, 1)['total']
            : 0;
        // #1286: con la revisión del supervisor encendida, las terminadas que esperan su validación.
        $result['por_validar'] = empty($filtros['eliminadas']) && config('unificacion.interruptores.validacion_separada')
            ? $this->unified->listForAdmin(['colaborador_id' => $filtros['colaborador_id'] ?? null, 'status' => 'completed'], 1, 1)['total']
            : 0;

        return response()->json($result);
    }

    /**
     * GET /talento/api/ordenes/carga?desde=&hasta= — órdenes por día, persona y color de su tipo
     * (item #1158): calendario chico de «Asignar trabajo» y agenda de Talento › Órdenes. Quien
     * gestiona órdenes ve a todos; un supervisor, a sí mismo y a su equipo directo.
     */
    public function carga(Request $request, AgendaOrdenesService $agenda)
    {
        $this->authorize('talento.work_orders.view');

        $data = $request->validate([
            'desde' => 'required|date_format:Y-m-d',
            'hasta' => 'required|date_format:Y-m-d|after_or_equal:desde',
        ]);
        abort_if(Carbon::parse($data['desde'])->diffInDays(Carbon::parse($data['hasta'])) > 62, 422, 'El rango no puede pasar de dos meses.');

        $ids = $this->idsColaboradoresVisibles();
        abort_if($ids !== null && empty($ids), 403);

        return response()->json($agenda->carga($data['desde'], $data['hasta'], $ids));
    }

    /**
     * GET /talento/api/ordenes/horario?fecha=YYYY-MM-DD&colaborador_id=N[&excluir=ID] (18-nov-2026):
     * las medias horas de ese día y cuáles ya tiene ocupadas la persona, para elegir la hora sin
     * encimar órdenes. Misma regla que al guardar (ChoqueAgendaOrdenes) y mismo acceso que «carga».
     * Al reprogramar se manda orden_id en vez de colaborador_id: la persona es quien la tiene asignada.
     */
    public function horario(Request $request, ChoqueAgendaOrdenes $choques)
    {
        $this->authorize('talento.work_orders.view');

        $data = $request->validate([
            'fecha'          => 'required|date_format:Y-m-d',
            'colaborador_id' => 'required_without:orden_id|nullable|integer',
            'orden_id'       => 'nullable|integer',
            'excluir'        => 'nullable|integer',
        ]);

        if (! empty($data['orden_id'])) {
            $task   = Task::whereKey($data['orden_id'])->whereNotNull('talento_type_id')->with('users:users.id')->firstOrFail();
            $userId = $task->users->first()?->id;
            $colaboradorId = $userId ? TalentoColaborador::where('user_id', $userId)->value('id') : null;
            $data['excluir'] = $task->id;
        } else {
            $colaboradorId = (int) $data['colaborador_id'];
            $userId = TalentoColaborador::whereKey($colaboradorId)->value('user_id');
        }
        abort_unless($userId, 404, 'Colaborador no encontrado.');
        $this->abortarSiColaboradorAjeno($colaboradorId);

        return response()->json([
            'franjas' => $choques->franjas((int) $userId, $data['fecha'], $data['excluir'] ?? null),
        ]);
    }

    /**
     * GET /talento/api/ordenes/garantia?type_id=N&client_id=N|ticket_id=N (18-nov-2026): si la orden
     * que se va a crear es la garantía del trabajo de alguien (GarantiaResponsableService), a quién le
     * toca, para dejarlo elegido en el formulario. aplica=false si no es garantía o nadie responde.
     */
    public function garantia(Request $request, GarantiaResponsableService $garantias)
    {
        $this->authorize('talento.work_orders.view');

        $data = $request->validate([
            'type_id'   => 'required|integer',
            'client_id' => 'nullable|integer',
            'ticket_id' => 'nullable|integer',
            'excluir'   => 'nullable|integer',
        ]);
        $clientId = $data['client_id']
            ?? (! empty($data['ticket_id']) ? \App\Models\Ticket::whereKey($data['ticket_id'])->value('customer_lead') : null);
        $resp = $clientId && $garantias->esTipoGarantia((int) $data['type_id'])
            ? $garantias->responsable((int) $clientId, $data['excluir'] ?? null)
            : null;

        return response()->json([
            'aplica'      => (bool) $resp,
            'responsable' => $resp ? collect($resp)->only(['colaborador_id', 'nombre', 'fecha', 'tarea_id', 'tipo', 'activo']) : null,
            'mensaje'     => $resp && $resp['activo'] ? $garantias->mensaje($resp) : null,
        ]);
    }

    /**
     * POST /talento/api/ordenes/{id}/reprogramar — mover una orden pendiente o en curso a otro día
     * con un motivo (item #1158). Quien gestiona órdenes o el supervisor directo de quien la tiene.
     */
    public function reprogramar(Request $request, int $id, AgendaOrdenesService $agenda)
    {
        $data = $request->validate([
            'fecha'  => 'required|date',
            'motivo' => 'required|string|min:5|max:500',
        ], [
            'fecha.required'  => 'Elige el nuevo día.',
            'motivo.required' => 'Escribe por qué se mueve la orden.',
            'motivo.min'      => 'Escribe por qué se mueve la orden.',
        ]);

        $task = Task::whereKey($id)->whereNotNull('talento_type_id')->with('users:users.id')->firstOrFail();

        $this->abortarSiOrdenAjena($id);

        $r = $agenda->reprogramar($task, $data['fecha'], $data['motivo'], auth()->id());
        if (! $r['ok']) {
            return $this->respuestaFalla($r); // error + id de la orden con la que choca (#1227)
        }

        return response()->json($r);
    }

    /**
     * GET /talento/api/clientes-orden?search= — clientes para cambiar el de una orden Pendiente
     * (#1228). Mismo motor que el listado de Clientes; mismo permiso que editar la orden.
     */
    public function clientesOrden(Request $request, OrdenPendienteService $ordenes)
    {
        $this->authorize('talento.ordenes.editar');
        $data = $request->validate(['search' => 'required|string|max:100']);

        return response()->json($ordenes->buscarClientes($data['search']));
    }

    public function prospectosCrm(Request $request)
    {
        $this->authorize('talento.work_orders.manage');

        $data = $request->validate([
            'colaborador_id' => 'nullable|exists:talento_colaboradores,id',
            'search'         => 'nullable|string|max:100',
        ]);

        return response()->json(
            $this->unified->searchProspectosCrm($data['colaborador_id'] ?? null, $data['search'] ?? null)
        );
    }


    /**
     * GET /talento/api/clientes-referencia?search= — item #1200: buscador del «Cliente de
     * referencia (opcional)» del modal "Nueva orden" para planta externa (la caja que reportó un
     * cliente). Mismo permiso que el buscador de prospectos.
     */
    public function clientesReferencia(Request $request)
    {
        $this->authorize('talento.work_orders.manage');

        $data = $request->validate(['search' => 'required|string|min:2|max:100']);

        return response()->json($this->unified->searchClientesReferencia($data['search']));
    }

    /**
     * GET /talento/aviso/{id} — clic en la campanita sobre «Nueva tarea asignada» de una orden de
     * Talento (2026-10-27): si la orden es de quien abre el aviso, se marca leído y se abre en su
     * «Mi día»; si no, sigue a Scheduling como siempre.
     */
    public function abrirAviso(string $id)
    {
        $aviso = auth()->user()->notifications()->where('id', $id)->first();
        abort_if(! $aviso, 404);

        $datos = $this->getNotificationAttributes($aviso);
        $task  = ! empty($datos['task_id']) ? Task::find($datos['task_id']) : null;
        $url   = $task ? Actor::for(auth()->user())->urlOrdenEnMiDia($task) : null;

        // #1225: «orden retirada/eliminada» ya no es de quien abre el aviso (o ya no existe): va a su
        // «Mi día» en vez de a Scheduling, que al técnico le niega el acceso.
        if (! $url && in_array($datos['title'] ?? null, [AvisoOrdenColaborador::TITULO_RETIRADA, AvisoOrdenColaborador::TITULO_ELIMINADA], true)) {
            $propio = Actor::for(auth()->user())->talento();
            $url = $propio ? "/talento/colaborador/{$propio->id}?tab=mi_dia" : '/';
        }

        if (! $url) {
            return redirect('/scheduling/task/read-notification/' . $id);
        }

        if ($aviso->read_at === null) {
            $aviso->markAsRead();
        }

        return redirect($url);
    }

    public function store(Request $request, ChoqueAgendaOrdenes $choques)
    {
        $data = $request->validate([
            'colaborador_id' => 'required|exists:talento_colaboradores,id',
            'type_id'        => 'required|exists:talento_work_order_types,id',
            'assigned_by'    => 'nullable|exists:users,id',
            'client_id'      => 'nullable|exists:clients,id',
            'crm_lead_id'    => 'nullable|exists:crm_lead_information,id',
            'olt_onu_id'     => 'nullable|exists:olt_onus,id',
            'ticket_id'      => 'nullable|exists:tickets,id',
            // El día es obligatorio (2026-10-27): una orden sin día no le salía al técnico en «Mi día».
            // La hora sigue siendo opcional ("YYYY-MM-DD" o "YYYY-MM-DD HH:mm").
            'scheduled_at'   => 'required|date',
            'notes'          => 'nullable|string',
            // Item #1200: plantilla del tipo y los datos que pide al crear ({key: valor}).
            'template_id'    => 'nullable|integer',
            'datos'          => 'nullable|array',
            // #1325: auxiliares del responsable (ids de talento_colaboradores), solo con órdenes en equipo.
            'auxiliares'     => 'nullable|array',
            'auxiliares.*'   => 'integer',
            // #1200 Fase E3: asignar a un equipo fijo (colaborador_id = el líder) o a personas del área.
            'equipo_id'       => 'nullable|integer',
            'modo_asignacion' => 'nullable|in:equipo,personas',
            // 19-nov-2026: prioridad elegida al crear (si no, la de la plantilla) y los pines de la carpeta
            // de los que sale la orden.
            'priority'        => 'nullable|in:Alta,Media,Baja',
            'hallazgo_ids'    => 'nullable|array|max:50',
            'hallazgo_ids.*'  => 'integer',
            // 2-dic-2026 (jefe de planta externa): cuánto estima que tardan, en minutos (hasta 60 días de trabajo).
            'estimado_minutos' => 'nullable|integer|min:5|max:86400',
            // #3255: caja del mapa que se va a trabajar (planta externa).
            'caja_id'          => 'nullable|integer',
            // 2-dic-2026: la orden sale de la ruta dibujada de esta carpeta (un tendido o tramo de fibra).
            'ruta_carpeta_id'  => 'nullable|integer',
            'ruta_id'          => 'nullable|integer',
            // #3095: elementos de Proyectos del Mapa de Red que la orden va a construir.
            'mapa_elementos'   => 'nullable|array|max:50',
            'mapa_elementos.*' => 'integer',
            // #3149: lo elegido en el aviso «ya hay un drop aquí».
            'drop_id'          => 'nullable|integer',
            'drop_decision'    => 'nullable|required_with:drop_id|in:reconectar,nuevo',
        ], [
            'scheduled_at.required' => 'Elige el día de la orden.',
            'scheduled_at.date'     => 'El día de la orden no es una fecha válida.',
            'estimado_minutos.min'  => 'El tiempo estimado es de al menos 5 minutos.',
            'estimado_minutos.max'  => 'El tiempo estimado no puede pasar de 60 días.',
        ]);

        // 2-dic-2026 (jefe de planta externa): «que la ruta se genere como orden de trabajo». Lleva lo que mide la ruta y
        // sale en su inicio; quien la recibe ve la ruta en su mapa. Una orden abierta por ruta.
        // 4-dic-2026: una carpeta tiene varias rutas, cada una con su orden; la app 1.55 manda ruta_id y la 1.54 o
        // anterior, ruta_carpeta_id (la primera ruta de la carpeta).
        $rutaCarpeta = null;
        if (! empty($data['ruta_id']) || ! empty($data['ruta_carpeta_id'])) {
            abort_unless(auth()->user()->can('talento.recorridos.manage'), 403, 'No tienes permiso para crear órdenes de las carpetas.');
            $rutaCarpeta = ! empty($data['ruta_id'])
                ? \App\Modules\Addons\Talento\Models\TalentoCarpetaRuta::whereHas('carpeta')->find($data['ruta_id'])
                : \App\Modules\Addons\Talento\Models\TalentoCarpetaRuta::where('recorrido_id', $data['ruta_carpeta_id'])->whereHas('carpeta')
                    ->orderBy('numero')->orderBy('id')->first();
            $campo = ! empty($data['ruta_id']) ? 'ruta_id' : 'ruta_carpeta_id';
            if (! $rutaCarpeta || count($rutaCarpeta->puntos ?? []) < 2) {
                return $this->rechazo([$campo => ! empty($data['ruta_id']) ? 'Esa ruta ya no está en la carpeta.' : 'Esa carpeta no tiene una ruta dibujada.']);
            }
            if ($rutaCarpeta->tarea_id && Task::whereKey($rutaCarpeta->tarea_id)->whereIn('status', ['ToDo', 'InProgress'])->exists()) {
                return $this->rechazo([$campo => "Esta ruta ya tiene la orden #{$rutaCarpeta->tarea_id} abierta."]);
            }
            $m = (int) $rutaCarpeta->metros;
            $medida = $m >= 1000 ? rtrim(rtrim(number_format($m / 1000, 2, '.', ''), '0'), '.') . ' km' : "{$m} m";
            $data['notes'] = trim("Ruta a seguir: {$medida} de la carpeta «{$rutaCarpeta->carpeta->titulo}» ({$rutaCarpeta->etiqueta()}).\n" . ($data['notes'] ?? ''));
        }

        $pines = collect();
        if (! empty($data['hallazgo_ids'])) {
            abort_unless(auth()->user()->can('talento.recorridos.manage'), 403, 'No tienes permiso para revisar los pines de las carpetas.');
            $pines = $this->evaluacion->porRevisar($data['hallazgo_ids'], auth()->user());
            if (is_string($pines)) {
                return $this->rechazo(['hallazgo_ids' => $pines]);
            }
        }

        if (! empty($data['mapa_elementos'])) {
            abort_unless(auth()->user()->can(OrdenDesdeMapaService::PERMISO), 403, 'No tienes permiso para generar órdenes desde el mapa.');
        }

        // "Supervisor" (David, 28-sep) = talento_colaboradores.supervisor_id,
        // NO un rol de Spatie — el supervisor DIRECTO del colaborador puede
        // crearle órdenes aunque no tenga el permiso general de gestión.
        // talento.work_orders.manage sigue siendo la vía normal (admin/
        // DESARROLLADOR); esto SOLO abre la excepción puntual del supervisor
        // sobre SU subordinado, nunca sobre cualquier otro colaborador.
        // #1200 Fase E3: con equipo, el permiso es talento.work_orders.assign_team y solo sobre los
        // equipos del área que supervisa (AsignacionEquipo); los integrantes los pone el servidor.
        $asignacion = null;
        if (! empty($data['equipo_id'])) {
            $asignacion = AsignacionEquipo::resolver(auth()->user(), TalentoWorkOrderType::findOrFail($data['type_id']),
                (int) $data['equipo_id'], (int) $data['colaborador_id']);
            if (isset($asignacion['error'])) {
                return response()->json(['error' => $asignacion['error'], 'errors' => ['equipo_id' => $asignacion['error']]], $asignacion['status']);
            }
        } elseif (! auth()->user()->can('talento.work_orders.manage')) {
            $esSuSupervisor = \App\Modules\Addons\Talento\Support\Actor::for(auth()->user())->talento()
                ?->subordinados()
                ->where('id', $data['colaborador_id'])
                ->exists();

            abort_unless($esSuSupervisor, 403, 'No tienes permiso para crear órdenes para este colaborador.');

            // #1325: los auxiliares también tienen que ser de su equipo.
            $auxiliaresPedidos = array_map('intval', $data['auxiliares'] ?? []);
            $deSuEquipo = $auxiliaresPedidos
                ? Actor::for(auth()->user())->talento()?->subordinados()->whereIn('id', $auxiliaresPedidos)->count()
                : 0;
            abort_unless($deSuEquipo === count(array_unique($auxiliaresPedidos)), 403, 'Solo puedes poner como auxiliares a personas de tu equipo.');
        }

        // G2: la orden nace de un ticket; si no trae cliente se toma el del ticket (customer_lead = clients.id).
        $ticketId = null;
        if (config('unificacion.interruptores.ordenes_desde_ticket_g2') && ! empty($data['ticket_id'])) {
            $ticketId = (int) $data['ticket_id'];
            if (empty($data['client_id']) && empty($data['crm_lead_id'])) {
                $cid = \App\Models\Ticket::whereKey($ticketId)->value('customer_lead');
                $data['client_id'] = $cid && \App\Models\Client::whereKey($cid)->exists() ? (int) $cid : null;
            }
        }

        // Una OT es para un cliente ya alta O para un prospecto del CRM, nunca ambos (decisión q2 Irving).
        if (!empty($data['client_id']) && !empty($data['crm_lead_id'])) {
            return response()->json(['error' => 'Una OT es para un cliente o un prospecto, no ambos.'], 422);
        }

        $type        = TalentoWorkOrderType::findOrFail($data['type_id']);
        $colaborador = TalentoColaborador::findOrFail($data['colaborador_id']);

        // "Colaborador requerido" solo protegía que la FILA exista, no que sea
        // asignable: un colaborador sin user_id vinculado pasaba la validación
        // de arriba y luego el sync() de abajo se saltaba en silencio → orden
        // creada con la columna Colaborador vacía en el listado (caso real
        // detectado: OT #1684). Se corta aquí, antes de crear nada.
        if (! $colaborador->user_id) {
            return response()->json([
                'error' => 'Este colaborador no tiene un usuario de sistema vinculado; no se le puede asignar la orden.',
            ], 422);
        }

        // Solo a personas activas, las mismas que ofrece asignables() (2026-10-27): antes el
        // servidor aceptaba a alguien dado de baja si llegaba su id.
        if (! TalentoColaborador::activos()->whereKey($colaborador->id)->exists()) {
            return response()->json([
                'error' => 'Esta persona ya no está activa; elige a otra para asignarle la orden.',
            ], 422);
        }

        // Item #1200: planta externa (habilitar caja, montaje de fibra…). Sin prospecto del CRM: el
        // cliente, si viene, es solo la referencia de la caja reportada. El proyecto sale del tipo,
        // sin el respaldo de "primer proyecto" (asignaría uno equivocado).
        if ($type->esPlantaExterna()) {
            if (! empty($data['crm_lead_id'])) {
                return $this->rechazo(['crm_lead_id' => 'Las órdenes de planta externa no llevan prospecto del CRM. Si la orden es por una caja que reportó un cliente, elígelo como cliente de referencia.']);
            }
            if (! $type->project_id) {
                return $this->rechazo(['type_id' => "El tipo «{$type->name}» todavía no tiene proyecto asignado. Asígnalo en la configuración de tipos de orden antes de crear órdenes de este tipo."]);
            }
        }

        $cajaId = ! empty($data['caja_id']) ? (int) $data['caja_id'] : null;
        if ($cajaId && (! $type->esPlantaExterna() || ! app(CajaTrabajadaService::class)->esCaja($cajaId))) {
            return $this->rechazo(['caja_id' => 'La caja no es una caja del mapa o la orden no es de planta externa.']);
        }

        $conPlantilla = $this->resolverPlantilla($type, $data);
        if ($conPlantilla instanceof JsonResponse) {
            return $conPlantilla;
        }

        // #1325: auxiliares (equipo). Sin el interruptor, pedir auxiliares se rechaza.
        // #1200 Fase E3: con equipo fijo, los auxiliares son los integrantes de hoy menos el líder.
        $auxiliares = $asignacion
            ? $asignacion['auxiliares']
            : OrdenEquipo::resolverAuxiliares($data['auxiliares'] ?? [], $colaborador->id, $type);
        if (is_string($auxiliares)) {
            return $this->rechazo(['auxiliares' => $auxiliares]);
        }
        // #1200 Fase E3: en modo «Personas», el líder debe ser del área del tipo.
        // 17-dic-2026 (jefe de planta externa): los auxiliares pueden ser de otra área (p. ej. un vendedor que también
        // sale a campo); antes también tenían que ser del área y no había forma de sumarlos a la cuadrilla.
        if (! $asignacion && ($data['modo_asignacion'] ?? null) === 'personas' && $type->talento_area_id) {
            $area = TalentoArea::find($type->talento_area_id);
            if ($area && ! AreaColaborador::pertenece($colaborador, $area)) {
                return $this->rechazo(['auxiliares' => EquiposService::nombreDe($colaborador) . " no es del área «{$area->nombre}»: el líder tiene que ser del área."]);
            }
        }

        // Parsear scheduled_at → start_date + start_time
        $scheduled = ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null;

        // 18-nov-2026: la garantía de un cliente al que alguien le hizo la instalación o una garantía en
        // los últimos 6 meses le toca a esa persona, sin puntos ni bono (GarantiaResponsableService). Con
        // la orden desde un ticket sin cliente, el del ticket (aunque G2 esté apagado) solo para revisarlo.
        $clienteGarantia = $data['client_id']
            ?? (! empty($data['ticket_id']) ? \App\Models\Ticket::whereKey($data['ticket_id'])->value('customer_lead') : null);
        $garantia = app(GarantiaResponsableService::class)->alAsignar(
            (int) $type->id, $clienteGarantia ? (int) $clienteGarantia : null, $colaborador->user_id
        );
        if (isset($garantia['error'])) {
            return response()->json(['error' => $garantia['error'], 'garantia' => $garantia['responsable']], 422);
        }

        // 18-nov-2026: la hora va en punto o a la media, sin minutos sueltos.
        if (! $choques->horaPermitida($scheduled)) {
            return response()->json(['error' => ChoqueAgendaOrdenes::MENSAJE_HORA], 422);
        }
        // Misma regla de choque de agenda que Editar y Reprogramar (#1227). Sin hora no choca.
        if ($choque = $choques->verificar($colaborador->user, $scheduled)) {
            return response()->json(['error' => $choque['mensaje'], 'choque' => $choque['choque']], 422);
        }
        // #1325: la misma regla para cada auxiliar.
        foreach ($auxiliares as $auxiliar) {
            if ($choque = $choques->verificar($auxiliar->user, $scheduled)) {
                return response()->json(['error' => $choque['mensaje'], 'choque' => $choque['choque']], 422);
            }
        }

        // Resolver project_id: el del tipo; si no tiene, el mapeo estático de los tipos viejos y, como
        // último respaldo (solo tipos de cliente; planta externa ya se rechazó arriba), el primero.
        $projectId = $type->project_id
            ?? self::TYPE_PROJECT_MAP[$data['type_id']]
            ?? Project::orderBy('id')->value('id');

        // Resolver client_main_information_id desde clients.id si viene client_id
        $clientInfoId = null;
        if (!empty($data['client_id'])) {
            $clientInfoId = \Illuminate\Support\Facades\DB::table('client_main_information')
                ->where('client_id', $data['client_id'])
                ->value('id');
        }

        // #3149: el drop elegido tiene que seguir siendo de los avisados para ese domicilio.
        $dropElegido = null;
        if (! empty($data['drop_id'])) {
            $avisados = ! empty($data['client_id']) ? collect($this->avisosDrop((int) $data['type_id'], (int) $data['client_id'])) : collect();
            if (! $avisados->contains('drop_id', (int) $data['drop_id'])) {
                return $this->rechazo(['drop_id' => 'Ese drop ya no está disponible en este domicilio. Vuelve a elegir al cliente.']);
            }
            $dropElegido = (int) $data['drop_id'];
        }

        // Tipo de task: sigue la category del TalentoWorkOrderType (campo o interna)
        $tipo = $type->category ?? 'campo';

        $titulo = '[' . $type->name . '] ' . (! empty($data['notes']) ? mb_substr($data['notes'], 0, 60) : 'Nueva orden');
        $descripcion = $data['notes'] ?? null;
        $prioridad = 'Media';
        // 2-dic-2026: el estimado que se escribió; si no, el de la plantilla (antes se guardaba y nadie lo usaba).
        $estimado = $data['estimado_minutos'] ?? null;
        if ($conPlantilla) {
            [$plantilla, $esquema, $valores, $checklist] = $conPlantilla;
            $estimado ??= $plantilla->estimated_minutes ?: null;
            $titulo = EsquemaCamposOrden::titulo($type->name, $plantilla->title, $esquema, $valores, $pines->first()?->categoria?->nombre);
            // La app y el portal solo muestran tasks.description: ahí van los datos en renglones
            // "Etiqueta: valor", las instrucciones, los materiales y las notas del usuario.
            $descripcion = EsquemaCamposOrden::descripcion($esquema, $valores, $plantilla->description, $checklist, $data['notes'] ?? null);
            $prioridad = $plantilla->priority ?: 'Media';
        }
        // 24-dic-2026 (planta externa): toda orden de planta externa se crea con su tiempo estimado (el escrito o el de
        // la plantilla). De él salen sus puntos y contra él se mide lo que tardan.
        if ($type->esPlantaExterna() && ! $estimado) {
            return $this->rechazo(['estimado_minutos' => 'Pon el tiempo estimado: en planta externa cada orden lo lleva (de él salen sus puntos).']);
        }
        $prioridad = $data['priority'] ?? $prioridad;
        // La orden que sale de un pin queda en el lugar del pin (la app la pinta ahí).
        $pin = $pines->first(fn ($h) => $h->lat !== null);
        $geo = $pin ? "{$pin->lat},{$pin->lng}" : null;
        // La de una ruta queda en su inicio.
        if (! $geo && $rutaCarpeta) {
            $geo = implode(',', array_slice($rutaCarpeta->puntos[0], 0, 2));
        }

        // Tarea, asignación, datos y checklist en una sola transacción: o queda todo o nada.
        $task = DB::transaction(function () use ($tipo, $data, $type, $projectId, $clientInfoId, $ticketId, $scheduled, $titulo, $descripcion, $prioridad, $conPlantilla, $colaborador, $auxiliares, $asignacion, $garantia, $pines, $geo, $estimado, $rutaCarpeta, $cajaId) {
            // #3095: se validan dentro de la transacción (candado) para que dos órdenes no tomen el mismo elemento.
            $mapa = app(OrdenDesdeMapaService::class);
            $elementos = empty($data['mapa_elementos']) ? null : $mapa->validar($data['mapa_elementos']);
            if (is_string($elementos)) {
                throw ValidationException::withMessages(['mapa_elementos' => $elementos]);
            }
            $geo ??= $elementos ? $mapa->punto($elementos) : null;

            $task = Task::create(array_filter([
                'garantia_de_tarea_id' => $garantia['campos']['garantia_de_tarea_id'], 'geo_data' => $geo,
                // Sin la columna (antes de migrar) no se manda.
                'estimado_minutos' => $estimado && Schema::hasColumn('tasks', 'estimado_minutos') ? (int) $estimado : null,
            ]) + [
                'tipo'                       => $tipo,
                'talento_type_id'            => $data['type_id'],
                'points'                     => $garantia['campos']['points'],
                'is_billable'                => $garantia['campos']['is_billable'],
                'project_id'                 => $projectId,
                'client_main_information_id' => $clientInfoId,
                'crm_lead_id'                => $data['crm_lead_id'] ?? null,
                'olt_onu_id'                 => $data['olt_onu_id'] ?? null,
                'ticket_id'                  => $ticketId,
                'start_date'                 => $scheduled?->toDateString(),
                'start_time'                 => $scheduled?->format('Y-m-d H:i:s'),
                'end_time'                   => $scheduled?->copy()->addHour()->format('Y-m-d H:i:s'),
                'description'                => $descripcion,
                'status'                     => 'ToDo',
                'title'                      => $titulo,
                'priority'                   => $prioridad,
            ]);

            if ($rutaCarpeta) {
                $rutaCarpeta->update(['tarea_id' => $task->id]);
            }

            if ($cajaId) {
                app(CajaTrabajadaService::class)->guardar($task, $cajaId, auth()->user());
            }

            // Asignar al técnico y, con órdenes en equipo (#1325), a sus auxiliares (task_user + participantes).
            // #1200 Fase E3: con la copia de quiénes eran (equipo de origen y quién asignó).
            OrdenEquipo::asignar($task, $colaborador->user_id, $auxiliares->pluck('user_id')->all(), [
                'equipo_id' => $asignacion ? $asignacion['equipo']->id : null, 'asignado_por' => auth()->id(),
            ]);

            if ($conPlantilla) {
                [$plantilla, $esquema, $valores, $checklist] = $conPlantilla;
                TalentoWorkOrderData::create([
                    'tarea_id'        => $task->id,
                    'template_id'     => $plantilla->id,
                    'schema_snapshot' => $esquema,
                    'values'          => (object) $valores,
                    'created_by'      => auth()->id(),
                    'updated_by'      => auth()->id(),
                ]);
                foreach ($checklist as $i => $c) {
                    TalentoWorkOrderChecklistItem::create([
                        'tarea_id'   => $task->id,
                        'label'      => $c['label'],
                        'cantidad'   => $c['cantidad'],
                        'unidad'     => $c['unidad'],
                        'inventory_item_id' => $c['inventory_item_id'] ?? null,
                        'sort_order' => ($i + 1) * 10,
                    ]);
                }
            }

            if ($pines->isNotEmpty()) {
                $this->evaluacion->convertir($pines, $task->id, auth()->user());
            }

            if ($elementos) {
                $mapa->vincular($task->id, $elementos);
            }

            return $task;
        });

        if ($dropElegido) {
            app(DropOrdenService::class)->registrarDecision('task', $task->id, $dropElegido, $data['drop_decision'], (int) $data['client_id'], auth()->id());
        }

        // Avisos al técnico. Fuera de la transacción: un fallo aquí no deshace la orden.
        if ($colaborador->user_id) {
            // Push a la app + campanita + WhatsApp (gateway único, freno WHATSAPP_SENDER_ENABLED).
            // Mismos textos de siempre; desde #1225 viven en AvisoOrdenColaborador porque editar y
            // eliminar una orden también avisan. Campanita y WhatsApp aislados: no tumban la creación.
            $this->avisos->asignada($task, $colaborador->user, $type->name, $scheduled);
        }
        foreach ($auxiliares as $auxiliar) {
            $this->avisos->asignada($task, $auxiliar->user, $type->name, $scheduled, 'al crear orden como auxiliar');
        }

        return response()->json(
            $this->unified->showForAdmin($task->id),
            201
        );
    }

    /** #3149: «Ya hay un drop aquí» al crear una instalación. Solo códigos y metros. */
    public function avisoDrop(Request $request): JsonResponse
    {
        $data = $request->validate(['type_id' => 'required|integer', 'client_id' => 'required|integer']);
        abort_unless(auth()->user()->can('talento.work_orders.view'), 403);

        return response()->json(['avisos' => $this->avisosDrop((int) $data['type_id'], (int) $data['client_id'])]);
    }

    private function avisosDrop(int $typeId, int $clientId): array
    {
        if (! config('mapared.aviso_drop') || ! in_array($typeId, config('mapared.tipos_orden_instalacion', []), true)) {
            return [];
        }

        return app(DropOrdenService::class)->avisoInstalacion($clientId);
    }

    /** 422 con un mensaje general (lo que muestra el modal) y el mapa por campo (Fase B). */
    private function rechazo(array $errors): JsonResponse
    {
        return response()->json(['error' => (string) reset($errors), 'errors' => $errors], 422);
    }

    /**
     * Item #1200: plantilla de la orden y sus datos de creación ya validados.
     *
     * - Planta externa con plantillas activas: la plantilla es obligatoria.
     * - La plantilla debe estar activa y ser del mismo tipo.
     * - `datos` se valida contra el esquema: tipos, obligatorios de creación, opciones; llaves
     *   desconocidas o de cierre se rechazan.
     *
     * @return null|JsonResponse|array{0: TalentoWorkOrderTemplate, 1: array, 2: array, 3: array}
     *         null = orden sin plantilla (como siempre); array = [plantilla, esquema, valores, checklist]
     */
    private function resolverPlantilla(TalentoWorkOrderType $type, array $data): null|JsonResponse|array
    {
        $datos = $data['datos'] ?? [];

        if (empty($data['template_id'])) {
            if ($type->esPlantaExterna() && $type->templates()->active()->exists()) {
                return $this->rechazo(['template_id' => 'Elige la plantilla de la orden.']);
            }
            if (! empty($datos)) {
                return $this->rechazo(['datos' => 'Los datos de la orden solo se capturan con una plantilla.']);
            }
            return null;
        }

        $plantilla = TalentoWorkOrderTemplate::active()->whereKey($data['template_id'])->first();
        if (! $plantilla || (int) $plantilla->type_id !== (int) $type->id) {
            return $this->rechazo(['template_id' => 'La plantilla no existe, está desactivada o no corresponde al tipo de orden elegido.']);
        }

        $esquema = EsquemaCamposOrden::normalizarEsquema($plantilla->fields ?? []);
        $checklist = EsquemaCamposOrden::normalizarChecklist($plantilla->checklist ?? []);
        if ($esquema['errors'] || $checklist['errors']) {
            Log::warning('Talento OT: plantilla con esquema inválido', [
                'template_id' => $plantilla->id, 'errores' => $esquema['errors'] + $checklist['errors'],
            ]);
            return $this->rechazo(['template_id' => "La plantilla «{$plantilla->name}» tiene un error de configuración; revísala en la configuración de plantillas."]);
        }

        $r = EsquemaCamposOrden::validarDatos($esquema['fields'], $datos, EsquemaCamposOrden::MOMENTO_CREACION);
        if ($r['errors']) {
            // Mensaje general con la etiqueta del primer campo con error ("Zona: Este campo es obligatorio.").
            $labels = array_column($esquema['fields'], 'label', 'key');
            $primera = array_key_first($r['errors']);
            $key = explode('.', $primera)[1] ?? '';
            $errores = $r['errors'];
            $general = isset($labels[$key]) ? $labels[$key] . ': ' . $errores[$primera] : $errores[$primera];
            return response()->json(['error' => $general, 'errors' => $errores], 422);
        }

        return [$plantilla, $esquema['fields'], $r['values'], $checklist['items']];
    }

    /**
     * Referencia de la ruta → [id numérico, origen|null]. Con unificacion.referencia_orden OFF es el
     * comportamiento de siempre ((int) $id, búsqueda en el orden de cada método). ON: acepta T-<id>/L-<id>
     * y un número que exista en ambos orígenes responde 409 con los candidatos.
     */
    private function ref($id): array
    {
        if (! config('unificacion.interruptores.referencia_orden')) {
            return [(int) $id, null];
        }
        $r = OrdenReferencia::resolve($id);
        if ($r['estado'] === OrdenReferencia::AMBIGUA) {
            abort(response()->json([
                'error' => 'La referencia ' . $r['id'] . ' existe como tarea y como orden antigua; usa una de las dos.',
                'candidatos' => $r['candidatos'],
            ], 409));
        }
        if ($r['estado'] === OrdenReferencia::INVALIDA) {
            abort(response()->json(['error' => 'Referencia de orden inválida.'], 422));
        }
        if ($r['estado'] === OrdenReferencia::NO_ENCONTRADA) {
            abort(404);
        }
        return [$r['id'], $r['origen']];
    }

    /** G2: órdenes (tareas con talento_type_id) ligadas a un ticket, para mostrarlas en su ficha. */
    public function ordenesDeTicket($ticketId)
    {
        abort_unless(config('unificacion.interruptores.ordenes_desde_ticket_g2'), 404);

        $userIds = app(AlcanceOrdenesService::class)->userIdsVisibles(auth()->user());

        return Task::with(['talentoType', 'users'])
            ->where('ticket_id', (int) $ticketId)
            ->whereNotNull('talento_type_id')
            ->when($userIds !== null, fn ($q) => $q->whereHas('users', fn ($u) => $u->whereIn('users.id', $userIds ?: [0])))
            ->orderByDesc('id')
            ->get()
            ->map(fn ($t) => [
                'id'       => $t->id,
                'ref'      => 'T-' . $t->id,
                'tipo'     => $t->talentoType?->name,
                'estado'   => $t->status,
                'fecha'    => $t->start_date,
                'asignado' => $t->users->pluck('name')->join(', '),
            ])->values();
    }

    public function show($id)
    {
        $this->authorize('talento.work_orders.view');

        // #1225: quien puede eliminar órdenes también abre las eliminadas (filtro "Ver eliminadas").
        [$ordenId, $origen] = $this->ref($id);
        $data = $this->unified->showForAdmin($ordenId, $origen, auth()->user()->can('talento.ordenes.eliminar'));
        if (! $data) {
            abort(404);
        }

        $idsVisibles = $this->idsColaboradoresVisibles();
        abort_unless(
            $idsVisibles === null || (($data['colaborador_id'] ?? null) !== null && in_array((int) $data['colaborador_id'], $idsVisibles, true)),
            403
        );

        return response()->json($data + $this->notaEditable($data));
    }

    /** 3-dic-2026: si quien la ve puede editar la nota, y la nota sola (con plantilla, el bloque NOTAS). */
    private function notaEditable(array $data): array
    {
        if (($data['_source'] ?? null) !== 'task') {
            return ['puede_editar_nota' => false];
        }
        $task = Task::find((int) $data['id']);
        $ordenes = app(OrdenPendienteService::class);

        return $task ? ['puede_editar_nota' => $ordenes->puedeEditarNota($task, auth()->user()), 'nota_orden' => $ordenes->notaDe($task)]
            : ['puede_editar_nota' => false];
    }

    /** GET /talento/api/ordenes/cajas?q= — cajas del mapa para «Caja trabajada» (#3255). */
    public function cajas(Request $request, CajaTrabajadaService $cajas)
    {
        $this->authorize('talento.work_orders.view');

        return response()->json($cajas->buscar((string) $request->query('q', '')));
    }

    /** PUT /talento/api/ordenes/{id}/caja — ligar o quitar la caja trabajada (#3255). */
    public function caja(Request $request, $id, CajaTrabajadaService $cajas)
    {
        $this->authorize('talento.work_orders.view');
        $data = $request->validate(['caja_id' => 'present|nullable|integer']);
        $this->abortarSiOrdenAjena($id);
        [$ordenId, $origen] = $this->ref($id);

        $task = $origen === OrdenReferencia::ORIGEN_ANTIGUA ? null : Task::whereKey($ordenId)->whereNotNull('talento_type_id')->first();
        abort_unless($task, 404);
        abort_unless($cajas->puedeEditar($task, auth()->user()), 403, 'No puedes cambiar la caja de esta orden.');
        $cajaId = $data['caja_id'] !== null ? (int) $data['caja_id'] : null;
        if ($cajaId && ! $cajas->esCaja($cajaId)) {
            return $this->rechazo(['caja_id' => 'Eso no es una caja del mapa.']);
        }
        $cajas->guardar($task, $cajaId, auth()->user());
        $orden = $this->unified->showForAdmin($ordenId, OrdenReferencia::ORIGEN_TAREA) ?? [];

        return response()->json($orden + $this->notaEditable($orden));
    }

    /**
     * PUT /talento/api/ordenes/{id}/nota — editar solo la nota de la orden (3-dic-2026, jefe de planta externa).
     * Quién y hasta cuándo lo decide OrdenPendienteService::puedeEditarNota; queda en la bitácora de la orden.
     */
    public function nota(Request $request, $id, OrdenPendienteService $ordenes)
    {
        $this->authorize('talento.work_orders.view');
        $data = $request->validate(['nota' => 'nullable|string|max:5000'], ['nota.max' => 'La nota no puede pasar de 5,000 letras.']);
        [$ordenId] = $this->ref($id);

        $r = $ordenes->editarNota((int) $ordenId, $data['nota'] ?? null, auth()->user());
        if (! $r['ok']) {
            return response()->json(['error' => $r['mensaje']], $r['codigo']);
        }
        $orden = $this->unified->showForAdmin($ordenId, OrdenReferencia::ORIGEN_TAREA) ?? [];

        return response()->json($orden + $this->notaEditable($orden) + ['cambio' => $r['cambio']]);
    }

    /**
     * PUT /talento/api/ordenes/{id} — editar una orden mientras está Pendiente (item #1225):
     * colaborador, cliente/prospecto, tipo (recalcula puntos), fecha y hora (de hoy en adelante, sin
     * chocar con otra orden de la persona) y notas. Cada campo cambiado queda en el historial.
     * Antes (sin pantalla que lo usara) pedía talento.work_orders.manage y dejaba editar En curso.
     */
    public function update(Request $request, $id, OrdenPendienteService $ordenes)
    {
        $this->authorize('talento.ordenes.editar');

        $data = $request->validate([
            'colaborador_id' => 'sometimes|required|exists:talento_colaboradores,id',
            'type_id'        => 'sometimes|required|exists:talento_work_order_types,id',
            'client_id'      => 'sometimes|nullable|exists:clients,id',
            'crm_lead_id'    => 'sometimes|nullable|exists:crm_lead_information,id',
            'scheduled_at'   => 'sometimes|required|date',
            'notes'          => 'sometimes|nullable|string|max:5000',
            // #1200: órdenes con plantilla — todos los campos de creación.
            'datos'          => 'sometimes|nullable|array',
            // #1325: auxiliares (reemplazan a los de antes); sin la llave se conservan.
            'auxiliares'     => 'sometimes|array',
            'auxiliares.*'   => 'integer',
            // 2-dic-2026: tiempo estimado en minutos (null lo quita).
            'estimado_minutos' => 'sometimes|nullable|integer|min:5|max:86400',
        ], [
            'colaborador_id.required' => 'Selecciona un colaborador.',
            'type_id.required'        => 'Selecciona un tipo de orden.',
            'scheduled_at.required'   => 'Elige el día de la orden.',
            'scheduled_at.date'       => 'El día de la orden no es una fecha válida.',
        ]);

        $this->abortarSiOrdenAjena($id);
        if (! empty($data['colaborador_id'])) {
            $this->abortarSiColaboradorAjeno($data['colaborador_id']);
        }
        [$ordenId, $origen] = $this->ref($id);
        if ($antigua = $this->rechazoOrdenAntigua($ordenId, $origen)) {
            return $antigua;
        }

        $r = $ordenes->editar($ordenId, $data, (int) auth()->id());
        if (! $r['ok']) {
            return $this->respuestaFalla($r);
        }

        return response()->json($this->unified->showForAdmin($ordenId, OrdenReferencia::ORIGEN_TAREA) + ['cambios' => $r['cambios']]);
    }

    /**
     * DELETE /talento/api/ordenes/{id} — eliminar (borrado lógico) una orden mientras está Pendiente
     * (item #1225), con motivo obligatorio. No toca el prospecto, el ticket ni el cliente ligados;
     * la respuesta dice si estaba ligada a alguno para que la pantalla lo avise.
     */
    public function destroy(Request $request, $id, OrdenPendienteService $ordenes)
    {
        $this->authorize('talento.ordenes.eliminar');

        $data = $request->validate([
            'motivo'  => ['required', Rule::in(array_keys(OrdenPendienteService::MOTIVOS_ELIMINACION))],
            'detalle' => 'nullable|string|max:400|required_if:motivo,otro',
        ], [
            'motivo.required'     => 'Elige el motivo de la eliminación.',
            'motivo.in'           => 'Elige un motivo de la lista.',
            'detalle.required_if' => 'Escribe el motivo.',
        ]);

        $this->abortarSiOrdenAjena($id);
        [$ordenId, $origen] = $this->ref($id);
        if ($antigua = $this->rechazoOrdenAntigua($ordenId, $origen)) {
            return $antigua;
        }

        $r = $ordenes->eliminar($ordenId, $data['motivo'], $data['detalle'] ?? null, (int) auth()->id());
        if (! $r['ok']) {
            return $this->respuestaFalla($r);
        }

        return response()->json(['ok' => true, 'id' => $ordenId, 'ligada' => $r['ligada']]);
    }

    /** POST /talento/api/ordenes/{id}/restaurar — #1860: deshace una eliminación (Ver eliminadas → Restaurar). */
    public function restaurar($id, OrdenPendienteService $ordenes)
    {
        $this->authorize('talento.ordenes.eliminar');
        $this->abortarSiOrdenAjena($id);
        [$ordenId] = $this->ref($id);
        $r = $ordenes->restaurar($ordenId, (int) auth()->id());

        return $r['ok'] ? response()->json(['ok' => true, 'id' => $ordenId]) : $this->respuestaFalla($r);
    }

    /**
     * POST /talento/api/ordenes/{id}/cancelada — #1860: «Me la cancelaron» sin fecha. Con permiso de
     * eliminar la pantalla usa DELETE; sin él, la orden queda «Cancelada, pendiente de supervisor».
     */
    public function cancelada(Request $request, $id, OrdenPendienteService $ordenes)
    {
        $this->authorize('talento.ordenes.editar');
        $data = $request->validate(['nota' => 'nullable|string|max:500']);
        $this->abortarSiOrdenAjena($id);
        [$ordenId, $origen] = $this->ref($id);
        if ($antigua = $this->rechazoOrdenAntigua($ordenId, $origen)) {
            return $antigua;
        }
        $r = $ordenes->enviarASupervisor($ordenId, $data['nota'] ?? null, (int) auth()->id());

        return $r['ok'] ? response()->json(['ok' => true, 'id' => $ordenId]) : $this->respuestaFalla($r);
    }

    /**
     * POST /talento/api/ordenes/{id}/incidencia/regresar — #1326: la orden que el técnico reportó con
     * «No puedo completar» vuelve a su lista sin cambios y la incidencia queda atendida. Para cambiarla
     * de día, de persona o eliminarla están Reprogramar, Editar y Eliminar, que también la atienden.
     */
    public function regresarIncidencia($id, IncidenciasOrdenService $incidencias)
    {
        $this->authorize('talento.ordenes.editar');

        $this->abortarSiOrdenAjena($id);
        [$ordenId, $origen] = $this->ref($id);
        if ($antigua = $this->rechazoOrdenAntigua($ordenId, $origen)) {
            return $antigua;
        }
        $task = Task::whereKey($ordenId)->whereNotNull('talento_type_id')->first();
        abort_unless($task, 404, 'Orden no encontrada.');

        if (! $incidencias->atender($task->id, 'regresada', (int) auth()->id())) {
            return response()->json(['error' => 'Esta orden ya no tiene una incidencia por atender. Actualiza la lista.'], 422);
        }
        // 21-nov-2026: «Rechazar cancelación»: al técnico le vuelve a salir y se le avisa.
        $incidencias->avisarRechazo($task);

        return response()->json($this->unified->showForAdmin($task->id, OrdenReferencia::ORIGEN_TAREA));
    }

    /**
     * POST /talento/api/ordenes/{id}/correccion — #1286: sobre una orden terminada, el supervisor le pide
     * al técnico fotos de corrección con un motivo. La orden no cambia de estado ni de puntos; el técnico
     * la vuelve a ver en «Mi día» de la app hasta que envíe las fotos.
     */
    public function pedirCorreccion(Request $request, $id, CorreccionEvidenciasService $correcciones, AvisoOrdenColaborador $avisos)
    {
        $this->authorize('talento.work_orders.validate');
        $data = $request->validate(['motivo' => 'required|string|min:5|max:1000']);

        $task = $this->tareaParaCorreccion($id);
        $result = $correcciones->pedir($task, trim($data['motivo']), (int) auth()->id());
        if (! $result['success']) {
            return response()->json(['error' => $result['message']], $result['status_code']);
        }

        $tipo = $task->talentoType?->name ?? 'Orden de trabajo';
        foreach ($task->users as $usuario) {
            $avisos->correccionPedida($task, $usuario, $tipo, trim($data['motivo']));
        }

        return response()->json($this->unified->showForAdmin($task->id, OrdenReferencia::ORIGEN_TAREA));
    }

    /** POST /talento/api/ordenes/{id}/correccion/cerrar — #1286: dar por buena la corrección enviada o cancelarla. */
    public function cerrarCorreccion(Request $request, $id, CorreccionEvidenciasService $correcciones)
    {
        $this->authorize('talento.work_orders.validate');
        $data = $request->validate(['cierre' => ['required', Rule::in(['aceptada', 'cancelada'])]]);

        $task = $this->tareaParaCorreccion($id);
        $result = $correcciones->cerrar($task->id, $data['cierre'], (int) auth()->id());
        if (! $result['success']) {
            return response()->json(['error' => $result['message']], $result['status_code']);
        }

        return response()->json($this->unified->showForAdmin($task->id, OrdenReferencia::ORIGEN_TAREA));
    }

    /** La orden (de `tasks`) a la que se le pide o cierra una corrección, con el mismo alcance de equipo que Validar. */
    private function tareaParaCorreccion($id): Task
    {
        $this->abortarSiOrdenAjena($id, paraValidar: true);
        [$ordenId, $origen] = $this->ref($id);
        if ($antigua = $this->rechazoOrdenAntigua($ordenId, $origen)) {
            abort($antigua);
        }
        $task = Task::with(['users', 'talentoType'])->whereKey($ordenId)->whereNotNull('talento_type_id')->first();
        abort_unless($task, 404, 'Orden no encontrada.');
        abort_unless($this->unified->puedeValidarEquipo($task->users->pluck('id')->all()), response()->json([
            'error' => 'Solo puedes pedir correcciones en órdenes de tu equipo.',
        ], 403));

        return $task;
    }

    /** Las órdenes de la tabla vieja (talento_work_orders) no se editan ni eliminan desde aquí. */
    private function rechazoOrdenAntigua(int $ordenId, ?string $origen)
    {
        $esTarea = $origen !== OrdenReferencia::ORIGEN_ANTIGUA
            && Task::withTrashed()->whereKey($ordenId)->whereNotNull('talento_type_id')->exists();
        if (! $esTarea && $origen !== OrdenReferencia::ORIGEN_TAREA && TalentoWorkOrder::whereKey($ordenId)->exists()) {
            return response()->json(['error' => 'Las órdenes antiguas son de solo lectura.'], 422);
        }

        return null;
    }

    private function respuestaFalla(array $r)
    {
        return response()->json(array_filter([
            'error'           => $r['mensaje'],
            'ya_no_pendiente' => $r['ya_no_pendiente'] ?? null,
            'choque'          => $r['choque'] ?? null,
            'vinculos'        => $r['vinculos'] ?? null, // #1228: por qué no se le cambia el cliente
            // #1200: errores por campo de los datos de la plantilla, para marcarlos en el formulario.
            'errors'          => $r['errors'] ?? null,
        ], fn ($v) => $v !== null), $r['codigo']);
    }

    public function changeStatus(Request $request, $id)
    {
        $this->authorize('talento.work_orders.manage');

        $data = $request->validate(['status' => 'required|in:pending,in_progress,completed,cancelled', 'motivo' => 'nullable|string|max:500']);

        $this->abortarSiOrdenAjena($id);
        $ref = $this->ref($id);
        $result = $this->unified->cambiarEstadoAdmin($ref[0], $data['status'], $ref[1], $data['motivo'] ?? null);

        if (!$result['success']) {
            return response()->json(['error' => $result['message']], $result['status_code'] ?? 422);
        }

        return response()->json($result['data']);
    }

    public function validateOrder(Request $request, $id)
    {
        $this->authorize('talento.work_orders.validate');
        // 18-nov-2026 (F2c): calificación de 1 a 5 del trabajo, si la regla del puesto la usa.
        $request->validate(['calificacion' => 'nullable|integer|min:1|max:5'], [
            'calificacion.*' => 'La calificación va de 1 a 5.',
        ]);

        $this->abortarSiOrdenAjena($id, paraValidar: true);
        [$ordenId, $origen] = $this->ref($id);
        $result = $this->unified->validarAdmin($ordenId, $origen, $request->input('motivo_excepcion'));

        if (!$result['success']) {
            return response()->json(['error' => $result['message']], $result['status_code'] ?? 422);
        }

        $task = $origen === OrdenReferencia::ORIGEN_ANTIGUA ? null : Task::where('id', $ordenId)->whereNotNull('talento_type_id')->first();
        if ($task && $request->filled('calificacion')) {
            app(CalificacionTrabajoService::class)->calificar($task, (int) $request->input('calificacion'), auth()->id());
        }

        return response()->json($result['data']);
    }

    /** GET /talento/api/ordenes/{id}/calificacion (18-nov-2026): si al validarla se pide calificar y cuál tiene. */
    public function calificacion($id)
    {
        $this->authorize('talento.work_orders.validate');
        $this->abortarSiOrdenAjena($id, paraValidar: true);
        [$ordenId, $origen] = $this->ref($id);
        $task = $origen === OrdenReferencia::ORIGEN_ANTIGUA ? null : Task::where('id', $ordenId)->whereNotNull('talento_type_id')->first();
        $servicio = app(CalificacionTrabajoService::class);

        return response()->json([
            'pide'         => $task ? $servicio->pide($task) : false,
            'calificacion' => $task ? $servicio->calificacionDe($task->id) : null,
        ]);
    }

    /** UNI-T D7.3: corrige una orden ya validada (tipo/puntos). El servicio valida permiso, motivo, interruptor y semana cerrada. */
    public function corregirValidada(Request $request, $id)
    {
        $this->abortarSiOrdenAjena($id, paraValidar: true);
        [$ordenId, $origen] = $this->ref($id);
        $cambios = array_filter($request->only(['tipo_id', 'puntos']), fn ($v) => $v !== null && $v !== '');
        $result = app(CorreccionOrdenValidadaService::class)->corregir(
            $origen === 'task' ? 'task' : 'work_order',
            $ordenId,
            $cambios,
            $request->input('motivo'),
            auth()->id()
        );

        if (! $result['success']) {
            return response()->json(['error' => $result['message']], $result['status_code'] ?? 422);
        }

        return response()->json($result);
    }

    /**
     * POST /talento/api/ordenes/{id}/return — revisión del supervisor (#1286, sobre UNI-T D3b): la
     * orden terminada que todavía no valida regresa al técnico con una nota que ve en la app. Él la
     * corrige y la vuelve a terminar; sus puntos cuentan cuando se valide.
     */
    public function returnOrder(Request $request, $id, CorreccionEvidenciasService $correcciones, AvisoOrdenColaborador $avisos)
    {
        $this->authorize('talento.work_orders.validate');
        $data = $request->validate(['motivo' => 'required|string|min:5|max:1000']);

        $task = $this->tareaParaCorreccion($id);
        $result = $correcciones->devolver($task, trim($data['motivo']), (int) auth()->id());
        if (! $result['success']) {
            return response()->json(['error' => $result['message']], $result['status_code'] ?? 422);
        }

        $tipo = $task->talentoType?->name ?? 'Orden de trabajo';
        foreach ($task->users as $usuario) {
            $avisos->devuelta($task, $usuario, $tipo, trim($data['motivo']));
        }

        return response()->json($this->unified->showForAdmin($task->id, OrdenReferencia::ORIGEN_TAREA));
    }

    public function addActivity(Request $request, $id)
    {
        $this->authorize('talento.work_orders.manage');

        $data = $request->validate([
            'description'      => 'required|string',
            'duration_minutes' => 'nullable|integer|min:0',
        ]);

        $this->abortarSiOrdenAjena($id);
        $result = $this->unified->agregarActividadAdmin((int) $id, $data);

        if (!$result['success']) {
            return response()->json(['error' => $result['message']], $result['status_code'] ?? 422);
        }

        return response()->json($result['data'], 201);
    }

    /**
     * "Asignar trabajo" desde la ficha del cliente o del prospecto (2026-10-22): cada puesto con sus
     * colaboradores activos, para elegir primero el rol y después a la persona. Quien gestiona
     * órdenes ve a todos; un supervisor, solo a su equipo (mismo criterio que store()).
     */
    public function asignables()
    {
        $this->authorize('talento.work_orders.view');

        $query = TalentoColaborador::activos()->with('user.roles');
        $this->limitarAlEquipo($query);

        $porRol = [];
        foreach ($query->get() as $colaborador) {
            $nombre = trim(($colaborador->user?->name ?? '') . ' ' . ($colaborador->user?->father_last_name ?? '')) ?: "#{$colaborador->id}";
            // Desarrollador no es puesto (no sale en el carnet), pero a quien lo tiene también se le
            // asigna trabajo (2026-10-24: "falta el rol desarrollador").
            $roles = $colaborador->rolesDePuesto();
            if ($colaborador->user?->roles->contains('name', 'DESARROLLADOR')) {
                $roles[] = 'DESARROLLADOR';
            }
            foreach ($roles as $rol) {
                $porRol[$rol][] = ['id' => $colaborador->id, 'nombre' => $nombre];
            }
        }

        return response()->json(collect($porRol)
            ->map(fn ($personas, $rol) => [
                'rol'      => $rol,
                'etiqueta' => TalentoColaborador::nombrePuesto($rol),
                'personas' => collect($personas)->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            ])
            ->sortBy('etiqueta', SORT_NATURAL | SORT_FLAG_CASE)
            ->values());
    }

    /**
     * GET /talento/api/ordenes/asignacion — quiénes marcaron asistencia hoy, para elegir a quién se
     * asigna una orden (#1324), y si se pueden poner auxiliares (#1325). Mismo alcance que asignables(): quien gestiona órdenes ve a todos; un
     * supervisor, a su equipo directo. Con la misma forma que el buscador de colaboradores del
     * formulario ({id, type, user}), más la hora de entrada y si ya marcó salida.
     */
    public function asignacion()
    {
        $this->authorize('talento.work_orders.view');

        $query = TalentoColaborador::activos()->with('user:id,name,father_last_name,mother_last_name');
        $this->limitarAlEquipo($query);

        $hoy = now()->toDateString();
        $marcas = DB::table('talento_attendances')
            ->whereDate('check_in_at', $hoy)
            ->orderBy('check_in_at')
            ->get(['colaborador_id', 'check_in_at', 'check_out_at'])
            ->groupBy('colaborador_id');

        $presentes = $query->whereIn('id', $marcas->keys())->get()
            ->map(function (TalentoColaborador $c) use ($marcas) {
                $suyas = $marcas[$c->id];
                return [
                    'id'      => $c->id,
                    'type'    => $c->type,
                    'user'    => $c->user?->only(['name', 'father_last_name', 'mother_last_name']),
                    'entrada' => Carbon::parse($suyas->first()->check_in_at)->format('H:i'),
                    // Ya se fue si su última marca del día tiene salida.
                    'salio'   => $suyas->last()->check_out_at !== null,
                ];
            })
            // Primero quienes siguen trabajando, por hora de llegada; al final los que ya se fueron.
            ->sortBy(fn ($p) => ($p['salio'] ? '1' : '0') . $p['entrada'])
            ->values();

        return response()->json([
            'fecha'     => $hoy,
            'presentes' => $presentes,
            // #1325: si se pueden poner auxiliares y cómo se reparten los puntos (para avisarlo al asignar).
            'equipo'    => [
                'activo'         => OrdenEquipo::activo(),
                // 8-dic-2026: en las órdenes de planta externa se pueden poner auxiliares aunque «activo» esté apagado.
                'planta_externa' => OrdenEquipo::activoEnPlantaExterna(),
                'max_auxiliares' => OrdenEquipo::MAX_AUXILIARES,
                'reparto'        => OrdenEquipo::reparto(),
            ],
        ]);
    }

    public function types()
    {
        $this->authorize('talento.work_orders.view');
        return response()->json(TalentoWorkOrderType::orderBy('name')->get());
    }

    /**
     * GET /talento/api/order-templates?type_id= — plantillas activas de un tipo de orden (item
     * #1200): campos (ya normalizados y en orden), checklist, prioridad e instrucciones. Lo
     * consume el modal "Nueva orden" para dibujar los campos que pide al crear.
     */
    public function plantillas(Request $request)
    {
        $this->authorize('talento.work_orders.view');

        $data = $request->validate(['type_id' => 'required|integer|exists:talento_work_order_types,id']);

        return response()->json(
            TalentoWorkOrderTemplate::active()
                ->where('type_id', $data['type_id'])
                ->orderBy('sort_order')->orderBy('name')
                ->get()
                ->map(fn (TalentoWorkOrderTemplate $t) => [
                    'id'                => $t->id,
                    'type_id'           => $t->type_id,
                    'name'              => $t->name,
                    'title'             => $t->title,
                    'description'       => $t->description,
                    'priority'          => $t->priority,
                    'estimated_minutes' => $t->estimated_minutes,
                    'fields'            => EsquemaCamposOrden::normalizarEsquema($t->fields ?? [])['fields'],
                    'checklist'         => EsquemaCamposOrden::normalizarChecklist($t->checklist ?? [])['items'],
                ])
                ->values()
        );
    }

    public function storeType(Request $request)
    {
        $this->authorize('talento.work_orders.manage');

        $data = $request->validate([
            'name'                => 'required|string|max:120',
            'category'            => 'nullable|string|max:60',
            'color'               => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'points'              => 'required|integer|min:0',
            'is_billable'         => 'required|boolean',
            'requires_validation' => 'required|boolean',
            'active'              => 'boolean',
        ]);

        return response()->json(TalentoWorkOrderType::create($data), 201);
    }

    public function updateType(Request $request, $id)
    {
        $this->authorize('talento.work_orders.manage');

        $type = TalentoWorkOrderType::findOrFail($id);

        $data = $request->validate([
            'name'                => 'sometimes|string|max:120',
            'category'            => 'nullable|string|max:60',
            'color'               => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'points'              => 'sometimes|integer|min:0',
            'is_billable'         => 'sometimes|boolean',
            'requires_validation' => 'sometimes|boolean',
            'active'              => 'sometimes|boolean',
        ]);

        $type->update($data);
        return response()->json($type);
    }

}
