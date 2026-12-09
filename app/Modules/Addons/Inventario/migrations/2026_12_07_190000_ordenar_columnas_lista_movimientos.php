<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * #2615 (a) — Inventario › Movimientos: columnas en el orden aprobado.
 *
 * Causa de «Desde/Hacia» repetidas: el catálogo `column_datatable_modules` tiene dos filas por cada una de
 * from/to/created_by/status (se insertaron dos veces el 3-mar-2025). Esta migración NO borra ni inserta filas
 * y no toca `user_column_datatable_modules`: solo renombra y reordena (Desde/Hacia → Origen/Destino,
 * Descripción → Documento, Creado → Fecha). Las duplicadas y las que salen de la lista (Actualizado, Estado)
 * se omiten al armar la lista (`Module::COLUMNAS_FUERA_DE_LISTA`), porque la lista no respeta `active`.
 * `down()` regresa exactamente label y order de antes. Se resuelve el módulo por nombre, nunca por id.
 */
return new class extends Migration
{
    private const ORDEN = [
        'id' => ['ID', 1], 'inventory_item_id' => ['Artículo', 2], 'type' => ['Movimiento', 3],
        'quantity' => ['Cantidad', 4], 'from' => ['Origen', 5], 'to' => ['Destino', 6],
        'description' => ['Documento', 7], 'created_at' => ['Fecha', 8], 'created_by' => ['Realizado por', 9],
        'action' => ['Acciones', 999],
    ];

    private const ANTES = [
        'id' => ['ID', 1], 'inventory_item_id' => ['Artículo', 2], 'type' => ['Movimiento', 3],
        'quantity' => ['Cantidad', 4], 'description' => ['Descripcion', 5], 'created_at' => ['Creado', 6],
        'from' => ['Desde', 10], 'to' => ['Hacia', 11], 'created_by' => ['Realizado por', 12],
        'action' => ['Acciones', 999],
    ];

    private function aplicar(array $valores): void
    {
        $mod = DB::table('modules')->where('name', 'InventoryMovement')->value('id');
        if (! $mod) {
            return;
        }
        foreach ($valores as $nombre => [$label, $orden]) {
            DB::table('column_datatable_modules')->where('module_id', $mod)->where('name', $nombre)
                ->update(['label' => $label, 'order' => $orden]);
        }
    }

    public function up(): void
    {
        $this->aplicar(self::ORDEN);
    }

    public function down(): void
    {
        $this->aplicar(self::ANTES);
    }
};
