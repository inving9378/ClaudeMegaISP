# Auditoría de completitud — Inventario (parte de #3609, item #3650)

Fecha: 2026-12-29. Solo lectura del código; no se cambió nada de la app.

## 1. Inventario
- **Código:** `app/Modules/Addons/Inventario/` (13 carpetas de controladores, 23 servicios, 3 modelos propios, 8 migraciones, 19 vistas Blade). Vue en `resources/js/components/module/inventory/` (ítem, tipo, stock, movimiento, almacén, zona, proveedor, factura, valuación, ficha de artículo).
- **Pantallas (GET con vista):** ítems, tipos, stock (+ catálogo y ficha), movimientos (+ `ver/{id}`), almacenes (+ pasos, zonas), modelos custom, proveedores (+ ficha, ingreso), facturas de proveedor, valuación, tablero, merma por técnico, entregas, entregas a colaborador, cambios por desgaste, reporte semanal, conteos, por reabastecer, plantillas de consumo, costos, compras.
- **Permisos:** 29 en `module.json` (`inventory_*` y `store_zone_*`) más `inventory_movement_view_*` para las pantallas nuevas, `inventario.ver_costos` y `inventario.corregir_movimientos`; mapa en `config/route_permission.php`.
- **Pruebas:** 53 archivos en `tests/Feature/Inventario/` + `PermisosMostradorInventarioTest.php`; JS: `adjuntoIngreso`, `catalogoArticulosError`, `fichaArticulo` (`tests/js/`).
- **Docs:** `docs/modulos/inventario.md` (vigente, revisada el 29-dic por #3505).
- **Hoja de Ruta existente:** ~155 items de Inventario (#2516–#3542), casi todos completados: tablero, ficha, almacenes en pasos, entregas, conteos, reabastecer, costos, compras con saldos, proveedores, niveles por almacén, corrección de movimientos, pruebas de consultas constantes, humo de rutas, contrato SmartOLT.

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Catálogo de ítems y tipos | hecha |
| 2 | Existencias por almacén/zona/persona | hecha |
| 3 | Movimientos con origen/destino y corrección con historial | hecha |
| 4 | Almacenes, zonas, miembros y niveles de acceso | hecha |
| 5 | Entregas con folio, comprobante y aceptación | hecha |
| 6 | Entrega a colaborador con código y vencimiento | hecha |
| 7 | Conteos físicos cíclicos | hecha |
| 8 | Por reabastecer y alertas de mínimo | hecha |
| 9 | Proveedores, facturas, precios, ficha y compras con saldos | hecha |
| 10 | Costo unitario, valuación y costo de instalación | hecha |
| 11 | Merma por técnico y plantillas de consumo | hecha |
| 12 | Reporte semanal por responsable | hecha |
| 13 | Tablero general | hecha |
| 14 | Exportar a Excel/CSV | parcial: solo merma (`routes.php:99`) y por reabastecer (`:127`); stock, movimientos y valuación no |
| 15 | Modelos custom: editar y borrar | parcial: permisos y mapa existen (`route_permission.php:1389-1395`), pero `routes.php:219-223` solo tiene index/add/table; `destroy` del controlador (l.26) sin ruta |
| 16 | Números de serie | parcial: el alta separa por comas (`InventoryItemController.php:93-100`) sin validar duplicados ni búsqueda por serie |
| 17 | Pruebas de CRUD de tipos, zonas, modelos custom y proveedores/vendedores/precios | parcial: solo pruebas de consultas y humo |
| 18 | Pruebas de ítem (alta/edición/baja/alta custom) | parcial: sin prueba directa de `InventoryItemController` |
| 19 | Pruebas JS de las pantallas de Inventario | parcial: 3 archivos para ~15 componentes |
| 20 | Pruebas de facturas de proveedor (`receive`/`deny`) | parcial: solo `FacturaNotaIngresoTest` |
| 21 | Traspaso entre almacenes como acción propia | falta (se hace con movimiento manual) |
| 22 | Etiquetas imprimibles con código/QR por artículo | falta |
| 23 | Devolución a proveedor | falta |
| 24 | Baja de material dañado con motivo y reporte | parcial: `condition` existe en stock, sin pantalla de dañados |
| 25 | Historial de movimientos por artículo en la ficha | parcial |
| 26 | Documentación de entregas, conteos y compras con ejemplos | parcial |
| 27 | Guía para JARVIS (`asistente:aprender inventario`) | falta regenerar tras #3505 |

**Avance real: 13 hechas + 11 parciales×0.5 + 3 faltan×0 = 18.5 de 27 ≈ 69 %.**

## 3. Items nuevos
ITEM | Inventario · Exportar a CSV el stock y los movimientos | A | Agregar `GET /inventory/inventory_item_stock/exportar` y `GET /inventory/inventory_movement/exportar` en `app/Modules/Addons/Inventario/routes.php` (junto a l.67-90), con el mismo patrón y filtros que `MermaTecnicoController::exportar` (l.99) y bajo los permisos `view` ya existentes (mapear las URLs en `config/route_permission.php`, sin permisos nuevos). Terminado = `tests/Feature/Inventario/ExportarStockMovimientosTest.php` en verde (cabecera, filas, filtro por almacén, usuario sin permiso 403). Decisión recomendada: CSV con punto y coma y UTF-8 con BOM, máximo 5,000 filas.
ITEM | Inventario · Completar editar y borrar modelos personalizados | B | `config/route_permission.php:1389-1395` ya mapea `inventory_item_custom_model/editar/{id}`, `update/{id}` y `destroy/{id}` y `InventoryItemCustomModelController::destroy` (l.26) existe, pero `routes.php:219-223` no registra esas rutas. Registrar `update/{id}` y `destroy/{id}` (borrado lógico, rechazado si algún ítem usa el modelo) y exponerlos en `resources/js/components/module/inventory/inventory_item_custom_model`. Terminado = `tests/Feature/Inventario/ModeloCustomCrudTest.php` en verde. Decisión recomendada: bloquear el borrado con mensaje claro cuando hay ítems ligados.
ITEM | Inventario · Pruebas del CRUD de tipos de artículo | A | Crear `tests/Feature/Inventario/TipoArticuloCrudTest.php` sobre `InventoryItemTypeController` (alta, edición, baja, `table`, rutas `routes.php:59-63`) con datos inventados y base de pruebas. Terminado = ese archivo en verde. Decisión recomendada: probar también que borrar un tipo con artículos devuelve error y no deja huérfanos.
ITEM | Inventario · Pruebas del CRUD de zonas de almacén | A | Crear `tests/Feature/Inventario/ZonaAlmacenCrudTest.php` sobre `StoreZoneController` (199 líneas: `store`, `update`, `destroy`, `search`, `showZonesByStore`, `updateZone`; rutas `routes.php:207-216`). `updateZone` ya tiene candado por nivel (#3420): una prueba lo fija. Terminado = archivo en verde. Decisión recomendada: sin tocar el controlador salvo que la prueba revele un fallo real.
ITEM | Inventario · Pruebas de proveedores, vendedores y precios por ítem | A | Crear `tests/Feature/Inventario/ProveedorCrudTest.php` sobre `SupplierController`, `SupplierVendorController` y `SupplierProductPriceController` (`routes.php:232-257`): alta, edición, baja, `getPriceForItem`. Terminado = archivo en verde. Decisión recomendada: precios y nombres inventados.
ITEM | Inventario · Pruebas de alta, edición y baja de ítem | A | Crear `tests/Feature/Inventario/ItemCrudTest.php` sobre `InventoryItemController` (442 líneas; `store` l.~85-130, `storeCustom`, `update`, `destroy`, `addMovement`; rutas `routes.php:49-55`): el alta crea movimiento inicial `is_initial` y stock por zona; la baja respeta borrado lógico. Terminado = archivo en verde. Decisión recomendada: incluir caso de varios seriales separados por coma.
ITEM | Inventario · Pruebas de recibir y rechazar facturas de proveedor | A | Crear `tests/Feature/Inventario/FacturaProveedorRecibirTest.php` sobre `SupplierInvoiceController::receive` y `deny` (`routes.php:266-272`): recibir suma existencias al almacén/zona elegidos y deja movimiento; rechazar no mueve stock; doble recepción rechazada. Terminado = archivo en verde.
ITEM | Inventario · Validar números de serie duplicados al dar de alta | B | En `InventoryItemController::store` (l.93-100) el alta parte `serial_number` por comas y crea un ítem por serie sin revisar repetidos ni vacíos. Validar en el `FormRequest` del alta: series sin espacios sobrantes, sin duplicados en la lista y que no existan ya en `inventory_items` del mismo tipo; mensaje claro por serie repetida. Terminado = `tests/Feature/Inventario/SerialDuplicadoTest.php` en verde. Decisión recomendada: rechazar toda la alta si una serie choca (nada parcial); no cambia datos existentes.
ITEM | Inventario · Buscar artículos por número de serie | A | Agregar la serie al filtro de búsqueda del listado de `InventoryItemStockController::table` (y del catálogo `catalogo`) usando el mismo `LIKE` que ya usa el nombre, sin índice nuevo salvo que la medición lo pida. Terminado = `tests/Feature/Inventario/BuscarPorSerieTest.php` en verde (encuentra por serie exacta y parcial, no filtra por almacén ajeno). Decisión recomendada: coincidencia parcial con mínimo 3 caracteres.
ITEM | Inventario · Traspaso entre almacenes como acción propia | B | Hoy un traspaso se arma con un movimiento manual (`InventoryMovementController`, `addMovement` en `InventoryItemController`). Agregar `POST /inventory/inventory_item_stock/traspaso` (almacén origen → destino, zona destino, cantidad) que cree el par de movimientos con el mismo servicio `InventoryService::updateInventoryStock()` respetando los niveles de acceso por almacén (#3372). Terminado = `tests/Feature/Inventario/TraspasoAlmacenTest.php` en verde (descuenta origen, suma destino, rechaza más que la existencia, operador solo desde sus almacenes). Decisión recomendada: sin aceptación del destino (entra directo); la versión con aceptación queda como mejora aparte.
ITEM | Inventario · Pantalla y reporte de material dañado | B | `inventory_item_stocks.condition` ya marca lo dañado (por ejemplo desde `CambioDesgasteService`) pero no hay pantalla que lo liste. Agregar `GET /inventory/danados` y `/inventory/danados/datos` de solo lectura (artículo, cantidad, almacén, origen, fecha) bajo `inventory_movement_view_inventory_movement`, y la entrada en `module.json` → `menu[]`. Terminado = `tests/Feature/Inventario/MaterialDanadoTest.php` en verde. Decisión recomendada: solo lectura, sin acción de baja definitiva (esa es decisión de negocio).
ITEM | Inventario · Historial de movimientos del artículo en su ficha | A | En la ficha (`FichaArticuloController`/`FichaArticuloService`) agregar la pestaña «Movimientos» de solo lectura con los últimos 50 movimientos del artículo (tipo, cantidad, origen, destino, fecha, quién), reutilizando `MovimientoPresentacion`. Terminado = `tests/Feature/Inventario/FichaMovimientosTest.php` en verde y consultas constantes (misma técnica que `ConteoConstanteAlmacenesFichaTest`). Decisión recomendada: sin paginación, tope de 50.
ITEM | Inventario · Pruebas JS de listados y formularios principales | A | Agregar `tests/js/inventarioListados.test.mjs` con el mismo estilo de `tests/js/fichaArticulo.test.mjs`: lógica pura de `inventory_item_stock` (filtros y etiquetas de estado de existencia), `inventory_movement` (etiquetas Desde/Hacia) y `supplier_invoice` (totales de renglones). Terminado = el archivo corre en verde con el runner de `tests/js`. Decisión recomendada: solo funciones puras extraídas sin cambiar comportamiento.
ITEM | Inventario · Ampliar la documentación con flujos y pruebas | A | Ampliar `docs/modulos/inventario.md` con una sección «Flujos» (alta de artículo, ingreso por proveedor, entrega, conteo, corrección) y una tabla «Pruebas por función» que apunte a los archivos de `tests/Feature/Inventario/` y a las pruebas nuevas de estos items; corregir la cifra de permisos. Terminado = documento commiteado sin referencias rotas (`git grep` de cada ruta citada).
ITEM | Inventario · Regenerar la guía de JARVIS del módulo | A | Correr `php artisan asistente:aprender inventario` tras la doc de #3505 y commitear solo `resources/asistente/guia/modulos/inventario.md` y el índice `_temas.md` si cambian (nunca editar el .md a mano). Terminado = guía commiteada y `php artisan asistente:evaluar --tema=inventario` sin regresiones, si existen casos. Decisión recomendada: si el comando necesita llave de IA que no esté en dev, dejar la nota y no inventar contenido.

## 4. Decisiones para Irving
Ninguna que bloquee: ninguno de los items toca dinero, llaves, permisos nuevos ni producción. Para el registro, estas son de producto y se resuelven con la opción recomendada salvo que Irving diga otra cosa:
1. **Traspaso con aceptación del destino.** Recomendada: entrada directa (sin aceptación) en esta fase.
2. **Baja definitiva del material dañado** (quién la autoriza). Recomendada: solo listar, sin baja.
3. **Etiquetas con QR/código de barras y devolución a proveedor** (funciones 22 y 23): requieren decidir formato de etiqueta y flujo de dinero con el proveedor; recomendada: no construir hasta que Irving las pida.
