<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\InventoryItemStock;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Models\InventoryCount;
use App\Modules\Addons\Inventario\Models\InventoryCountLine;
use Illuminate\Support\Facades\DB;

/**
 * #2485 — conteo físico cíclico por almacén o por técnico.
 * Foto del sistema al abrir; diferencias al cerrar; el ajuste NUNCA es automático: lo aprueba el responsable,
 * genera un movimiento «ajuste por conteo» (inventory_movements.inventory_count_id) y se revierte con otro inverso.
 */
class ConteoFisicoService
{
    public static function activo(): bool
    {
        return (bool) config('inventario.conteos.activo', false);
    }

    public static function claseDe(string $tipo): string
    {
        return $tipo === 'tecnico' ? User::class : InventoryStore::class;
    }

    private function existencia(string $tipo, int $id, int $itemId): int
    {
        return (int) InventoryItemStock::where('modelable_type', $tipo)->where('modelable_id', $id)
            ->where('inventory_item_id', $itemId)->sum('current_stock');
    }

    public function abrir(string $tipoCorto, int $entidadId, bool $ciego, ?array $articulos, ?string $notas, int $porUserId): InventoryCount
    {
        $clase = self::claseDe($tipoCorto);
        $clase::findOrFail($entidadId);

        return DB::transaction(function () use ($clase, $entidadId, $ciego, $articulos, $notas, $porUserId) {
            $conteo = InventoryCount::create(['modelable_type' => $clase, 'modelable_id' => $entidadId, 'ciego' => $ciego,
                'status' => 'abierto', 'notas' => $notas, 'created_by' => $porUserId]);
            $ids = InventoryItemStock::where('modelable_type', $clase)->where('modelable_id', $entidadId)
                ->when($articulos, fn ($q) => $q->whereIn('inventory_item_id', $articulos))
                ->pluck('inventory_item_id')->unique();
            foreach ($ids as $iid) {
                InventoryCountLine::create(['inventory_count_id' => $conteo->id, 'inventory_item_id' => $iid,
                    'system_qty' => $this->existencia($clase, $entidadId, (int) $iid)]);
            }

            return $conteo;
        });
    }

    public function capturar(InventoryCount $c, array $lineas): void
    {
        abort_if($c->status !== 'abierto', 422, 'El conteo ya no está abierto.');
        foreach ($lineas as $l) {
            $linea = $c->lines()->where('id', $l['line_id'])->first();
            if (! $linea) {
                continue;
            }
            $linea->update(['counted_qty' => isset($l['counted']) && $l['counted'] !== '' ? max(0, (int) $l['counted']) : null,
                'notas' => $l['notas'] ?? $linea->notas]);
        }
    }

    public function cerrar(InventoryCount $c, int $porUserId): void
    {
        abort_if($c->status !== 'abierto', 422, 'El conteo ya no está abierto.');
        abort_if($c->lines()->whereNull('counted_qty')->exists(), 422, 'Faltan artículos por contar.');
        $c->update(['status' => 'cerrado', 'closed_by' => $porUserId, 'closed_at' => now()]);
    }

    public function cancelar(InventoryCount $c): void
    {
        abort_if(! in_array($c->status, ['abierto', 'cerrado'], true), 422, 'No se puede cancelar en este estado.');
        $c->update(['status' => 'cancelado']);
    }

    /** ¿Puede esta persona aprobar/revertir el ajuste? Responsable del almacén (admin cuenta) y distinto de quien contó. */
    public function puedeAprobar(InventoryCount $c, ?User $u): bool
    {
        if (! $u) {
            return false;
        }
        if (in_array($u->id, array_filter([(int) $c->created_by, (int) $c->closed_by]), true)) {
            return false;
        }
        if ($c->modelable_type === InventoryStore::class) {
            $almacen = InventoryStore::withoutGlobalScopes()->find($c->modelable_id);

            return $almacen && $almacen->nivelEfectivo($u) === 'responsable';
        }

        return $u->isAdmin() || $u->can('inventory_store_edit_inventory_store');
    }

    /** Aprueba: aplica la diferencia contra la existencia ACTUAL (descuenta lo que se movió durante el conteo). */
    public function aprobar(InventoryCount $c, int $porUserId): void
    {
        abort_if($c->status !== 'cerrado', 422, 'Solo se aprueba un conteo cerrado.');
        DB::transaction(function () use ($c, $porUserId) {
            foreach ($c->lines()->get() as $l) {
                $delta = (int) $l->counted_qty - $this->existencia($c->modelable_type, $c->modelable_id, $l->inventory_item_id);
                $l->ajuste_qty = $delta;
                if ($delta !== 0) {
                    $l->adjust_movement_id = $this->mover($c, $l->inventory_item_id, $delta, "Ajuste por conteo #{$c->id}", $porUserId);
                }
                $l->save();
            }
            $c->update(['status' => 'ajustado', 'approved_by' => $porUserId, 'approved_at' => now()]);
        });
    }

    public function revertir(InventoryCount $c, int $porUserId): void
    {
        abort_if($c->status !== 'ajustado', 422, 'Solo se revierte un conteo ajustado.');
        DB::transaction(function () use ($c, $porUserId) {
            foreach ($c->lines()->whereNotNull('adjust_movement_id')->get() as $l) {
                $l->revert_movement_id = $this->mover($c, $l->inventory_item_id, -(int) $l->ajuste_qty, "Reversa del ajuste por conteo #{$c->id}", $porUserId);
                $l->save();
            }
            $c->update(['status' => 'revertido', 'reverted_by' => $porUserId, 'reverted_at' => now()]);
        });
    }

    /** Mueve existencias y deja el movimiento aceptado (origen = destino = la misma entidad, sin contraparte). */
    private function mover(InventoryCount $c, int $itemId, int $delta, string $descripcion, int $porUserId): int
    {
        $filas = InventoryItemStock::where('modelable_type', $c->modelable_type)->where('modelable_id', $c->modelable_id)
            ->where('inventory_item_id', $itemId)->orderBy('id')->get();
        if ($delta > 0) {
            $fila = $filas->first() ?? InventoryItemStock::create(['inventory_item_id' => $itemId, 'modelable_type' => $c->modelable_type,
                'modelable_id' => $c->modelable_id, 'current_stock' => 0]);
            $fila->increment('current_stock', $delta);
        } else {
            $resta = -$delta;
            foreach ($filas as $fila) {
                $quita = min($resta, max(0, (int) $fila->current_stock));
                if ($quita > 0) {
                    $fila->decrement('current_stock', $quita);
                    $resta -= $quita;
                }
            }
        }
        $m = InventoryMovement::create(['inventory_item_id' => $itemId, 'type' => $delta > 0 ? 'Entrada' : 'Salida', 'quantity' => (string) abs($delta),
            'description' => $descripcion, 'movementable_to_type' => $c->modelable_type, 'movementable_to_id' => $c->modelable_id,
            'movementable_from_type' => $c->modelable_type, 'movementable_from_id' => $c->modelable_id,
            'status' => 'accepted', 'inventory_count_id' => $c->id, 'created_by' => $porUserId]);

        return $m->id;
    }

    /** Líneas para la pantalla; en conteo ciego abierto la cifra del sistema NO sale del servidor. */
    public function detalle(InventoryCount $c): array
    {
        $oculta = $c->ciego && $c->status === 'abierto';
        $nombre = fn ($uid) => $uid ? trim((User::find($uid)->name ?? '') . ' ' . (User::find($uid)->father_last_name ?? '')) : null;

        return [
            'id' => $c->id, 'status' => $c->status, 'ciego' => $c->ciego, 'notas' => $c->notas,
            'tipo' => $c->modelable_type === User::class ? 'tecnico' : 'almacen',
            'entidad' => $c->modelable?->name ?? ('#' . $c->modelable_id),
            'creado' => $c->created_at?->toDateTimeString(), 'conto' => $nombre($c->closed_by ?: $c->created_by),
            'aprobo' => $nombre($c->approved_by), 'resumen' => $this->resumen($c),
            'lineas' => $c->lines()->with('item:id,name')->get()->map(fn ($l) => [
                'id' => $l->id, 'articulo' => $l->item->name ?? ('#' . $l->inventory_item_id),
                'sistema' => $oculta ? null : $l->system_qty, 'contado' => $l->counted_qty, 'notas' => $l->notas,
                'diferencia' => ($oculta || $l->counted_qty === null) ? null : $l->counted_qty - $l->system_qty,
                'ajuste' => $l->ajuste_qty,
            ])->values(),
        ];
    }

    public function resumen(InventoryCount $c): array
    {
        // #2962: usa las líneas ya cargadas (eager loading) para no consultar por conteo.
        $todas = $c->relationLoaded('lines') ? $c->lines : $c->lines()->get();
        $l = $todas->whereNotNull('counted_qty');

        return ['articulos' => $todas->count(), 'contados' => $l->count(),
            'con_diferencia' => $l->filter(fn ($x) => $x->counted_qty !== $x->system_qty)->count(),
            'sobrante' => (int) $l->filter(fn ($x) => $x->counted_qty > $x->system_qty)->sum(fn ($x) => $x->counted_qty - $x->system_qty),
            'faltante' => (int) $l->filter(fn ($x) => $x->counted_qty < $x->system_qty)->sum(fn ($x) => $x->system_qty - $x->counted_qty)];
    }

    /** Historial + reporte de diferencias por periodo (solo conteos cerrados en adelante; los ciegos abiertos no filtran cifras). */
    public function historial(?string $desde, ?string $hasta): array
    {
        $conteos = InventoryCount::query()->with('lines')
            ->when($desde, fn ($q) => $q->where('created_at', '>=', $desde . ' 00:00:00'))
            ->when($hasta, fn ($q) => $q->where('created_at', '<=', $hasta . ' 23:59:59'))
            ->orderByDesc('id')->limit(200)->get();

        // #2962: nombres de almacenes y técnicos en 2 consultas fijas (no una por conteo, ni según los tipos presentes).
        $porTipo = fn (string $clase) => $conteos->where('modelable_type', $clase)->pluck('modelable_id')->unique()->values()->all();
        $nombres = [
            User::class => User::whereIn('id', $porTipo(User::class))->pluck('name', 'id'),
            InventoryStore::class => InventoryStore::whereIn('id', $porTipo(InventoryStore::class))->pluck('name', 'id'),
        ];

        return $conteos->map(function ($c) use ($nombres) {
            $abiertoCiego = $c->ciego && $c->status === 'abierto';

            return ['id' => $c->id, 'fecha' => $c->created_at->toDateString(), 'status' => $c->status, 'ciego' => $c->ciego,
                'tipo' => $c->modelable_type === User::class ? 'tecnico' : 'almacen',
                'entidad' => ($nombres[$c->modelable_type] ?? collect())[$c->modelable_id] ?? ('#' . $c->modelable_id),
                'resumen' => $abiertoCiego ? null : $this->resumen($c)];
        })->all();
    }

    /** Sugerencias: artículos de la entidad vencidos para contar (semanal los de más movimiento, mensual el resto). */
    public function sugerencias(string $tipoCorto, int $entidadId): array
    {
        $cfg = config('inventario.conteos');
        $clase = self::claseDe($tipoCorto);
        $ids = InventoryItemStock::where('modelable_type', $clase)->where('modelable_id', $entidadId)->pluck('inventory_item_id')->unique();
        if ($ids->isEmpty()) {
            return [];
        }
        $mov = InventoryMovement::whereIn('inventory_item_id', $ids)->where('status', 'accepted')
            ->where('created_at', '>=', now()->subDays($cfg['ventana_dias']))
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('movementable_to_type', $clase)->where('movementable_to_id', $entidadId))
                ->orWhere(fn ($w) => $w->where('movementable_from_type', $clase)->where('movementable_from_id', $entidadId)))
            ->select('inventory_item_id', DB::raw('COUNT(*) as n'))->groupBy('inventory_item_id')->pluck('n', 'inventory_item_id');
        $orden = $ids->sortByDesc(fn ($i) => $mov[$i] ?? 0)->values();
        $altos = $orden->take((int) max(1, ceil($orden->count() * $cfg['top_pct'] / 100)))->all();
        $ultimo = InventoryCountLine::join('inventory_counts', 'inventory_counts.id', '=', 'inventory_count_lines.inventory_count_id')
            ->where('inventory_counts.modelable_type', $clase)->where('inventory_counts.modelable_id', $entidadId)
            ->whereIn('inventory_counts.status', ['cerrado', 'ajustado', 'revertido'])->whereNotNull('inventory_count_lines.counted_qty')
            ->groupBy('inventory_count_lines.inventory_item_id')->select('inventory_count_lines.inventory_item_id', DB::raw('MAX(inventory_counts.created_at) as u'))
            ->pluck('u', 'inventory_item_id');
        $nombres = \App\Models\InventoryItem::whereIn('id', $ids)->pluck('name', 'id');
        $out = [];
        foreach ($orden as $iid) {
            $alta = in_array($iid, $altos, true);
            $dias = $alta ? $cfg['dias_alta'] : $cfg['dias_resto'];
            $u = $ultimo[$iid] ?? null;
            if (! $u || now()->diffInDays(\Illuminate\Support\Carbon::parse($u)) >= $dias) {
                $out[] = ['inventory_item_id' => $iid, 'articulo' => $nombres[$iid] ?? ('#' . $iid), 'frecuencia' => $alta ? 'semanal' : 'mensual',
                    'ultimo_conteo' => $u ? \Illuminate\Support\Carbon::parse($u)->toDateString() : null];
            }
        }

        return $out;
    }
}
