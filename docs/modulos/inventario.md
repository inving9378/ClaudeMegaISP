# Módulo Inventario

> `app/Modules/Addons/Inventario/` · slug `addon-inventario` · módulo **addon** (activo).

## 0. En simple
Es la bodega digital del ISP: lleva la cuenta de cuántos routers, ONUs, cables y demás materiales hay, en qué almacén están, quién los trae consigo, quién se los proveyó, cuánto se compró y cuánto falta por recibir o pagar.

## 1. Qué es
Módulo addon que controla el **inventario de equipos y materiales**: catálogo de ítems (con su tipo y modelo), existencias por almacén/zona/persona, movimientos de entrada-salida-traslado, proveedores y sus facturas/precios, una valuación general del inventario y, desde las fases de #2516, tablero, entregas con folio, conteos físicos, merma por técnico, reporte semanal y compras con saldos.

## 2. Para qué sirve
Le da al personal de bodega/administración un solo lugar para saber cuánto stock queda de cada equipo (ONUs, routers, splitters, cable, etc.), dónde está físicamente (almacén → zona) o quién lo trae asignado (técnico), registrar entradas cuando llega mercancía de un proveedor y salidas cuando se instala o se entrega a un técnico/cliente, y auditar el historial completo de movimientos. También sostiene la compra a proveedores (catálogo de precios, facturas, recepción) y da una vista de valuación del inventario (costo total en existencia).

## 3. Cómo funciona
_Revisado contra el código el 2026-12-29 (#3505). Lo marcado «ya no aplica» es lo que el código dejó de hacer._

- **Estructura interna.** ~~«Sin `Models/`/`Services/` propios»~~ **ya no aplica**: el módulo tiene `Controllers/` (por entidad: `InventoryItem`, `InventoryItemType`, `InventoryItemStock`, `InventoryMovement`, `InventoryStore`, `StoreZone`, `InventoryItemCustom`, `Supplier`, y por pantalla nueva: `Tablero`, `Merma`, `Conteo`, `Ficha`, `Proveedor`), `Services/` (≈23 servicios: `TableroInventarioService`, `ConteoFisicoService`, `MermaTecnicoService`, `EntregaMaterialService`, `EntregaColaboradorService`, `CambioDesgasteService`, `ReporteSemanalAlmacenService`, `StockMinimoService`, `CompraSaldoService`, `CatalogoPreciosService`, `FichaArticuloService`, `CostoUnitarioService`, etc.), `Models/` (`InventoryCount`, `InventoryCountLine`, `InventoryItemCaracteristica`) y `views/` Blade para cada pantalla nueva. Los modelos base siguen siendo los globales de `app/Models/` (`InventoryItem`, `InventoryItemStock`, `InventoryMovement`, `InventoryStore`, `Supplier`…), con `App\Services\InventoryService` como servicio central de stock.
- **Ítem vs. stock** (vigente): `InventoryItem` es el catálogo; `InventoryItemStock` es la existencia en un «poseedor» polimórfico (`modelable`): un `InventoryStore` (almacén) o un `User` (técnico/colaborador con equipo en custodia).
- **Movimientos** (vigente): `InventoryMovement` registra entradas, salidas y traslados con origen y destino polimórficos; `InventoryService::updateInventoryStock()` suma o resta y actualiza el conteo por zona. **Corregir un movimiento** (#2615, bandera `corregir_movimientos`, apagada por defecto): no edita ni borra; crea un movimiento contrario que dice cuál corrige y por qué, y ese es el que ajusta la existencia.
- **Alta de ítem** (vigente): `POST inventory_item/add` crea el ítem, un movimiento «Entrada» inicial (`is_initial`) y el stock inicial por zona. Con `ficha_articulo_completa` encendida «Agregar»/«Editar» abren la **ficha de artículo** en pantalla completa (`/inventory/articulo/*`: general, fotos, existencias, ingresos con adjunto, proveedores y, con `caracteristicas_articulo`, pares clave/valor); el modal queda de respaldo.
- **Catálogo en tarjetas** (`catalogo_tarjetas`): `/inventory/inventory_item_stock/catalogo` (+ ficha por id); la tabla queda como vista alterna.
- **Almacenes y zonas:** `InventoryStore` → `InventoryItemStoreZone`. Con `almacen_pasos_habilitado` el alta y edición van en tres pasos (`/inventory/almacenes/*`: identificación, responsable y acceso, zonas) y hay vista por zonas.
- **Acceso por almacén** (#2374/#2375): `ver_todos_con_permiso_de_pantalla` decide si el permiso de pantalla basta para ver todos los almacenes (si no: solo super-administrator, DESARROLLADOR o quien tenga `inventory_store_view_all`; el resto ve donde es responsable o miembro). `candado_por_nivel` (hoy **true** por defecto) exige el nivel de la persona en el almacén: operador entrega y recibe devoluciones, solo el responsable edita, borra y ajusta (403 si no). `candado_sin_nivel_conserva_acceso` (true) deja a quien aún no tiene nivel con el acceso que ya tenía. Miembros del almacén: `inventory_store/{id}/members`.
- **Ítems personalizados** (vigente): `inventory_item_custom_model` (lista, alta, tabla) e `inventory_item_custom/items/{id}`.
- **Multimedia** (vigente): `upload_media`, `get_media_by_item/{id}`, `delete_media/{id}` en `inventory_item_stock`. En la ficha de artículo las fotos **no se pueden quitar** (regla: conservar todas).
- **Proveedores** (`Controllers/Supplier/*`, vigente): proveedores, vendedores, precios por ítem, facturas de compra (alta, `receive`/`deny`) y **valuación** (`inventory-valuation`). Encima, con `proveedor_ficha_habilitado`: ficha con pestañas (Datos, Por recoger, Historial de compras, Catálogo y precios, Contactos), `proveedores/ingreso` (registrar ingreso con almacén, fecha y zona) y edición de datos, contactos y catálogo con vigencia (#2746; `catalogo_precios.dias_aviso`, `precio_vigente_en_compras`). `compras_seguimiento_habilitado` añade «pagado/recogido» por renglón (solo informativo, no toca caja ni facturación) y la ubicación del proveedor en el mapa.
- **Compras con saldos** (#2612, `compras_saldos_habilitado`, apagada): `/inventory/compras` con renglones, estado calculado, «Registrar recepción» (entra al almacén por el mismo camino que «Registrar ingreso»), «Registrar abono» y saldo por proveedor; los abonos son solo control, no tocan caja, facturación ni gastos.
- **Tablero** (`tablero_habilitado`, #2517): `/inventory/tablero` de solo lectura; ordena el menú lateral.
- **Entregas con folio y custodia** (`entregas_habilitado`, #2487): `/inventory/entregas` (crear, aceptar, diferencia, cancelar, comprobante). **Entrega a colaborador** (`entregas_colaborador.activo`, apagada, #2537): `/inventory/entregas_colaborador`; la entrega nace «pendiente de confirmar» con la existencia apartada y se libera si se rechaza o pasan `horas_vencimiento` (24); `intentos_codigo` (5) limita el código en almacén. **Mi inventario** (`mi_inventario`): el colaborador devuelve o pide cambio de lo que trae.
- **Cambio por desgaste** (#2542, `cambios_desgaste.activo`, true): `/inventory/cambios_desgaste`; requiere también `entregas_colaborador.activo`; la herramienta usada queda de baja como dañada, nada se borra.
- **Conteos físicos cíclicos** (#2485, `conteos.activo`, apagada): crear, capturar, cerrar, cancelar, aprobar, revertir; sugerencias (`top_pct` 20 % cada `dias_alta` 7 d, resto cada `dias_resto` 30 d, ventana 90 d). El ajuste nunca es automático.
- **Por reabastecer** (#2486, `alertas_minimo.activo`, apagada): sugerido = max(0, máximo − existencia + consumo semanal × `semanas_reposicion`); solo sugiere, no compra. Guardar niveles en `por_reabastecer/nivel`.
- **Merma por técnico** (`/inventory/merma_tecnico`), **plantillas de consumo** (`/inventory/consumo_plantilla`, #2495), **consumo automático** (`consumo_automatico`, tolerancia de metros 10 % y motivos de diferencia) y **holgura del drop** (`holgura_drop`: 10 % o mínimo 5 m; solo cálculo, no mueve existencias).
- **Costo unitario con historial** (#2492, `costos_habilitado`, apagada; permiso `inventario.ver_costos`): `/inventory/costos/*` (sin la bandera dan 404).
- **Reporte semanal** (#2376): pantalla `/inventory/reporte_semanal`; día, hora y activo se guardan en `settings`; el envío real por correo solo ocurre con `reporte_semanal_envio_real` (apagada; en dev solo vista previa).

### Comandos programados (`app/Console/Kernel.php`)
| Comando | Frecuencia | Qué hace |
|---|---|---|
| `inventario:alertas-minimo` | cada hora | Avisa en la campana de artículos bajo mínimo, una vez hasta reabastecer (requiere `alertas_minimo.activo`) |
| `inventario:entregas-vencer` | cada 15 min | Vence entregas a colaborador sin confirmar (libera lo apartado) y avisa préstamos vencidos (requiere `entregas_colaborador.activo`) |
| `inventario:reporte-semanal` | cada hora en punto | Envía a cada responsable lo entregado por operadores en sus almacenes; `--vista-previa` solo imprime, `--forzar` ignora día/hora/activo |

### Banderas (`config/inventario.php`, todas con variable `INVENTARIO_*` en `.env`)
Encendidas por defecto: `ver_todos_con_permiso_de_pantalla`, `candado_por_nivel`, `candado_sin_nivel_conserva_acceso`, `consumo_automatico.activo`, `entregas_habilitado`, `catalogo_tarjetas`, `tablero_habilitado`, `proveedor_ficha_habilitado`, `almacen_pasos_habilitado`, `ficha_articulo_completa`, `caracteristicas_articulo`, `cambios_desgaste.activo`.
Apagadas por defecto: `corregir_movimientos`, `reporte_semanal_envio_real`, `conteos.activo`, `alertas_minimo.activo`, `costos_habilitado`, `entregas_colaborador.activo`, `compras_seguimiento_habilitado`, `compras_saldos_habilitado`, `catalogo_precios.precio_vigente_en_compras`.
Numéricas: `holgura_drop.*`, `consumo_automatico.tolerancia_metros_pct`, `conteos.*`, `alertas_minimo.semanas_*`, `entregas_colaborador.horas_vencimiento`/`intentos_codigo`, `catalogo_precios.dias_aviso`. Una función apagada responde 404 en su ruta.

- **Rutas:** `routes.php` bajo `['web','auth','check_route_permission']`, prefijo `inventory/*` (el `web` se agrega a mano porque `loadRoutesFrom()` no lo aplica solo). Prefijos: `inventory_item`, `inventory_item_type`, `inventory_item_stock`, `inventory_movement`, `inventory_store`, `store_zone`, `inventory_item_custom(_model)`, `supplier`, `supplier-invoice`, `inventory-valuation`, `tablero`, `merma_tecnico`, `consumo_plantilla`, `conteos`, `por_reabastecer`, `costos`, `entregas`, `entregas_colaborador`, `mi_inventario`, `cambios_desgaste`, `reporte_semanal`, `proveedores`, `compras`, `almacenes`, `articulo`.
- **Frontend:** Vue en `resources/js/components/module/inventory/` más Blade propios en `Inventario/views/`. También se reutilizan componentes fuera del módulo (`module/sellers/inventory_items/`, `module/client/document/inventory_items/`).

## 4. Qué EXPONE / qué CONSUME

**Expone**
- **Pantallas (GET):** `inventory_item`, `inventory_item_type`, `inventory_item_stock` (+ `/catalogo`), `inventory_movement` (+ `/ver/{id}`), `inventory_store` (+ `my-store/{id}`, `get-all`, `get-by-id/{id}`, `scope-status`, `{id}/mi-nivel`), `store_zone`, `inventory_item_custom_model`, `supplier`, `supplier-invoice`, `inventory-valuation`, `tablero`, `merma_tecnico`, `conteos`, `por_reabastecer`, `entregas`, `entregas_colaborador`, `cambios_desgaste`, `consumo_plantilla`, `reporte_semanal`, `compras`, `proveedores/ficha/{id}`, `proveedores/ingreso`, `almacenes/nuevo`, `articulo/{id}`.
- **Acciones sobre ítems:** `add`, `add-custom`, `update/{id}`, `destroy/{id}`, `add_movement`, `table`. ~~`assign_to_user/{id}` y `change_store/{id}`~~ **ya no aplica en el servidor**: no existen en `routes.php` (el frontend `comun_variables.js` aún las nombra; asignar y mover hoy van por movimientos, entregas y `change_stock`).
- **Acciones de stock:** `change_stock`, `get_items_by_user|store|client/{id}`, `accept_item_by_movement/{id}` / `reject_item_by_movement/{id}` y media.
- **Permisos:** los 29 de `module.json` (`inventory_view_inventory` más 4 por entidad —view/add/edit/delete— de ítem, tipo, stock, movimiento, almacén, modelo personalizado y zona: 1 + 7×4 = 29; verificado con el JSON el 2026-12-30, #3755). El mapa URL → permiso está en `config/route_permission.php`. Las pantallas nuevas (tablero, merma, conteos, por reabastecer, entregas, reporte semanal, plantillas de consumo) cuelgan de permisos ya existentes —ver: `inventory_movement_view_inventory_movement`, escribir: edición de ítem/movimiento/almacén—; `inventario.ver_costos` protege costos y valor de merma; `inventory_store_view_all` solo aplica si se apaga `ver_todos_con_permiso_de_pantalla`. Las rutas «mías» (`entregas_colaborador/mias`, `cambios_desgaste/mias`, aceptar/rechazar) están abiertas al colaborador por su propia cuenta.
- **Menú «Inventario»** (`module.json`): Ítems, Tipos, Stock, Movimientos, Almacenes, Merma por técnico, Entregas y custodia, Reporte semanal, Conteos físicos, Por reabastecer, Plantillas de consumo; con `tablero_habilitado` el menú se reordena (Tablero, Almacenes, Artículos, Movimientos, Entregas y custodia, Proveedores, Por reabastecer, Valuación). Tarjeta de administración «Inventario» y secciones de ayuda `inventario_items|stock|movimientos|almacenes|general`.
- **Datos de stock por poseedor** (`inventory_item_stocks`, polimórfico `modelable`): contrato que otros módulos leen directo por Eloquent/SQL.

**Consume**
- **Usuarios** (`App\Models\User`): poseedor de stock, responsables, miembros de almacén, confirmación de entregas.
- **Clientes**: el frontend de la ficha del cliente muestra y mueve equipo asignado (`get_items_by_client`).
- **Vendedores**: vista de equipo asignado, mismo mecanismo de stock.
- **Talento**: lee `inventory_item_stocks` de colaboradores («Mi material» del Portal de Colaborador, `TalentoCustodiaController`); `SettlementService` devuelve material al almacén con el mismo mecanismo y `talento_loans_and_settlements` referencia `inventory_item_stocks.id` como `stock_id`. Los costos de instalación (`costos/instalacion/{tareaId}`) se calculan sobre las tareas.
- **Notificaciones** (campana y correo): alertas de mínimo, entregas por vencer y reporte semanal.
- **Compras**: `Supplier`/`SupplierInvoice` y los precios vigentes alimentan la valuación y el costo; `settings` guarda día/hora del reporte semanal.
- **Sin integración externa propia** (WhatsApp/IA/Mapas): solo rutas internas y lectura directa de tabla. La ubicación del proveedor usa el mapa compartido, sin clave propia.

## 5. Flujos

1. **Alta de artículo.** Ítems → «Agregar» (ficha de artículo si `ficha_articulo_completa`; si no, el modal) → `POST inventory_item/add` crea el ítem, un movimiento «Entrada» inicial (`is_initial`) y el stock inicial por zona → fotos y características se agregan en la misma ficha.
2. **Ingreso por proveedor.** Proveedor → ficha → `proveedores/ingreso` (almacén, fecha, zona, adjunto) → entra al almacén por `InventoryService::updateInventoryStock()` y deja movimiento de entrada. Con `compras_saldos_habilitado`, «Registrar recepción» usa el mismo camino y «Registrar abono» solo controla saldo.
3. **Entrega.** `/inventory/entregas` (o `entregas_colaborador` si está activa): se crea con folio, la existencia queda apartada, el colaborador acepta o rechaza (rechazo o vencimiento liberan lo apartado); aceptada, el material pasa a su custodia («Mi inventario»).
4. **Conteo.** `/inventory/conteos`: crear (con sugerencias), capturar, cerrar, aprobar o cancelar; el ajuste nunca es automático y se puede revertir.
5. **Corrección.** Un movimiento mal capturado no se edita ni borra: «Corregir» (`corregir_movimientos`) crea el movimiento contrario con el motivo y ese ajusta la existencia.

## 6. Pruebas por función

Todas en `tests/Feature/Inventario/`; correr siempre por nombre de archivo contra `megaisp_test`, nunca el directorio.

| Función | Pruebas |
|---|---|
| Alta y catálogo de artículos | `CatalogoArticulosTest.php`, `CatalogoArticulosHttpTest.php`, `CatalogoArticulosConsultasTest.php`, `FichaArticuloTest.php`, `CaracteristicasArticuloTest.php`, `CaracteristicasConsultasTest.php`, `TiposArticuloConsultasTest.php` |
| Ingreso por proveedor y compras | `FacturaNotaIngresoTest.php`, `ProveedorIngresoAdjuntoTest.php`, `ProveedorFichaTest.php`, `ProveedorFichaEditableTest.php`, `ProveedorComprasSeguimientoTest.php`, `ComprasSaldoProveedorTest.php`, `ComprasConsultasTest.php`, `ProveedoresComprasEntregasConsultasTest.php` |
| Entregas y custodia | `EntregaMaterialTest.php`, `EntregaColaboradorTest.php`, `EntregaDisponibleTest.php`, `EntregaPersonalTest.php`, `EntregasColaboradorConsultasTest.php`, `MiInventarioTest.php`, `MiInventarioConsultasTest.php`, `CambioDesgasteTest.php`, `CambioDesgasteConsultasTest.php` |
| Conteos | `ConteoFisicoTest.php`, `ConteosConsultasTest.php`, `ConteoConstanteAlmacenesFichaTest.php` |
| Corrección de movimientos | `CorreccionMovimientoTest.php`, `ColumnasListaMovimientosTest.php` |
| Almacenes y acceso | `AlmacenPasosTest.php`, `AccesoAlmacenTest.php`, `EditarAlmacenPermisoRutaTest.php`, `NivelesAlmacenTest.php` |
| Reabastecer y niveles | `StockMinimoCalculoTest.php`, `PorReabastecerConsultasTest.php`, `PorRecogerConsultasTest.php` |
| Merma, consumo y costos | `MermaTecnicoTest.php`, `MermaTecnicoConsultasTest.php`, `ConsumoPlantillaPantallaTest.php`, `ConsumoPlantillaConsultasTest.php`, `CostoUnitarioTest.php`, `CostosConsultasTest.php`, `CostoMaterialInstalacionTest.php`, `ValorInventarioTest.php` |
| Tablero y reporte semanal | `TableroInventarioTest.php`, `TableroConsultasConstantesTest.php`, `ReporteSemanalAlmacenTest.php`, `ReporteSemanalConsultasTest.php` |
| Contrato, humo y consultas | `ContratoInventarioTest.php`, `HumoRutasInventarioTest.php`, `TablasInventarioConsultasTest.php`, `TablasInventarioEndpointConsultasTest.php` |

---
_Doc viva. Revisada contra el código el 2026-12-29 (#3505); aditiva, sin secretos ni datos de clientes._
