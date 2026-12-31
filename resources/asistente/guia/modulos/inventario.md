<!-- Generada por `php artisan asistente:aprender inventario` desde docs/modulos/inventario.md, el menú y las pantallas de alta · huella 9993838010d650e98600d861ce3c90e1917b2192 · 2026-12-30. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Inventario
**En pocas palabras:** Es la bodega digital de Meganet: lleva la cuenta de routers, ONUs, cable y demás materiales, dónde están, quién los trae y lo que se compra a proveedores.

## Para qué sirve
- Saber cuánto queda de cada equipo o material, en qué almacén y zona está, o qué técnico lo trae asignado.
- Registrar entradas (llega mercancía), salidas (instalación o entrega a técnico o cliente) y traslados, con historial completo.
- Llevar proveedores, compras y la valuación (costo total de lo que hay en existencia).
- Controlar entregas con folio y custodia, y la merma por técnico.

## Pantallas
- [Inventario › Tablero](/inventory/tablero) — vista de solo lectura del estado del inventario.
- [Inventario › Almacenes](/inventory/inventory_store) — almacenes y sus zonas.
- [Inventario › Artículos › Listar](/inventory/inventory_item_stock) — artículos y sus existencias.
- [Inventario › Artículos › Tipos de artículo](/inventory/inventory_item_type) — categorías para clasificar los artículos.
- [Inventario › Artículos › Artículos custom](/inventory/inventory_item_custom_model) — artículos personalizados.
- [Inventario › Movimientos › Listar](/inventory/inventory_movement) — historial de entradas, salidas y traslados.
- [Inventario › Movimientos › Merma por técnico](/inventory/merma_tecnico) — merma de material por técnico.
- [Inventario › Movimientos › Reporte semanal](/inventory/reporte_semanal) — reporte semanal de lo entregado en los almacenes.
- [Inventario › Movimientos › Plantillas de consumo](/inventory/consumo_plantilla) — plantillas de consumo de material.
- [Inventario › Entregas y custodia](/inventory/entregas) — entregas de material con folio.
- [Inventario › Proveedores › Listar](/inventory/supplier) — lista de proveedores.
- [Inventario › Proveedores › Crear](/inventory/supplier/create) — alta de un proveedor.
- [Inventario › Proveedores › Compras (facturas)](/inventory/supplier-invoice) — facturas de compra a proveedores.
- [Inventario › Proveedores › Nueva compra](/inventory/supplier-invoice/create) — registrar una compra.
- [Inventario › Valuación](/inventory/inventory-valuation) — costo total del inventario en existencia.

## Cómo se hace
### Dar de alta un artículo
Se hace en [Artículos › Listar](/inventory/inventory_item_stock).

### Registrar una entrada, salida o traslado
Se hace en [Movimientos › Listar](/inventory/inventory_movement).

### Dar de alta un proveedor
Se hace en [Proveedores › Crear](/inventory/supplier/create).

### Registrar una compra a proveedor
Se hace en [Nueva compra](/inventory/supplier-invoice/create).

### Crear un almacén o una zona
Se hace en [Almacenes](/inventory/inventory_store).

## Qué datos pide
### Alta de proveedor ([Inventario › Proveedores › Crear](/inventory/supplier/create))
- La pantalla no marca qué es obligatorio.
- **Campos:** Nombre, RFC, Teléfono, Email, Dirección, Estado

### Nueva compra ([Inventario › Proveedores › Nueva compra](/inventory/supplier-invoice/create))
- La pantalla no marca qué es obligatorio y no tiene campos listados.

### Alta de artículo (se hace dentro de otra pantalla)
- La pantalla no marca qué es obligatorio.
- **Campos:** Store zone, Nombre del Artículo, Descripción del Artículo, Tipo de Artículo, Cantidad Inicial, Almacén, Activar Numero de Serie, Estado del Articulo, Numero de Serie, Imagen
- **Se llenan solos:** Unidad (ya viene puesto: Pieza), Límite Alto (ya viene puesto: 2), Límite Medio (ya viene puesto: 1)

### Alta de tipo de artículo (se hace dentro de otra pantalla)
- La pantalla no marca qué es obligatorio.
- **Campos:** Tipo de Artículo, Descripción, Tipo, Categoría

### Alta de almacén (se hace dentro de otra pantalla)
- La pantalla no marca qué es obligatorio.
- **Campos:** Nombre, Descripción, Responsable de Almacén

### Alta de zona de almacén (se hace dentro de otra pantalla)
- La pantalla no marca qué es obligatorio.
- **Campos:** Nombre, Almacén, Descripción

### Alta de artículo custom (se hace dentro de otra pantalla)
- La pantalla no marca qué es obligatorio.
- **Campos:** Nombre, Tipo de Articulo

## Quién lo usa
Bodega y administración llevan el control diario. Los técnicos y colaboradores aparecen como quienes reciben, traen o devuelven material, y los responsables de cada almacén reciben el reporte semanal.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla. También puede consultar existencias y datos del inventario, y generar un Excel con el resultado.
