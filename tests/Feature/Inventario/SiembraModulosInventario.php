<?php

namespace Tests\Feature\Inventario;

use Illuminate\Support\Facades\DB;

/**
 * #2951 — Siembra, dentro de la transacción de la prueba, los módulos y columnas de datatable que leen los
 * helpers de listados de Inventario (InventoryItem, InventoryItemType, InventoryItemStock, InventoryMovement,
 * InventoryStore, StoreZone, Supplier*, InventoryItemCustom*). Reflejan el catálogo de dev (megaisp) y se
 * crean con firstOrCreate: no pisan lo que ya exista. Usar junto a DatabaseTransactions (megaisp_test).
 */
trait SiembraModulosInventario
{
    /** [módulo, columna, etiqueta, orden] — copia del catálogo de dev, sin duplicadas. */
    private const COLUMNAS_INVENTARIO = [
        ['InventoryItem', 'id', 'ID', '1'],
        ['InventoryItem', 'name', 'Nombre del Artículo', '2'],
        ['InventoryItem', 'description', 'Descripción del Artículo', '3'],
        ['InventoryItem', 'inventory_item_type_id', 'Tipo de Artículo', '4'],
        ['InventoryItem', 'current_stock', 'Cantidad Actual', '5'],
        ['InventoryItem', 'created_at', 'Creado', '6'],
        ['InventoryItem', 'inventory_store_id', 'Almacén', '6'],
        ['InventoryItem', 'updated_at', 'Actualizado', '7'],
        ['InventoryItem', 'status_item', 'Estado del Articulo', '7'],
        ['InventoryItem', 'serial_number', 'Numero de Serie', '8'],
        ['InventoryItem', 'zone', 'Zona', '9'],
        ['InventoryItem', 'action', 'Acciones', '999'],
        ['InventoryItemType', 'id', 'ID', '1'],
        ['InventoryItemType', 'name', 'Tipo', '2'],
        ['InventoryItemType', 'description', 'Descripción', '3'],
        ['InventoryItemType', 'created_at', 'Creado', '4'],
        ['InventoryItemType', 'type', 'Tipo', '4'],
        ['InventoryItemType', 'updated_at', 'Actualizado', '5'],
        ['InventoryItemType', 'categoria', 'Categoría', '5'],
        ['InventoryItemType', 'action', 'Acciones', '999'],
        ['InventoryMovement', 'id', 'ID', '1'],
        ['InventoryMovement', 'status', 'Estado', '13'],
        ['InventoryMovement', 'inventory_item_id', 'Artículo', '2'],
        ['InventoryMovement', 'type', 'Movimiento', '3'],
        ['InventoryMovement', 'quantity', 'Cantidad', '4'],
        ['InventoryMovement', 'from', 'Origen', '5'],
        ['InventoryMovement', 'to', 'Destino', '6'],
        ['InventoryMovement', 'description', 'Documento', '7'],
        ['InventoryMovement', 'updated_at', 'Actualizado', '7'],
        ['InventoryMovement', 'created_at', 'Fecha', '8'],
        ['InventoryMovement', 'created_by', 'Realizado por', '9'],
        ['InventoryMovement', 'action', 'Acciones', '999'],
        ['InventoryStore', 'id', 'ID', '1'],
        ['InventoryStore', 'name', 'Nombre', '2'],
        ['InventoryStore', 'description', 'Descripción', '3'],
        ['InventoryStore', 'user_id', 'Responsable de Almacén', '4'],
        ['InventoryStore', 'action', 'Acciones', '999'],
        ['InventoryItemStock', 'id', 'ID', '1'],
        ['InventoryItemStock', 'zone', 'Zona', '10'],
        ['InventoryItemStock', 'action', 'Acciones', '1000'],
        ['InventoryItemStock', 'media', 'Imagenes', '2'],
        ['InventoryItemStock', 'inventory_item_name', 'Articulo', '3'],
        ['InventoryItemStock', 'inventory_item_description', 'Descripción', '4'],
        ['InventoryItemStock', 'current_stock', 'Cantidad actual', '5'],
        ['InventoryItemStock', 'reserved_stock', 'En Reserva', '5'],
        ['InventoryItemStock', 'location', 'Ubicación', '6'],
        ['InventoryItemStock', 'type', 'Tipo', '7'],
        ['InventoryItemStock', 'status_item', 'Estado', '8'],
        ['InventoryItemStock', 'serial_number', 'Numero de Serie', '9'],
        ['StoreZone', 'id', 'ID', '1'],
        ['StoreZone', 'action', 'Acciones', '10000'],
        ['StoreZone', 'name', 'Name', '2'],
        ['StoreZone', 'description', 'Description', '3'],
        ['StoreZone', 'store_id', 'Store', '4'],
        ['InventoryItemCustomModel', 'id', 'ID', '1'],
        ['InventoryItemCustomModel', 'name', 'Nombre', '2'],
        ['InventoryItemCustomModel', 'inventory_item_type_id', 'Tipo de Articulo', '3'],
        ['InventoryItemCustomModel', 'action', 'Acciones', '999'],
        ['Supplier', 'id', 'ID', '1'],
        ['Supplier', 'name', 'Nombre', '2'],
        ['Supplier', 'rfc', 'RFC', '3'],
        ['Supplier', 'phone', 'Teléfono', '4'],
        ['Supplier', 'email', 'Email', '5'],
        ['Supplier', 'status', 'Estado', '6'],
        ['Supplier', 'action', 'Acciones', '999'],
        ['SupplierInvoice', 'id', 'ID', '1'],
        ['SupplierInvoice', 'invoice_number', 'No. Factura', '2'],
        ['SupplierInvoice', 'date', 'Fecha', '3'],
        ['SupplierInvoice', 'supplier_id', 'Proveedor', '4'],
        ['SupplierInvoice', 'supplier_vendor_id', 'Vendedor', '5'],
        ['SupplierInvoice', 'total', 'Total', '6'],
        ['SupplierInvoice', 'status', 'Estado', '7'],
        ['SupplierInvoice', 'action', 'Acciones', '999'],
        ['SupplierVendor', 'id', 'ID', '1'],
        ['SupplierVendor', 'supplier_id', 'Proveedor', '2'],
        ['SupplierVendor', 'name', 'Nombre', '3'],
        ['SupplierVendor', 'last_name', 'Apellido', '4'],
        ['SupplierVendor', 'phone', 'Teléfono', '5'],
        ['SupplierVendor', 'email', 'Email', '6'],
        ['SupplierVendor', 'position', 'Puesto', '7'],
        ['SupplierVendor', 'status', 'Estado', '8'],
        ['SupplierVendor', 'action', 'Acciones', '999'],
        ['SupplierProductPrice', 'media', 'Imagen', '0'],
        ['SupplierProductPrice', 'inventory_item_id', 'Artículo', '1'],
        ['SupplierProductPrice', 'base_price', 'Precio Base', '2'],
        ['SupplierProductPrice', 'price', 'Precio', '3'],
        ['SupplierProductPrice', 'bulk_price', 'Precio Vol.', '4'],
        ['SupplierProductPrice', 'bulk_min_quantity', 'Cant. Mín.', '5'],
        ['SupplierProductPrice', 'is_active', 'Estado', '6'],
        ['SupplierProductPrice', 'action', 'Acciones', '999'],
    ];

    /** Módulos sin columnas propias en dev pero que los helpers consultan por nombre. */
    private const MODULOS_INVENTARIO_EXTRA = [
        'InventoryMovementAll', 'InventoryMovementSeller', 'InventoryItemCustom',
    ];

    protected function sembrarModulosInventario(): void
    {
        $ids = [];
        $modulos = array_unique(array_merge(array_column(self::COLUMNAS_INVENTARIO, 0), self::MODULOS_INVENTARIO_EXTRA));
        foreach ($modulos as $nombre) {
            $id = DB::table('modules')->where('name', $nombre)->value('id');
            $ids[$nombre] = (int) ($id ?: DB::table('modules')->insertGetId([
                'name' => $nombre, 'is_main' => 1, 'group' => 'Administration',
                'created_at' => now(), 'updated_at' => now(),
            ]));
        }

        foreach (self::COLUMNAS_INVENTARIO as [$modulo, $columna, $etiqueta, $orden]) {
            $existe = DB::table('column_datatable_modules')
                ->where('module_id', $ids[$modulo])->where('name', $columna)->exists();
            if (! $existe) {
                DB::table('column_datatable_modules')->insert([
                    'module_id' => $ids[$modulo], 'name' => $columna, 'label' => $etiqueta, 'active' => '1',
                    'order' => $orden, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
}
