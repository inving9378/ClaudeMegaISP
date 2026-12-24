<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWorkOrder;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use App\Modules\Addons\Talento\Support\OrdenReferencia;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Items #3071/#3231 — Historial de una caja de servicio: órdenes ligadas (solo lectura) y comentarios, por fecha.
 *
 * Vínculos: `tasks.caja_id` = `mapared_layers.id` (#3255, caja trabajada de la orden de planta externa),
 * `mapared_orden_elementos` y, en caja de servicio, orden → cliente → `nomenclatures` (client_id +
 * mapared_layer_id = caja): las órdenes de los clientes que hoy tienen puerto. Sin datos del cliente.
 * (`talento_work_orders.caja_id` apunta a `talento_caja_baselines` y no sirve.)
 *
 * Caja de empalme (#3232): no tiene clientes en puerto; suma además las fusiones medidas con fecha y responsable.
 *
 * Llaves (#3234): `nomenclatures.client_id` y `talento_work_orders.client_id` son `clients.id`;
 * `tasks.client_main_information_id` es el id de la ficha, que no tiene por qué coincidir.
 */
class CajaOrdenesService
{
    private const ESTADOS = ['ToDo' => 'Pendiente', 'InProgress' => 'En proceso', 'Done' => 'Terminada', 'pending' => 'Pendiente',
        'assigned' => 'Asignada', 'in_progress' => 'En proceso', 'incidencia' => 'Con incidencia', 'completed' => 'Terminada',
        'validated' => 'Validada', 'cancelled' => 'Cancelada'];

    public const COMENTARIOS = 'mapared_caja_comentarios';

    public const EMPALME = 'junction_box';

    public function tipoCaja(int $layerId): ?string
    {
        return DB::table('mapared_layers')->where('id', $layerId)->value('dialog');
    }

    /**
     * Línea de tiempo, lo más nuevo arriba. Un comentario ligado a una orden visible va dentro de su renglón;
     * si la orden ya no es visible, se muestra suelto por su fecha (nunca desaparece).
     * $verOrdenes = false (sin permiso de Talento): solo comentarios.
     */
    public function listar(int $layerId, ?User $usuario, int $page = 1, int $porPagina = 20, bool $verOrdenes = true): array
    {
        $ordenes = $verOrdenes ? $this->referencias($layerId, $usuario) : collect();
        $comentarios = $this->comentarios($layerId, $usuario);

        $ligados = $comentarios->filter(fn ($c) => $c['orden'] && $ordenes->has($c['orden']))->groupBy('orden');
        $sueltos = $comentarios->reject(fn ($c) => $c['orden'] && $ordenes->has($c['orden']))
            ->map(fn ($c) => ['tipo' => 'comentario', 'fecha' => $c['fecha'], 'momento' => $c['creado'], 'comentario' => $c]);

        $tipo = $this->tipoCaja($layerId);
        $fusiones = $tipo === self::EMPALME ? $this->fusiones($layerId) : collect();

        $linea = $ordenes->values()->map(fn ($o) => ['tipo' => 'orden'] + $o)->concat($sueltos)->concat($fusiones)
            ->sortBy([['fecha', 'desc'], ['momento', 'desc']])->values();

        $pagina = $this->hidratar($linea->forPage($page, $porPagina), $ligados);

        return ['caja_tipo' => $tipo, 'total' => $linea->count(), 'total_ordenes' => $ordenes->count(), 'pagina' => $page,
            'por_pagina' => $porPagina, 'datos' => $pagina];
    }

    /** Órdenes de la caja que el usuario puede ver, por referencia: ['ref','origen','id','fecha','momento']. */
    public function referencias(int $layerId, ?User $usuario): Collection
    {
        $visibles = app(AlcanceOrdenesService::class)->colaboradorIdsVisibles($usuario);
        $clientIds = DB::table('nomenclatures')->where('mapared_layer_id', $layerId)->whereNotNull('client_id')->pluck('client_id');
        $fichaIds = DB::table('client_main_information')->whereIn('client_id', $clientIds)->pluck('id');

        $ligadas = DB::table('mapared_orden_elementos')->where('elemento_tipo', 'layer')->where('elemento_id', $layerId)
            ->where('estado', '!=', 'revertido')->get(['orden_tipo', 'orden_id'])->groupBy('orden_tipo');
        $idsLigados = fn (string $tipo) => ($ligadas[$tipo] ?? collect())->pluck('orden_id');

        $tareas = Task::query()->whereNotNull('talento_type_id')->where(fn ($q) => $q
            ->whereIn('client_main_information_id', $fichaIds)->orWhereIn('id', $idsLigados('task'))
            // #3255: la caja que se guardó en la orden de planta externa.
            ->orWhere('caja_id', $layerId));
        $this->limitarPorEquipo($tareas, $visibles);

        $antiguas = TalentoWorkOrder::query()->where(fn ($q) => $q
            ->whereIn('client_id', $clientIds)->orWhereIn('id', $idsLigados('talento_work_order')));
        if ($visibles !== null) {
            $antiguas->whereIn('colaborador_id', $visibles ?: [0]);
        }

        $ref = function (string $origen, int $id, $momento) {
            $momento = (string) $momento;

            return ['ref' => OrdenReferencia::format($origen, $id), 'origen' => $origen, 'id' => $id,
                'fecha' => substr($momento, 0, 10), 'momento' => $momento];
        };

        return $tareas->toBase()->get(['id', 'start_date', 'created_at'])
            ->map(fn ($t) => $ref(OrdenReferencia::ORIGEN_TAREA, (int) $t->id, $t->start_date ?: $t->created_at))
            ->concat($antiguas->toBase()->get(['id', 'completed_at', 'scheduled_at', 'created_at'])
                ->map(fn ($w) => $ref(OrdenReferencia::ORIGEN_ANTIGUA, (int) $w->id, $w->completed_at ?: ($w->scheduled_at ?: $w->created_at))))
            ->keyBy('ref');
    }

    /** Fusiones medidas de la caja, un renglón por día y responsable. Sin ambos datos no se listan. */
    private function fusiones(int $layerId): Collection
    {
        $filas = DB::table('mapared_caja_empalmes')->where('layer_id', $layerId)
            ->whereNotNull('medido_en')->whereNotNull('medido_por')
            ->groupByRaw('DATE(medido_en), medido_por')
            ->selectRaw('DATE(medido_en) as dia, medido_por, MAX(medido_en) as momento, COUNT(*) as n')->get();
        $personas = $this->nombres($filas->pluck('medido_por'));

        return $filas->map(fn ($f) => ['tipo' => 'fusion', 'fecha' => (string) $f->dia, 'momento' => (string) $f->momento,
            'total' => (int) $f->n, 'responsable' => $personas[$f->medido_por] ?? null]);
    }

    /** Completa con título, personas, estado y evidencias solo los renglones de la página. */
    private function hidratar(Collection $linea, Collection $ligados): array
    {
        $ids = fn (string $origen) => $linea->where('tipo', 'orden')->where('origen', $origen)->pluck('id')->values();

        $tasks = Task::with('users:id,name,father_last_name')->whereIn('id', $ids(OrdenReferencia::ORIGEN_TAREA))->get()->keyBy('id');
        $wos = TalentoWorkOrder::with('colaborador.user:id,name,father_last_name')
            ->whereIn('id', $ids(OrdenReferencia::ORIGEN_ANTIGUA))->get()->keyBy('id');
        $personas = $this->nombres($tasks->concat($wos)->flatMap(fn ($o) => [$o->completed_by, $o->validated_by]));
        $evidencias = fn (string $columna, string $origen) => DB::table('talento_work_order_media')
            ->whereIn($columna, $ids($origen))->groupBy($columna)->selectRaw("$columna as orden, count(*) as n")->pluck('n', 'orden');
        $evTask = $evidencias('tarea_id', OrdenReferencia::ORIGEN_TAREA);
        $evWo = $evidencias('work_order_id', OrdenReferencia::ORIGEN_ANTIGUA);

        return $linea->map(function ($f) use ($tasks, $wos, $personas, $evTask, $evWo, $ligados) {
            if ($f['tipo'] === 'fusion') {
                return Arr::except($f, 'momento');
            }
            if ($f['tipo'] === 'comentario') {
                return ['tipo' => 'comentario', 'fecha' => $f['fecha'], 'comentario' => $f['comentario']];
            }
            $esTarea = $f['origen'] === OrdenReferencia::ORIGEN_TAREA;
            $o = $esTarea ? $tasks[$f['id']] : $wos[$f['id']];
            $atendio = $personas[$o->completed_by] ?? null;
            $atendio ??= $this->nombre($esTarea ? $o->users->first() : $o->colaborador?->user);
            $titulo = trim((string) ($esTarea ? $o->title : $o->notes));

            return [
                'tipo' => 'orden',
                'ref' => $f['ref'],
                'fecha' => $f['fecha'],
                'titulo' => $titulo !== '' ? mb_substr($titulo, 0, 140) : null,
                'estado' => self::ESTADOS[$o->status] ?? null,
                'atendio' => $atendio,
                'valido' => $personas[$o->validated_by] ?? null,
                'evidencias' => (int) (($esTarea ? $evTask : $evWo)[$f['id']] ?? 0),
                'comentarios' => ($ligados[$f['ref']] ?? collect())->sortBy([['fecha', 'asc'], ['creado', 'asc']])->values()->all(),
            ];
        })->values()->all();
    }

    /** Comentarios de la caja (los retirados también: se muestran marcados). */
    private function comentarios(int $layerId, ?User $usuario): Collection
    {
        $filas = DB::table(self::COMENTARIOS)->where('layer_id', $layerId)->orderBy('id')->get();
        $personas = $this->nombres($filas->flatMap(fn ($c) => [$c->usuario_id, $c->retirado_por]));

        return $filas->map(fn ($c) => [
            'id' => (int) $c->id,
            'fecha' => $c->fecha,
            'texto' => $c->texto,
            'orden' => $c->orden_id ? OrdenReferencia::format($c->orden_origen, (int) $c->orden_id) : null,
            'autor' => $personas[$c->usuario_id] ?? null,
            'creado' => $c->created_at,
            'editado' => $c->retirado_at === null && $c->updated_at !== $c->created_at,
            'retirado_at' => $c->retirado_at,
            'retirado_por' => $personas[$c->retirado_por] ?? null,
            'propio' => (int) $c->usuario_id === (int) $usuario?->id,
        ]);
    }

    /** @return Collection<int,string> id de usuario → nombre corto */
    private function nombres(Collection $ids): Collection
    {
        return User::whereIn('id', $ids->filter()->unique()->values())
            ->get(['id', 'name', 'father_last_name'])->keyBy('id')->map(fn ($u) => $this->nombre($u));
    }

    private function nombre(?User $u): ?string
    {
        return $u ? trim(implode(' ', array_filter([$u->name, $u->father_last_name]))) : null;
    }

    /** Solo órdenes de quienes el usuario puede ver (null = todas). */
    private function limitarPorEquipo($q, ?array $visibles): void
    {
        if ($visibles === null) {
            return;
        }
        $userIds = DB::table('talento_colaboradores')->whereIn('id', $visibles ?: [0])->pluck('user_id');
        $q->whereIn('id', DB::table('task_user')->whereIn('user_id', $userIds)->select('task_id'));
    }
}
