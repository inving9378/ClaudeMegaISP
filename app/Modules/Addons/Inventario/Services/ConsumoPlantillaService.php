<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\InventoryItem;
use App\Models\Task;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Models\MapaRedEnlaceServicio;
use App\Modules\Addons\MapaRed\Services\MetrosSugeridosDropService;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderChecklistItem;
use Illuminate\Support\Facades\DB;

/**
 * #2484 (Paso 2 de #2427) — consumo automático por instalación. Con la clave `inventario.consumo_automatico.activo`:
 * - la plantilla (tipo de orden × artículo × cantidad) prellena el checklist de la orden (consumo_sugerido y,
 *   si el técnico no ha capturado nada, cantidad_usada), que el descuento de custodia existente toma al validar;
 * - los metros de fibra salen del drop del cliente (#2448); sin drop medido se usa la plantilla y queda «sin medir»;
 * - declarar más de lo sugerido exige motivo (excedente_motivo). Reutiliza el modelo de drop; no crea otro.
 */
class ConsumoPlantillaService
{
    public static function activo(): bool
    {
        return (bool) config('inventario.consumo_automatico.activo', false);
    }

    /** Filas de la plantilla de un tipo de orden. */
    public function plantilla(int $tipoId): array
    {
        return DB::table('inventario_consumo_plantillas')->where('talento_type_id', $tipoId)->orderBy('id')->get()
            ->map(fn ($r) => ['inventory_item_id' => (int) $r->inventory_item_id, 'cantidad' => (float) $r->cantidad, 'unidad' => $r->unidad])->all();
    }

    /** Reemplaza la plantilla de un tipo (editable por el administrador). */
    public function guardarPlantilla(int $tipoId, array $filas): void
    {
        DB::transaction(function () use ($tipoId, $filas) {
            DB::table('inventario_consumo_plantillas')->where('talento_type_id', $tipoId)->delete();
            foreach ($filas as $f) {
                DB::table('inventario_consumo_plantillas')->insert([
                    'talento_type_id' => $tipoId, 'inventory_item_id' => (int) $f['inventory_item_id'],
                    'cantidad' => round((float) $f['cantidad'], 2), 'unidad' => ($f['unidad'] ?? 'pieza') === 'metro' ? 'metro' : 'pieza',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    /** Metros sugeridos del drop del cliente de la orden, o null si no hay drop medido. */
    public function metrosDrop(Task $task): ?float
    {
        $cliente = $task->client_main_information_id
            ? DB::table('client_main_information')->where('id', $task->client_main_information_id)->value('client_id') : null;
        if (! $cliente) {
            return null;
        }
        $enlaces = MapaRedEnlaceServicio::whereIn('cliente_numero_contrato', array_unique([(string) $cliente, ltrim((string) $cliente, '0')]))->pluck('id');
        $drop = $enlaces->isEmpty() ? null : MapaRedDrop::whereIn('enlace_servicio_id', $enlaces)->whereNotNull('longitud_m')->latest('id')->first();

        return $drop ? (new MetrosSugeridosDropService)->paraDrop($drop) : null;
    }

    /**
     * Prellena el checklist de la orden desde la plantilla de su tipo. Idempotente: no toca renglones ya
     * descontados ni cantidades que el técnico ya capturó.
     */
    public function prellenar(Task $task): void
    {
        if (! self::activo() || ! $task->talento_type_id) {
            return;
        }
        $plantilla = $this->plantilla((int) $task->talento_type_id);
        if (! $plantilla) {
            return;
        }
        $metros = null;
        $medido = false;
        if (collect($plantilla)->contains('unidad', 'metro')) {
            $metros = $this->metrosDrop($task);
            $medido = $metros !== null;
        }
        $items = TalentoWorkOrderChecklistItem::where('tarea_id', $task->id)->get()->keyBy('inventory_item_id');
        $orden = (int) ($items->max('sort_order') ?? 0);
        foreach ($plantilla as $p) {
            $esMetro = $p['unidad'] === 'metro';
            $sug = $esMetro && $medido ? ceil($metros) : ceil($p['cantidad']);
            $it = $items[$p['inventory_item_id']] ?? null;
            if (! $it) {
                $nombre = InventoryItem::where('id', $p['inventory_item_id'])->value('name') ?? ('Artículo #' . $p['inventory_item_id']);
                $it = TalentoWorkOrderChecklistItem::create([
                    'tarea_id' => $task->id, 'label' => $nombre, 'cantidad' => $p['cantidad'], 'unidad' => $p['unidad'],
                    'inventory_item_id' => $p['inventory_item_id'], 'sort_order' => $orden += 10,
                ]);
            }
            if ($it->custodia_at) {
                continue;
            }
            $it->consumo_sugerido = $sug;
            $it->consumo_sin_medir = $esMetro && ! $medido;
            if ($it->cantidad_usada === null) {
                $it->cantidad_usada = $sug;
                $it->checked = true;
                $it->checked_at = now();
            }
            $it->save();
        }
    }

    /** ¿La cantidad declarada rebasa lo sugerido (con tolerancia en metros)? */
    public function excede(TalentoWorkOrderChecklistItem $item, float $usada): bool
    {
        if (! self::activo() || $item->consumo_sugerido === null) {
            return false;
        }
        $sug = (float) $item->consumo_sugerido;
        $tol = $item->unidad === 'metro' ? $sug * (float) config('inventario.consumo_automatico.tolerancia_metros_pct', 10) / 100 : 0;

        return $usada > $sug + $tol + 1e-9;
    }
}
