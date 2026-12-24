<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderMedia;
use App\Modules\Addons\Talento\Support\OrdenReferencia;
use Illuminate\Support\Facades\DB;

/**
 * Item #3256 — fotos de las órdenes ligadas a una caja, solo para verlas en su pestaña Evidencias.
 * Las órdenes son las mismas del Historial (CajaOrdenesService, con el alcance de quien consulta).
 * No copia archivos: cada foto se sirve por la ruta de Talento, que vuelve a revisar el permiso.
 * No salen documentos de identificación ni firmas.
 */
class CajaFotosOrdenesService
{
    public function __construct(private CajaOrdenesService $ordenes) {}

    /** Página de órdenes con fotos, la más nueva primero. */
    public function listar(int $layerId, ?User $usuario, int $page = 1, int $porPagina = 5): array
    {
        $referencias = $this->ordenes->referencias($layerId, $usuario)->sortByDesc('momento')->values();
        $columnas = [OrdenReferencia::ORIGEN_TAREA => 'tarea_id', OrdenReferencia::ORIGEN_ANTIGUA => 'work_order_id'];

        $totales = [];
        foreach ($columnas as $origen => $columna) {
            $totales[$origen] = $this->fotos()->whereIn($columna, $referencias->where('origen', $origen)->pluck('id'))
                ->groupBy($columna)->selectRaw("$columna as orden, count(*) as n")->pluck('n', 'orden');
        }
        $conFotos = $referencias->filter(fn ($r) => isset($totales[$r['origen']][$r['id']]))->values();
        $pagina = $conFotos->forPage($page, $porPagina)->values();

        $tipos = DB::table('talento_evidence_types')->pluck('name', 'id');
        $fotos = [];
        foreach ($columnas as $origen => $columna) {
            $ids = $pagina->where('origen', $origen)->pluck('id');
            if ($ids->isEmpty()) {
                continue;
            }
            foreach ($this->fotos()->whereIn($columna, $ids)->orderBy('captured_at')->orderBy('id')
                ->get(['id', $columna, 'evidence_type_id', 'captured_at', 'created_at']) as $f) {
                $fotos[$origen][$f->{$columna}][] = [
                    'id' => (int) $f->id,
                    'tipo' => $f->evidence_type_id ? ($tipos[$f->evidence_type_id] ?? null) : null,
                    'fecha' => (string) ($f->captured_at ?? $f->created_at),
                    'url' => "/talento/media/{$f->id}",
                ];
            }
        }

        return [
            'total' => $conFotos->count(),
            'total_fotos' => (int) collect($totales)->sum(fn ($t) => $t->sum()),
            'pagina' => $page,
            'por_pagina' => $porPagina,
            'datos' => $pagina->map(fn ($r) => [
                'ref' => $r['ref'],
                'fecha' => $r['fecha'],
                'fotos' => $fotos[$r['origen']][$r['id']] ?? [],
            ])->all(),
        ];
    }

    private function fotos()
    {
        return DB::table('talento_work_order_media')
            ->where(fn ($q) => $q->whereNull('type')->orWhereNotIn('type', TalentoWorkOrderMedia::SENSITIVE_TYPES))
            ->where(fn ($q) => $q->whereNull('evidence_type_id')->orWhereNotIn('evidence_type_id',
                DB::table('talento_evidence_types')->where('es_firma', true)->select('id')));
    }
}
