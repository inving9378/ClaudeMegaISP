<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\MetrosSugeridosDropService;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderChecklistItem;
use Illuminate\Support\Facades\DB;

/**
 * #2449 (fase 5 de #2427) — reporte de merma por técnico y artículo. SOLO LECTURA.
 * Recibido = movimientos aceptados hacia el técnico; consumido = salidas suyas hacia una orden (o fibra de drop);
 * devuelto = salidas suyas hacia un almacén; hoy = su existencia; faltante = lo anotado al validar órdenes.
 * Para artículos en metros: metros descontados en drops contra los sugeridos (#2448) y % de desvío.
 */
class MermaTecnicoService
{
    public function reporte(?string $desde = null, ?string $hasta = null, ?int $userId = null, ?int $itemId = null): array
    {
        $base = InventoryMovement::query()->where('status', 'accepted')
            ->when($desde, fn ($q) => $q->where('created_at', '>=', $desde . ' 00:00:00'))
            ->when($hasta, fn ($q) => $q->where('created_at', '<=', $hasta . ' 23:59:59'))
            ->when($itemId, fn ($q) => $q->where('inventory_item_id', $itemId));

        $filas = [];
        $fila = function (int $uid, int $iid) use (&$filas) {
            return $filas["$uid-$iid"] ??= ['user_id' => $uid, 'inventory_item_id' => $iid, 'recibido' => 0, 'consumido' => 0,
                'devuelto' => 0, 'tiene_hoy' => 0, 'faltante' => 0, 'sugerida' => null, 'desvio_pct' => null];
        };

        $recibidos = (clone $base)->where('movementable_to_type', User::class)
            ->where(fn ($q) => $q->whereNull('movementable_from_type')->orWhere('movementable_from_type', '!=', User::class)
                ->orWhereColumn('movementable_from_id', '!=', 'movementable_to_id'))
            ->when($userId, fn ($q) => $q->where('movementable_to_id', $userId))
            ->select('movementable_to_id as uid', 'inventory_item_id as iid', DB::raw('SUM(quantity) as q'))
            ->groupBy('movementable_to_id', 'inventory_item_id')->get();
        foreach ($recibidos as $r) {
            $fila((int) $r->uid, (int) $r->iid)['recibido'] = (float) $r->q;
            $filas["{$r->uid}-{$r->iid}"]['recibido'] = (float) $r->q;
        }

        $salidas = (clone $base)->where('movementable_from_type', User::class)
            ->when($userId, fn ($q) => $q->where('movementable_from_id', $userId))->get();
        $dropsPorFila = [];
        foreach ($salidas as $m) {
            $k = $m->movementable_from_id . '-' . $m->inventory_item_id;
            $fila((int) $m->movementable_from_id, (int) $m->inventory_item_id);
            $esDrop = preg_match('/^Fibra de drop #(\d+)/', (string) $m->description, $mm);
            if ($m->movementable_to_type === Task::class || $esDrop) {
                $filas[$k]['consumido'] += (float) $m->quantity;
                if ($esDrop) {
                    $dropsPorFila[$k][] = (int) $mm[1];
                }
            } elseif ($m->movementable_to_type === InventoryStore::class) {
                $filas[$k]['devuelto'] += (float) $m->quantity;
            }
        }

        $stocks = DB::table('inventory_item_stocks')->where('modelable_type', User::class)->whereNull('deleted_at')
            ->when($userId, fn ($q) => $q->where('modelable_id', $userId))->when($itemId, fn ($q) => $q->where('inventory_item_id', $itemId))->get();
        foreach ($stocks as $s) {
            if (isset($filas["{$s->modelable_id}-{$s->inventory_item_id}"]) || $s->current_stock > 0) {
                $fila((int) $s->modelable_id, (int) $s->inventory_item_id)['tiene_hoy'] = (float) $s->current_stock;
                $filas["{$s->modelable_id}-{$s->inventory_item_id}"]['tiene_hoy'] = (float) $s->current_stock;
            }
        }

        $falt = TalentoWorkOrderChecklistItem::query()->where('custodia_faltante', '>', 0)->whereNotNull('custodia_at')
            ->when($desde, fn ($q) => $q->where('custodia_at', '>=', $desde . ' 00:00:00'))
            ->when($hasta, fn ($q) => $q->where('custodia_at', '<=', $hasta . ' 23:59:59'))
            ->when($userId, fn ($q) => $q->where('custodia_user_id', $userId))->when($itemId, fn ($q) => $q->where('inventory_item_id', $itemId))
            ->select('custodia_user_id as uid', 'inventory_item_id as iid', DB::raw('SUM(custodia_faltante) as q'))
            ->groupBy('custodia_user_id', 'inventory_item_id')->get();
        foreach ($falt as $f) {
            if ($f->uid) {
                $fila((int) $f->uid, (int) $f->iid);
                $filas["{$f->uid}-{$f->iid}"]['faltante'] = (float) $f->q;
            }
        }

        // #2484: lo real contra lo sugerido por la plantilla de consumo (órdenes ya descontadas).
        $plant = TalentoWorkOrderChecklistItem::query()->whereNotNull('consumo_sugerido')->whereNotNull('custodia_at')
            ->when($desde, fn ($q) => $q->where('custodia_at', '>=', $desde . ' 00:00:00'))
            ->when($hasta, fn ($q) => $q->where('custodia_at', '<=', $hasta . ' 23:59:59'))
            ->when($userId, fn ($q) => $q->where('custodia_user_id', $userId))->when($itemId, fn ($q) => $q->where('inventory_item_id', $itemId))
            ->select('custodia_user_id as uid', 'inventory_item_id as iid', DB::raw('SUM(consumo_sugerido) as sug'), DB::raw('SUM(cantidad_usada) as usada'),
                DB::raw('SUM(consumo_sin_medir) as sin_medir'))
            ->groupBy('custodia_user_id', 'inventory_item_id')->get();
        foreach ($plant as $p) {
            if ($p->uid) {
                $fila((int) $p->uid, (int) $p->iid);
                $filas["{$p->uid}-{$p->iid}"]['plantilla_sugerida'] = (float) $p->sug;
                $filas["{$p->uid}-{$p->iid}"]['plantilla_usada'] = (float) $p->usada;
                $filas["{$p->uid}-{$p->iid}"]['plantilla_sin_medir'] = (int) $p->sin_medir;
                $filas["{$p->uid}-{$p->iid}"]['plantilla_desvio_pct'] = $p->sug > 0 ? round(($p->usada - $p->sug) / $p->sug * 100, 1) : null;
            }
        }

        $items = InventoryItem::whereIn('id', array_unique(array_column($filas, 'inventory_item_id')))->get()->keyBy('id');
        $users = User::whereIn('id', array_unique(array_column($filas, 'user_id')))->get()->keyBy('id');
        $svc = new MetrosSugeridosDropService;
        foreach ($filas as $k => &$f) {
            $it = $items[$f['inventory_item_id']] ?? null;
            $f['tecnico'] = $users[$f['user_id']]->name ?? ('#' . $f['user_id']);
            $f['articulo'] = $it->name ?? ('#' . $f['inventory_item_id']);
            $f['unidad'] = $it && $it->unidad === 'metro' ? 'metro' : 'pieza';
            if ($f['unidad'] === 'metro' && ! empty($dropsPorFila[$k])) {
                $sug = 0.0;
                foreach (MapaRedDrop::whereIn('id', array_unique($dropsPorFila[$k]))->get() as $d) {
                    $sug += (float) $svc->paraDrop($d);
                }
                $f['sugerida'] = round($sug, 2);
                $f['desvio_pct'] = $sug > 0 ? round(($f['consumido'] - $sug) / $sug * 100, 1) : null;
            }
        }
        unset($f);

        $out = array_values($filas);
        usort($out, fn ($a, $b) => [$a['tecnico'], $a['articulo']] <=> [$b['tecnico'], $b['articulo']]);

        return $out;
    }
}
