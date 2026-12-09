<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderChecklistItem;
use Illuminate\Support\Facades\DB;

/**
 * #2493 (6b de #2488) — valor del inventario (existencia × costo vigente) por almacén y por técnico,
 * y merma en pesos por técnico. SOLO LECTURA. Costo: CostoUnitarioService::costoVigenteA (#2492).
 * Sin costo → «sin_costo» y no se valúa (sin backfill).
 */
class ValorInventarioService
{
    private array $cache = [];

    public function __construct(private ?CostoUnitarioService $costos = null)
    {
        $this->costos ??= new CostoUnitarioService;
    }

    private function costo(int $itemId, ?string $fecha): ?float
    {
        $k = $itemId . '|' . substr((string) $fecha, 0, 10);

        return $this->cache[$k] ??= ($this->costos->costoVigenteA($itemId, $fecha)['costo'] ?? null);
    }

    /** Valor de lo que hay hoy, por almacén y por técnico. */
    public function valor(): array
    {
        $stocks = DB::table('inventory_item_stocks')->whereNull('deleted_at')->where('current_stock', '>', 0)
            ->whereIn('modelable_type', [InventoryStore::class, User::class])->get();
        $grupos = ['almacenes' => [], 'tecnicos' => []];
        foreach ($stocks as $s) {
            $g = $s->modelable_type === User::class ? 'tecnicos' : 'almacenes';
            $fila = &$grupos[$g][$s->modelable_id];
            $fila ??= ['id' => (int) $s->modelable_id, 'valor' => 0.0, 'articulos' => 0, 'sin_costo' => 0];
            $c = $this->costo((int) $s->inventory_item_id, null);
            $fila['articulos']++;
            if ($c === null) {
                $fila['sin_costo']++;
            } else {
                $fila['valor'] += (float) $s->current_stock * $c;
            }
            unset($fila);
        }
        $nombres = [
            'almacenes' => InventoryStore::whereIn('id', array_keys($grupos['almacenes']))->pluck('name', 'id'),
            'tecnicos' => User::whereIn('id', array_keys($grupos['tecnicos']))->get()->mapWithKeys(fn ($u) => [$u->id => trim($u->name . ' ' . $u->father_last_name)]),
        ];
        $out = [];
        foreach ($grupos as $g => $filas) {
            foreach ($filas as $id => $f) {
                $f['nombre'] = $nombres[$g][$id] ?? ('#' . $id);
                $f['valor'] = round($f['valor'], 2);
                $out[$g][] = $f;
            }
            $out[$g] ??= [];
            usort($out[$g], fn ($a, $b) => $b['valor'] <=> $a['valor']);
        }

        return $out;
    }

    /**
     * Merma en pesos por técnico: faltantes anotados al validar órdenes, valuados con el costo vigente a la fecha
     * de cada uno; y desvío de la plantilla (usado − sugerido, solo el exceso), con el costo a la fecha de custodia.
     * Lo que no tiene costo se cuenta en «sin_costo» y no suma.
     */
    public function merma(?string $desde = null, ?string $hasta = null, ?int $userId = null): array
    {
        $rows = TalentoWorkOrderChecklistItem::query()->whereNotNull('custodia_at')->whereNotNull('custodia_user_id')
            ->where(fn ($q) => $q->where('custodia_faltante', '>', 0)->orWhereNotNull('consumo_sugerido'))
            ->when($desde, fn ($q) => $q->where('custodia_at', '>=', $desde . ' 00:00:00'))
            ->when($hasta, fn ($q) => $q->where('custodia_at', '<=', $hasta . ' 23:59:59'))
            ->when($userId, fn ($q) => $q->where('custodia_user_id', $userId))->get();
        $por = [];
        foreach ($rows as $r) {
            $f = &$por[$r->custodia_user_id];
            $f ??= ['user_id' => (int) $r->custodia_user_id, 'faltante_valor' => 0.0, 'exceso_valor' => 0.0, 'sin_costo' => 0];
            $c = $this->costo((int) $r->inventory_item_id, (string) $r->custodia_at);
            $falt = (float) $r->custodia_faltante;
            $exceso = $r->consumo_sugerido !== null ? max(0.0, (float) $r->cantidad_usada - (float) $r->consumo_sugerido) : 0.0;
            if ($falt + $exceso > 0) {
                if ($c === null) {
                    $f['sin_costo']++;
                } else {
                    $f['faltante_valor'] += $falt * $c;
                    $f['exceso_valor'] += $exceso * $c;
                }
            }
            unset($f);
        }
        $users = User::whereIn('id', array_keys($por))->get()->keyBy('id');
        $out = [];
        foreach ($por as $id => $f) {
            $f['tecnico'] = isset($users[$id]) ? trim($users[$id]->name . ' ' . $users[$id]->father_last_name) : ('#' . $id);
            $f['faltante_valor'] = round($f['faltante_valor'], 2);
            $f['exceso_valor'] = round($f['exceso_valor'], 2);
            $f['merma_valor'] = round($f['faltante_valor'] + $f['exceso_valor'], 2);
            $out[] = $f;
        }
        usort($out, fn ($a, $b) => $b['merma_valor'] <=> $a['merma_valor']);

        return $out;
    }
}
