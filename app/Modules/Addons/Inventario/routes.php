<?php

use App\Modules\Addons\Inventario\Controllers\Conteo\ConteoFisicoController;
use App\Modules\Addons\Inventario\Controllers\InventoryItem\CostoUnitarioController;
use App\Modules\Addons\Inventario\Controllers\InventoryItem\InventoryItemController;
use App\Modules\Addons\Inventario\Controllers\InventoryItemCustom\InventoryItemCustomController;
use App\Modules\Addons\Inventario\Controllers\InventoryItemCustom\InventoryItemCustomModelController;
use App\Modules\Addons\Inventario\Controllers\InventoryItemStock\InventoryItemStockController;
use App\Modules\Addons\Inventario\Controllers\InventoryItemType\InventoryItemTypeController;
use App\Modules\Addons\Inventario\Controllers\InventoryMovement\InventoryMovementController;
use App\Modules\Addons\Inventario\Controllers\InventoryStore\AlmacenPasosController; // #2536
use App\Modules\Addons\Inventario\Controllers\InventoryStore\InventoryStoreController;
use App\Modules\Addons\Inventario\Controllers\Merma\CambioDesgasteController; // #2542
use App\Modules\Addons\Inventario\Controllers\Merma\ConsumoPlantillaController;
use App\Modules\Addons\Inventario\Controllers\Merma\EntregaColaboradorController; // #2537
use App\Modules\Addons\Inventario\Controllers\Merma\EntregaMaterialController;
use App\Modules\Addons\Inventario\Controllers\Merma\MermaTecnicoController;
use App\Modules\Addons\Inventario\Controllers\Merma\MiInventarioController; // #2538
use App\Modules\Addons\Inventario\Controllers\Merma\PorReabastecerController;
use App\Modules\Addons\Inventario\Controllers\Merma\ReporteSemanalController;
use App\Modules\Addons\Inventario\Controllers\StoreZone\StoreZoneController;
use App\Modules\Addons\Inventario\Controllers\Supplier\InventoryValuationController;
use App\Modules\Addons\Inventario\Controllers\Supplier\SupplierController;
use App\Modules\Addons\Inventario\Controllers\Supplier\SupplierInvoiceController;
use App\Modules\Addons\Inventario\Controllers\Supplier\SupplierProductPriceController;
use App\Modules\Addons\Inventario\Controllers\Supplier\SupplierVendorController;
use App\Modules\Addons\Inventario\Controllers\Tablero\TableroInventarioController; // #2517
use App\Modules\Addons\Inventario\Controllers\Proveedor\ProveedorFichaController; // #2539
use App\Modules\Addons\Inventario\Controllers\Proveedor\CompraSaldoController; // #2612
use Illuminate\Support\Facades\Route;

/*
 * Rutas del módulo addon-inventario.
 *
 * Inventory: items, types, stocks, movements, stores, zones, custom items.
 * Sub-namespaces internos preservados (uno por entidad) — el módulo es
 * grande y el sub-namespace ayuda al mantenimiento.
 *
 * URL prefix `inventory/*` preservado para compat con frontend.
 *
 * `web` necesario porque loadRoutesFrom no aplica el grupo automáticamente.
 * `check_route_permission` replica el gating legacy.
 */

Route::middleware(['web', 'auth', 'check_route_permission'])->prefix('inventory')->group(function () {

    Route::prefix('inventory_item')->group(function () {
        Route::get('/', [InventoryItemController::class, 'index']);
        Route::post('/add', [InventoryItemController::class, 'store']);
        Route::post('/add-custom', [InventoryItemController::class, 'storeCustom']);
        Route::post('/update/{id}', [InventoryItemController::class, 'update']);
        Route::post('/destroy/{id}', [InventoryItemController::class, 'destroy']);
        Route::post('/add_movement', [InventoryItemController::class, 'addMovement']);
        Route::post('/table', [InventoryItemController::class, 'table']);
    });

    Route::prefix('inventory_item_type')->group(function () {
        Route::get('/', [InventoryItemTypeController::class, 'index']);
        Route::post('/add', [InventoryItemTypeController::class, 'store']);
        Route::post('/update/{id}', [InventoryItemTypeController::class, 'update']);
        Route::post('/destroy/{id}', [InventoryItemTypeController::class, 'destroy']);
        Route::post('/table', [InventoryItemTypeController::class, 'table']);
    });

    Route::prefix('inventory_item_stock')->group(function () {
        Route::get('/', [InventoryItemStockController::class, 'index']);
        Route::post('/add', [InventoryItemStockController::class, 'store']);
        Route::post('/change_stock', [InventoryItemStockController::class, 'changeStock']);
        Route::post('/update/{id}', [InventoryItemStockController::class, 'update']);
        Route::post('/destroy/{id}', [InventoryItemStockController::class, 'destroy']);
        Route::post('/table', [InventoryItemStockController::class, 'table']);
        Route::get('/catalogo', [InventoryItemStockController::class, 'catalogo']);
        Route::get('/catalogo/{id}', [InventoryItemStockController::class, 'catalogoFicha'])->whereNumber('id');
        Route::post('/get_items_by_user/{id}', [InventoryItemStockController::class, 'getItemsByUser']);
        Route::post('/accept_item_by_movement/{id}', [InventoryItemStockController::class, 'acceptItemByMovement']);
        Route::post('/reject_item_by_movement/{id}', [InventoryItemStockController::class, 'rejectItemByMovement']);
        Route::post('/get_items_by_store/{id}', [InventoryItemStockController::class, 'getItemsByStore']);
        Route::post('/get_items_by_client/{id}', [InventoryItemStockController::class, 'getItemsByClient']);
        Route::get('/get_media_by_item/{id}', [InventoryItemStockController::class, 'getMedia']);
        Route::post('/upload_media', [InventoryItemStockController::class, 'uploadMedia']);
        Route::delete('/delete_media/{id}', [InventoryItemStockController::class, 'deleteMedia']);
    });

    Route::prefix('inventory_movement')->group(function () {
        Route::get('/', [InventoryMovementController::class, 'index']);
        Route::post('/update/{id}', [InventoryMovementController::class, 'update']);
        Route::post('/destroy/{id}', [InventoryMovementController::class, 'destroy']);
        Route::post('/table', [InventoryMovementController::class, 'table']);
        Route::get('/ver/{id}', [InventoryMovementController::class, 'ver']); // #2615
        Route::post('/corregir/{id}', [InventoryMovementController::class, 'corregir']); // #2615, clave inventario.corregir_movimientos
    });

    Route::prefix('merma_tecnico')->group(function () {
        Route::get('/', [MermaTecnicoController::class, 'index']);
        Route::get('/datos', [MermaTecnicoController::class, 'datos']);
        Route::get('/opciones', [MermaTecnicoController::class, 'opciones']);
        Route::get('/valor', [MermaTecnicoController::class, 'valor']);
        Route::get('/exportar', [MermaTecnicoController::class, 'exportar']);
    });

    Route::prefix('consumo_plantilla')->group(function () {
        Route::get('/', [ConsumoPlantillaController::class, 'index']); // #2495
        Route::get('/opciones', [ConsumoPlantillaController::class, 'opciones']); // #2495
        Route::get('/{tipo}', [ConsumoPlantillaController::class, 'ver'])->whereNumber('tipo');
        Route::post('/guardar/{tipo}', [ConsumoPlantillaController::class, 'guardar']);
    });

    // #2485 — conteo físico cíclico (clave inventario.conteos.activo; apagada = 404)
    Route::prefix('conteos')->group(function () {
        Route::get('/', [ConteoFisicoController::class, 'index']);
        Route::get('/datos', [ConteoFisicoController::class, 'datos']);
        Route::get('/opciones', [ConteoFisicoController::class, 'opciones']);
        Route::get('/sugerencias', [ConteoFisicoController::class, 'sugerencias']);
        Route::post('/crear', [ConteoFisicoController::class, 'crear']);
        Route::get('/{id}', [ConteoFisicoController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/capturar', [ConteoFisicoController::class, 'capturar'])->whereNumber('id');
        Route::post('/{id}/cerrar', [ConteoFisicoController::class, 'cerrar'])->whereNumber('id');
        Route::post('/{id}/cancelar', [ConteoFisicoController::class, 'cancelar'])->whereNumber('id');
        Route::post('/{id}/aprobar', [ConteoFisicoController::class, 'aprobar'])->whereNumber('id');
        Route::post('/{id}/revertir', [ConteoFisicoController::class, 'revertir'])->whereNumber('id');
    });

    Route::prefix('por_reabastecer')->group(function () {
        Route::get('/', [PorReabastecerController::class, 'index']);
        Route::get('/datos', [PorReabastecerController::class, 'datos']);
        Route::get('/exportar', [PorReabastecerController::class, 'exportar']);
        Route::post('/nivel', [PorReabastecerController::class, 'guardar']);
    });

    // #2492 — costo unitario con historial (apagado: config inventario.costos_habilitado)
    Route::prefix('costos')->group(function () {
        Route::get('/instalacion/{tareaId}', [CostoUnitarioController::class, 'instalacion'])->whereNumber('tareaId');
        Route::get('/{id}', [CostoUnitarioController::class, 'ver'])->whereNumber('id');
        Route::post('/{id}', [CostoUnitarioController::class, 'guardar'])->whereNumber('id');
    });

    // #2487 — entregas con folio y custodia (apagado: config inventario.entregas_habilitado)
    Route::prefix('entregas')->group(function () {
        Route::get('/', [EntregaMaterialController::class, 'index']);
        Route::get('/datos', [EntregaMaterialController::class, 'datos']);
        Route::get('/opciones', [EntregaMaterialController::class, 'opciones']);
        Route::get('/disponibles', [EntregaMaterialController::class, 'disponibles']);
        Route::post('/', [EntregaMaterialController::class, 'crear']);
        Route::get('/{id}/comprobante', [EntregaMaterialController::class, 'comprobante'])->whereNumber('id');
        Route::post('/{id}/aceptar', [EntregaMaterialController::class, 'aceptar'])->whereNumber('id');
        Route::post('/{id}/diferencia', [EntregaMaterialController::class, 'diferencia'])->whereNumber('id');
        Route::post('/{id}/cancelar', [EntregaMaterialController::class, 'cancelar'])->whereNumber('id');
    });
    // #2537 — entrega a colaborador con confirmación (apagado: config inventario.entregas_colaborador.activo)
    Route::prefix('entregas_colaborador')->group(function () {
        Route::get('/', [EntregaColaboradorController::class, 'index']);
        Route::get('/datos', [EntregaColaboradorController::class, 'datos']);
        Route::get('/opciones', [EntregaColaboradorController::class, 'opciones']);
        Route::get('/mias', [EntregaColaboradorController::class, 'mias']);
        Route::post('/', [EntregaColaboradorController::class, 'crear']);
        Route::post('/{id}/codigo', [EntregaColaboradorController::class, 'codigo'])->whereNumber('id');
        Route::post('/{id}/excepcion', [EntregaColaboradorController::class, 'excepcion'])->whereNumber('id');
        Route::post('/{id}/cancelar', [EntregaColaboradorController::class, 'cancelar'])->whereNumber('id');
        Route::post('/{id}/aceptar', [EntregaColaboradorController::class, 'aceptar'])->whereNumber('id');
        Route::post('/{id}/rechazar', [EntregaColaboradorController::class, 'rechazar'])->whereNumber('id');
    });
    // #2538 — «Mi inventario» del colaborador (misma clave que #2537; apagada = 404). Self-scoped.
    Route::prefix('mi_inventario')->group(function () {
        Route::get('/datos', [MiInventarioController::class, 'datos']);
        Route::post('/devolver/{lineaId}', [MiInventarioController::class, 'devolver'])->whereNumber('lineaId');
        Route::post('/cambio/{itemId}', [MiInventarioController::class, 'cambio'])->whereNumber('itemId');
    });

    // #2542 — cambio de herramienta por desgaste (apagado: config inventario.cambios_desgaste.activo)
    Route::prefix('cambios_desgaste')->group(function () {
        Route::get('/', [CambioDesgasteController::class, 'index']);
        Route::get('/datos', [CambioDesgasteController::class, 'datos']);
        Route::get('/opciones', [CambioDesgasteController::class, 'opciones']);
        Route::get('/custodia', [CambioDesgasteController::class, 'custodia']);
        Route::get('/mias', [CambioDesgasteController::class, 'mias']);
        Route::post('/', [CambioDesgasteController::class, 'crear']);
        Route::post('/solicitar', [CambioDesgasteController::class, 'solicitar']);
        Route::post('/{id}/procesar', [CambioDesgasteController::class, 'procesar'])->whereNumber('id');
        Route::post('/{id}/rechazar', [CambioDesgasteController::class, 'rechazar'])->whereNumber('id');
    });

    Route::prefix('reporte_semanal')->group(function () {
        Route::get('/', [ReporteSemanalController::class, 'index']);
        Route::get('/datos', [ReporteSemanalController::class, 'datos']);
        Route::post('/ajustes', [ReporteSemanalController::class, 'guardar']);
    });

    Route::prefix('inventory_store')->group(function () {
        Route::get('/', [InventoryStoreController::class, 'index']);
        Route::post('/add', [InventoryStoreController::class, 'store']);
        Route::post('/update/{id}', [InventoryStoreController::class, 'update']);
        Route::post('/destroy/{id}', [InventoryStoreController::class, 'destroy']);
        Route::post('/table', [InventoryStoreController::class, 'table']);
        Route::get('/my-store/{id}', [InventoryStoreController::class, 'myStore'])->name('inventory.inventory_store.my-store');
        Route::get('/get-all', [InventoryStoreController::class, 'getAll']);
        Route::get('/get-by-id/{id}', [InventoryStoreController::class, 'getById']);
        Route::get('/scope-status', [InventoryStoreController::class, 'scopeStatus']);
        Route::get('/{id}/mi-nivel', [InventoryStoreController::class, 'miNivel'])->whereNumber('id');
        Route::get('/{id}/members', [InventoryStoreController::class, 'members'])->whereNumber('id');
        Route::post('/{id}/members', [InventoryStoreController::class, 'saveMember'])->whereNumber('id');
        Route::post('/{id}/members/{userId}/remove', [InventoryStoreController::class, 'removeMember'])->whereNumber(['id', 'userId']);
        Route::get('/{id}/member-candidates', [InventoryStoreController::class, 'candidates'])->whereNumber('id');
    });

    Route::prefix('store_zone')->group(function () {
        Route::get('/', [StoreZoneController::class, 'index']);
        Route::post('/add', [StoreZoneController::class, 'store']);
        Route::post('/update/{id}', [StoreZoneController::class, 'update']);
        Route::post('/destroy/{id}', [StoreZoneController::class, 'destroy']);
        Route::post('/table', [StoreZoneController::class, 'table']);
        Route::get('/get-store-zones-by-store/{id}', [StoreZoneController::class, 'getStoreZonesByStore']);
        Route::get('/show-zones-by-store/{id}', [StoreZoneController::class, 'showZonesByStore']);
        Route::get('/search', [StoreZoneController::class, 'search']);
        Route::get('/get-by-id/{id}', [StoreZoneController::class, 'getById']);
        Route::post('/update-zone', [StoreZoneController::class, 'updateZone']);
    });

    Route::prefix('inventory_item_custom_model')->group(function () {
        Route::get('/', [InventoryItemCustomModelController::class, 'index']);
        Route::post('/add', [InventoryItemCustomModelController::class, 'store']);
        Route::post('/update/{id}', [InventoryItemCustomModelController::class, 'update']);
        Route::post('/destroy/{id}', [InventoryItemCustomModelController::class, 'destroy']);
        Route::post('/table', [InventoryItemCustomModelController::class, 'table']);
    });

    Route::prefix('inventory_item_custom')->group(function () {
        Route::get('/items/{id}', [InventoryItemCustomController::class, 'getItemsByCustomModelId']);
        Route::post('/table', [InventoryItemCustomController::class, 'table']);
    });

    // --- Módulo de Proveedores ---
    Route::prefix('supplier')->group(function () {
        Route::get('/', [SupplierController::class, 'index']);
        Route::get('/create', [SupplierController::class, 'create']);
        Route::post('/add', [SupplierController::class, 'store']);
        Route::post('/update/{id}', [SupplierController::class, 'update']);
        Route::post('/destroy/{id}', [SupplierController::class, 'destroy']);
        Route::post('/table', [SupplierController::class, 'table']);
        Route::get('/show/{id}', [SupplierController::class, 'show']);
        Route::get('/get-all', [SupplierController::class, 'getAll']);
        Route::get('/get-by-id/{id}', [SupplierController::class, 'getById']);

        // Vendedores del proveedor
        Route::get('/{supplierId}/vendors', [SupplierVendorController::class, 'index']);
        Route::get('/{supplierId}/vendors/create', [SupplierVendorController::class, 'create']);
        Route::post('/{supplierId}/vendors/add', [SupplierVendorController::class, 'store']);
        Route::post('/{supplierId}/vendors/update/{vendorId}', [SupplierVendorController::class, 'update']);
        Route::post('/{supplierId}/vendors/destroy/{vendorId}', [SupplierVendorController::class, 'destroy']);
        Route::get('/{supplierId}/vendors/get-all', [SupplierVendorController::class, 'getBySupplier']);
        Route::post('/{supplierId}/table', [SupplierVendorController::class, 'table']);

        // Catálogo de precios del proveedor
        Route::get('/{supplierId}/product-prices', [SupplierProductPriceController::class, 'getAll']);
        Route::post('/{supplierId}/product-prices/add', [SupplierProductPriceController::class, 'store']);
        Route::post('/{supplierId}/product-prices/update/{priceId}', [SupplierProductPriceController::class, 'update']);
        Route::post('/{supplierId}/product-prices/destroy/{priceId}', [SupplierProductPriceController::class, 'destroy']);
        Route::get('/product-prices/get-price-for-item', [SupplierProductPriceController::class, 'getPriceForItem']);
        Route::post('/{supplierId}/product-prices/table', [SupplierProductPriceController::class, 'table']);
    });

    // --- Facturas de proveedores ---
    Route::prefix('supplier-invoice')->group(function () {
        Route::get('/', [SupplierInvoiceController::class, 'index']);
        Route::get('/create', [SupplierInvoiceController::class, 'create']);
        Route::get('/by-supplier', [SupplierInvoiceController::class, 'getBySupplier']);
        Route::get('/generate-number', [SupplierInvoiceController::class, 'generateNumber']);
        Route::post('/add', [SupplierInvoiceController::class, 'store']);
        Route::get('/show/{id}', [SupplierInvoiceController::class, 'show']);
        Route::post('/update/{id}', [SupplierInvoiceController::class, 'update']);
        Route::post('/destroy/{id}', [SupplierInvoiceController::class, 'destroy']);
        Route::post('/table', [SupplierInvoiceController::class, 'table']);
        Route::get('/receive/{id}', [SupplierInvoiceController::class, 'showReceive']);
        Route::post('/receive/{id}', [SupplierInvoiceController::class, 'receive']);
        Route::post('/deny/{id}', [SupplierInvoiceController::class, 'deny']);
    });

    // --- Valuación de inventario ---
    Route::prefix('inventory-valuation')->group(function () {
        Route::get('/', [InventoryValuationController::class, 'index']);
        Route::get('/data', [InventoryValuationController::class, 'getData']);
    });

    // #2517 — Tablero general de inventario (clave inventario.tablero_habilitado; apagada = 404).
    Route::prefix('tablero')->group(function () {
        Route::get('/', [TableroInventarioController::class, 'index']);
        Route::get('/datos', [TableroInventarioController::class, 'datos']);
    });

    // #2539 — Ficha de proveedor con «Por recoger» y «Registrar ingreso» (clave inventario.proveedor_ficha_habilitado; apagada = 404).
    Route::prefix('proveedores')->group(function () {
        Route::get('/ficha/{id}', [ProveedorFichaController::class, 'ficha'])->whereNumber('id');
        Route::get('/ficha/{id}/{seccion}', [ProveedorFichaController::class, 'seccion'])->whereNumber('id')
            ->whereIn('seccion', ['por_recoger', 'historial', 'catalogo', 'contactos']);
        Route::get('/ingreso', [ProveedorFichaController::class, 'ingreso']);
        Route::get('/ingreso/opciones', [ProveedorFichaController::class, 'opciones']);
        Route::get('/ingreso/articulos', [ProveedorFichaController::class, 'articulos']);
        Route::post('/ingreso', [ProveedorFichaController::class, 'registrar']);
        // #2541 — pagado/recogido por renglón y ubicación (clave inventario.compras_seguimiento_habilitado; apagada = 404).
        Route::post('/renglon/{renglon}/pagado', [ProveedorFichaController::class, 'pagado'])->whereNumber('renglon');
        Route::post('/renglon/{renglon}/recogido', [ProveedorFichaController::class, 'recogido'])->whereNumber('renglon');
        Route::post('/ficha/{id}/ubicacion', [ProveedorFichaController::class, 'ubicacion'])->whereNumber('id');
    });

    // #2612 — Compras: lista, detalle, recepciones, abonos y saldos por proveedor (clave inventario.compras_saldos_habilitado; apagada = 404).
    Route::prefix('compras')->group(function () {
        Route::get('/', [CompraSaldoController::class, 'lista']);
        Route::get('/datos', [CompraSaldoController::class, 'datos']);
        Route::get('/{id}', [CompraSaldoController::class, 'detalle'])->whereNumber('id');
        Route::get('/{id}/datos', [CompraSaldoController::class, 'detalleDatos'])->whereNumber('id');
        Route::post('/{id}/recepcion', [CompraSaldoController::class, 'recepcion'])->whereNumber('id');
        Route::post('/{id}/recepcion/{recepcion}/cancelar', [CompraSaldoController::class, 'cancelarRecepcion'])->whereNumber(['id', 'recepcion']);
        Route::post('/{id}/abono', [CompraSaldoController::class, 'abono'])->whereNumber('id');
        Route::post('/{id}/abono/{abono}/cancelar', [CompraSaldoController::class, 'cancelarAbono'])->whereNumber(['id', 'abono']);
        Route::post('/{id}/renglon/{renglon}/cerrar-pendiente', [CompraSaldoController::class, 'cerrarPendiente'])->whereNumber(['id', 'renglon']);
    });

    // #2536 — Nuevo almacén en tres pasos y vista por zonas (clave inventario.almacen_pasos_habilitado; apagada = 404).
    Route::prefix('almacenes')->group(function () {
        Route::get('/nuevo', [AlmacenPasosController::class, 'nuevo']);
        Route::post('/nuevo', [AlmacenPasosController::class, 'crear']);
        Route::get('/personas', [AlmacenPasosController::class, 'personas']);
        Route::get('/{id}/editar', [AlmacenPasosController::class, 'editar'])->whereNumber('id');
        Route::get('/{id}/datos', [AlmacenPasosController::class, 'datos'])->whereNumber('id');
        Route::post('/{id}/editar', [AlmacenPasosController::class, 'actualizar'])->whereNumber('id');
        Route::get('/{id}/zonas', [AlmacenPasosController::class, 'zonas'])->whereNumber('id');
        Route::get('/{id}/zonas/datos', [AlmacenPasosController::class, 'zonasDatos'])->whereNumber('id');
    });

    // #2518 — ficha de artículo en pantalla completa (clave inventario.ficha_articulo_completa; apagada = 404).
    // Permisos por URL en config/route_permission.php con las llaves de artículos que ya existen;
    // el controlador los vuelve a revisar como segunda capa.
    Route::prefix('articulo')->controller(\App\Modules\Addons\Inventario\Controllers\Ficha\FichaArticuloController::class)->group(function () {
        Route::get('/nuevo', 'nuevo');
        Route::get('/opciones', 'opciones');
        Route::get('/zonas/{almacenId}', 'zonas')->whereNumber('almacenId');
        Route::post('/guardar', 'crear');
        Route::post('/ingreso', 'registrarIngreso');
        // #2605 — «Factura o nota» del ingreso: descargar (ver artículos), cambiar o quitar (editar artículos).
        Route::get('/ingreso/{movId}/adjunto', 'descargarAdjunto')->whereNumber('movId');
        Route::post('/ingreso/{movId}/adjunto/cambiar', 'cambiarAdjunto')->whereNumber('movId');
        Route::post('/ingreso/{movId}/adjunto/quitar', 'quitarAdjunto')->whereNumber('movId');
        Route::get('/{id}', 'ver')->whereNumber('id');
        Route::get('/{id}/general', 'general')->whereNumber('id');
        Route::get('/{id}/fotos', 'fotos')->whereNumber('id');
        Route::get('/{id}/existencias', 'existencias')->whereNumber('id');
        Route::get('/{id}/ingresos', 'ingresos')->whereNumber('id');
        Route::get('/{id}/proveedores', 'proveedores')->whereNumber('id');
        Route::post('/{id}/guardar', 'actualizar')->whereNumber('id');
        Route::post('/{id}/fotos/subir', 'subirFotos')->whereNumber('id');
        Route::post('/{id}/fotos/ordenar', 'ordenarFotos')->whereNumber('id');
        // Sin «Quitar foto»: inventory_item_media no tiene borrado suave y la regla es conservar todas las fotos.
        // #2540 — características del artículo (clave inventario.caracteristicas_articulo; apagada = 404).
        // Permisos por URL mapeados a las llaves de artículos que ya existen (ver/editar).
        Route::controller(\App\Modules\Addons\Inventario\Controllers\Ficha\CaracteristicasArticuloController::class)->group(function () {
            Route::get('/{id}/caracteristicas', 'listar')->whereNumber('id');
            Route::post('/{id}/caracteristicas/agregar', 'agregar')->whereNumber('id');
            Route::post('/{id}/caracteristicas/ordenar', 'ordenar')->whereNumber('id');
            Route::post('/{id}/caracteristicas/{carId}/guardar', 'editar')->whereNumber(['id', 'carId']);
            Route::post('/{id}/caracteristicas/{carId}/quitar', 'quitar')->whereNumber(['id', 'carId']);
        });
    });
});
