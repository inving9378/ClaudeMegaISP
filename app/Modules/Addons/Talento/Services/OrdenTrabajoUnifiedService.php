<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoLiquidation;
use App\Modules\Addons\Talento\Models\TalentoWorkOrder;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderChecklistItem;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderData;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderMedia;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Support\EsquemaCamposOrden;
use App\Modules\Addons\Talento\Support\OrdenEquipo;
use App\Modules\Addons\Talento\Support\OrdenReferencia;
use App\Modules\Addons\Talento\Support\PayWeek;
use App\Modules\Addons\Talento\Support\PlantaExterna;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Translation layer para la app TalentoEquipo y el admin SPA.
 *
 * Capa 3: 4 endpoints READ leen de dos fuentes (work_orders + tasks tipo=campo).
 * Capa 4.2: admin LIST/SHOW/CREATE usan este service.
 * Capa 4.3: los 5 endpoints WRITE también pasan por aquí.
 */
class OrdenTrabajoUnifiedService
{

    // Task.status → OT status equivalente
    private const TASK_STATUS_MAP = [
        'ToDo'       => 'pending',
        'InProgress' => 'in_progress',
        'Done'       => 'completed',
    ];

    /**
     * #1286: correcciones abiertas por id de orden, una sola consulta por lista de la app. Se vacía al
     * entrar a cada consulta (summaryForHoy, calendarioDe, cambiosDesde, historial, detail): la ruta
     * guarda el controller y con él este servicio entre peticiones.
     */
    private ?array $correccionesAbiertas = null;

    private function correccionAbiertaDe(int $taskId): ?array
    {
        $this->correccionesAbiertas ??= app(CorreccionEvidenciasService::class)->abiertasPorTarea();

        return $this->correccionesAbiertas[$taskId] ?? null;
    }

    /**
     * #1286: terminada y validada = «validated»; terminada sin validar = «completed» (espera la
     * revisión del supervisor). Mismo criterio que la agenda (AgendaOrdenesService::carga).
     */
    private function estadoDeTarea(Task $task): ?string
    {
        return $task->status === 'Done' && $task->validated_at
            ? 'validated'
            : (self::TASK_STATUS_MAP[$task->status] ?? $task->status);
    }

    /** Filtro por estado (app y lista web) sobre `tasks`, con el mismo criterio que estadoDeTarea(). */
    private function filtrarEstadoTarea($query, string $estado): void
    {
        if ($estado === 'completed') {
            $query->where('status', 'Done')->whereNull('validated_at');
        } elseif ($estado === 'validated') {
            $query->where('status', 'Done')->whereNotNull('validated_at');
        } elseif (($taskStatus = array_search($estado, self::TASK_STATUS_MAP)) !== false) {
            $query->where('status', $taskStatus);
        } else {
            $query->whereRaw('1=0');
        }
    }

    /**
     * #2222: columnas por las que se ordena el listado web (lista blanca). «fecha» no es una columna:
     * es el orden por fecha agendada (o de creación si no tiene) que usan Campo y Rutas.
     */
    public const ORDEN_COLUMNAS = ['id', 'colaborador', 'cliente', 'tipo', 'puntos', 'agendada', 'estado', 'fecha'];

    // El estado se ordena por avance de la orden, no por abecedario.
    private const ORDEN_ESTADOS = [
        'pending', 'in_progress', 'pending_activation', 'active', 'survey_pending', 'completed', 'validated', 'cancelled',
    ];

    // ── Resolución de usuario ─────────────────────────────────────────────────

    private function getUserId(int $colaboradorId): ?int
    {
        return TalentoColaborador::where('id', $colaboradorId)
            ->value('user_id');
    }

    /**
     * Resuelve un Task tipo=campo asignado al colaborador dado.
     * Incluye el filtro whereNotNull('talento_type_id') para excluir tareas de soporte.
     *
     * 2-dic-2026 (jefe de planta externa): con $delArea, una orden de planta externa también la resuelve cualquiera
     * del área aunque no se le haya asignado (Support/PlantaExterna). Reprogramar y cancelar siguen siendo solo de
     * quien la tiene asignada.
     */
    private function resolveTask(int $taskId, int $colaboradorId, bool $delArea = true): ?Task
    {
        $userId = $this->getUserId($colaboradorId);
        if (! $userId) {
            return null;
        }

        $task = Task::where('id', $taskId)
            ->whereNotNull('talento_type_id')
            ->whereHas('users', fn($q) => $q->where('users.id', $userId))
            ->first();
        if ($task || ! $delArea) {
            return $task;
        }

        $ajena = Task::where('id', $taskId)->whereNotNull('talento_type_id')->first();

        return $ajena && PlantaExterna::puedeTrabajar($ajena, TalentoColaborador::find($colaboradorId)) ? $ajena : null;
    }

    /**
     * 2-dic-2026 (jefe de planta externa): quien trabaja una orden del área que no tenía asignada queda en ella.
     * Si nadie la había empezado ($tomar), la toma: pasa a ser el responsable en lugar de quien estaba (los auxiliares
     * se quedan). Si ya estaba en curso, se suma como auxiliar. Así la orden le sale en su app y en su historial, y en
     * el pago cuenta como cualquier orden en equipo. Queda en activity_log quién la tomó o se sumó.
     */
    private function sumarAlEquipo(Task $task, int $colaboradorId, bool $tomar): void
    {
        $userId = $this->getUserId($colaboradorId);
        if (! $userId || $task->users()->where('users.id', $userId)->exists()) {
            return;
        }
        $antes = $task->users()->get(['users.id', 'users.name', 'users.father_last_name'])
            ->map(fn ($u) => trim($u->name . ' ' . $u->father_last_name))->implode(', ');
        $auxiliares = OrdenEquipo::auxiliaresUserIds($task);

        if ($tomar) {
            OrdenEquipo::asignar($task, $userId, $auxiliares);
            $accion = 'tomó';
        } elseif (! OrdenEquipo::activo($task)) {
            $task->users()->syncWithoutDetaching([$userId]);
            $accion = 'se sumó a';
        } elseif (count($auxiliares) < OrdenEquipo::MAX_AUXILIARES) {
            OrdenEquipo::asignar($task, (int) (OrdenEquipo::responsableUserId($task) ?? $userId), [...$auxiliares, $userId]);
            $accion = 'se sumó a';
        } else {
            // Equipo lleno: puede trabajarla igual, pero no se agrega (queda anotado).
            $accion = 'trabajó sin entrar al equipo (lleno) de';
        }
        $task->unsetRelation('users');

        activity('talento')->performedOn($task)->causedBy(User::find($userId))
            ->withProperties(['colaborador_id' => $colaboradorId, 'antes' => $antes, 'tomo' => $tomar])
            ->log("Planta externa: {$accion} la orden #{$task->id}" . ($antes !== '' ? " (asignada a {$antes})" : ''));
    }

    /**
     * 7-dic-2026 (jefe de planta externa, decisión de David): el jefe que sube las fotos o cierra una orden asignada a su
     * gente lo hace a nombre de ella: no la toma ni se suma (la orden y sus puntos siguen siendo de quien la tenía) y no
     * le corre su reloj. Queda anotado quién la cerró (completed_by y activity_log). Con la orden sin nadie asignado, la
     * toma como cualquiera del área.
     */
    private function porSuGente(Task $task, int $colaboradorId): bool
    {
        $userId = $this->getUserId($colaboradorId);
        if (! $userId || ! $task->users()->exists() || $task->users()->where('users.id', $userId)->exists()) {
            return false;
        }

        return PlantaExterna::esJefe(TalentoColaborador::find($colaboradorId));
    }

    /**
     * 2-dic-2026 (jefe de planta externa): desde la app, quien revisa las carpetas (en órdenes de planta externa) o
     * administra órdenes cambia a quién está asignada una orden abierta. Los auxiliares se quedan; si el nuevo
     * responsable era auxiliar, deja de serlo.
     */
    public function reasignarEnApp(int $id, int $colaboradorDestinoId, User $por): array
    {
        $task = Task::whereNotNull('talento_type_id')->find($id);
        if (! $task) {
            return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
        }
        $administra = $por->can('talento.work_orders.manage');
        if (! $administra && ! ($por->can(MapaCampoService::PERMISO_REVISAR) && PlantaExterna::esOrden($task))) {
            return ['success' => false, 'message' => 'No puedes cambiar a quién está asignada esta orden.', 'status_code' => 403];
        }
        if (! in_array($task->status, ['ToDo', 'InProgress'], true)) {
            return ['success' => false, 'message' => 'La orden ya se terminó; ya no se cambia a quién está asignada.', 'status_code' => 422];
        }
        $destino = TalentoColaborador::activos()->whereNotNull('user_id')->find($colaboradorDestinoId);
        if (! $destino) {
            return ['success' => false, 'message' => 'Esa persona ya no está activa o no tiene usuario.', 'status_code' => 422];
        }
        $mio = \App\Modules\Addons\Talento\Support\Actor::for($por)->talento();
        if (! $administra && ! PlantaExterna::esDelArea($destino) && (int) $destino->supervisor_id !== (int) $mio?->id) {
            return ['success' => false, 'message' => 'Solo puedes pasarla a alguien de planta externa o de tu equipo.', 'status_code' => 422];
        }

        $nombres = fn () => $task->users()->get(['users.id', 'users.name', 'users.father_last_name'])
            ->map(fn ($u) => trim($u->name . ' ' . $u->father_last_name))->values()->all();
        $antes = $nombres();
        $auxiliares = array_values(array_diff(OrdenEquipo::auxiliaresUserIds($task), [(int) $destino->user_id]));
        OrdenEquipo::asignar($task, (int) $destino->user_id, $auxiliares);
        $this->transicionar('task', $task->id, 'order.reassigned', null, null, $por->id, null, ['assigned_by'], ['colaborador_id' => $destino->id]);
        $ahora = $nombres();
        activity('talento')->performedOn($task)->causedBy($por)
            ->withProperties(['antes' => $antes, 'ahora' => $ahora, 'desde' => 'app'])
            ->log("Cambió a quién está asignada la orden #{$task->id}: " . (implode(', ', $antes) ?: 'nadie') . ' → ' . implode(', ', $ahora));

        return ['success' => true, 'asignada_a' => $ahora];
    }

    // ── Snapshots de cliente ──────────────────────────────────────────────────

    /** Resuelve datos de cliente a partir de client_main_information.id */
    private function clientByInfoId(?int $infoId): array
    {
        if (! $infoId) {
            return ['name' => null, 'address' => null, 'phone' => null];
        }
        $info = DB::table('client_main_information')
            ->where('id', $infoId)
            ->first(['name', 'father_last_name', 'mother_last_name', 'address', 'phone']);
        if (! $info) {
            return ['name' => null, 'address' => null, 'phone' => null];
        }
        return [
            'name'    => trim(implode(' ', array_filter([
                $info->name,
                $info->father_last_name,
                $info->mother_last_name,
            ]))) ?: null,
            'address' => $info->address ?: null,
            'phone'   => $info->phone   ?: null,
        ];
    }

    /** Resuelve datos de cliente a partir de clients.id (como hacía otSummary para OTs) */
    private function clientByClientId(?int $clientId): array
    {
        if (! $clientId) {
            return ['name' => null, 'address' => null, 'phone' => null];
        }
        $info = DB::table('client_main_information')
            ->where('client_id', $clientId)
            ->first(['name', 'father_last_name', 'mother_last_name', 'address', 'phone']);
        if ($info) {
            return [
                'name'    => trim(implode(' ', array_filter([
                    $info->name,
                    $info->father_last_name,
                    $info->mother_last_name,
                ]))) ?: null,
                'address' => $info->address ?: null,
                'phone'   => $info->phone   ?: null,
            ];
        }
        // Fallback legacy
        $client = DB::table('clients')->where('id', $clientId)->first(['user_id']);
        if ($client?->user_id) {
            $user = DB::table('users')->where('id', $client->user_id)->first(['name', 'address']);
            return ['name' => $user?->name, 'address' => $user?->address, 'phone' => null];
        }
        return ['name' => null, 'address' => null, 'phone' => null];
    }

    // ── Formatters ────────────────────────────────────────────────────────────

    private function summaryFromWorkOrder(TalentoWorkOrder $ot): array
    {
        $client = $this->clientByClientId($ot->client_id);
        return [
            'id'        => $ot->id,
            'folio'     => $ot->id,
            'origen'    => 'work_order',   // discriminador de origen (tabla talento_work_orders)
            'tipo'      => $ot->type?->name ?? '—',
            'status'    => $ot->status,
            'cliente'   => $client['name'],
            'direccion' => $client['address'],
            'telefono'  => $client['phone'],
        ];
    }

    private function summaryFromTask(Task $task): array
    {
        // Una orden asignada desde la ficha de un prospecto no tiene cliente: el técnico (Mi día y
        // la app, que leen estas mismas llaves) recibe los datos del prospecto (2026-10-27).
        $esProspecto = ! $task->client_main_information_id && $task->crm_lead_id;
        $client = $esProspecto
            ? $this->prospectoContacto($task->crm_lead_id)
            : $this->clientByInfoId($task->client_main_information_id);
        // #1326: con una incidencia sin atender la orden está con el supervisor: la app la muestra como
        // «Incidencia» (no cuenta en el globo de pendientes ni se puede iniciar).
        $incidencia = in_array($task->status, ['ToDo', 'InProgress'], true)
            ? app(IncidenciasOrdenService::class)->abierta($task->id)
            : null;
        // #1286: devolución del supervisor (la orden regresó a En curso) o corrección sobre la ya validada.
        $correccion = $this->correccionAbiertaDe($task->id);
        return [
            'id'           => $task->id,
            'folio'        => $task->id,
            'origen'       => 'task',         // discriminador de origen (tabla tasks)
            'tipo'         => $task->talentoType?->name ?? '—',
            // #1202: en planta externa el identificador («Zona 3 · Caja 12») distingue una orden de otra.
            'titulo'       => $task->talentoType?->area === \App\Modules\Addons\Talento\Models\TalentoWorkOrderType::AREA_PLANTA_EXTERNA ? ($task->title ?: null) : null,
            'status'       => $incidencia ? 'incidencia' : $this->estadoDeTarea($task),
            'incidencia'   => $incidencia ? ['motivo' => $incidencia['motivo_texto'], 'nota' => $incidencia['nota']] : null,
            'correccion'   => $correccion ? [
                'estado'     => $correccion['estado'],
                'modo'       => $correccion['modo'],
                'motivo'     => $correccion['motivo'],
                'pedida_por' => $correccion['pedida_por'],
                'pedida_at'  => $correccion['pedida_at'],
                'fotos'      => $correccion['fotos'],
            ] : null,
            'cliente'      => $client['name'],
            'direccion'    => $client['address'],
            'telefono'     => $client['phone'],
            'es_prospecto' => (bool) $esProspecto,
        ];
    }

    private function detailFromWorkOrder(TalentoWorkOrder $ot): array
    {
        $evidencias = DB::table('talento_work_order_media as m')
            ->leftJoin('talento_evidence_types as et', 'et.id', '=', 'm.evidence_type_id')
            ->where('m.work_order_id', $ot->id)
            ->orderByDesc('m.created_at')
            ->get([
                'm.id', 'm.created_at', 'm.potencia_dbm',
                'm.evidence_type_id as type_id', 'et.name as tipo_nombre',
                'm.watermark_applied', 'm.location_flagged', 'm.type as media_type',
            ])
            ->map(fn($e) => $this->conFotoFirmada($this->enrichEvidenciaWithTier($e)))
            ->toArray();

        $requeridas = DB::table('talento_ot_type_evidence_requirements as r')
            ->join('talento_evidence_types as et', 'et.id', '=', 'r.evidence_type_id')
            ->where('r.ot_type_id', $ot->type_id)
            ->whereNull('r.condition')
            ->get(['et.id', 'et.name as nombre', 'et.es_firma'])
            ->toArray();

        return array_merge($this->summaryFromWorkOrder($ot), [
            'notas'                   => $ot->notes,
            'nota_tecnico'            => $ot->nota_tecnico,
            'scheduled_at'            => $ot->scheduled_at,
            'potencia_referencia_dbm' => null,
            'evidencias'              => $evidencias,
            'evidencias_requeridas'   => $requeridas,
        ]);
    }

    /** $userId: quien ve el detalle, para marcarle «tú» en el equipo de la orden (null = un tercero). */
    private function detailFromTask(Task $task, ?int $userId = null): array
    {
        $typeId = $task->talento_type_id;

        // Capa 4.3: evidencias guardadas en talento_work_order_media con tarea_id
        $evidencias = DB::table('talento_work_order_media as m')
            ->leftJoin('talento_evidence_types as et', 'et.id', '=', 'm.evidence_type_id')
            ->where('m.tarea_id', $task->id)
            ->orderByDesc('m.created_at')
            ->get([
                'm.id', 'm.created_at', 'm.potencia_dbm',
                'm.evidence_type_id as type_id', 'et.name as tipo_nombre',
                'm.watermark_applied', 'm.location_flagged', 'm.type as media_type',
                // #1286: la app marca las fotos de corrección.
                ...(CorreccionEvidenciasService::disponible() ? ['m.correccion_id'] : []),
            ])
            ->map(fn($e) => $this->conFotoFirmada($this->enrichEvidenciaWithTier($e)))
            ->toArray();

        $requeridas = $typeId
            ? DB::table('talento_ot_type_evidence_requirements as r')
                ->join('talento_evidence_types as et', 'et.id', '=', 'r.evidence_type_id')
                ->where('r.ot_type_id', $typeId)
                ->whereNull('r.condition')
                ->get(['et.id', 'et.name as nombre', 'et.es_firma'])
                ->toArray()
            : [];

        $scheduledAt = null;
        if ($task->start_date) {
            $scheduledAt = \App\Services\TaskScheduleService::start($task->start_date, $task->start_time)
                ->format('Y-m-d\\TH:i:s.000000\\Z');
        }

        return array_merge($this->summaryFromTask($task), [
            'notas'                   => $task->description,
            'nota_tecnico'            => $task->nota_tecnico,
            'scheduled_at'            => $scheduledAt,
            // Item #1158: la app avisa que está atrasada y ofrece reprogramarla, igual que «Mi día».
            'atrasada'                => $this->estaAtrasada($task, $scheduledAt),
            'fecha'                   => $scheduledAt ? substr($scheduledAt, 0, 10) : null,
            'potencia_referencia_dbm' => null,
            'evidencias'              => $evidencias,
            'evidencias_requeridas'   => $requeridas,
            // #1202: lo que la plantilla pide al cerrar (campos y materiales), o null.
            'plantilla'               => app(CierrePlantillaService::class)->datos($task->id),
            // App de campo (27-nov-2026): con quién se hace la orden, como en la web (#1200 Fase E4).
            'equipo_trabajo'          => $this->equipoTrabajoDeTarea($task, $userId),
        ]);
    }

    /**
     * 8-dic-2026 (decisión de David): al iniciar una orden de cuadrilla corre el reloj de quien la inicia y el de sus
     * compañeros, porque van juntos. A un compañero solo se le arranca si ya inició su día y no tiene otra orden con el
     * reloj corriendo (no se le mueve de donde está). Quien llegue después toca «Continuar»; quien se separe, «Pausar».
     * Sin cuadrilla, como antes: solo el de quien la inicia.
     */
    private function arrancarRelojes(Task $task, int $userId, ?\Carbon\Carbon $at): void
    {
        $tiempos = app(TiemposOrdenService::class);
        $tiempos->abrir($task, $userId, $at);

        $companeros = array_diff(
            array_map('intval', array_filter([OrdenEquipo::responsableUserId($task), ...OrdenEquipo::auxiliaresUserIds($task)])),
            [$userId]
        );
        foreach (array_unique($companeros) as $otro) {
            $colaboradorId = TalentoColaborador::where('user_id', $otro)->where('status', 'active')->value('id');
            $inicioSuDia = $colaboradorId && \App\Modules\Addons\Talento\Models\TalentoAttendance::where('colaborador_id', $colaboradorId)
                ->whereIn('status', ['open', 'flagged'])->whereNull('check_out_at')
                ->where('check_in_at', '>=', now()->subHours(18))->exists();
            $enOtraOrden = \App\Modules\Addons\Talento\Models\TalentoOrdenTiempo::where('user_id', $otro)->whereNull('fin_at')
                ->where('tarea_id', '!=', $task->id)->exists();
            if ($inicioSuDia && ! $enOtraOrden) {
                $tiempos->abrir($task, $otro, $at);
            }
        }
    }

    /**
     * App de campo (27-nov-2026): el equipo de la orden, igual que lo muestra la web (#1200 Fase E4):
     * el equipo fijo con que se asignó (si se asignó a uno), el líder (responsable) y sus compañeros
     * (#1325). Null si la orden es de una sola persona.
     *
     * La llave es `equipo_trabajo` y no `equipo`, porque en la app `ot.equipo` es el equipo de red
     * (el router) del cliente.
     */
    private function equipoTrabajoDeTarea(Task $task, ?int $userId = null): ?array
    {
        // Con las órdenes en equipo apagadas (así sube a producción) la orden es de una persona, como
        // en la lista de «Mi día» (conResumenEquipo). Las de planta externa tienen su propio interruptor (8-dic-2026).
        if (! OrdenEquipo::activo($task)) {
            return null;
        }
        $equipo     = $this->equipoDeTarea($task);
        $auxiliares = $this->auxiliaresDeTarea($task);
        if (! $equipo && ! $auxiliares) {
            return null;
        }

        $liderId = OrdenEquipo::responsableUserId($task);
        $lider   = $liderId ? User::find($liderId, ['id', 'name', 'father_last_name', 'mother_last_name']) : null;

        return [
            'nombre'     => $equipo['nombre'] ?? null,
            'personas'   => count($auxiliares) + ($lider ? 1 : 0),
            'lider'      => $lider ? [
                'nombre'  => trim(implode(' ', array_filter([$lider->name, $lider->father_last_name, $lider->mother_last_name]))),
                'eres_tu' => $userId !== null && $lider->id === $userId,
            ] : null,
            'companeros' => array_map(fn ($a) => [
                'nombre'  => $a['nombre'],
                'eres_tu' => $userId !== null && $a['user_id'] === $userId,
            ], $auxiliares),
        ];
    }

    /**
     * App de campo (27-nov-2026): en cada tarjeta de «Mi día», el equipo fijo de la orden y cuántas
     * personas la hacen, para toda la lista en tres consultas. Solo marca las órdenes de más de una
     * persona o asignadas a un equipo; el detalle trae el resto (equipoTrabajoDeTarea).
     */
    private function conResumenEquipo(array $ordenes): array
    {
        $ids = collect($ordenes)->where('origen', 'task')->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        // 8-dic-2026: con las órdenes en equipo generales apagadas, solo las de planta externa llevan cuadrilla.
        $ids = OrdenEquipo::idsConEquipo($ids);
        if (! $ids) {
            return $ordenes;
        }

        $conCopia = Schema::hasColumn('talento_order_participants', 'equipo_id');
        $filas = DB::table('talento_order_participants')
            ->where('origen', 'task')->whereIn('orden_id', $ids)
            ->get(array_merge(['orden_id', 'rol'], $conCopia ? ['equipo_id'] : []));

        $personas = $filas->countBy('orden_id')->all();
        // Sin filas guardadas, los asignados salen de task_user (como OrderParticipantsService::listar).
        $sinFilas = array_values(array_diff($ids, array_keys($personas)));
        if ($sinFilas) {
            $personas += DB::table('task_user')->whereIn('task_id', $sinFilas)
                ->selectRaw('task_id, COUNT(*) as n')->groupBy('task_id')->pluck('n', 'task_id')->all();
        }

        $equipoDeOrden = $conCopia
            ? $filas->where('rol', 'principal')->whereNotNull('equipo_id')->pluck('equipo_id', 'orden_id')->all()
            : [];
        $nombres = $equipoDeOrden
            ? DB::table('talento_equipos')->whereIn('id', array_unique($equipoDeOrden))->pluck('nombre', 'id')->all()
            : [];

        return array_map(function ($o) use ($personas, $equipoDeOrden, $nombres) {
            if (($o['origen'] ?? null) !== 'task') {
                return $o;
            }
            $id     = (int) $o['id'];
            $nombre = isset($equipoDeOrden[$id]) ? ($nombres[$equipoDeOrden[$id]] ?? null) : null;
            $n      = (int) ($personas[$id] ?? 1);
            $o['equipo_trabajo'] = ($nombre || $n > 1) ? ['nombre' => $nombre, 'personas' => $n] : null;

            return $o;
        }, $ordenes);
    }

    private function estaAtrasada(Task $task, ?string $scheduledAt): bool
    {
        return config('talento.ordenes_atrasadas_en_mi_dia', true)
            && $scheduledAt !== null
            && in_array($task->status, AgendaOrdenesService::ESTADOS_ABIERTOS, true)
            && ! $task->validated_at
            && substr($scheduledAt, 0, 10) < now()->toDateString();
    }

    // ── API pública READ ──────────────────────────────────────────────────────

    /**
     * OTs del día (otsHoy).
     */
    public function summaryForHoy(int $colaboradorId): array
    {
        $this->correccionesAbiertas = null;
        $today  = now()->toDateString();
        $userId = $this->getUserId($colaboradorId);

        $fromWorkOrders = TalentoWorkOrder::with(['type'])
            ->where('colaborador_id', $colaboradorId)
            ->where('status', '!=', 'incidencia')
            ->whereDate('scheduled_at', $today)
            ->orderBy('scheduled_at')
            ->get()
            ->map(fn($o) => $this->summaryFromWorkOrder($o))->toBase();

        $incluyeGenerales = (bool) config('unificacion.interruptores.mi_dia_tareas', false);

        $fromTasks = ($userId)
            ? Task::with(['talentoType'])
                ->when(! $incluyeGenerales, fn($q) => $q->whereNotNull('talento_type_id'))
                ->whereHas('users', fn($q) => $q->where('users.id', $userId))
                ->tap(fn ($q) => app(IncidenciasOrdenService::class)->scopeSinAbierta($q))
                ->whereDate('start_date', $today)
                ->orderBy('start_date')
                ->orderBy('start_time')
                ->get()
                ->map(function ($t) use ($incluyeGenerales) {
                    $resumen = $this->summaryFromTask($t);
                    if (! $incluyeGenerales) {
                        return $resumen;
                    }
                    $inicio = \App\Services\TaskScheduleService::start($t->start_date, $t->start_time);
                    $resumen['scheduled_at']     = $inicio?->format('Y-m-d\\TH:i:s.000000\\Z');
                    $resumen['hora']             = $t->start_time ? $inicio?->format('H:i') : null;
                    $resumen['es_tarea_general'] = ! $t->talento_type_id;
                    if (! $t->talento_type_id) {
                        $resumen['tipo'] = 'Tarea';
                    }
                    return $resumen;
                })
            : collect();

        // Item #1158: lo que no se hizo en su día no se queda atrás — sigue arriba, en rojo
        // (`atrasada`), hasta que se termine o se reprograme con un motivo.
        $atrasadas = ($userId && config('talento.ordenes_atrasadas_en_mi_dia', true))
            ? app(AgendaOrdenesService::class)->atrasadasDe($userId, fn (Task $t) => $this->summaryFromTask($t))
            : collect();

        // #1286: una orden devuelta por el supervisor, o validada con una corrección pedida, vuelve a
        // «Mi día», sea del día que sea, hasta que el técnico la vuelva a terminar o envíe las fotos.
        $pedidas = array_keys(array_filter(
            $userId ? ($this->correccionesAbiertas ??= app(CorreccionEvidenciasService::class)->abiertasPorTarea()) : [],
            fn ($c) => $c['estado'] === 'pedida'
        ));
        $conCorreccion = $pedidas
            ? Task::with(['talentoType'])
                ->whereIn('id', $pedidas)
                ->whereHas('users', fn($q) => $q->where('users.id', $userId))
                ->orderBy('id')
                ->get()
                ->map(fn($t) => $this->summaryFromTask($t))
            : collect();

        return $this->conResumenEquipo($atrasadas->merge($conCorreccion)->merge($fromWorkOrders)->merge($fromTasks)
            ->unique(fn ($o) => $o['origen'] . ':' . $o['id'])
            ->values()->all());
    }

    /**
     * Calendario de la app (2026-11-05): órdenes y tareas de la persona que tocan los días entre
     * $desde y $hasta, con las mismas reglas que Scheduling › Calendario. Una tarea de varios días
     * sale aunque haya empezado antes del rango. Lo atrasado se ve siempre: si el rango incluye hoy,
     * también llega lo abierto de antes del rango, para que la app lo muestre al ver hoy.
     */
    public function calendarioDe(int $colaboradorId, string $desde, string $hasta): array
    {
        $this->correccionesAbiertas = null;
        $userId = $this->getUserId($colaboradorId);
        $hoy = now()->toDateString();
        $incluyeAtrasadas = $hoy >= $desde && $hoy <= $hasta;

        $tareas = ($userId)
            ? Task::with(['talentoType'])
                ->whereHas('users', fn($q) => $q->where('users.id', $userId))
                ->tap(fn ($q) => app(IncidenciasOrdenService::class)->scopeSinAbierta($q))
                ->where(fn($q) => $q->whereNull('archived')->orWhere('archived', false))
                ->whereNotIn('status', ['Archivado', 'Cancelled', 'Canceled', 'Cancelado', 'Cancelada'])
                ->whereDate('start_date', '<=', $hasta)
                ->where(function ($q) use ($desde, $incluyeAtrasadas) {
                    $q->whereDate('start_date', '>=', $desde)->orWhere('end_time', '>=', $desde);
                    if ($incluyeAtrasadas) {
                        $q->orWhereIn('status', AgendaOrdenesService::ESTADOS_ABIERTOS);
                    }
                })
                ->get()
                ->map(function (Task $t) use ($desde, $incluyeAtrasadas) {
                    [$inicio, $fin] = \App\Services\TaskScheduleService::ventana($t->start_date, $t->start_time, $t->end_time);
                    $abierta = in_array($t->status, AgendaOrdenesService::ESTADOS_ABIERTOS, true);
                    if (! $inicio || ($fin->toDateString() < $desde && ! ($incluyeAtrasadas && $abierta))) {
                        return null;
                    }
                    $resumen = $this->summaryFromTask($t);

                    return [
                        'id'        => $t->id,
                        'origen'    => 'task',
                        'es_orden'  => (bool) $t->talento_type_id,
                        'titulo'    => $t->title ?: ($t->talentoType?->name ?? 'Tarea'),
                        'prioridad' => $t->priority,
                        'estado'    => $t->status,
                        'atrasada'  => $abierta && $fin->lt(now()),
                        'inicio'    => $inicio->format('Y-m-d\\TH:i:s'),
                        'fin'       => $fin->format('Y-m-d\\TH:i:s'),
                        'cliente'   => $resumen['cliente'],
                        'direccion' => $resumen['direccion'] ?: $t->address,
                    ];
                })
                ->filter()
                ->toBase()
            : collect();

        // Tabla vieja de órdenes (en producción vacía): como en la agenda, no cuentan como atrasadas.
        $estadoAntigua = ['pending' => 'ToDo', 'in_progress' => 'InProgress', 'completed' => 'Done', 'validated' => 'Done', 'active' => 'Done'];
        $antiguas = TalentoWorkOrder::with(['type'])
            ->where('colaborador_id', $colaboradorId)
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('scheduled_at')
            ->whereDate('scheduled_at', '>=', $desde)
            ->whereDate('scheduled_at', '<=', $hasta)
            ->get()
            ->map(function (TalentoWorkOrder $o) use ($estadoAntigua) {
                $resumen = $this->summaryFromWorkOrder($o);
                $inicio = \Carbon\Carbon::parse($o->scheduled_at)->format('Y-m-d\\TH:i:s');

                return [
                    'id'        => $o->id,
                    'origen'    => 'work_order',
                    'es_orden'  => true,
                    'titulo'    => $resumen['tipo'],
                    'prioridad' => null,
                    'estado'    => $estadoAntigua[$o->status] ?? 'ToDo',
                    'atrasada'  => false,
                    'inicio'    => $inicio,
                    'fin'       => $inicio,
                    'cliente'   => $resumen['cliente'],
                    'direccion' => $resumen['direccion'],
                ];
            })
            ->toBase();

        return $tareas->merge($antiguas)->sortBy('inicio')->values()->all();
    }

    /**
     * Reprogramar una orden propia desde «Mi día» (item #1158): solo órdenes asignadas a la persona.
     */
    public function reprogramarPropia(int $id, int $colaboradorId, string $fecha, string $motivo, ?int $actorId): array
    {
        $task = $this->resolveTask($id, $colaboradorId, false);
        if (! $task) {
            return ['ok' => false, 'mensaje' => 'Orden no encontrada.', 'codigo' => 404];
        }

        return app(AgendaOrdenesService::class)->reprogramar($task, $fecha, $motivo, $actorId);
    }

    /**
     * Delta de OTs (work orders + tasks de campo) modificadas desde $since, solo del colaborador.
     * Base del polling `GET /talento/api/cambios?since=` de la APK.
     */
    public function cambiosDesde(int $colaboradorId, \Carbon\Carbon $since): array
    {
        $this->correccionesAbiertas = null;
        $userId = $this->getUserId($colaboradorId);

        $fromWorkOrders = TalentoWorkOrder::with(['type'])
            ->where('colaborador_id', $colaboradorId)
            ->where('updated_at', '>', $since)
            ->orderBy('updated_at')
            ->limit(200)
            ->get()
            ->map(fn($o) => $this->summaryFromWorkOrder($o))->toBase();

        $fromTasks = ($userId)
            ? Task::with(['talentoType'])
                ->where('tipo', 'campo')
                ->whereNotNull('talento_type_id')
                ->whereHas('users', fn($q) => $q->where('users.id', $userId))
                ->where('updated_at', '>', $since)
                ->orderBy('updated_at')
                ->limit(200)
                ->get()
                ->map(fn($t) => $this->summaryFromTask($t))
            : collect();

        return $fromWorkOrders->merge($fromTasks)->values()->all();
    }

    /**
     * Historial paginado (otHistorial).
     */
    public function historial(int $colaboradorId, ?string $estado, ?string $fecha, int $perPage = 20): array
    {
        $this->correccionesAbiertas = null;
        $userId = $this->getUserId($colaboradorId);

        $woQuery = TalentoWorkOrder::with(['type'])
            ->where('colaborador_id', $colaboradorId);
        if ($estado) {
            $woQuery->where('status', $estado);
        }
        if ($fecha) {
            $woQuery->whereDate('scheduled_at', $fecha);
        }
        $workOrders = $woQuery->orderByDesc('scheduled_at')
            ->get()
            ->map(fn($o) => array_merge($this->summaryFromWorkOrder($o), [
                '_sort_key' => $o->scheduled_at ? $o->scheduled_at->timestamp : 0,
            ]))->toBase(); // force Support\Collection — empty Eloquent\Collection::merge() crashes on arrays

        $tasks = collect();
        if ($userId) {
            $taskQuery = Task::with(['talentoType'])
                ->whereHas('users', fn($q) => $q->where('users.id', $userId));
            if ($estado) {
                $this->filtrarEstadoTarea($taskQuery, $estado);
            }
            if ($fecha) {
                $taskQuery->whereDate('start_date', $fecha);
            }
            $tasks = $taskQuery->whereNotNull('talento_type_id')
                ->orderByDesc('start_date')
                ->orderByDesc('start_time')
                ->get()
                ->map(fn($t) => array_merge($this->summaryFromTask($t), [
                    '_sort_key' => $t->start_date ? strtotime($t->start_date) : 0,
                ]));
        }

        $all = $workOrders->merge($tasks)
            ->sortByDesc('_sort_key')
            ->map(function ($item) {
                unset($item['_sort_key']);
                return $item;
            })
            ->values();

        $total    = $all->count();
        $page     = max(1, (int) request()->query('page', 1));
        $lastPage = (int) ceil($total / $perPage) ?: 1;
        $page     = min($page, $lastPage);
        $data     = $all->slice(($page - 1) * $perPage, $perPage)->values();

        return [
            'data'         => $data,
            'current_page' => $page,
            'last_page'    => $lastPage,
            'total'        => $total,
        ];
    }

    /**
     * UNI-T N3.1 (#2190): «Mis tareas», las asignadas al usuario (`task_user`), órdenes de Talento
     * incluidas (`es_tarea_general` las distingue) y sin las archivadas. Aquí ningún permiso amplía la
     * vista. Las OTs antiguas de talento_work_orders no son tareas y no entran.
     *
     * @param array{estado?: ?string, desde?: ?string, hasta?: ?string} $filtros fechas sobre start_date
     */
    public function misTareas(int $userId, array $filtros, int $perPage, int $page): array
    {
        $query = Task::with(['talentoType'])
            ->whereHas('users', fn ($q) => $q->where('users.id', $userId))
            ->where(fn ($q) => $q->whereNull('archived')->orWhere('archived', false));
        if (! empty($filtros['estado'])) {
            $this->filtrarEstadoTarea($query, $filtros['estado']);
        }
        if (! empty($filtros['desde'])) {
            $query->whereDate('start_date', '>=', $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $query->whereDate('start_date', '<=', $filtros['hasta']);
        }

        $pagina = $query->orderByDesc('start_date')->orderByDesc('start_time')->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);
        $resumenes = $this->resumenesDeTareas($pagina->items());

        $data = collect($pagina->items())->map(function (Task $t) use ($resumenes) {
            $inicio = \App\Services\TaskScheduleService::start($t->start_date, $t->start_time);
            $general = ! $t->talento_type_id;

            return array_merge($resumenes[$t->id], [
                'tipo'             => $general ? 'Tarea' : $resumenes[$t->id]['tipo'],
                'titulo'           => $t->title ?: null,
                'fecha'            => $inicio?->toDateString(),
                'hora'             => $t->start_time ? $inicio?->format('H:i') : null,
                'es_tarea_general' => $general,
            ]);
        })->values();

        return [
            'data'         => $data,
            'current_page' => $pagina->currentPage(),
            'last_page'    => $pagina->lastPage(),
            'total'        => $pagina->total(),
        ];
    }

    /**
     * Órdenes de la semana de pago para la app (18-nov-2026, app 1.34; plática Irving–David: «en las
     * órdenes le tiene que aparecer todo lo de la semana, que se le vayan acumulando y se le marquen las
     * completadas y las que no»). Entra lo programado en la semana y lo validado en ella (eso es lo que se
     * paga); en la semana en curso, también lo atrasado y lo terminado que espera validación (cuenta en la
     * semana en que se valide). Cada orden trae sus puntos y si ya cuentan. El total de puntos no se suma
     * aquí: sale de LiquidationService::countBillableUnits, el mismo número que el pago.
     * Solo órdenes en `tasks`: las OTs viejas de talento_work_orders ya no se crean (3 en dev, ninguna desde octubre).
     */
    public function semanaDe(int $colaboradorId, array $window, bool $enCurso): array
    {
        $this->correccionesAbiertas = null;
        $userId = $this->getUserId($colaboradorId);
        if (! $userId) {
            return [];
        }
        // El sábado de apertura cierra a las 18:00 la semana anterior: lo programado ese día es de aquella.
        $primerDia = \Carbon\Carbon::parse($window['period_start'])->addDay()->toDateString();
        $porRol    = app(ReconocimientoPorRolService::class);

        $item = fn (Task $t) => $this->itemSemana($t, $window, $porRol, $userId);

        $ordenes = Task::with(['talentoType'])
            ->whereNotNull('talento_type_id')
            ->whereHas('users', fn ($q) => $q->where('users.id', $userId))
            ->tap(fn ($q) => app(IncidenciasOrdenService::class)->scopeSinAbierta($q))
            ->where(function ($q) use ($window, $primerDia, $enCurso) {
                $q->whereBetween('start_date', [$primerDia, $window['period_end']])
                    ->orWhereBetween('validated_at', [$window['start_instant'], $window['end_instant']]);
                if ($enCurso) {
                    $q->orWhere(fn ($q) => $q->where('status', 'Done')->whereNull('validated_at'));
                }
            })
            ->orderBy('start_date')
            ->orderBy('start_time')
            ->get()
            ->map($item)
            ->toBase();

        // Lo atrasado de antes de la semana sigue a la vista (#1158), igual que en Mi día.
        if ($enCurso && config('talento.ordenes_atrasadas_en_mi_dia', true)) {
            $ordenes = app(AgendaOrdenesService::class)->atrasadasDe($userId, $item)->merge($ordenes);
        }

        return $ordenes->unique('id')->values()->all();
    }

    /**
     * Una orden en las listas de la semana de la app: su resumen, sus puntos (con el reparto por rol),
     * si ya cuentan en la semana $window y en qué grupo va.
     */
    private function itemSemana(Task $t, array $window, ReconocimientoPorRolService $porRol, int $userId): array
    {
        $resumen = $this->summaryFromTask($t);
        $puntos  = $t->is_billable && $t->points > 0
            ? round($t->points * $porRol->factor('task', (int) $t->id, $userId), 1)
            : 0;
        $fecha = \App\Services\TaskScheduleService::start($t->start_date, $t->start_time)?->toDateString();

        return $resumen + [
            'fecha'    => $fecha,
            'puntos'   => $puntos,
            'cuenta'   => $puntos > 0 && $t->status === 'Done' && $t->validated_at
                && $t->validated_at->between($window['start_instant'], $window['end_instant']),
            'atrasada' => $this->estaAtrasada($t, $fecha),
            'grupo'    => match ($resumen['status']) {
                'validated'                            => 'validada',
                'completed'                            => 'por_validar',
                'pending', 'in_progress', 'incidencia' => 'por_hacer',
                default                                => 'otra',
            },
        ];
    }

    /**
     * «Órdenes» de la app 1.35 (18-nov-2026, plática Irving–David: «las órdenes son todas las que ya
     * hicieron… y cuando les paguemos ese trabajo ya tienen que desaparecer de esta sección»): lo
     * terminado que aún no se paga. Las que esperan validación y, por semana de pago, las validadas
     * cuya semana no está pagada. Una semana sale de aquí cuando su liquidación queda «pagada».
     * Se mira hasta talento.ordenes_por_pagar_semanas atrás para que quien no tiene liquidación en el
     * sistema no arrastre órdenes para siempre (esas siguen en el historial).
     *
     * @return array{por_validar: array, semanas: array<int, array{window: array, liquidacion: ?TalentoLiquidation, ordenes: array}>}
     */
    public function porPagarDe(int $colaboradorId): array
    {
        $this->correccionesAbiertas = null;
        $userId = $this->getUserId($colaboradorId);
        if (! $userId) {
            return ['por_validar' => [], 'semanas' => []];
        }
        $porRol = app(ReconocimientoPorRolService::class);
        $actual = PayWeek::current();
        $desde  = $actual['start_instant']->copy()->subWeeks(max(1, (int) config('talento.ordenes_por_pagar_semanas', 8)));
        $liquidaciones = TalentoLiquidation::where('colaborador_id', $colaboradorId)
            ->where('period_start', '>=', $desde->copy()->subWeek()->toDateString())
            ->get()
            ->keyBy(fn (TalentoLiquidation $l) => $l->period_start->toDateString());

        $tareas = Task::with(['talentoType'])
            ->whereNotNull('talento_type_id')
            ->whereHas('users', fn ($q) => $q->where('users.id', $userId))
            ->where('status', 'Done')
            ->where(fn ($q) => $q->whereNull('validated_at')->orWhere('validated_at', '>=', $desde))
            ->orderByDesc('validated_at')
            ->orderBy('start_date')
            ->orderBy('start_time')
            ->get();

        $porValidar = [];
        $semanas    = [];
        foreach ($tareas as $t) {
            if (! $t->validated_at) {
                $porValidar[] = $this->itemSemana($t, $actual, $porRol, $userId);
                continue;
            }
            $w   = PayWeek::boundsFor($t->validated_at->copy());
            $liq = $liquidaciones->get($w['period_start']);
            if ($liq?->status === 'paid') {
                continue;
            }
            $semanas[$w['period_start']] ??= ['window' => $w, 'liquidacion' => $liq, 'ordenes' => []];
            $semanas[$w['period_start']]['ordenes'][] = $this->itemSemana($t, $w, $porRol, $userId);
        }
        krsort($semanas);

        return ['por_validar' => $porValidar, 'semanas' => array_values($semanas)];
    }

    /**
     * Historial de la app 1.35: las semanas de pago ya cerradas (hasta $semanas atrás) con cuántas
     * órdenes se validaron en cada una y si ya se pagó. El detalle de una semana es semanaDe().
     */
    public function historialSemanasDe(int $colaboradorId, int $semanas = 26): array
    {
        $userId = $this->getUserId($colaboradorId);
        if (! $userId) {
            return [];
        }
        $actual = PayWeek::current();
        $desde  = $actual['start_instant']->copy()->subWeeks($semanas);

        $porSemana = Task::whereNotNull('talento_type_id')
            ->whereHas('users', fn ($q) => $q->where('users.id', $userId))
            ->where('status', 'Done')
            ->whereBetween('validated_at', [$desde, $actual['start_instant']->copy()->subSecond()])
            ->get(['id', 'validated_at'])
            ->groupBy(fn (Task $t) => PayWeek::boundsFor($t->validated_at->copy())['period_start']);

        $liquidaciones = TalentoLiquidation::where('colaborador_id', $colaboradorId)
            ->where('period_start', '>=', $desde->toDateString())
            ->where('period_start', '<', $actual['period_start'])
            ->get()
            ->keyBy(fn (TalentoLiquidation $l) => $l->period_start->toDateString());

        return $porSemana->keys()->merge($liquidaciones->keys())->unique()->sortDesc()->values()
            ->map(function (string $inicio) use ($porSemana, $liquidaciones) {
                $liq = $liquidaciones->get($inicio);
                $w   = PayWeek::boundsFor(\Carbon\Carbon::parse($inicio)->addDay());

                return [
                    'periodo_inicio' => $w['period_start'],
                    'periodo_fin'    => $w['period_end'],
                    'ordenes'        => $porSemana->get($inicio)?->count() ?? 0,
                    'estado'         => match ($liq?->status) {
                        'paid'   => 'pagada',
                        'closed' => 'liquidada',
                        default  => 'por_pagar',
                    },
                    'puntos'         => $liq ? (int) $liq->total_units : null,
                    'monto'          => $liq ? (float) $liq->gross_pay : null,
                    'pagada_el'      => $liq?->paid_at?->toDateString(),
                ];
            })
            ->all();
    }

    /**
     * Detalle completo de una OT (otShow).
     */
    public function detail(int $id, int $colaboradorId): ?array
    {
        $this->correccionesAbiertas = null;
        $ot = TalentoWorkOrder::with(['type'])
            ->where('id', $id)
            ->where('colaborador_id', $colaboradorId)
            ->first();
        if ($ot) {
            return $this->conAlertasEvidencia($this->detailFromWorkOrder($ot), 'work_order', $ot->id);
        }

        $task = $this->resolveTask($id, $colaboradorId);
        if ($task) {
            $task->load('talentoType');
            $userId = $this->getUserId($colaboradorId);
            $detalle = $this->detailFromTask($task, $userId);
            // 2-dic-2026: orden del área que no es suya; la app avisa que al iniciarla la toma (o se suma si ya va).
            $ajena = ! $task->users->contains('id', $userId);
            $detalle['ajena'] = $ajena;
            $detalle['asignada_a'] = $ajena ? $task->users->map(fn ($u) => trim($u->name . ' ' . $u->father_last_name))->values()->all() : [];
            // 7-dic-2026: el jefe la trabaja a nombre de quien la tiene (la app ya no le dice «pasa a tu nombre»).
            $detalle['a_nombre_de'] = $ajena && $this->porSuGente($task, $colaboradorId);
            // 2-dic-2026: tiempo estimado, lo que lleva y si le corre el reloj (pausar / continuar).
            $detalle['tiempo'] = app(TiemposOrdenService::class)->resumen($task, $userId);
            // #3305: la app muestra y cambia la «Caja trabajada» (solo planta externa).
            $detalle += app(CajaTrabajadaService::class)->resumen($task, auth()->user());

            return $this->conAlertasEvidencia($detalle, 'task', $task->id);
        }

        return null;
    }

    /**
     * Revisión del supervisor en la app (13-nov-2026): el resumen y el detalle que ve el técnico
     * (cliente, fotos firmadas, datos de cierre, material usado) de órdenes que no son suyas. Quién
     * puede verlas lo decide RevisionOrdenesAppService.
     *
     * @return array<int, array> resumen por id de orden
     */
    public function resumenesDeTareas(iterable $tasks): array
    {
        $this->correccionesAbiertas = null;
        $resumenes = [];
        foreach ($tasks as $task) {
            $resumenes[$task->id] = $this->summaryFromTask($task);
        }

        return $resumenes;
    }

    public function detalleDeTarea(Task $task): array
    {
        $this->correccionesAbiertas = null;
        $task->loadMissing('talentoType');

        return $this->conAlertasEvidencia($this->detailFromTask($task), 'task', $task->id);
    }

    /**
     * Lookup ligero para tiposEvidencia.
     * Devuelve stdClass{id, type_id, is_task} o null.
     */
    public function findLight(int $id, int $colaboradorId): ?object
    {
        $ot = TalentoWorkOrder::where('id', $id)
            ->where('colaborador_id', $colaboradorId)
            ->first(['id', 'type_id']);
        if ($ot) {
            return (object)['id' => $ot->id, 'type_id' => $ot->type_id, 'is_task' => false];
        }

        $task = $this->resolveTask($id, $colaboradorId);
        if ($task) {
            return (object)['id' => $task->id, 'type_id' => $task->talento_type_id, 'is_task' => true];
        }

        return null;
    }

    /**
     * UNI-T D2 — punto único de registro de transiciones de orden: evento (E2) + quién la hizo.
     * Detrás de unificacion.interruptores.transiciones_d2; apagado no hace nada.
     * $origen: 'task' | 'work_order'. $columnas: columnas de actor a llenar (assigned_by|completed_by|validated_by).
     */
    public function transicionar(string $origen, int $id, string $evento, ?string $de, ?string $a, ?int $actorId, ?string $motivo = null, array $columnas = [], ?array $datos = null): void
    {
        if (! config('unificacion.interruptores.transiciones_d2')) {
            return;
        }
        try {
            if ($columnas && $actorId) {
                $permitidas = array_intersect($columnas, ['assigned_by', 'completed_by', 'validated_by']);
                $tabla = $origen === 'task' ? 'tasks' : 'talento_work_orders';
                DB::table($tabla)->where('id', $id)->update(array_fill_keys($permitidas, $actorId));
            }
            \App\Modules\Addons\Talento\Services\TalentoOrderEventRecorder::registrar($origen, $id, $evento, $de, $a, $actorId, $motivo, $datos);
        } catch (\Throwable $e) {
            Log::warning('transicionar falló', ['origen' => $origen, 'id' => $id, 'evento' => $evento, 'err' => $e->getMessage()]);
        }
    }

    // ── API pública WRITE (Capa 4.3) ─────────────────────────────────────────

    /**
     * 2-dic-2026 (jefe de planta externa): pausar su tiempo en una orden en curso (sigue en curso; solo deja de contar
     * lo que tarda). Para una orden de varios días o para atender otra cosa.
     */
    public function pausar(int $id, int $colaboradorId): array
    {
        $task = $this->resolveTask($id, $colaboradorId);
        if (! $task) {
            return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
        }
        if ($task->status !== 'InProgress') {
            return ['success' => false, 'message' => 'Solo se pausa una orden en curso.', 'status_code' => 422];
        }
        $at = \App\Modules\Addons\Talento\Support\HechoEn::de(request()) ?? now();
        app(TiemposOrdenService::class)->pausar($task, (int) $this->getUserId($colaboradorId), 'pausa', $at);
        // 25-dic-2026 (planta externa): lo que sigue cuenta como trayecto hasta que continúe o inicie una orden.
        app(TrayectosService::class)->alPausar($task, (int) $this->getUserId($colaboradorId), $at);

        return ['success' => true, 'tiempo' => app(TiemposOrdenService::class)->resumen($task->fresh(), $this->getUserId($colaboradorId))];
    }

    /** Volver a correr su tiempo en una orden en curso (la pausó, terminó su día o entra a ayudar). */
    public function continuar(int $id, int $colaboradorId): array
    {
        $task = $this->resolveTask($id, $colaboradorId);
        if (! $task) {
            return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
        }
        if ($task->status !== 'InProgress') {
            return ['success' => false, 'message' => 'Solo se continúa una orden en curso.', 'status_code' => 422];
        }
        if (! $this->porSuGente($task, $colaboradorId)) {
            $this->sumarAlEquipo($task, $colaboradorId, false);
            app(TiemposOrdenService::class)->abrir($task, (int) $this->getUserId($colaboradorId), \App\Modules\Addons\Talento\Support\HechoEn::de(request()));
        }

        return ['success' => true, 'tiempo' => app(TiemposOrdenService::class)->resumen($task->fresh(), $this->getUserId($colaboradorId))];
    }

    /**
     * 4.3a — Iniciar una OT: pending → in_progress.
     */
    public function iniciar(int $id, int $colaboradorId): array
    {
        $wo = TalentoWorkOrder::where('id', $id)
            ->where('colaborador_id', $colaboradorId)
            ->first();

        if ($wo) {
            if ($wo->status !== 'pending') {
                return ['success' => false, 'message' => "La OT ya está en estado '{$wo->status}'.", 'status_code' => 422];
            }
            $wo->update(['status' => 'in_progress', 'started_at' => now()]);
            $this->transicionar('work_order', $wo->id, 'order.started', 'pending', 'in_progress', auth()->id());
            return ['success' => true, 'status' => $wo->status, 'started_at' => $wo->started_at];
        }

        $task = $this->resolveTask($id, $colaboradorId);
        if ($task) {
            if ($task->status !== 'ToDo') {
                $mapped = self::TASK_STATUS_MAP[$task->status] ?? $task->status;
                return ['success' => false, 'message' => "La OT ya está en estado '{$mapped}'.", 'status_code' => 422];
            }
            // #1326: con una incidencia sin atender la orden está con el supervisor.
            if (app(IncidenciasOrdenService::class)->abierta($task->id)) {
                return ['success' => false, 'message' => 'Esta orden está con tu supervisor por la incidencia que reportaste. Espera a que la regrese o la reprograme.', 'status_code' => 422];
            }
            $aNombreDe = $this->porSuGente($task, $colaboradorId);
            if (! $aNombreDe) {
                $this->sumarAlEquipo($task, $colaboradorId, true);
            }
            $task->update(['status' => 'InProgress']);
            // 2-dic-2026: desde aquí corre su tiempo (contra lo estimado). 7-dic-2026: al jefe que la inicia por su gente, no.
            // 8-dic-2026: en una cuadrilla, también el de sus compañeros (arrancarRelojes).
            if (! $aNombreDe) {
                $this->arrancarRelojes($task, (int) $this->getUserId($colaboradorId), \App\Modules\Addons\Talento\Support\HechoEn::de(request()));
            }
            $this->transicionar('task', $task->id, 'order.started', 'pending', 'in_progress', auth()->id());
            return ['success' => true, 'status' => 'in_progress', 'started_at' => null];
        }

        return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
    }

    /**
     * 4.3b — Guardar nota del técnico.
     */
    public function guardarNota(int $id, int $colaboradorId, ?string $nota): array
    {
        $wo = TalentoWorkOrder::where('id', $id)
            ->where('colaborador_id', $colaboradorId)
            ->first();

        if ($wo) {
            $wo->update(['nota_tecnico' => $nota ?: null]);
            return ['success' => true, 'ok' => true];
        }

        $task = $this->resolveTask($id, $colaboradorId);
        if ($task) {
            $task->update(['nota_tecnico' => $nota ?: null]);
            return ['success' => true, 'ok' => true];
        }

        return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
    }

    /**
     * 4.3c — Reportar incidencia.
     * Tabla hija: tarea_id si fuente es task, work_order_id si es WO.
     * Nota: tasks no tienen status 'incidencia' en el enum; la respuesta devuelve
     * 'incidencia' para compatibilidad con la app pero el task queda en su estado actual.
     */
    public function reportarIncidencia(int $id, int $colaboradorId, array $data, int $userId): array
    {
        $wo = TalentoWorkOrder::where('id', $id)
            ->where('colaborador_id', $colaboradorId)
            ->first();

        if ($wo) {
            if (! in_array($wo->status, ['pending', 'in_progress'])) {
                return ['success' => false, 'message' => "No se puede reportar incidencia en estado '{$wo->status}'.", 'status_code' => 422];
            }
            $incidentId = DB::table('talento_work_order_incidents')->insertGetId([
                'client_uuid'   => $data['client_uuid'] ?? null,
                'work_order_id' => $wo->id,
                'tarea_id'      => null,
                'motivo'        => $data['motivo'],
                'nota'          => $data['nota'] ?? null ?: null,
                'lat'           => isset($data['lat']) ? (float)$data['lat'] : null,
                'lng'           => isset($data['lng']) ? (float)$data['lng'] : null,
                'server_at'     => now(),
                'created_by'    => $userId,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
            $estadoPrevio = $wo->status;
            $wo->update(['status' => 'incidencia']);
            $this->transicionar('work_order', $wo->id, 'order.incident', $estadoPrevio, 'incidencia', $userId, $data['motivo'] ?? null);
            return ['success' => true, 'incident_id' => $incidentId, 'status' => 'incidencia'];
        }

        $task = $this->resolveTask($id, $colaboradorId, false);
        if ($task) {
            $mappedStatus = self::TASK_STATUS_MAP[$task->status] ?? $task->status;
            if (! in_array($mappedStatus, ['pending', 'in_progress'])) {
                return ['success' => false, 'message' => "No se puede reportar incidencia en estado '{$mappedStatus}'.", 'status_code' => 422];
            }
            $incidentId = DB::table('talento_work_order_incidents')->insertGetId([
                'client_uuid'   => $data['client_uuid'] ?? null,
                'work_order_id' => null,
                'tarea_id'      => $task->id,
                'motivo'        => $data['motivo'],
                'nota'          => $data['nota'] ?? null ?: null,
                'lat'           => isset($data['lat']) ? (float)$data['lat'] : null,
                'lng'           => isset($data['lng']) ? (float)$data['lng'] : null,
                'server_at'     => now(),
                'created_by'    => $userId,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
            // #1326: la orden pasa al supervisor. Si ya estaba en curso vuelve a pendiente, para que el
            // supervisor la pueda editar, reasignar o eliminar con las mismas reglas de #1225.
            if ($task->status === 'InProgress') {
                $task->update(['status' => 'ToDo']);
                app(TiemposOrdenService::class)->detenerOrden($task, 'incidencia');
            }
            $this->transicionar('task', $task->id, 'order.incident', $mappedStatus, 'pending', $userId, $data['motivo'] ?? null);
            if ($tecnico = User::find($userId)) {
                app(IncidenciasOrdenService::class)->avisarSupervisor($task, $tecnico, $data['motivo'], $data['nota'] ?? null);
            }
            return ['success' => true, 'incident_id' => $incidentId, 'status' => 'incidencia'];
        }

        return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
    }

    /**
     * 4.3d — Subir evidencia fotográfica.
     * Tabla hija: tarea_id si fuente es task, work_order_id si es WO.
     * Tasks no tienen lat/lng de destino → distance flagging omitido para tasks.
     */
    public function subirEvidencia(int $id, int $colaboradorId, array $data, UploadedFile $file, int $userId): array
    {
        $wo = TalentoWorkOrder::where('id', $id)
            ->where('colaborador_id', $colaboradorId)
            ->first();
        $task   = null;
        $isTask = false;

        if (! $wo) {
            $task = $this->resolveTask($id, $colaboradorId);
            if (! $task) {
                return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
            }
            $aNombreDe = $this->porSuGente($task, $colaboradorId);
            if (! $aNombreDe && in_array($task->status, ['ToDo', 'InProgress'], true)) {
                $this->sumarAlEquipo($task, $colaboradorId, $task->status === 'ToDo');
            }
            $isTask = true;
        }

        $evTypeId = (int)$data['evidence_type_id'];
        $evType   = DB::table('talento_evidence_types')->where('id', $evTypeId)->first();

        // #1286: con una corrección pedida (orden devuelta por el supervisor, o validada con corrección)
        // las fotos nuevas quedan marcadas como de la corrección y el tipo admite otra aunque ya tenga.
        // Sobre la orden ya terminada, solo de los tipos de su orden (u «Otro»).
        $correccion = $isTask ? app(CorreccionEvidenciasService::class)->pedida($task->id) : null;

        if ($correccion && $task->status === 'Done') {
            if (! $this->tipoDeLaOrden((int) $task->talento_type_id, $evTypeId)) {
                return ['success' => false, 'message' => 'Este tipo de evidencia no corresponde a este tipo de orden.', 'code' => 'TIPO_NO_EN_MATRIZ', 'status_code' => 422];
            }
        } elseif (config('unificacion.interruptores.evidencias_d6')) {
            $estado = $isTask ? (self::TASK_STATUS_MAP[$task->status] ?? $task->status) : $wo->status;
            if (! in_array($estado, ['pending', 'in_progress'], true)) {
                return ['success' => false, 'message' => "No se puede subir evidencia en estado '{$estado}'.", 'code' => 'ESTADO_INVALIDO', 'status_code' => 422];
            }
            $typeId = $isTask ? $task->talento_type_id : $wo->type_id;
            $enMatriz = DB::table('talento_ot_type_evidence_requirements')
                ->where('ot_type_id', $typeId)->where('evidence_type_id', $evTypeId)->exists();
            if (! $enMatriz && $evTypeId !== 15) {
                return ['success' => false, 'message' => 'Este tipo de evidencia no corresponde a este tipo de orden.', 'code' => 'TIPO_NO_EN_MATRIZ', 'status_code' => 422];
            }
        }

        if ($evType->requiere_justificacion && empty(trim($data['justificacion'] ?? ''))) {
            return [
                'success'    => false,
                'message'    => 'Este tipo de evidencia requiere una justificación.',
                'code'       => 'JUSTIFICACION_REQUERIDA',
                'status_code'=> 422,
            ];
        }

        if (! $evType->permite_varias && ! $correccion) {
            $fkCol    = $isTask ? 'tarea_id' : 'work_order_id';
            $entityId = $isTask ? $task->id : $wo->id;
            $existe   = DB::table('talento_work_order_media')
                ->where($fkCol, $entityId)
                ->where('evidence_type_id', $evTypeId)
                ->exists();

            if ($existe) {
                return [
                    'success'    => false,
                    'message'    => "Ya existe evidencia de tipo '{$evType->name}' para esta OT.",
                    'code'       => 'TIPO_DUPLICADO',
                    'status_code'=> 422,
                ];
            }
        }

        // 30-nov-2026 (Irving: «fotos en negro», una mano tapando la cámara): la foto oscura, tapada o movida no se
        // guarda; el técnico ve el motivo y «Tomar otra».
        if ($rechazo = $this->fotoNoSirve($file, $evType, (int) ($isTask ? $task->talento_type_id : $wo->type_id), $data)) {
            return $rechazo;
        }

        // 7-dic-2026 (jefe de planta externa, decisión de David): la galería vuelve solo para el jefe; desde el 9-dic, solo
        // el supervisor del área Planta externa (lo revisa el controlador con PermisosApp::galeria). La foto lleva la fecha y el lugar en que se tomó, de la propia foto
        // si los trae; si no, la fecha que manda el teléfono, y el lugar desde donde se subió. El sello dice «De galería».
        $galeria = ($data['origen_captura'] ?? null) === 'galeria';
        if ($galeria) {
            $data['_tomada_galeria'] = $this->fechaDeGaleria($file->getRealPath(), $data);
            $exif = \App\Modules\Addons\Talento\Support\ExifFoto::leer($file->getRealPath());
            if ($exif['lat'] !== null) {
                [$data['lat'], $data['lng'], $data['_lugar_de_la_foto']] = [$exif['lat'], $exif['lng'], true];
            }
        }

        $lat      = (float)$data['lat'];
        $lng      = (float)$data['lng'];
        $accuracy = isset($data['accuracy']) ? (float)$data['accuracy'] : null;
        $potencia = isset($data['potencia_dbm']) ? (float)$data['potencia_dbm'] : null;
        $isMock   = (bool)($data['is_mock_location'] ?? false);

        // Distance flagging solo para WOs (tasks no tienen lat/lng de destino)
        $locationFlagged = false;
        $distanceM       = null;
        if (! $isTask && $wo->latitude && $wo->longitude) {
            $distanceM = $this->haversineMeters($lat, $lng, (float)$wo->latitude, (float)$wo->longitude);
            $flaggedRadius = (float)(DB::table('settings')
                ->where('key', 'talento_media_flagged_radius_m')
                ->value('value') ?? 500);
            $locationFlagged = $distanceM > $flaggedRadius;
        }

        // Separar subdirectorios para evitar colisión entre WO ids y task ids
        $dirPrefix = $isTask ? 't_' : '';
        $entityId  = $isTask ? $task->id : $wo->id;
        $dir       = "talento/media/{$dirPrefix}{$entityId}";
        $name      = Str::uuid() . ($file->guessExtension() === 'png' ? '.png' : '.jpg');
        $path      = $file->storeAs($dir, $name, 'local');
        // #1733: servicio común de fotos (EXIF → 1600 px / 80 → marca proporcional), solo subidas nuevas.
        // 30-nov-2026 (Irving): el único sello de la foto, al pie: la orden y el técnico, y la hora en que se tomó con
        // las coordenadas. La app 1.50 ya solo pone el logo (antes los dos sellos se enciman).
        // 4-dic-2026: la cámara del portal web no pone el logo; aquí se le pone, igual que el de la app.
        // 10-dic-2026 (David): el logo lo pone SIEMPRE el servidor, venga de donde venga la foto. Las apps anteriores a la
        // 1.50 no lo ponen y la actualización no es obligatoria, así que salían fotos sin logo. En las de la app 1.50+
        // cae exacto sobre el que ya traen (mismo archivo, 16 % del lado corto, a un 3 % de la orilla).
        $foto = \App\Services\Fotos\FotoComunService::procesar(
            \Illuminate\Support\Facades\Storage::disk('local')->path($path),
            $this->selloEvidencia($entityId, $userId, $data, $lat, $lng),
            logo: true
        );

        // #2361 (4-dic-2026, decisión de David): la hora de la foto es la de la toma que manda el teléfono, la misma del
        // sello; si no la manda o es sospechosa (más de 10 min adelante o más de 72 h atrás), la del servidor. Así una
        // foto tomada sin señal y subida después conserva su hora. `server_captured_at` sigue con la de la subida.
        $horaCaptura = $this->horaCapturaColumnas($data);
        $tomadaAt = $this->horaDeLaToma($data);

        $mediaId = DB::table('talento_work_order_media')->insertGetId([
            'client_uuid'         => $data['client_uuid'] ?? null,
            'work_order_id'       => $isTask ? null : $wo->id,
            'tarea_id'            => $isTask ? $task->id : null,
            'evidence_type_id'    => $evTypeId,
            'type'                => 'completion',
            'file_path'           => $path,
            'captured_lat'        => $lat,
            'captured_lng'        => $lng,
            'captured_at'         => $galeria ? ($data['_tomada_galeria'] ?? now()) : $tomadaAt,
            'server_captured_at'  => now(),
            'captured_in_app'     => ! $galeria,
            'watermark_applied'   => true,
            'location_flagged'    => $locationFlagged,
            'is_mock_location'    => $isMock,
            'location_distance_m' => $distanceM,
            'potencia_dbm'        => $potencia,
            'gps_accuracy_m'      => $accuracy,
            'justificacion'       => $data['justificacion'] ?? null ?: null,
            'serial'              => ($data['serial'] ?? null) ?: null,
            'source'              => $data['source'] ?? 'mobile',   // portal web manda 'portal_web'; app móvil no se afecta

            'created_by'          => $userId,
            'created_at'          => now(),
        ] + ($correccion ? ['correccion_id' => $correccion->id] : [])
          + $this->origenCapturaColumna($data)
          + $horaCaptura
          + $this->r2Columnas($data, $path)
          + \App\Services\Fotos\FotoComunService::columnas('talento_work_order_media', $foto));

        // Auto-start si aún está pendiente
        if ($isTask) {
            if ($task->status === 'ToDo') {
                $task->update(['status' => 'InProgress']);
                if (empty($aNombreDe)) {
                    $this->arrancarRelojes($task, $userId, \App\Modules\Addons\Talento\Support\HechoEn::de(request()));
                }
            }
        } else {
            if ($wo->status === 'pending') {
                $wo->update(['status' => 'in_progress']);
            }
        }

        $saludRed = $potencia !== null ? $this->calcularSaludRed($potencia) : null;

        $this->revisarEvidencia($isTask ? 'task' : 'work_order', $isTask ? $task->id : $wo->id, 'subida', $userId);

        return ['success' => true, 'media_id' => $mediaId, 'salud_red' => $saludRed];
    }

    /**
     * 11-nov-2026 (#1347): las fotos ya subidas de una orden, para la pantalla de evidencias de la
     * app, y si todavía se pueden quitar (orden pendiente o en curso).
     */
    public function evidenciasParaCaptura(object $ot): array
    {
        $editable = $this->evidenciaEditable($ot);
        // #1286: la devolución o corrección abierta (la app muestra la nota). Con la orden ya terminada
        // solo se quitan las fotos de la corrección; devuelta (en curso) se edita como cualquier abierta.
        $correccion = $ot->is_task ? app(CorreccionEvidenciasService::class)->abierta($ot->id) : null;
        $pedidaId = ($correccion['estado'] ?? null) === 'pedida' ? $correccion['id'] : null;

        $evidencias = DB::table('talento_work_order_media')
            ->where($ot->is_task ? 'tarea_id' : 'work_order_id', $ot->id)
            ->whereNotNull('evidence_type_id')
            ->orderBy('created_at')
            ->get([
                'id', 'evidence_type_id as type_id', 'created_at', 'potencia_dbm', 'type as media_type',
                ...(CorreccionEvidenciasService::disponible() ? ['correccion_id'] : []),
            ])
            ->map(function ($e) use ($editable, $pedidaId) {
                $e = $this->conFotoFirmada($e);
                $e->quitable = $editable || ($pedidaId && (int) ($e->correccion_id ?? 0) === $pedidaId);
                return $e;
            })
            ->all();

        return ['evidencias' => $evidencias, 'puede_eliminar' => $editable, 'correccion' => $correccion];
    }

    /**
     * #1286: tipos de evidencia de un tipo de orden (su matriz, más «Otro»), o null si el tipo no
     * tiene matriz (entonces vale cualquiera).
     */
    public function tiposDeLaOrden(int $ordenTypeId): ?array
    {
        $ids = DB::table('talento_ot_type_evidence_requirements')
            ->where('ot_type_id', $ordenTypeId)
            ->pluck('evidence_type_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        return $ids ? array_values(array_unique([...$ids, 15])) : null;
    }

    private function tipoDeLaOrden(int $ordenTypeId, int $evTypeId): bool
    {
        $permitidos = $this->tiposDeLaOrden($ordenTypeId);

        return $permitidos === null || in_array($evTypeId, $permitidos, true);
    }

    /** #1286: foto de la corrección que todavía espera al técnico (se puede quitar con la orden terminada). */
    private function esFotoDeCorreccionPedida(object $ot, TalentoWorkOrderMedia $media): bool
    {
        if (! $ot->is_task || ! $media->correccion_id) {
            return false;
        }
        $pedida = app(CorreccionEvidenciasService::class)->pedida($ot->id);

        return $pedida && (int) $pedida->id === (int) $media->correccion_id;
    }

    /**
     * 11-nov-2026 (#1347): el técnico quita una foto suya que salió mal para tomarla de nuevo.
     * Solo con la orden pendiente o en curso; ya terminada no. Se borra el archivo y queda en
     * activity_log quién la quitó, de qué tipo era y cuándo se había tomado.
     */
    public function eliminarEvidencia(int $id, int $mediaId, int $colaboradorId, int $userId): array
    {
        $ot = $this->findLight($id, $colaboradorId);
        if (! $ot) {
            return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
        }

        $media = TalentoWorkOrderMedia::where('id', $mediaId)
            ->where($ot->is_task ? 'tarea_id' : 'work_order_id', $ot->id)
            ->whereNotNull('evidence_type_id')
            ->first();
        if (! $media || $media->isSensitive()) {
            return ['success' => false, 'message' => 'Evidencia no encontrada.', 'status_code' => 404];
        }

        if (! $this->evidenciaEditable($ot) && ! $this->esFotoDeCorreccionPedida($ot, $media)) {
            return ['success' => false, 'message' => 'La orden ya se terminó; sus evidencias ya no se pueden quitar.', 'code' => 'ESTADO_INVALIDO', 'status_code' => 422];
        }

        $tipo = DB::table('talento_evidence_types')->where('id', $media->evidence_type_id)->value('name');
        $path = $media->file_path;
        $media->delete();
        Storage::disk('local')->delete($path);

        activity('talento')
            ->performedOn($ot->is_task ? Task::find($ot->id) : TalentoWorkOrder::find($ot->id))
            ->causedBy(User::find($userId))
            ->withProperties([
                'media_id' => $mediaId, 'tipo' => $tipo, 'tomada' => (string) $media->captured_at,
                'potencia_dbm' => $media->potencia_dbm, 'archivo' => $path,
            ])
            ->log('Evidencia quitada desde la app para tomarla de nuevo');

        return ['success' => true];
    }

    private function evidenciaEditable(object $ot): bool
    {
        $estado = $ot->is_task
            ? (self::TASK_STATUS_MAP[Task::where('id', $ot->id)->value('status')] ?? null)
            : TalentoWorkOrder::where('id', $ot->id)->value('status');

        return in_array($estado, ['pending', 'in_progress'], true);
    }

    /**
     * #1202: el técnico guarda los datos de la plantilla que se capturan al cerrar (app y portal).
     * Solo en sus órdenes de `tasks` y mientras sigan abiertas; ya terminadas no se cambian.
     */
    public function guardarDatosCierre(int $id, int $colaboradorId, array $datos, array $checklist, int $userId): array
    {
        $ot = $this->findLight($id, $colaboradorId);
        if (! $ot || ! $ot->is_task) {
            return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
        }
        if (! $this->evidenciaEditable($ot)) {
            return ['success' => false, 'message' => 'La orden ya se terminó; sus datos ya no se pueden cambiar.', 'code' => 'ESTADO_INVALIDO', 'status_code' => 422];
        }

        return app(CierrePlantillaService::class)->guardar($ot->id, $datos, $checklist, $userId);
    }

    /**
     * 4.3e — Completar una OT: in_progress → completed.
     * Valida evidencias requeridas y gate dBm. NO toca el ledger (eso es Capa 4.4).
     */
    public function completar(int $id, int $colaboradorId, array $data): array
    {
        $wo = TalentoWorkOrder::where('id', $id)
            ->where('colaborador_id', $colaboradorId)
            ->first();

        if ($wo) {
            if ($wo->status !== 'in_progress') {
                return ['success' => false, 'message' => "Solo se puede completar una OT en curso (estado actual: '{$wo->status}').", 'status_code' => 422];
            }
            $ev = $this->validarEvidencias($wo->type_id, 'work_order_id', $wo->id);
            if ($ev !== null) return $ev;

            // #3149: en un cambio de domicilio hay que decir qué pasó con el drop anterior.
            $drops = app(\App\Modules\Addons\MapaRed\Services\DropOrdenService::class);
            $retiro = isset($data['drop_anterior_retirado']) ? (bool) $data['drop_anterior_retirado'] : null;
            if ($retiro === null && $drops->faltaPreguntaRetiro($data['canal'] ?? null, 'work_order', $wo->id, $wo->type_id)) {
                return $this->preguntaDropAnterior();
            }

            $dbm = $this->verificarGateDbm($wo->type_id, 'work_order_id', $wo->id);
            if (isset($dbm['error'])) return $dbm['error'];

            $this->revisarEvidencia('work_order', $wo->id, 'cierre', auth()->id());
            $bloqueo = $this->bloqueoCierreEvidencia('work_order', $wo->id);
            if (isset($bloqueo['error'])) return $bloqueo['error'];

            // 30-nov-2026 (Irving): la potencia se lee de la ONU; fuera de lo permitido no se cierra.
            $potencia = app(PotenciaOnuService::class)->alCerrarOt($wo, auth()->id());
            if (($potencia['resultado'] ?? null) === PotenciaOnuService::FUERA) {
                return $this->potenciaFuera();
            }

            $updates = ['status' => 'completed', 'completed_at' => now()];
            if (! empty($data['nota_tecnico'])) {
                $updates['nota_tecnico'] = $data['nota_tecnico'];
            }
            $wo->update($updates);
            if ($retiro !== null && $drops->preguntaActiva($data['canal'] ?? null) && $drops->esCambioDeDomicilio($wo->type_id)) {
                $drops->responderRetiro('work_order', $wo->id, $wo->client_id, $retiro, $wo->created_at, auth()->id());
            }
            $drops->aplicarReconexion('work_order', $wo->id, $wo->client_id);
            $this->transicionar('work_order', $wo->id, 'order.completed', 'in_progress', 'completed', auth()->id(), null, ['completed_by']);

            return [
                'success'      => true,
                'status'       => 'completed',
                'completed_at' => $wo->completed_at,
                'dbm_tier'     => $dbm['tier'],
                'evidencia_avisos' => $bloqueo['avisos'],
            ];
        }

        $task = $this->resolveTask($id, $colaboradorId);
        if ($task) {
            $aNombreDe = $this->porSuGente($task, $colaboradorId);
            if ($task->status === 'InProgress' && ! $aNombreDe) {
                $this->sumarAlEquipo($task, $colaboradorId, false);
            }
            if ($task->status !== 'InProgress') {
                $mapped = self::TASK_STATUS_MAP[$task->status] ?? $task->status;
                return ['success' => false, 'message' => "Solo se puede completar una OT en curso (estado actual: '{$mapped}').", 'status_code' => 422];
            }
            $ev = $this->validarEvidencias($task->talento_type_id, 'tarea_id', $task->id);
            if ($ev !== null) return $ev;

            // #1202: los datos obligatorios de la plantilla que el técnico captura al cerrar.
            $faltanDatos = app(CierrePlantillaService::class)->faltantes($task->id);
            if ($faltanDatos) {
                return [
                    'success'     => false,
                    'message'     => 'Faltan datos de la orden por capturar: ' . implode(', ', $faltanDatos) . '.',
                    'code'        => 'DATOS_CIERRE_FALTANTES',
                    'faltan'      => $faltanDatos,
                    'status_code' => 422,
                ];
            }

            // #3149: en un cambio de domicilio hay que decir qué pasó con el drop anterior.
            $drops = app(\App\Modules\Addons\MapaRed\Services\DropOrdenService::class);
            $retiro = isset($data['drop_anterior_retirado']) ? (bool) $data['drop_anterior_retirado'] : null;
            if ($retiro === null && $drops->faltaPreguntaRetiro($data['canal'] ?? null, 'task', $task->id, $task->talento_type_id)) {
                return $this->preguntaDropAnterior();
            }

            $dbm = $this->verificarGateDbm($task->talento_type_id, 'tarea_id', $task->id);
            if (isset($dbm['error'])) return $dbm['error'];

            // 2-dic-2026 (jefe de planta externa): si tardó más de lo estimado, dice por qué antes de cerrarla (aunque
            // sea un minuto). Va antes de leer la ONU para no leerla dos veces cuando falta el motivo.
            $tiempos = app(TiemposOrdenService::class);
            $cierreAt = \App\Modules\Addons\Talento\Support\HechoEn::de(request()) ?? now();
            // 25-dic-2026 (planta externa): si el cierre sube tarde, el reloj de la orden llega hasta la hora del cierre
            // (se guarda así abajo, con recortarAlCierre, ya que pasó las revisiones).
            $minutosReales = $tiempos->minutosReales($task, $cierreAt, PlantaExterna::esOrden($task));
            $excedido = $tiempos->excedido($task, $minutosReales);
            $motivoExcedido = trim((string) ($data['motivo_excedido'] ?? '')) ?: trim((string) $task->motivo_excedido);
            if ($excedido && mb_strlen($motivoExcedido) < 5) {
                return [
                    'success'      => false,
                    'message'      => 'Tardaste más de lo estimado. Escribe por qué para cerrarla.',
                    'code'         => 'MOTIVO_EXCEDIDO',
                    'estimado_min' => (int) $task->estimado_minutos,
                    'real_min'     => $minutosReales,
                    'status_code'  => 422,
                ];
            }

            $this->revisarEvidencia('task', $task->id, 'cierre', auth()->id());
            $bloqueo = $this->bloqueoCierreEvidencia('task', $task->id);
            if (isset($bloqueo['error'])) return $bloqueo['error'];

            // 30-nov-2026 (Irving): la potencia se lee de la ONU; fuera de lo permitido no se cierra.
            $potencia = app(PotenciaOnuService::class)->alCerrarTarea($task, auth()->id());
            if (($potencia['resultado'] ?? null) === PotenciaOnuService::FUERA) {
                return $this->potenciaFuera();
            }

            $updates = ['status' => 'Done'];
            // Sin verificar (no se pudo leer la ONU) no se valida sola: la revisa el supervisor.
            if (! config('unificacion.interruptores.validacion_separada')
                && ($potencia['resultado'] ?? null) !== PotenciaOnuService::SIN_VERIFICAR) {
                $updates['validated_at'] = now();
            }
            if (! empty($data['nota_tecnico'])) {
                $updates['nota_tecnico'] = $data['nota_tecnico'];
            }
            // 27-nov-2026 (jefe de planta externa): queda quién la cerró aunque se la hayan mandado a otro, también con
            // las transiciones (D2) apagadas; con ellas prendidas transicionar() lo vuelve a escribir igual.
            if (Schema::hasColumn('tasks', 'completed_by')) {
                $updates['completed_by'] = auth()->id();
            }
            if (TiemposOrdenService::disponible()) {
                $updates['minutos_reales'] = $minutosReales;
                $updates['motivo_excedido'] = $excedido ? mb_substr($motivoExcedido, 0, 2000) : null;
            }
            // 24-dic-2026 (planta externa): quienes la trabajaban (y quien la cierra, si no es el jefe a nombre de otro)
            // salen en trayecto a la siguiente orden.
            $aTrayecto = TiemposOrdenService::disponible()
                ? \App\Modules\Addons\Talento\Models\TalentoOrdenTiempo::where('tarea_id', $task->id)->whereNull('fin_at')->pluck('user_id')->all()
                : [];
            $aTrayecto = array_merge($aTrayecto, PlantaExterna::esOrden($task) ? $tiempos->recortarAlCierre($task, $cierreAt) : []);
            if (! $aNombreDe) {
                $aTrayecto[] = (int) auth()->id();
            }
            $task->update($updates);
            $clientId = $task->client_main_information_id
                ? (int) DB::table('client_main_information')->where('id', $task->client_main_information_id)->value('client_id') ?: null : null;
            if ($retiro !== null && $drops->preguntaActiva($data['canal'] ?? null) && $drops->esCambioDeDomicilio($task->talento_type_id)) {
                $drops->responderRetiro('task', $task->id, $clientId, $retiro, $task->created_at, auth()->id());
            }
            $drops->aplicarReconexion('task', $task->id, $clientId);
            $tiempos->detenerOrden($task, 'cierre', $cierreAt);
            $enTrayecto = app(TrayectosService::class)->alCerrarOrden($task, $aTrayecto, $cierreAt);
            $task->refresh();
            if ($aNombreDe) {
                activity('talento')->performedOn($task)->causedBy(auth()->user())
                    ->withProperties(['colaborador_id' => $colaboradorId, 'asignada_a' => $task->users()->pluck('users.id')->all()])
                    ->log("Planta externa: el jefe cerró la orden #{$task->id} a nombre de quien la tiene asignada");
            }
            $this->transicionar('task', $task->id, 'order.completed', 'in_progress', 'completed', auth()->id(), null, ['completed_by']);
            // #1202 punto 4: sin la revisión del supervisor la orden queda validada al terminarla.
            if ($task->validated_at) {
                $this->descontarCustodia($task);
            }
            // #1286: si el supervisor la había devuelto, su nota queda atendida y la orden vuelve a su revisión.
            app(CorreccionEvidenciasService::class)->alCompletar($task->id, $this->getUserId($colaboradorId), $data['nota_tecnico'] ?? null);
            $this->cerrarTicketSiCorresponde($task);
            if ((int) $task->talento_type_id === 3) { // 3 = Cambio de equipo
                app(\App\Services\PppoeCsidReaprenderService::class)->alCerrarOtCambioEquipo($task);
            }

            return [
                'success'      => true,
                'status'       => 'completed',
                'completed_at' => $task->finish_at,
                'dbm_tier'     => $dbm['tier'],
                'evidencia_avisos' => $bloqueo['avisos'],
                // 24-dic-2026: si a quien la cerró le empezó solo el trayecto a la siguiente (la app 1.65 lo dice).
                'trayecto_iniciado' => in_array((int) auth()->id(), $enTrayecto, true),
            ];
        }

        return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
    }

    /** #3149 */
    private function preguntaDropAnterior(): array
    {
        return [
            'success'     => false,
            'message'     => '¿Se retiró el drop del domicilio anterior? Contesta para cerrar la orden.',
            'code'        => 'PREGUNTA_DROP_ANTERIOR',
            'status_code' => 422,
        ];
    }

    /** Al técnico no se le dice la potencia ni el límite (Irving, 30-nov-2026): solo que no está dentro de lo permitido. */
    private function potenciaFuera(): array
    {
        return [
            'success'     => false,
            'message'     => PotenciaOnuService::MENSAJE_FUERA,
            'code'        => 'POTENCIA_ONU_FUERA',
            'status_code' => 422,
        ];
    }

    /**
     * G3b — Regla explícita (apagada por defecto): al completar la última orden abierta de un ticket,
     * el ticket pasa a «Cerrado». Con el interruptor apagado los estados son independientes.
     */
    private function cerrarTicketSiCorresponde($task): void
    {
        if (! config('unificacion.interruptores.cierre_orden_cierra_ticket_g3b') || ! $task->ticket_id) {
            return;
        }
        $abiertas = \App\Models\Task::where('ticket_id', $task->ticket_id)
            ->where('id', '!=', $task->id)
            ->whereNotIn('status', ['Done', 'Cancelled'])
            ->exists();
        if ($abiertas) {
            return;
        }
        $ticket = \App\Models\Ticket::find($task->ticket_id);
        if ($ticket && $ticket->estado !== 'Cerrado') {
            $ticket->update(['estado' => 'Cerrado']);
        }
    }

    // ── Admin SPA — LIST + SHOW ───────────────────────────────────────────────

    /** Resuelve datos de prospecto CRM a partir de crm_lead_information.id */
    private function prospectoByCrmLeadId(?int $crmLeadId): ?array
    {
        if (! $crmLeadId) {
            return null;
        }
        $info = DB::table('crm_lead_information')
            ->join('crm_main_information', 'crm_main_information.crm_id', '=', 'crm_lead_information.crm_id')
            ->where('crm_lead_information.id', $crmLeadId)
            ->first(['crm_main_information.name', 'crm_main_information.father_last_name', 'crm_main_information.mother_last_name']);
        if (! $info) {
            return null;
        }
        $nombre = trim(implode(' ', array_filter([
            $info->name,
            $info->father_last_name,
            $info->mother_last_name,
        ])));
        return ['id' => $crmLeadId, 'nombre' => $nombre ?: null];
    }

    /**
     * Nombre, dirección y teléfono del prospecto CRM con la misma forma que clientByInfoId().
     * Casi ningún prospecto tiene `address` armada: se compone de calle, números, colonia y municipio.
     */
    private function prospectoContacto(?int $crmLeadId): array
    {
        $vacio = ['name' => null, 'address' => null, 'phone' => null];
        if (! $crmLeadId) {
            return $vacio;
        }
        $info = DB::table('crm_lead_information as l')
            ->join('crm_main_information as m', 'm.crm_id', '=', 'l.crm_id')
            ->leftJoin('colonies as c', 'c.id', '=', 'm.colony_id')
            ->leftJoin('municipalities as mu', 'mu.id', '=', 'm.municipality_id')
            ->where('l.id', $crmLeadId)
            ->first([
                'm.name', 'm.father_last_name', 'm.mother_last_name', 'm.address', 'm.street',
                'm.external_number', 'm.internal_number', 'm.phone', 'm.phone2',
                'c.name as colonia', 'mu.name as municipio',
            ]);
        if (! $info) {
            return $vacio;
        }
        $calle = trim(implode(' ', array_filter([$info->street, $info->external_number, $info->internal_number])));
        return [
            'name'    => trim(implode(' ', array_filter([
                $info->name,
                $info->father_last_name,
                $info->mother_last_name,
            ]))) ?: null,
            'address' => $info->address ?: (implode(', ', array_filter([$calle, $info->colonia, $info->municipio])) ?: null),
            'phone'   => $info->phone ?: ($info->phone2 ?: null),
        ];
    }

    /** Cliente de la orden para Talento › Órdenes: id (para abrir su ficha) y nombre. */
    private function clienteResumen(?int $clientId): ?array
    {
        if (! $clientId) {
            return null;
        }
        $cliente = $this->clientByClientId($clientId);

        // #1228: también la dirección, para mostrar qué cambia al cambiar el cliente de una orden.
        return ['id' => $clientId, 'nombre' => $cliente['name'] ?: "Cliente #{$clientId}", 'direccion' => $cliente['address']];
    }

    /**
     * Item #1200 — clientes para el «Cliente de referencia» de una orden de planta externa.
     * Busca por número de cliente exacto, nombre completo o teléfono. Solo lo necesario para
     * elegirlo: número, nombre y dirección.
     */
    public function searchClientesReferencia(string $search, int $limit = 10): array
    {
        $search = trim($search);
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';

        return DB::table('client_main_information')
            ->whereNull('deleted_at')
            ->whereNotNull('client_id')
            ->where(function ($q) use ($search, $like) {
                if (ctype_digit(ltrim($search, '0')) && ltrim($search, '0') !== '') {
                    $q->orWhere('client_id', (int) ltrim($search, '0'));
                }
                $q->orWhereRaw("CONCAT_WS(' ', name, father_last_name, mother_last_name) LIKE ?", [$like])
                  ->orWhere('phone', 'like', $like);
            })
            // El número de cliente exacto va primero (los demás pueden coincidir por teléfono).
            ->orderByRaw('client_id = ? DESC', [(int) ltrim($search, '0')])
            ->orderBy('client_id')
            ->limit($limit)
            ->get(['client_id', 'name', 'father_last_name', 'mother_last_name', 'address'])
            ->map(fn ($r) => [
                'id'        => (int) $r->client_id,
                'nombre'    => trim(implode(' ', array_filter([$r->name, $r->father_last_name, $r->mother_last_name]))) ?: "Cliente #{$r->client_id}",
                'direccion' => $r->address ?: null,
            ])
            ->values()
            ->all();
    }

    /**
     * #9991204 (Fase A1 de #9991201) — prospectos CRM para el dropdown del modal
     * "Nueva Orden de Trabajo". Devuelve 2 grupos: los del propio técnico primero
     * (crm_techical_user_id = colaborador.user_id — decisión q3 de Irving) y el
     * resto del listado activo. "Activo" = decisión q1 de Irving: Nuevo, Contactado,
     * Interesado, Instalacion — EXCLUYE Ganado (ya es cliente) y Perdido (descartado).
     */
    public function searchProspectosCrm(?int $colaboradorId, ?string $search, int $limit = 10): array
    {
        $activeStatuses = ['Nuevo', 'Contactado', 'Interesado', 'Instalacion'];
        $select = ['cli.id', 'cmi.name', 'cmi.father_last_name', 'cmi.mother_last_name', 'cmi.phone', 'cli.crm_status'];

        $base = fn () => DB::table('crm_lead_information as cli')
            ->join('crm_main_information as cmi', 'cmi.crm_id', '=', 'cli.crm_id')
            ->whereIn('cli.crm_status', $activeStatuses);

        $applySearch = function ($q) use ($search) {
            if (! $search) {
                return;
            }
            $q->where(function ($w) use ($search) {
                $w->where('cmi.name', 'like', "%{$search}%")
                    ->orWhere('cmi.father_last_name', 'like', "%{$search}%")
                    ->orWhere('cmi.mother_last_name', 'like', "%{$search}%")
                    ->orWhere('cmi.phone', 'like', "%{$search}%");
            });
        };

        $userId = $colaboradorId ? TalentoColaborador::where('id', $colaboradorId)->value('user_id') : null;

        $propios = [];
        $propiosIds = [];
        if ($userId) {
            $q = $base()->where('cli.crm_techical_user_id', $userId);
            $applySearch($q);
            $rows = $q->orderByDesc('cli.id')->limit($limit)->get($select);
            $propiosIds = $rows->pluck('id')->all();
            $propios = $rows->map(fn ($r) => $this->formatProspecto($r))->all();
        }

        $q2 = $base();
        if ($propiosIds) {
            $q2->whereNotIn('cli.id', $propiosIds);
        }
        $applySearch($q2);
        $generales = $q2->orderByDesc('cli.id')->limit($limit)->get($select)
            ->map(fn ($r) => $this->formatProspecto($r))->all();

        return ['propios' => $propios, 'generales' => $generales];
    }

    private function formatProspecto(object $r): array
    {
        $nombre = trim(implode(' ', array_filter([$r->name, $r->father_last_name, $r->mother_last_name])));
        return [
            'id'       => $r->id,
            'nombre'   => $nombre ?: '(sin nombre)',
            'telefono' => $r->phone,
            'status'   => $r->crm_status,
        ];
    }

    /** #1200 Fase E4: {id, nombre} del equipo con que se asignó la orden (la copia guardada), o null. */
    private function equipoDeTarea(Task $task): ?array
    {
        $principal = collect(app(OrderParticipantsService::class)->listar('task', $task->id))->firstWhere('rol', 'principal');
        $equipoId = $principal['equipo_id'] ?? null;
        $nombre = $equipoId ? DB::table('talento_equipos')->where('id', $equipoId)->value('nombre') : null;

        return $nombre ? ['id' => (int) $equipoId, 'nombre' => $nombre] : null;
    }

    /** #1325: [{colaborador_id, user_id, nombre}] de los auxiliares de una orden en equipo. */
    private function auxiliaresDeTarea(Task $task): array
    {
        $ids = OrdenEquipo::auxiliaresUserIds($task);
        if (! $ids) {
            return [];
        }
        $colaboradores = TalentoColaborador::whereIn('user_id', $ids)->pluck('id', 'user_id');

        return User::whereIn('id', $ids)->get(['id', 'name', 'father_last_name', 'mother_last_name'])
            ->sortBy(fn ($u) => array_search($u->id, $ids, true))
            ->map(fn ($u) => [
                'colaborador_id' => $colaboradores[$u->id] ?? null,
                'user_id'        => $u->id,
                'nombre'         => trim(implode(' ', array_filter([$u->name, $u->father_last_name, $u->mother_last_name]))),
            ])
            ->values()
            ->all();
    }

    private function adminItemFromTask(Task $task): array
    {
        // #1325: con órdenes en equipo, la persona de la orden es el responsable (no el primer asignado).
        $firstUser   = $task->users->firstWhere('id', OrdenEquipo::responsableUserId($task)) ?? $task->users->first();
        $colaborador = $firstUser
            ? TalentoColaborador::with('user')->where('user_id', $firstUser->id)->first()
            : null;

        $scheduledAt = null;
        if ($task->start_date) {
            $scheduledAt = \App\Services\TaskScheduleService::start($task->start_date, $task->start_time)
                ->format('Y-m-d H:i:s');
        }

        $type = $task->talentoType;

        return [
            'id'             => $task->id,
            'colaborador_id' => $colaborador?->id,
            'type_id'        => $task->talento_type_id,
            'points'         => $task->points,
            'is_billable'    => (bool) $task->is_billable,
            // #1286: terminada y validada sale «Validada»; terminada sin validar, «completed» (por validar).
            'status'         => $this->estadoDeTarea($task),
            'scheduled_at'   => $scheduledAt,
            // Item #1158: abierta y con su día ya pasado.
            'atrasada'       => $scheduledAt !== null
                && in_array($task->status, AgendaOrdenesService::ESTADOS_ABIERTOS, true)
                && substr($scheduledAt, 0, 10) < now()->toDateString(),
            'notes'          => $task->description,
            // Item #1200: en planta externa el título identifica la orden ("[Habilitar caja] Zona 3 · Caja 12").
            'title'          => $task->title,
            'nota_tecnico'   => $task->nota_tecnico,
            'validated_at'   => $task->validated_at,
            'validated_by'   => null,
            'created_at'     => $task->created_at,
            'updated_at'     => $task->updated_at,
            'colaborador'    => $colaborador ? [
                'id'      => $colaborador->id,
                'user_id' => $firstUser->id,
                'user'    => [
                    'id'                => $firstUser->id,
                    'name'              => $firstUser->name,
                    'father_last_name'  => $firstUser->father_last_name,
                    'mother_last_name'  => $firstUser->mother_last_name,
                ],
            ] : null,
            // #1325: auxiliares del responsable (vacío sin órdenes en equipo).
            'auxiliares'     => $this->auxiliaresDeTarea($task),
            // #1200 Fase E4: equipo de origen (copia al asignar); el responsable es el líder.
            'equipo'         => $this->equipoDeTarea($task),
            // #1326: incidencia sin atender (la orden está con el supervisor).
            'incidencia'     => ! $task->trashed() && in_array($task->status, ['ToDo', 'InProgress'], true)
                ? app(IncidenciasOrdenService::class)->abierta($task->id)
                : null,
            'type' => $type ? [
                'id'                  => $type->id,
                'name'                => $type->name,
                'category'            => $type->category,
                'area'                => $type->area ?? TalentoWorkOrderType::AREA_CLIENTE,
                'points'              => $type->points,
                'is_billable'         => (bool) $type->is_billable,
                'requires_validation' => (bool) $type->requires_validation,
                'active'              => true,
            ] : null,
            'assigned_by'    => null,
            'work_activities' => [],
            'cliente'        => $this->clienteResumen($task->client_main_information_id
                ? DB::table('client_main_information')->where('id', $task->client_main_information_id)->value('client_id')
                : null),
            'prospecto'      => $this->prospectoByCrmLeadId($task->crm_lead_id),
            // #1225: con qué más está ligada (el aviso de eliminar dice que el prospecto y el ticket no se tocan).
            'ticket_id'      => $task->ticket_id ? (int) $task->ticket_id : null,
            // #1228: lo que es del cliente actual y no deja cambiarle el cliente (ticket, ONU, servicio).
            'vinculos'       => OrdenPendienteService::vinculosDelCliente($task),
            'eliminada'      => $task->trashed() ? [
                'cuando' => $task->deleted_at?->format('Y-m-d H:i'),
                'por'    => $task->eliminada_por
                    ? trim((string) DB::table('users')->where('id', $task->eliminada_por)->selectRaw("CONCAT_WS(' ', name, father_last_name) as n")->value('n')) ?: null
                    : null,
                'motivo' => $task->motivo_eliminacion,
            ] : null,
            '_source'        => 'task',
        ];
    }

    public function listForAdmin(array $filters, int $perPage = 25, int $page = 1): array
    {
        $colaboradorId = $filters['colaborador_id'] ?? null;
        $status        = $filters['status']         ?? null;
        $typeId        = $filters['type_id']        ?? null;
        $from          = $filters['from']           ?? null;
        $to            = $filters['to']             ?? null;
        $search        = $filters['search']         ?? null;
        $prospecto     = $filters['prospecto']      ?? null;
        // #1225: "Ver eliminadas" — solo las órdenes borradas (lógico) de `tasks`; el controller ya
        // revisó el permiso. Las antiguas no se eliminan desde aquí, así que no entran.
        $eliminadas    = ! empty($filters['eliminadas']);
        // #2222: por defecto la orden más reciente (número mayor) arriba.
        $orden         = in_array($filters['order'] ?? null, self::ORDEN_COLUMNAS, true) ? $filters['order'] : 'id';
        $descendente   = (bool) ($filters['dir'] ?? true);

        // Filtro "Buscar prospecto" (#9991201): TalentoWorkOrder no tiene crm_lead_id
        // (tabla sin uso, 0 filas — decisión ya tomada al construir #9991205/#9991206),
        // así que solo puede matchear tasks. Resolver primero los crm_lead_information.id
        // que matchean el texto, luego whereIn en el task query de abajo.
        $prospectoLeadIds = null;
        if ($prospecto) {
            $prospectoLeadIds = DB::table('crm_lead_information as cli')
                ->join('crm_main_information as cmi', 'cmi.crm_id', '=', 'cli.crm_id')
                ->where(function ($w) use ($prospecto) {
                    $w->where('cmi.name', 'like', "%{$prospecto}%")
                        ->orWhere('cmi.father_last_name', 'like', "%{$prospecto}%")
                        ->orWhere('cmi.mother_last_name', 'like', "%{$prospecto}%");
                })
                ->pluck('cli.id')
                ->all();
        }

        // David (29-sep, verificando Órdenes): colaborador_id ahora también
        // acepta un ARREGLO (IDOR real encontrado: talento.work_orders.view
        // lo tiene TECNICO directo, y sin scoping cualquiera veía las
        // órdenes de CUALQUIER colaborador con solo omitir el filtro). El
        // controller pasa un arreglo [yo + mi equipo] cuando quien pide no
        // es staff; whereIn cubre ambos casos, where() seguía cubriendo el
        // caso de un solo id (uso normal, ficha de un colaborador puntual).
        $woQuery = TalentoWorkOrder::with(['colaborador.user', 'type', 'assignedBy'])
            ->when($colaboradorId, fn($q, $v) => is_array($v) ? $q->whereIn('colaborador_id', $v) : $q->where('colaborador_id', $v))
            ->when($status,        fn($q, $v) => $q->where('status', $v))
            ->when($typeId,        fn($q, $v) => $q->where('type_id', $v))
            ->when($from,          fn($q, $v) => $q->where('scheduled_at', '>=', $v))
            ->when($to,            fn($q, $v) => $q->where('scheduled_at', '<=', $v . ' 23:59:59'))
            ->when($search, fn($q, $s) => $q->whereHas('colaborador.user', fn($u) => $u->where('name', 'like', "%$s%")))
            ->when($prospecto || $eliminadas, fn($q) => $q->whereRaw('1=0'));

        $workOrders = $woQuery->orderByDesc('scheduled_at')
            ->get()
            ->map(fn($o) => array_merge($o->toArray(), [
                '_source'  => 'work_order',
                // Sin fecha va por cuándo se creó: antes caía al final de la lista (2026-10-27).
                '_sort_ts' => $o->scheduled_at ? $o->scheduled_at->timestamp : (strtotime((string) $o->created_at) ?: 0),
            ]))->toBase();

        $taskQuery = Task::with(['talentoType', 'users'])
            ->when($eliminadas, fn($q) => $q->onlyTrashed())
            ->whereNotNull('talento_type_id')
            ->when($typeId, fn($q, $v) => $q->where('talento_type_id', $v))
            ->when($from,   fn($q, $v) => $q->whereDate('start_date', '>=', $v))
            ->when($to,     fn($q, $v) => $q->whereDate('start_date', '<=', $v))
            ->when($search, fn($q, $s) => $q->whereHas('users', fn($u) => $u->where('name', 'like', "%$s%")))
            ->when($prospectoLeadIds !== null, fn($q) => $q->whereIn('crm_lead_id', $prospectoLeadIds ?: [-1]));

        if ($status === 'incidencia') {
            // #1326: bandeja del supervisor (las antiguas no tienen este flujo).
            $workOrders = collect();
            app(IncidenciasOrdenService::class)->scopeConAbierta($taskQuery->whereIn('status', ['ToDo', 'InProgress']));
        } elseif ($status === 'atrasadas') {
            // Item #1158: pendientes o en curso cuyo día ya pasó (la tabla vieja no tiene filas).
            $workOrders = collect();
            app(AgendaOrdenesService::class)->scopeAtrasadas($taskQuery, now()->toDateString());
        } elseif ($status === 'correccion_pedida' || $status === 'correccion_revisar') {
            // #1286: devueltas o con corrección que espera al técnico, o ya enviadas al supervisor.
            $workOrders = collect();
            app(CorreccionEvidenciasService::class)->scopeConAbierta(
                $status === 'correccion_revisar' ? $taskQuery->where('status', 'Done') : $taskQuery,
                $status === 'correccion_pedida' ? 'pedida' : 'enviada'
            );
        } elseif ($status) {
            $this->filtrarEstadoTarea($taskQuery, $status);
        }

        if ($colaboradorId) {
            $userIds = is_array($colaboradorId)
                ? TalentoColaborador::whereIn('id', $colaboradorId)->pluck('user_id')->filter()->all()
                : array_filter([$this->getUserId((int) $colaboradorId)]);
            $userIds
                ? $taskQuery->whereHas('users', fn($q) => $q->whereIn('users.id', $userIds))
                : $taskQuery->whereRaw('1=0');
        }

        $correcciones = app(CorreccionEvidenciasService::class)->abiertasPorTarea();
        $tasks = $taskQuery->orderByDesc('start_date')->orderByDesc('start_time')
            ->get()
            ->map(fn($t) => array_merge($this->adminItemFromTask($t), [
                // #1286: devolución o corrección abierta (pedida al técnico o enviada al supervisor).
                'correccion' => ! $t->trashed() ? ($correcciones[$t->id] ?? null) : null,
                '_sort_ts' => $t->start_date ? strtotime($t->start_date) : (strtotime((string) $t->created_at) ?: 0),
            ]));

        // Las órdenes de la tabla vieja solo traen client_id: el nombre se resuelve para la página
        // que sale, salvo al ordenar por cliente, que lo necesita en todas.
        $conCliente = fn ($item) => ($item['_source'] ?? null) === 'work_order'
            ? $item + ['cliente' => $this->clienteResumen($item['client_id'] ?? null)]
            : $item;
        $todas = $workOrders->concat($tasks);
        if ($orden === 'cliente') {
            $todas = $todas->map($conCliente);
        }

        $all = $this->ordenarListado($todas, $orden, $descendente)
            ->map(function ($item) {
                unset($item['_sort_ts']);
                return $item;
            })
            ->values();

        $total    = $all->count();
        $lastPage = (int) ceil($total / $perPage) ?: 1;
        $page     = min(max(1, $page), $lastPage);
        $data     = $all->slice(($page - 1) * $perPage, $perPage)->values()->all();

        $data = array_map($conCliente, $data);

        return [
            'data'         => $data,
            'current_page' => $page,
            'last_page'    => $lastPage,
            'total'        => $total,
            'per_page'     => $perPage,
        ];
    }

    /**
     * #2222: ordena el conjunto filtrado completo, antes de paginar. Las órdenes sin dato en la columna
     * van al final en los dos sentidos y los empates se resuelven por número de orden (mayor arriba),
     * para que no se mezclen entre páginas.
     */
    private function ordenarListado(\Illuminate\Support\Collection $ordenes, string $columna, bool $descendente): \Illuminate\Support\Collection
    {
        $filas = $ordenes->map(fn ($o) => [$this->claveDeOrden($o, $columna), $o])->all();

        usort($filas, function (array $a, array $b) use ($descendente) {
            [$va, $oa] = $a;
            [$vb, $ob] = $b;
            $cmp = ($va === null) <=> ($vb === null);
            if ($cmp === 0 && $va !== null) {
                $cmp = is_string($va) ? strnatcmp($va, $vb) : $va <=> $vb;
                $cmp = $descendente ? -$cmp : $cmp;
            }

            // Último desempate: una orden antigua puede repetir el número de una vigente.
            return $cmp ?: ($ob['id'] <=> $oa['id']) ?: strcmp($oa['_source'], $ob['_source']);
        });

        return collect(array_column($filas, 1));
    }

    private function claveDeOrden(array $o, string $columna): int|float|string|null
    {
        $texto = function (?string $valor): ?string {
            $valor = trim((string) $valor);

            return $valor === '' ? null : Str::lower(Str::ascii($valor));
        };
        $usuario = $o['colaborador']['user'] ?? [];

        return match ($columna) {
            'colaborador' => $texto(implode(' ', array_filter([
                $usuario['name'] ?? null, $usuario['father_last_name'] ?? null, $usuario['mother_last_name'] ?? null,
            ]))),
            'cliente'  => $texto($o['cliente']['nombre'] ?? $o['prospecto']['nombre'] ?? null),
            'tipo'     => $texto($o['type']['name'] ?? null),
            'puntos'   => isset($o['points']) ? (float) $o['points'] : null,
            'agendada' => empty($o['scheduled_at']) ? null : (strtotime((string) $o['scheduled_at']) ?: null),
            'estado'   => ($i = array_search($o['status'] ?? null, self::ORDEN_ESTADOS, true)) === false ? null : $i,
            'fecha'    => $o['_sort_ts'],
            default    => (int) $o['id'],
        };
    }

    /** $conEliminadas (#1225): también encuentra la orden borrada (lógico), para quien puede eliminar. */
    public function showForAdmin(int $id, ?string $origen = null, bool $conEliminadas = false): ?array
    {
        $ot = $origen === OrdenReferencia::ORIGEN_TAREA ? null : TalentoWorkOrder::with(['colaborador.user', 'type', 'assignedBy', 'validatedBy', 'workActivities.recordedBy'])
            ->find($id);
        if ($ot) {
            $res = $ot->toArray() + [
                'cliente' => $this->clienteResumen($ot->client_id),
                'potencia_onu' => app(PotenciaOnuService::class)->resumen('work_order', $ot->id),
                'avisos_evidencia' => app(EvidenciaRevisionService::class)->avisos('work_order', $ot->id),
            ];
            if (app(OrderParticipantsService::class)->activo()) {
                $res['participantes'] = app(OrderParticipantsService::class)->listar('work_order', $ot->id);
            }
            return $res;
        }

        $task = $origen === OrdenReferencia::ORIGEN_ANTIGUA ? null : Task::with(['talentoType', 'users'])
            ->when($conEliminadas, fn ($q) => $q->withTrashed())
            ->whereNotNull('talento_type_id')
            ->find($id);
        if ($task) {
            $item = $this->adminItemFromTask($task);
            $item['_source'] = 'task';
            $item['reprogramaciones'] = app(AgendaOrdenesService::class)->reprogramacionesDe($task->id);
            $item['correccion'] = ! $task->trashed() ? app(CorreccionEvidenciasService::class)->abierta($task->id) : null;
            // #1286: qué puede hacer el supervisor con la revisión (la web además revisa el permiso).
            $terminada = ! $task->trashed() && $task->status === 'Done';
            $item['puede_devolver'] = $terminada && ! $task->validated_at
                && (bool) config('unificacion.interruptores.validacion_separada');
            $item['puede_pedir_correccion'] = $terminada && (bool) $task->validated_at;
            $item += $this->datosDePlantilla($task->id);
            // #3255: la caja del mapa que se trabajó (solo planta externa).
            $item += app(CajaTrabajadaService::class)->resumen($task, auth()->user());
            // 30-nov-2026: lo que leyó la ONU al cerrarla (solo supervisor y administrador; el técnico no lo ve).
            $item['potencia_onu'] = app(PotenciaOnuService::class)->resumen('task', $task->id);
            // 30-nov-2026: los avisos de la evidencia sin resolver, para el supervisor.
            $item['avisos_evidencia'] = app(EvidenciaRevisionService::class)->avisos('task', $task->id);
            $item['velocidad'] = app(VelocidadClienteService::class)->resumen('task', $task->id);
            // 2-dic-2026 (jefe de planta externa): estimado contra real y por qué tardó más.
            $item['tiempo'] = app(TiemposOrdenService::class)->resumen($task, null);
            if (app(OrderParticipantsService::class)->activoPara('task', $task->id)) {
                $item['participantes'] = app(OrderParticipantsService::class)->listar('task', $task->id);
            }
            return $item;
        }

        return null;
    }

    /**
     * Item #1200: datos capturados con la plantilla (con la copia del esquema con que nació la
     * orden) y su checklist de materiales. Vacío para las órdenes sin plantilla.
     */
    private function datosDePlantilla(int $taskId): array
    {
        $d = TalentoWorkOrderData::where('tarea_id', $taskId)->first();
        if (! $d) {
            return ['datos' => null, 'checklist' => []];
        }

        return [
            'datos' => [
                'template_id' => $d->template_id,
                'plantilla'   => $d->template?->name,
                'campos'      => $d->schema_snapshot ?? [],
                'valores'     => (object) ($d->values ?? []),
                // #1225: las notas del usuario, para editarlas sin el resto de la descripción.
                'notas'       => EsquemaCamposOrden::notasDe(Task::whereKey($taskId)->withTrashed()->value('description')),
            ],
            'checklist' => TalentoWorkOrderChecklistItem::where('tarea_id', $taskId)
                ->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'label', 'cantidad', 'unidad', 'inventory_item_id', 'cantidad_usada', 'checked', 'checked_at', 'checked_by',
                    'custodia_descontada', 'custodia_faltante', 'custodia_at'])
                ->toArray(),
        ];
    }

    // ── Admin SPA — WRITE ────────────────────────────────────────────────────────

    /** E1 Fase 3: con el interruptor encendido, las órdenes antiguas (L-) son de solo lectura. */
    private function ordenAntiguaBloqueada(): ?array
    {
        if (! config('unificacion.interruptores.ordenes_antiguas_solo_lectura')) {
            return null;
        }
        return ['success' => false, 'message' => 'Las órdenes antiguas son de solo lectura.', 'status_code' => 422];
    }

    public function actualizarAdmin(int $id, array $data, ?string $origen = null): array
    {
        $task = $origen === OrdenReferencia::ORIGEN_ANTIGUA ? null : Task::where('id', $id)->whereNotNull('talento_type_id')->first();
        if ($task) {
            $currentOtStatus = self::TASK_STATUS_MAP[$task->status] ?? $task->status;
            if (in_array($currentOtStatus, ['validated', 'cancelled'])) {
                return ['success' => false, 'message' => 'No se puede editar una orden validada o cancelada.', 'status_code' => 422];
            }

            if (config('unificacion.interruptores.ordenes_d5b') && $task->validated_at !== null
                && (isset($data['type_id']) || isset($data['colaborador_id']))) {
                return ['success' => false, 'message' => 'Una orden validada no cambia de tipo ni de responsable fuera del procedimiento de corrección.', 'status_code' => 422];
            }

            $updates = ['updated_by' => auth()->id() ?? 0, 'updated_at' => now()];

            if (isset($data['type_id'])) {
                $type = TalentoWorkOrderType::find($data['type_id']);
                if ($type) {
                    $updates['talento_type_id'] = $data['type_id'];
                    $updates['points']          = $type->points;
                    $updates['is_billable']     = $type->is_billable ? 1 : 0;
                }
            }
            if (isset($data['scheduled_at'])) {
                $dt = \Carbon\Carbon::parse($data['scheduled_at']);
                $updates = array_merge($updates, \App\Services\TaskScheduleService::fields($dt, $dt->copy()->addHour()));
            }
            if (array_key_exists('notes', $data)) {
                $updates['description'] = $data['notes'];
            }
            if (isset($data['client_id'])) {
                $updates['client_main_information_id'] = DB::table('client_main_information')
                    ->where('client_id', $data['client_id'])->value('id');
            }
            if (isset($data['olt_onu_id'])) {
                $updates['olt_onu_id'] = $data['olt_onu_id'];
            }
            if (isset($data['colaborador_id'])) {
                $userId = $this->getUserId((int) $data['colaborador_id']);
                if ($userId) {
                    $task->users()->sync([$userId]);
                    app(OrderParticipantsService::class)->fijar('task', $id, $userId);
                    $this->transicionar('task', $id, 'order.reassigned', null, null, auth()->id(), null, ['assigned_by'], ['colaborador_id' => (int) $data['colaborador_id']]);
                }
            }

            DB::table('tasks')->where('id', $id)->update($updates);
            return ['success' => true, 'data' => $this->showForAdmin($id, $origen)];
        }

        $wo = $origen === OrdenReferencia::ORIGEN_TAREA ? null : TalentoWorkOrder::find($id);
        if ($wo && !$wo->trashed()) {
            if ($bloq = $this->ordenAntiguaBloqueada()) {
                return $bloq;
            }
            if (in_array($wo->status, ['validated', 'cancelled'])) {
                return ['success' => false, 'message' => 'No se puede editar una orden validada o cancelada.', 'status_code' => 422];
            }
            if (isset($data['type_id']) && $data['type_id'] != $wo->type_id) {
                $type = TalentoWorkOrderType::find($data['type_id']);
                if ($type) {
                    $data['points']      = $type->points;
                    $data['is_billable'] = $type->is_billable;
                }
            }
            $wo->update($data);
            return ['success' => true, 'data' => $wo->fresh()->load('colaborador.user', 'type')];
        }

        return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
    }

    public function cambiarEstadoAdmin(int $id, string $newOtStatus, ?string $origen = null, ?string $motivo = null): array
    {
        $transitions = [
            'pending'     => ['in_progress', 'cancelled'],
            'in_progress' => ['completed', 'cancelled'],
            'completed'   => [],
            'validated'   => [],
            'cancelled'   => [],
        ];

        $otToTask = [
            'pending'     => 'ToDo',
            'in_progress' => 'InProgress',
            'completed'   => 'Done',
            'cancelled'   => 'Archivado',
        ];

        $task = $origen === OrdenReferencia::ORIGEN_ANTIGUA ? null : Task::where('id', $id)->whereNotNull('talento_type_id')->first();
        if ($task) {
            $currentOtStatus = self::TASK_STATUS_MAP[$task->status] ?? 'cancelled';
            if (!in_array($newOtStatus, $transitions[$currentOtStatus] ?? [])) {
                return ['success' => false, 'message' => "Transición inválida: {$currentOtStatus} → {$newOtStatus}", 'status_code' => 422];
            }
            // #1326: con una incidencia sin atender no se inicia; primero se atiende (Regresar al técnico,
            // Reprogramar, Editar o Eliminar).
            if ($newOtStatus === 'in_progress' && app(IncidenciasOrdenService::class)->abierta($task->id)) {
                return ['success' => false, 'message' => 'Esta orden tiene una incidencia sin atender: regrésala al técnico, reprográmala, edítala o elimínala.', 'status_code' => 422];
            }

            $excepcion = false;
            if ($newOtStatus === 'completed' && config('unificacion.interruptores.ordenes_d5b')) {
                $gate = $this->compuertaCierreAdmin((int) $task->talento_type_id, 'tarea_id', $id, $motivo);
                if (isset($gate['error'])) return $gate['error'];
                $excepcion = $gate['excepcion'];
            }

            $newTaskStatus = $otToTask[$newOtStatus] ?? 'ToDo';
            $updates = [
                'status'     => $newTaskStatus,
                'updated_at' => now(),
                'updated_by' => auth()->id() ?? 0,
            ];
            if ($newTaskStatus === 'Done') {
                $updates['finish_at'] = now()->toDateTimeString();
            }
            if ($newOtStatus === 'cancelled' && config('unificacion.interruptores.ordenes_d5b')) {
                $updates += ['archived' => 1, 'archived_at' => now(), 'archived_by' => auth()->id() ?? 0];
            }

            DB::table('tasks')->where('id', $id)->update($updates);
            $this->transicionar('task', $id, $this->eventoDeEstado($newOtStatus), $currentOtStatus, $newOtStatus, auth()->id(), $excepcion ? $motivo : null, $newOtStatus === 'completed' ? ['completed_by'] : [], $excepcion ? ['cierre_excepcion' => true] : null);
            return ['success' => true, 'data' => $this->showForAdmin($id, $origen)];
        }

        $wo = $origen === OrdenReferencia::ORIGEN_TAREA ? null : TalentoWorkOrder::find($id);
        if ($wo && !$wo->trashed()) {
            if ($bloq = $this->ordenAntiguaBloqueada()) {
                return $bloq;
            }
            if (!in_array($newOtStatus, $transitions[$wo->status] ?? [])) {
                return ['success' => false, 'message' => "Transición inválida: {$wo->status} → {$newOtStatus}", 'status_code' => 422];
            }
            $excepcion = false;
            if ($newOtStatus === 'completed' && config('unificacion.interruptores.ordenes_d5b')) {
                $gate = $this->compuertaCierreAdmin((int) $wo->type_id, 'work_order_id', (int) $wo->id, $motivo);
                if (isset($gate['error'])) return $gate['error'];
                $excepcion = $gate['excepcion'];
            }
            $timestamps = [
                'in_progress' => ['started_at'   => now()],
                'completed'   => ['completed_at' => now()],
            ];
            $estadoPrevio = $wo->status;
            $wo->update(array_merge(['status' => $newOtStatus], $timestamps[$newOtStatus] ?? []));
            $this->transicionar('work_order', $wo->id, $this->eventoDeEstado($newOtStatus), $estadoPrevio, $newOtStatus, auth()->id(), $excepcion ? $motivo : null, $newOtStatus === 'completed' ? ['completed_by'] : [], $excepcion ? ['cierre_excepcion' => true] : null);
            return ['success' => true, 'data' => $wo->fresh()];
        }

        return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
    }

    /**
     * D5b — Compuerta del cierre desde administración: evidencias y dBm como en completar(). Con el permiso
     * de excepción y un motivo se puede cerrar sin ellas (el evento queda con el motivo).
     * @return array{excepcion:bool}|array{error:array}
     */
    private function compuertaCierreAdmin(int $typeId, string $fkCol, int $entityId, ?string $motivo): array
    {
        $fallo = $this->validarEvidencias($typeId, $fkCol, $entityId);
        if ($fallo === null) {
            $dbm = $this->verificarGateDbm($typeId, $fkCol, $entityId);
            $fallo = $dbm['error'] ?? null;
        }
        if ($fallo === null) {
            return ['excepcion' => false];
        }
        $motivo = trim((string) $motivo);
        if ($motivo !== '' && auth()->user()?->can('talento.ordenes.cierre_excepcion')) {
            return ['excepcion' => true];
        }
        $fallo['message'] = ($fallo['message'] ?? 'Faltan evidencias.') . ' Cerrar sin ellas exige el permiso de excepción y un motivo.';
        return ['error' => $fallo];
    }

    private function eventoDeEstado(string $estado): string
    {
        return ['in_progress' => 'order.started', 'completed' => 'order.completed', 'cancelled' => 'order.cancelled', 'validated' => 'order.validated'][$estado] ?? 'order.status_changed';
    }

    /**
     * UNI-T D4b — ¿el usuario autenticado puede validar a estos ejecutores? Administración global
     * (super admin) siempre; el resto solo si supervisa (supervisor_id) a alguno. Apagado = sí.
     */
    public function puedeValidarEquipo(array $userIds): bool
    {
        if (! config('unificacion.interruptores.validacion_equipo_d4b')) {
            return true;
        }
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        if ($user->hasAnyRole(['super-administrator', 'Super Administrador', 'DESARROLLADOR'])) {
            return true;
        }
        $miColab = TalentoColaborador::where('user_id', $user->id)->value('id');
        if (! $miColab || empty($userIds)) {
            return false;
        }

        return TalentoColaborador::whereIn('user_id', $userIds)->where('supervisor_id', $miColab)->exists();
    }

    /** UNI-T D4a — ¿quien valida es asignado, participante o ejecutor de la orden? Apagado = nunca. */
    private function esValidadorPropio(string $origen, int $id, array $userIds): bool
    {
        $yo = auth()->id();
        if (! $yo || ! config('unificacion.interruptores.validacion_no_propia_d4a')) {
            return false;
        }
        $ids = array_map('intval', $userIds);
        try {
            foreach (app(OrderParticipantsService::class)->listar($origen, $id) as $p) {
                $ids[] = (int) $p['user_id'];
            }
        } catch (\Throwable $e) {
            // participantes es solo un complemento; asignados/ejecutor ya cubren lo esencial
        }
        return in_array((int) $yo, $ids, true);
    }

    private function rechazoValidacionPropia(): array
    {
        return ['success' => false, 'message' => 'No puedes validar una orden en la que participas; la validación la hace otra persona (o una excepción administrativa con motivo).', 'status_code' => 422];
    }

    /**
     * UNI-T D4c — excepción administrativa a D4a: quien participa puede validar solo con el permiso
     * 'talento.excepcion_administrativa' y un motivo; queda en el historial. Devuelve el rechazo, o null si procede.
     */
    private function excepcionValidacionPropia(object $orden, ?string $motivo): ?array
    {
        $motivo = trim((string) $motivo);
        if ($motivo === '' || ! auth()->user()?->can('talento.excepcion_administrativa')) {
            return $this->rechazoValidacionPropia();
        }
        activity('talento')->performedOn($orden)->causedBy(auth()->user())
            ->withProperties(['motivo' => $motivo])
            ->log('Orden validada por un participante (excepción administrativa)');
        return null;
    }

    /** #3096: al validar, los elementos de mapa ligados a la orden pasan a Red (nunca frena la validación). */
    private function pasarElementosARed(string $ordenTipo, int $ordenId): void
    {
        try {
            app(\App\Modules\Addons\MapaRed\Services\PasoARedAlValidarService::class)
                ->alValidar($ordenTipo, $ordenId, auth()->user());
        } catch (\Throwable $e) {
            Log::warning('Paso a Red al validar falló', ['orden' => "{$ordenTipo}:{$ordenId}", 'err' => $e->getMessage()]);
        }
    }

    public function validarAdmin(int $id, ?string $origen = null, ?string $motivoExcepcion = null): array
    {
        $task = $origen === OrdenReferencia::ORIGEN_ANTIGUA ? null : Task::where('id', $id)->whereNotNull('talento_type_id')->first();
        if ($task) {
            // Idempotencia: validated_at ya seteado → no re-acreditar
            if ($task->validated_at !== null) {
                return ['success' => false, 'message' => 'OT ya validada.', 'status_code' => 422];
            }

            if ($this->esValidadorPropio('task', $id, $task->users->pluck('id')->all())
                && ($rechazo = $this->excepcionValidacionPropia($task, $motivoExcepcion))) {
                return $rechazo;
            }

            // Acepta InProgress o Done (Done = completada en términos de OT).
            // UNI-T D3b: con validacion_separada ON solo se valida lo ya completado (Done).
            $estadosValidables = config('unificacion.interruptores.validacion_separada') ? ['Done'] : ['InProgress', 'Done'];
            if (!in_array($task->status, $estadosValidables)) {
                return ['success' => false, 'message' => 'Solo se pueden validar órdenes completadas.', 'status_code' => 422];
            }

            if (! $this->puedeValidarEquipo($task->users->pluck('id')->all())) {
                return ['success' => false, 'message' => 'Solo puedes validar órdenes de tu equipo.', 'status_code' => 403];
            }

            $now = now();
            $colabTarea = $task->users->first() ? TalentoColaborador::where('user_id', $task->users->first()->id)->value('id') : null;
            $validatedAt = $colabTarea
                ? app(LiquidationService::class)->instantForLateWrite((int) $colabTarea, $now->copy(), 'task', (int) $task->id, (float) ($task->points ?? 0), auth()->id())
                : $now;
            DB::table('tasks')->where('id', $id)->update([
                'status'       => 'Done',
                'validated_at' => $validatedAt,
                'finish_at'    => $task->finish_at ?? $now->toDateTimeString(),
                'updated_at'   => $now,
                'updated_by'   => auth()->id() ?? 0,
            ]);
            $this->transicionar('task', $id, 'order.validated', 'completed', 'validated', auth()->id(), null, ['validated_by']);
            $this->pasarElementosARed('task', (int) $id);
            // #1286: validarla cierra lo que quedara abierto de su revisión.
            app(CorreccionEvidenciasService::class)->alValidar($id, auth()->id());
            // #1202 punto 4: el material usado sale de la custodia del responsable.
            $this->descontarCustodia($task);

            // 18-nov-2026: la garantía de su propio trabajo (GarantiaResponsableService) no da bono de potencia.
            try {
                if (! $task->garantia_de_tarea_id) {
                    app(\App\Modules\Addons\Talento\Services\HealthBonusService::class)->evaluateTask($task->fresh());
                }
            } catch (\Throwable $e) {
                Log::warning('Health bonus evaluation failed for task', ['task_id' => $id, 'err' => $e->getMessage()]);
            }

            // Roadmap interno Fase 11 (Capa 6.1, resuelto): WarrantyWindowService ahora
            // acepta parámetros desacoplados — ya no requiere un TalentoWorkOrder model.
            if ($task->is_billable) {
                $clientId = $task->client_main_information_id
                    ? DB::table('client_main_information')->where('id', $task->client_main_information_id)->value('client_id')
                    : null;
                if ($clientId) {
                    try {
                        // UNI-T D8b-3: con el interruptor encendido la garantía sigue al responsable principal.
                        $principalUid = app(\App\Modules\Addons\Talento\Services\ReconocimientoPorRolService::class)->responsablePrincipalUserId('task', (int) $id);
                        $firstUser = $principalUid ? (object) ['id' => $principalUid] : $task->users->first();
                        $colaboradorId = $firstUser ? TalentoColaborador::where('user_id', $firstUser->id)->value('id') : null;
                        if ($colaboradorId) {
                            app(\App\Modules\Addons\Talento\Services\WarrantyWindowService::class)
                                ->refreshWindow($colaboradorId, $clientId, $task->caja_id, null, $task->id);
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Warranty window refresh failed for task', ['task_id' => $id, 'err' => $e->getMessage()]);
                    }
                }
            }

            return ['success' => true, 'data' => $this->showForAdmin($id, $origen)];
        }

        $wo = $origen === OrdenReferencia::ORIGEN_TAREA ? null : TalentoWorkOrder::find($id);
        if ($wo && !$wo->trashed()) {
            if ($bloq = $this->ordenAntiguaBloqueada()) {
                return $bloq;
            }
            $wUid = TalentoColaborador::where('id', $wo->colaborador_id)->value('user_id');
            if ($this->esValidadorPropio('work_order', (int) $wo->id, array_filter([$wUid]))
                && ($rechazo = $this->excepcionValidacionPropia($wo, $motivoExcepcion))) {
                return $rechazo;
            }
            if ($wo->status !== 'completed') {
                return ['success' => false, 'message' => 'Solo se pueden validar órdenes con estado completada.', 'status_code' => 422];
            }
            $woUid = TalentoColaborador::where('id', $wo->colaborador_id)->value('user_id');
            if (! $this->puedeValidarEquipo($woUid ? [(int) $woUid] : [])) {
                return ['success' => false, 'message' => 'Solo puedes validar órdenes de tu equipo.', 'status_code' => 403];
            }
            $wo->update([
                'status'       => 'validated',
                'validated_at' => app(LiquidationService::class)->instantForLateWrite(
                    (int) $wo->colaborador_id, now(), 'work_order', (int) $wo->id, (float) $wo->points, auth()->id()
                ),
                'validated_by' => auth()->id(),
            ]);
            $this->transicionar('work_order', $wo->id, 'order.validated', 'completed', 'validated', auth()->id(), null, ['validated_by']);
            $this->pasarElementosARed('talento_work_order', (int) $wo->id);
            try {
                app(\App\Modules\Addons\Talento\Services\HealthBonusService::class)->evaluate($wo->id);
            } catch (\Throwable $e) {
                Log::warning('Health bonus evaluation failed', ['order_id' => $wo->id, 'err' => $e->getMessage()]);
            }
            if ($wo->is_billable && $wo->client_id) {
                try {
                    app(\App\Modules\Addons\Talento\Services\WarrantyWindowService::class)->refreshWindowForOrder($wo->fresh());
                } catch (\Throwable $e) {
                    Log::warning('Warranty window refresh failed', ['order_id' => $wo->id, 'err' => $e->getMessage()]);
                }
            }
            return ['success' => true, 'data' => $wo->fresh()->load('validatedBy')];
        }

        return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
    }

    /**
     * #1202 punto 4: descuenta de la custodia el material usado. Un fallo no deshace la validación
     * (los puntos ya cuentan); el renglón queda sin descontar y se puede repetir.
     */
    private function descontarCustodia(Task $task): void
    {
        try {
            app(CustodiaMaterialService::class)->descontarAlValidar($task);
        } catch (\Throwable $e) {
            Log::warning('Descuento de custodia falló al validar la orden', ['task_id' => $task->id, 'err' => $e->getMessage()]);
        }
    }

    /**
     * UNI-T D3b — devolver una orden completada sin validar a "en curso", con motivo obligatorio.
     * Solo con validacion_separada ON; apagado no hace nada (comportamiento actual).
     */
    public function devolver(int $id, ?string $motivo, ?string $origen = null): array
    {
        if (! config('unificacion.interruptores.validacion_separada')) {
            return ['success' => false, 'message' => 'Devolver no está habilitado.', 'status_code' => 422];
        }
        $motivo = trim((string) $motivo);
        if ($motivo === '') {
            return ['success' => false, 'message' => 'El motivo es obligatorio.', 'status_code' => 422];
        }
        $task = $origen === OrdenReferencia::ORIGEN_ANTIGUA ? null : Task::where('id', $id)->whereNotNull('talento_type_id')->first();
        if (! $task) {
            return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
        }
        if ($task->validated_at !== null || $task->status !== 'Done') {
            return ['success' => false, 'message' => 'Solo se pueden devolver órdenes completadas sin validar.', 'status_code' => 422];
        }
        DB::table('tasks')->where('id', $id)->update([
            'status'     => 'InProgress',
            'updated_at' => now(),
            'updated_by' => auth()->id() ?? 0,
        ]);
        $this->transicionar('task', $id, 'order.returned', 'completed', 'in_progress', auth()->id(), $motivo);

        return ['success' => true, 'data' => $this->showForAdmin($id, $origen)];
    }

    public function agregarActividadAdmin(int $id, array $data): array
    {
        $task = Task::where('id', $id)->whereNotNull('talento_type_id')->first();
        if ($task) {
            // TalentoWorkOrderActivity.fillable no incluye tarea_id → usar DB::table
            $activityId = DB::table('talento_work_order_activities')->insertGetId([
                'work_order_id'    => null,
                'tarea_id'         => $task->id,
                'description'      => $data['description'],
                'duration_minutes' => $data['duration_minutes'] ?? 0,
                'recorded_by'      => auth()->id() ?? 0,
                'created_at'       => now(),
            ]);
            return ['success' => true, 'data' => (array) DB::table('talento_work_order_activities')->find($activityId)];
        }

        $wo = TalentoWorkOrder::find($id);
        if ($wo && !$wo->trashed()) {
            $activity = \App\Modules\Addons\Talento\Models\TalentoWorkOrderActivity::create([
                'work_order_id'    => $wo->id,
                'description'      => $data['description'],
                'duration_minutes' => $data['duration_minutes'] ?? 0,
                'recorded_by'      => auth()->id() ?? 0,
            ]);
            return ['success' => true, 'data' => $activity->toArray()];
        }

        return ['success' => false, 'message' => 'OT no encontrada.', 'status_code' => 404];
    }

    // ── Helpers privados ──────────────────────────────────────────────────────

    /** #1710: origen real de la imagen; solo si la migración ya está aplicada (la app es solo cámara). */
    /**
     * #1734 (F3): hora de captura del teléfono. Si llega y es interpretable se guarda en `captured_at`
     * (`server_captured_at` queda con la hora del servidor). Si es absurda (futuro > 10 min o más de
     * 72 h atrás) se guarda igual y se marca `hora_dispositivo_sospechosa` (solo si la migración ya
     * está aplicada) para que la regla de la revisión de evidencia la evalúe.
     */
    /**
     * La foto que no sirve como evidencia: muy oscura, o movida, borrosa o tapada (mismos mínimos que la revisión del
     * servidor, configurables por tipo de orden en la regla «foto_calidad»). No aplica a la firma, ni con `forzar_foto`
     * (la app la manda cuando el técnico decide dejarla así), ni con el interruptor apagado.
     */
    private function fotoNoSirve(UploadedFile $file, object $evType, int $tipoOrden, array $data): ?array
    {
        if (! empty($evType->es_firma) || ! empty($data['forzar_foto']) || ! EvidenciaFotoCalidad::rechazoActivo()) {
            return null;
        }
        try {
            $p = app(EvidenciaRevisionService::class)->regla($tipoOrden, 'foto_calidad')['parametros'];
        } catch (\Throwable $e) {
            return null; // si no se puede revisar, se guarda como antes
        }
        $motivo = (new EvidenciaFotoCalidad())->motivoRechazo((string) $file->getRealPath(), $p);
        if (! $motivo) {
            return null;
        }
        \Log::info('[FotoNoSirve] rechazada (' . $motivo . '): tipo de evidencia ' . $evType->id);

        return [
            'success'     => false,
            'message'     => $motivo === 'oscura'
                ? 'La foto salió muy oscura y no sirve como evidencia. Prende la linterna o busca más luz y tómala otra vez.'
                : 'La foto salió movida, borrosa o tapada y no sirve como evidencia. Detén el teléfono quieto, enfoca lo que pide la evidencia y tómala otra vez.',
            'code'        => 'FOTO_NO_SIRVE',
            'motivo'      => $motivo,
            'status_code' => 422,
        ];
    }

    /**
     * Texto del sello de la foto de evidencia (dos renglones). La hora es la de la toma que manda el teléfono, en la zona
     * del sistema; si no la manda o es sospechosa (más de 10 min adelante o más de 72 h atrás), la del servidor.
     */
    private function selloEvidencia(int $ordenId, int $userId, array $data, float $lat, float $lng): string
    {
        $hora = $this->horaDeLaToma($data);
        $u = DB::table('users')->where('id', $userId)->first(['name', 'father_last_name']);
        $tecnico = $u ? trim($u->name . ' ' . $u->father_last_name) : '';
        $lugar = number_format($lat, 5, '.', '') . ', ' . number_format($lng, 5, '.', '');

        // 7-dic-2026: la de la galería dice que lo es y cuándo se tomó (aunque sea de otro día); el lugar, si no venía en
        // la foto, es desde donde se subió.
        if (($data['origen_captura'] ?? null) === 'galeria') {
            $tomada = ! empty($data['_tomada_galeria']) ? 'tomada ' . $data['_tomada_galeria']->format('d/m/Y H:i') : 'sin fecha de la foto';

            return 'OT #' . $ordenId . ($tecnico !== '' ? ' · ' . $tecnico : '') . "\n"
                . 'De galería · ' . $tomada . ' · ' . $lugar . (empty($data['_lugar_de_la_foto']) ? ' (al subir)' : '');
        }

        return 'OT #' . $ordenId . ($tecnico !== '' ? ' · ' . $tecnico : '') . "\n"
            . 'Meganet ISP · ' . $hora->format('d/m/Y H:i:s') . ' · ' . $lugar;
    }

    /**
     * 7-dic-2026: cuándo se tomó una foto de la galería: la fecha de la propia foto (EXIF) o, si no la trae (las de
     * WhatsApp llegan sin ella), la que manda el teléfono del archivo. Puede ser de días atrás; del futuro, no.
     */
    private function fechaDeGaleria(string $ruta, array $data): ?\Carbon\Carbon
    {
        $exif = \App\Modules\Addons\Talento\Support\ExifFoto::leer($ruta);
        $candidatas = [$exif['tomada_at'] ?? null];
        try {
            $candidatas[] = ! empty($data['captured_at']) ? \Carbon\Carbon::parse($data['captured_at']) : null;
        } catch (\Throwable $e) {
        }
        foreach ($candidatas as $fecha) {
            if ($fecha && $fecha->lte(now()->addMinutes(10))) {
                return $fecha->copy()->setTimezone(config('app.timezone'));
            }
        }

        return null;
    }

    /**
     * La hora en que se tomó la foto, en la zona del sistema: la que manda el teléfono; si no la manda, no se entiende o
     * es sospechosa (más de 10 min adelante o más de 72 h atrás), la del servidor. La usan el sello y `captured_at`.
     */
    private function horaDeLaToma(array $data): \Carbon\Carbon
    {
        try {
            $hora = isset($data['captured_at']) && $data['captured_at'] !== '' ? \Carbon\Carbon::parse($data['captured_at']) : null;
        } catch (\Throwable $e) {
            $hora = null;
        }
        if (! $hora || $hora->gt(now()->addMinutes(10)) || $hora->lt(now()->subHours(72))) {
            return now();
        }

        return $hora->setTimezone(config('app.timezone'));
    }

    private function horaCapturaColumnas(array $data): array
    {
        $raw = $data['captured_at'] ?? null;
        if (! $raw) {
            return [];
        }
        try {
            $dispositivo = \Carbon\Carbon::parse($raw);
        } catch (\Throwable $e) {
            return [];
        }
        $ahora = now();
        $out = ['captured_at' => $dispositivo->copy()->setTimezone(config('app.timezone'))];
        if (\Illuminate\Support\Facades\Schema::hasColumn('talento_work_order_media', 'hora_dispositivo_sospechosa')) {
            $out['hora_dispositivo_sospechosa'] = $dispositivo->gt($ahora->copy()->addMinutes(10))
                || $dispositivo->lt($ahora->copy()->subHours(72));
        }

        return $out;
    }

    private function origenCapturaColumna(array $data): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('talento_work_order_media', 'origen_captura')) {
            return [];
        }
        $o = $data['origen_captura'] ?? null;

        return ['origen_captura' => in_array($o, ['camara', 'galeria'], true) ? $o : (($data['source'] ?? 'mobile') === 'mobile' ? 'camara' : 'desconocido')];
    }

    /** #1711: longitud de onda de la lectura y huella perceptual de la foto (solo si la migración ya está aplicada). */
    private function r2Columnas(array $data, string $path): array
    {
        $out = [];
        if (\Illuminate\Support\Facades\Schema::hasColumn('talento_work_order_media', 'longitud_onda_nm')) {
            $nm = isset($data['longitud_onda_nm']) ? (int) $data['longitud_onda_nm'] : 0;
            $out['longitud_onda_nm'] = $nm > 0 ? $nm : null;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('talento_work_order_media', 'foto_hash')) {
            try {
                $out['foto_hash'] = (new EvidenciaFotoCalidad())->hash(\Illuminate\Support\Facades\Storage::disk('local')->path($path));
            } catch (\Throwable) {
                $out['foto_hash'] = null;
            }
        }

        return $out;
    }

    /** #1710: agrega al detalle el semáforo y las alertas de evidencia (técnico y supervisor ven lo mismo). */
    private function conAlertasEvidencia(array $detalle, string $origen, int $ordenId): array
    {
        try {
            $e = app(EvidenciaRevisionService::class)->estado($origen, $ordenId);
        } catch (\Throwable $x) {
            $e = ['semaforo' => 'verde', 'alertas' => []];
        }
        $detalle['evidencia_semaforo'] = $e['semaforo'];
        $detalle['evidencia_alertas'] = array_map(fn ($a) => [
            'id' => $a['id'], 'regla' => $a['regla'], 'semaforo' => $a['semaforo'], 'mensaje' => $a['mensaje'],
            'estado' => $a['estado'], 'detectada_at' => $a['detectada_at'], 'media_id' => $a['media_id'],
        ], $e['alertas']);

        return $detalle;
    }

    /**
     * #1713 (R4/F3): bloqueo de cierre por semáforo (solo si el tipo de orden lo tiene encendido).
     * @return array{avisos:array}|array{error:array}
     */
    private function bloqueoCierreEvidencia(string $origen, int $ordenId): array
    {
        try {
            $c = app(EvidenciaRevisionService::class)->evaluarCierre($origen, $ordenId);
        } catch (\Throwable $e) {
            \Log::warning('Bloqueo de cierre por evidencia falló (#1713): ' . $e->getMessage());
            return ['avisos' => []]; // ante un fallo del motor no se frena el trabajo de campo
        }
        if ($c['bloquea']) {
            return ['error' => [
                'success' => false,
                'message' => 'La evidencia tiene alertas en rojo. Corrígelas o pide a un supervisor que autorice el cierre: '
                    . implode(' ', array_column($c['rojas'], 'mensaje')),
                'code' => 'EVIDENCIA_BLOQUEADA',
                'alertas' => $c['rojas'],
                'status_code' => 422,
            ]];
        }

        return ['avisos' => $c['avisos']];
    }

    /** #1710: revisión de evidencia en modo SOLO ALERTA; jamás debe romper la subida ni el cierre. */
    private function revisarEvidencia(string $origen, int $ordenId, string $momento, ?int $actorId): void
    {
        try {
            app(EvidenciaRevisionService::class)->revisar($origen, $ordenId, $momento, $actorId);
            app(EvidenciaIaService::class)->revisar($origen, $ordenId, $actorId); // #1712: apagada por default, nunca lanza
        } catch (\Throwable $e) {
            \Log::warning('Revisión de evidencia falló (#1710): ' . $e->getMessage());
        }
    }

    /**
     * Verifica que todas las evidencias obligatorias estén subidas.
     * @return array|null  null si OK; array de error si faltan evidencias
     */
    private function validarEvidencias(int $typeId, string $fkCol, int $entityId): ?array
    {
        $requeridos = DB::table('talento_ot_type_evidence_requirements')
            ->where('ot_type_id', $typeId)
            ->whereNull('condition')
            ->pluck('evidence_type_id')
            ->map(fn($v) => (int)$v);

        $subidos = DB::table('talento_work_order_media')
            ->where($fkCol, $entityId)
            ->whereNotNull('evidence_type_id')
            ->pluck('evidence_type_id')
            ->map(fn($v) => (int)$v)
            ->unique();

        // Un requisito de firma (es_firma) se satisface con una fila de firma en
        // talento_work_order_signatures (signer_type=client) O con media tipo firma.
        // Retrocompatible: la app móvil que sube la firma como media tipo 9 sigue pasando;
        // el portal la captura con signature-pad y también satisface el gate.
        $firmaRequeridos = DB::table('talento_evidence_types')
            ->whereIn('id', $requeridos->all())
            ->where('es_firma', true)
            ->pluck('id')
            ->map(fn($v) => (int)$v);

        if ($firmaRequeridos->isNotEmpty()) {
            $tieneFirmaCliente = DB::table('talento_work_order_signatures')
                ->where($fkCol, $entityId)
                ->where('signer_type', 'client')
                ->exists();
            if ($tieneFirmaCliente) {
                $subidos = $subidos->merge($firmaRequeridos)->unique();
            }
        }

        $faltantes = $requeridos->diff($subidos);

        if ($faltantes->isNotEmpty()) {
            $nombres = DB::table('talento_evidence_types')
                ->whereIn('id', $faltantes)
                ->pluck('name', 'id');

            return [
                'success'    => false,
                'message'    => 'Faltan evidencias obligatorias antes de completar la OT.',
                'code'       => 'EVIDENCIAS_FALTANTES',
                'faltantes'  => $faltantes->map(fn($evId) => [
                    'evidence_type_id' => $evId,
                    'name'             => $nombres[$evId] ?? "Tipo #{$evId}",
                ])->values()->all(),
                'status_code' => 422,
            ];
        }

        return null;
    }

    /**
     * Evalúa el gate de dBm si el tipo de OT lo requiere.
     * @return array  ['tier' => array|null] si OK; ['error' => array] si bloquea
     */
    private function verificarGateDbm(int $typeId, string $fkCol, int $entityId): array
    {
        $requiereDbm = DB::table('talento_ot_type_evidence_requirements')
            ->join('talento_evidence_types', 'talento_evidence_types.id', '=', 'talento_ot_type_evidence_requirements.evidence_type_id')
            ->where('talento_ot_type_evidence_requirements.ot_type_id', $typeId)
            ->whereNull('talento_ot_type_evidence_requirements.condition')
            ->where('talento_evidence_types.es_lectura_dbm', true)
            ->exists();

        if (! $requiereDbm) {
            return ['tier' => null];
        }

        $ultimoDbm = DB::table('talento_work_order_media')
            ->where($fkCol, $entityId)
            ->whereNotNull('potencia_dbm')
            ->orderByDesc('created_at')
            ->value('potencia_dbm');

        if ($ultimoDbm === null) {
            // D6: la medición es obligatoria cuando el tipo de orden la exige.
            if (config('unificacion.interruptores.evidencias_d6')) {
                return [
                    'error' => [
                        'success'     => false,
                        'message'     => 'Falta la lectura de potencia (dBm) obligatoria para completar la OT.',
                        'code'        => 'DBM_FALTANTE',
                        'status_code' => 422,
                    ],
                ];
            }
            return ['tier' => null];
        }

        $valor  = (float)$ultimoDbm;
        $umbral = $this->umbralDbm($valor);

        if ($umbral && $umbral->accion === 'bloquea') {
            return [
                'error' => [
                    'success'    => false,
                    'message'    => $umbral->mensaje,
                    'code'       => 'DBM_BLOQUEADO',
                    'categoria'  => $umbral->categoria,
                    'dbm'        => $valor,
                    'status_code'=> 422,
                ],
            ];
        }

        return [
            'tier' => $umbral
                ? ['categoria' => $umbral->categoria, 'mensaje' => $umbral->mensaje]
                : null,
        ];
    }

    /** El rango de talento_dbm_thresholds en que cae una lectura. */
    private function umbralDbm(float $valor): ?object
    {
        return DB::table('talento_dbm_thresholds')
            ->where(function ($q) use ($valor) {
                $q->whereNull('dbm_min')->orWhere('dbm_min', '<=', $valor);
            })
            ->where(function ($q) use ($valor) {
                $q->whereNull('dbm_max')->orWhere('dbm_max', '>=', $valor);
            })
            ->orderBy('sort_order')
            ->first();
    }

    /**
     * Añade dbm_tier a un registro de evidencia si tiene potencia_dbm.
     * Permite que CierreScreen muestre el semáforo correctamente.
     */
    private function enrichEvidenciaWithTier(object $ev): object
    {
        if ($ev->potencia_dbm === null) {
            return $ev;
        }
        $umbral = DB::table('talento_dbm_thresholds')
            ->where(fn($q) => $q->whereNull('dbm_min')->orWhere('dbm_min', '<=', $ev->potencia_dbm))
            ->where(fn($q) => $q->whereNull('dbm_max')->orWhere('dbm_max', '>=', $ev->potencia_dbm))
            ->orderByDesc('id')
            ->first();

        $result = (array)$ev;
        $result['dbm_tier'] = $umbral ? (array)$umbral : null;
        return (object)$result;
    }

    /**
     * 11-nov-2026 (#1327): enlace firmado (1 hora) para que la app muestre la foto de la evidencia.
     * Los documentos sensibles (INE, comprobante de domicilio) no llevan enlace.
     */
    private function conFotoFirmada(object $ev): object
    {
        $sensible = in_array($ev->media_type ?? null, TalentoWorkOrderMedia::SENSITIVE_TYPES, true);
        $ev->foto_url = $sensible
            ? null
            : URL::temporarySignedRoute('talento.evidencia.foto.firmada', now()->addHour(), ['id' => $ev->id]);
        unset($ev->media_type);
        return $ev;
    }

    private function calcularSaludRed(float $potencia): array
    {
        $maxLoss    = (float)(DB::table('settings')->where('key', 'talento_health_bonus_max_loss_db')->value('value') ?? 1.0);
        $bonusMonto = (float)(DB::table('settings')->where('key', 'talento_health_bonus_amount')->value('value') ?? 30);
        $perdida    = abs($potencia);
        $bono       = $perdida <= $maxLoss ? $bonusMonto : 0;
        $umbral     = $this->umbralDbm($potencia);

        return [
            // La app muestra categoría y mensaje al guardar la lectura; son los del mismo rango que usa el cierre.
            'categoria'           => ['cumplio' => 'cumplió', 'baja_senal' => 'baja'][$umbral->categoria ?? '']
                                        ?? $umbral->categoria ?? 'sin clasificar',
            'mensaje'             => $umbral->mensaje ?? 'Lectura guardada.',
            'potencia_medida_dbm' => $potencia,
            'max_loss_db'         => $maxLoss,
            'perdida_estimada_db' => round($perdida, 2),
            'calidad'             => $perdida <= $maxLoss ? 'buena' : ($perdida <= $maxLoss * 3 ? 'aceptable' : 'deficiente'),
            'bono'                => $bono,
        ];
    }

    private function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dlat = deg2rad($lat1 - $lat2);
        $dlng = deg2rad($lng1 - $lng2);
        $a    = sin($dlat / 2) ** 2
              + cos(deg2rad($lat2)) * cos(deg2rad($lat1)) * sin($dlng / 2) ** 2;
        return 6371000 * 2 * asin(sqrt($a));
    }
}
