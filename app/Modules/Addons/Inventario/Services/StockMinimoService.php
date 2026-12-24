<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\GeneralNotification;
use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\User;
use App\Notifications\StandardNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * #2486 — mínimos/máximos por artículo y almacén, panel «Por reabastecer» y aviso en la campana.
 * Solo SUGIERE: no hace pedidos ni compras. Cálculo en servidor.
 */
class StockMinimoService
{
    public static function activo(): bool
    {
        return (bool) config('inventario.alertas_minimo.activo');
    }

    public static function estado(float $existencia, float $minimo): string
    {
        if ($existencia <= 0) {
            return 'agotado';
        }

        return $existencia < $minimo ? 'bajo' : 'normal';
    }

    /** Consumo semanal promedio = salidas del almacén hacia personas en las últimas N semanas / N. */
    public function consumoSemanal(int $itemId, int $storeId): float
    {
        $semanas = max(1, (int) config('inventario.alertas_minimo.semanas_consumo', 4));
        $total = (float) DB::table('inventory_movements')
            ->whereNull('deleted_at')->where('is_initial', 0)
            ->where('inventory_item_id', $itemId)
            ->where('movementable_from_type', InventoryStore::class)->where('movementable_from_id', $storeId)
            ->where('movementable_to_type', User::class)
            ->where('created_at', '>=', now()->subWeeks($semanas))
            ->sum('quantity');

        return round($total / $semanas, 2);
    }

    public static function sugerido(float $existencia, float $maximo, float $consumoSemanal): float
    {
        $semRep = (float) config('inventario.alertas_minimo.semanas_reposicion', 1);

        return round(max(0, $maximo - $existencia + $consumoSemanal * $semRep), 2);
    }

    /** Niveles con existencia, estado y sugerido. $soloBajos = solo bajo mínimo/agotado. */
    public function niveles(?int $storeId = null, bool $soloBajos = false, ?array $storeIds = null): array
    {
        $q = DB::table('inventory_stock_levels as l')
            ->join('inventory_items as i', 'i.id', '=', 'l.inventory_item_id')
            ->join('inventory_stores as s', 's.id', '=', 'l.inventory_store_id')
            ->whereNull('i.deleted_at')->whereNull('s.deleted_at')
            ->select('l.*', 'i.name as articulo', 'i.unidad', 's.name as almacen');
        if ($storeId) {
            $q->where('l.inventory_store_id', $storeId);
        }
        if ($storeIds !== null) {
            $q->whereIn('l.inventory_store_id', $storeIds);
        }
        $niveles = $q->orderBy('s.name')->orderBy('i.name')->get();
        // #2957: existencia y consumo en consultas agrupadas (antes 2 por renglón → N+1).
        $existencias = $consumos = [];
        if ($niveles->isNotEmpty()) {
            $itemIds = $niveles->pluck('inventory_item_id')->unique()->all();
            $stIds = $niveles->pluck('inventory_store_id')->unique()->all();
            foreach (DB::table('inventory_item_stocks')->whereNull('deleted_at')
                ->whereIn('inventory_item_id', $itemIds)
                ->where('modelable_type', InventoryStore::class)->whereIn('modelable_id', $stIds)
                ->groupBy('inventory_item_id', 'modelable_id')
                ->selectRaw('inventory_item_id, modelable_id, SUM(current_stock) as t')->get() as $r) {
                $existencias[$r->inventory_item_id . '|' . $r->modelable_id] = (float) $r->t;
            }
            $semanas = max(1, (int) config('inventario.alertas_minimo.semanas_consumo', 4));
            foreach (DB::table('inventory_movements')
                ->whereNull('deleted_at')->where('is_initial', 0)
                ->whereIn('inventory_item_id', $itemIds)
                ->where('movementable_from_type', InventoryStore::class)->whereIn('movementable_from_id', $stIds)
                ->where('movementable_to_type', User::class)
                ->where('created_at', '>=', now()->subWeeks($semanas))
                ->groupBy('inventory_item_id', 'movementable_from_id')
                ->selectRaw('inventory_item_id, movementable_from_id, SUM(quantity) as t')->get() as $r) {
                $consumos[$r->inventory_item_id . '|' . $r->movementable_from_id] = round((float) $r->t / $semanas, 2);
            }
        }
        $filas = [];
        foreach ($niveles as $l) {
            $k = $l->inventory_item_id . '|' . $l->inventory_store_id;
            $ex = $existencias[$k] ?? 0.0;
            $estado = self::estado($ex, (float) $l->minimo);
            if ($soloBajos && $estado === 'normal') {
                continue;
            }
            $cons = $consumos[$k] ?? 0.0;
            $filas[] = [
                'inventory_item_id' => (int) $l->inventory_item_id,
                'inventory_store_id' => (int) $l->inventory_store_id,
                'articulo' => $l->articulo, 'almacen' => $l->almacen, 'unidad' => $l->unidad,
                'existencia' => $ex, 'minimo' => (float) $l->minimo, 'maximo' => (float) $l->maximo,
                'estado' => $estado, 'consumo_semanal' => $cons,
                'sugerido' => $soloBajos || $estado !== 'normal' ? self::sugerido($ex, (float) $l->maximo, $cons) : 0.0,
                'aviso_enviado_at' => $l->aviso_enviado_at,
            ];
        }

        return $filas;
    }

    public function guardarNivel(int $itemId, int $storeId, float $min, float $max): void
    {
        $now = now();
        $existe = DB::table('inventory_stock_levels')->where(['inventory_item_id' => $itemId, 'inventory_store_id' => $storeId])->exists();
        if ($existe) {
            DB::table('inventory_stock_levels')->where(['inventory_item_id' => $itemId, 'inventory_store_id' => $storeId])
                ->update(['minimo' => $min, 'maximo' => $max, 'updated_at' => $now]);
        } else {
            DB::table('inventory_stock_levels')->insert(['inventory_item_id' => $itemId, 'inventory_store_id' => $storeId,
                'minimo' => $min, 'maximo' => $max, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Responsables de un almacén: user_id del almacén + miembros «responsable». */
    public function responsables(int $storeId)
    {
        $ids = InventoryStoreMember::where('inventory_store_id', $storeId)->where('level', 'responsable')->pluck('user_id')
            ->push(InventoryStore::where('id', $storeId)->value('user_id'))->filter()->unique();

        return User::whereIn('id', $ids)->get();
    }

    /**
     * Revisa todos los niveles: avisa una vez por artículo/almacén al caer bajo mínimo y rearma cuando
     * la existencia vuelve a ≥ mínimo. Devuelve cuántos avisos se enviaron.
     */
    public function revisarYAvisar(): int
    {
        $n = 0;
        foreach ($this->niveles() as $f) {
            $where = ['inventory_item_id' => $f['inventory_item_id'], 'inventory_store_id' => $f['inventory_store_id']];
            if ($f['estado'] === 'normal') {
                if ($f['aviso_enviado_at']) {
                    DB::table('inventory_stock_levels')->where($where)->update(['aviso_enviado_at' => null]);
                }
                continue;
            }
            if ($f['aviso_enviado_at']) {
                continue;
            }
            $users = $this->responsables($f['inventory_store_id']);
            if ($users->isNotEmpty()) {
                $nt = new GeneralNotification();
                $nt->priority = 'Media';
                $nt->title = ($f['estado'] === 'agotado' ? 'Agotado: ' : 'Bajo mínimo: ') . $f['articulo'] . ' en ' . $f['almacen'];
                $nt->description = "Existencia {$f['existencia']} (mínimo {$f['minimo']}). Sugerido pedir {$f['sugerido']} {$f['unidad']}.";
                $nt->code = 'inv-min-' . $f['inventory_store_id'] . '-' . $f['inventory_item_id'];
                $nt->base_url = '/inventory/por_reabastecer';
                $nt->model = 'InventoryStore';
                $nt->model_id = $f['inventory_store_id'];
                $nt->save();
                Notification::send($users, new StandardNotification($nt));
                $n++;
            }
            DB::table('inventory_stock_levels')->where($where)->update(['aviso_enviado_at' => now()]);
        }

        return $n;
    }
}
