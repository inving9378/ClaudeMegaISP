<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\Supplier;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #2615 — Cómo se muestra un movimiento de inventario: etiqueta de color, origen y destino con su tipo,
 * y el documento del que nació (compra, entrega, ingreso, ajuste, corrección). Solo lectura: no cambia datos.
 *
 * Las etiquetas usan las mismas clases de color que el tablero (#2603): verde, azul, ámbar, rojo y gris.
 */
class MovimientoPresentacion
{
    public const TIPO_CORRECCION = \App\Http\Controllers\Utils\ComunConstantsController::INVENTORY_MOVEMENT_TYPE_CORRECCION;

    /** @var array<int,object> línea de entrega + su entrega, por id de movimiento */
    private array $entregas = [];

    /** @var array<int,object> */
    private array $compras = [];

    /** Precarga, una vez por página, las entregas y compras ligadas a estos movimientos. */
    public function preparar(Collection $movs): self
    {
        $ids = $movs->pluck('id')->filter()->values();
        if ($ids->isNotEmpty() && Schema::hasTable('inventario_entrega_lineas')) {
            $this->entregas = DB::table('inventario_entrega_lineas as l')
                ->join('inventario_entregas as e', 'e.id', '=', 'l.entrega_id')
                ->whereIn('l.inventory_movement_id', $ids)
                ->get(['l.inventory_movement_id', 'e.id', 'e.folio', 'e.tipo', 'e.estado'])
                ->keyBy('inventory_movement_id')->all();
        }
        $facturas = $movs->pluck('supplier_invoice_id')->filter()->unique()->values();
        if ($facturas->isNotEmpty()) {
            $this->compras = DB::table('supplier_invoices')->whereIn('id', $facturas)->get(['id', 'invoice_number'])->keyBy('id')->all();
        }

        return $this;
    }

    public static function tipoParte(?string $clase): string
    {
        return match ($clase) {
            Supplier::class => 'Proveedor',
            InventoryStore::class => 'Almacén',
            User::class => 'Técnico',
            Client::class => 'Cliente',
            Task::class => 'Orden',
            null, '' => '',
            default => class_basename($clase),
        };
    }

    /** @return array{etiqueta:array{0:string,1:string}, documento:array{texto:string,url:?string}, origen:array{tipo:string,nombre:string}, destino:array{tipo:string,nombre:string}, clase:string} */
    public function de(InventoryMovement $m): array
    {
        [$etiqueta, $documento] = $this->clasificar($m);
        $tipoOrigen = self::tipoParte($m->movementable_from_type);
        // En un ingreso o ajuste el «origen» User es quien lo registró, no un técnico con material.
        if ($m->movementable_from_type === User::class && in_array($etiqueta[0], ['Entrada', 'Ajuste'], true)) {
            $tipoOrigen = 'Usuario';
        }

        return [
            'etiqueta' => $etiqueta,
            'documento' => $documento,
            'origen' => ['tipo' => $tipoOrigen, 'nombre' => (string) ($this->nombre(fn () => $m->desde))],
            'destino' => ['tipo' => self::tipoParte($m->movementable_to_type), 'nombre' => (string) ($this->nombre(fn () => $m->hacia))],
            'clase' => $etiqueta[0] === self::TIPO_CORRECCION ? 'im-atenuar' : '',
            'corregido' => ! empty($m->corregido_por_movimiento_id),
        ];
    }

    /** Un origen o destino borrado no debe tumbar la lista (movimientos viejos). */
    private function nombre(callable $f): string
    {
        try {
            return (string) $f();
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** @return array{0:array{0:string,1:string},1:array{texto:string,url:?string}} */
    private function clasificar(InventoryMovement $m): array
    {
        $desc = (string) $m->description;

        if ($m->type === self::TIPO_CORRECCION || ! empty($m->corrige_movimiento_id)) {
            $texto = 'Corrige el ' . ($m->corrige_movimiento_id ?? '?') . ($m->motivo_correccion ? ' · ' . $m->motivo_correccion : '');

            return [[self::TIPO_CORRECCION, 'ambar'], ['texto' => $texto, 'url' => null]];
        }

        // #2615 (d): lo que liberó una entrega cancelada nunca movió existencia; se presenta como corrección, sin comprobante.
        // No cambia el movimiento guardado (sigue con su tipo y su motivo «Entrega {folio} cancelada»).
        $e = $this->entregas[$m->id] ?? null;
        if (($e && $e->estado === 'cancelada') || preg_match('/^entrega\b.*\bcancelada$/i', trim($desc))) {
            return [[self::TIPO_CORRECCION, 'ambar'], ['texto' => 'Corrige la entrega cancelada' . ($e ? ' ' . $e->folio : ''), 'url' => null]];
        }

        if ($e) {
            $esEnt = $e->tipo === 'ENT';
            $url = $e->estado === 'aceptada' ? '/inventory/entregas/' . $e->id . '/comprobante' : '/inventory/entregas';

            return [[$esEnt ? 'Entrega' : 'Devolución', $esEnt ? 'azul' : 'ambar'],
                ['texto' => ($esEnt ? 'Entrega ' : 'Devolución ') . $e->folio, 'url' => $url]];
        }

        if ($m->supplier_invoice_id) {
            $num = $this->compras[$m->supplier_invoice_id]->invoice_number ?? ('#' . $m->supplier_invoice_id);

            return [['Entrada', 'verde'], ['texto' => 'Compra ' . $num, 'url' => '/inventory/supplier-invoice/show/' . $m->supplier_invoice_id]];
        }

        if ($m->inventory_count_id) {
            return [['Ajuste', 'ambar'], ['texto' => 'Ajuste · conteo ' . $m->inventory_count_id, 'url' => '/inventory/conteos/' . $m->inventory_count_id]];
        }

        if (stripos($desc, 'merma') !== false || preg_match('/\bbaja\b/i', $desc)) {
            return [['Merma', 'rojo'], ['texto' => 'Merma o baja', 'url' => null]];
        }

        if (stripos($desc, 'ajuste') === 0) {
            return [['Ajuste', 'ambar'], ['texto' => 'Ajuste', 'url' => null]];
        }

        if ($m->movementable_to_type === Task::class) {
            return [['Consumo', 'gris'], ['texto' => 'Orden ' . $m->movementable_to_id, 'url' => null]];
        }

        if ($m->type === 'Salida') {
            return [['Salida', 'gris'], ['texto' => $m->movementable_to_type === Client::class ? 'Instalación' : 'Salida', 'url' => null]];
        }

        // Asignación vieja de almacén a técnico, sin folio (antes de #2487).
        if ($m->movementable_from_type === InventoryStore::class && $m->movementable_to_type === User::class) {
            return [['Entrega', 'azul'], ['texto' => 'Entrega sin folio', 'url' => null]];
        }

        return [['Entrada', 'verde'], ['texto' => 'Ingreso', 'url' => null]];
    }

    /** HTML de la etiqueta de color (texto escapado). Un movimiento ya corregido lleva además «Corregido» en gris. */
    public static function htmlEtiqueta(array $p): string
    {
        return '<span class="it-chip ' . e($p['etiqueta'][1]) . ' ' . e($p['clase']) . '">' . e($p['etiqueta'][0]) . '</span>'
            . (! empty($p['corregido']) ? ' <span class="it-chip gris im-atenuar">Corregido</span>' : '');
    }

    /** Clave inventario.corregir_movimientos (#2615): encendida por defecto desde #3372. */
    public static function correccionActiva(): bool
    {
        return (bool) config('inventario.corregir_movimientos', true);
    }

    /**
     * ¿Se puede corregir? Solo un movimiento aceptado (el que sí movió existencia), que no sea corrección, que no se
     * haya corregido ya y que no venga de una entrega cancelada. El permiso de la persona se revisa aparte.
     */
    public static function corregible(InventoryMovement $m, array $p): bool
    {
        return $m->status === \App\Http\Controllers\Utils\ComunConstantsController::INVENTORY_MOVEMENT_ACCEPTED
            && $p['etiqueta'][0] !== self::TIPO_CORRECCION
            && empty($m->corregido_por_movimiento_id);
    }

    /** Acciones de la fila: Ver siempre; Corregir solo con la clave encendida, permiso y movimiento corregible. */
    public static function htmlAcciones(int $id, bool $corregir): string
    {
        $h = '<span class="im-acc"><button type="button" class="im-ver" data-im-id="' . $id . '" title="Ver"><i class="fas fa-eye"></i></button>';
        if ($corregir) {
            $h .= '<button type="button" class="im-corregir" data-im-id="' . $id . '" title="Corregir"><i class="fas fa-undo"></i></button>';
        }

        return $h . '</span>';
    }

    /** Detalle para «Ver»: todo lo de la fila más estado, descripción, actualización y la corrección ligada. */
    public function detalle(InventoryMovement $m): array
    {
        $p = $this->de($m);
        $fmt = fn ($f) => $f ? \Carbon\Carbon::parse($f)->format('d-m-Y H:i') : '';
        $creado = $fmt($m->created_at);
        $actualizado = $fmt($m->updated_at);

        return [
            'id' => $m->id,
            'articulo' => $m->inventory_item->name ?? '',
            'cantidad' => \App\Models\InventoryItem::formatearCantidad($m->quantity, $m->inventory_item->unidad ?? null),
            'movimiento' => $p['etiqueta'][0], 'color' => $p['etiqueta'][1],
            'origen' => $p['origen'], 'destino' => $p['destino'], 'documento' => $p['documento'],
            'descripcion' => (string) $m->description,
            'estado' => $m->status_name,
            'fecha' => $creado,
            'actualizado' => $actualizado !== $creado ? $actualizado : '',
            'realizado_por' => $m->user->name ?? '',
            'corrige' => $m->corrige_movimiento_id, 'motivo' => $m->motivo_correccion,
            'corregido_por' => $m->corregido_por_movimiento_id,
        ];
    }

    /** Celda de dos líneas: tipo en gris pequeño arriba, nombre abajo. */
    public static function htmlParte(array $parte): string
    {
        return '<div class="im-parte"><small class="text-muted d-block">' . e($parte['tipo']) . '</small>' . e($parte['nombre']) . '</div>';
    }

    public static function htmlDocumento(array $p, string $descripcion): string
    {
        $d = $p['documento'];
        $t = e($d['texto']);
        $title = $descripcion !== '' ? ' title="' . e($descripcion) . '"' : '';

        return $d['url'] ? '<a class="im-doc" href="' . e($d['url']) . '" data-spa-skip' . $title . '>' . $t . '</a>' : '<span' . $title . '>' . $t . '</span>';
    }
}
