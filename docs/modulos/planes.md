# Módulo Planes

> Catálogo de planes/servicios contratables del ISP. `app/Modules/Addons/Planes/` · slug `addon-planes` · addon activo.

## 0. En simple
Es el catálogo donde se dan de alta los planes que Meganet vende: Internet, teléfono (VoIP), servicios a la medida y paquetes combinados; de ahí se elige lo que se contrata a cada cliente.

## 1. Qué es
Módulo que administra el catálogo de planes/servicios contratables del ISP: **Internet** (velocidad/precio), **VoIP** (telefonía), **Custom** (servicios a medida) y **Paquetes/Bundles** (combos de varios planes con precio especial). Además incluye un catálogo aparte de **Servicios Contratables** (add-ons de otros módulos, ej. Flotas/MegaFamilia) que se activan/suspenden por cliente con precio escalonado por rango de uso.

## 2. Para qué sirve
Le sirve al equipo comercial/administrativo para definir la oferta de productos del ISP (qué planes existen, a qué precio, con qué velocidad o minutos) y, al momento de contratar/editar el servicio de un cliente, elegir de este catálogo en vez de capturar datos sueltos. El sub-catálogo de "Servicios contratables" resuelve un caso distinto: add-ons opcionales (ej. control parental MegaFamilia, gestión de flotilla) que un cliente activa/suspende, con precio que escala según cuántas unidades use (vehículos, dispositivos, etc.), incluyendo meses de prueba gratuita.

## 3. Cómo funciona
- **Los 4 catálogos "clásicos"** (Internet/VoIP/Custom/Paquetes) son CRUDs paralelos, cada uno con su controller y modelo, siguiendo el patrón estándar de módulo (helper de datatable + `ValidationImportModuleTrait` + `PromotionService` para promociones + soporte de importación desde dump):
  - `InternetController` → modelo `App\Models\Internet` (tabla `internets`). Trunca el precio a 2 decimales sin redondear; permite relaciones múltiples (partners, tipos de facturación) y promociones.
  - `VozController` → modelo `App\Models\Voise` (planes VoIP).
  - `CustomController` → modelo `App\Models\Custom` (servicios a medida, ej. enlaces dedicados).
  - `BundleController` → modelo `App\Models\Bundle` (paquetes que combinan Internet + VoIP con precio único).
  - Los 4 comparten el mismo patrón de acciones (`index/create/store/edit/update/destroy/table` + import) y viven bajo `/internet`, `/voz`, `/custom`, `/paquetes` respectivamente.
- **Catálogo de Servicios Contratables** (`ContratableCatalogController`, prefijo `/planes/contratables`) es un sub-sistema aparte, más nuevo:
  - Modelos `App\Models\Contratable\ContratableService` (tabla `contratable_services`) y `ContratablePackage` (tabla `contratable_packages`, precio por rango de unidades — ej. 1-5 vehículos a un precio, 6+ a otro).
  - El **módulo contratable** se elige de una lista FIJA en código (`ContratableCatalogController::MODULOS`: hoy `flotas` y `megafamilia`), nunca texto libre; la **métrica** (vehículos/dispositivos) se deriva automáticamente del módulo elegido.
  - Reglas duras de validación de rangos: sin solape entre paquetes, máximo un paquete con `rango_max` abierto (NULL) y debe ser el de mayor rango.
  - `ClientContratableController` (prefijo `/cliente/contratables`) es la pestaña **"Servicios contratados"** de la ficha del cliente: para cada servicio activo del catálogo, calcula el conteo real de unidades del cliente (vehículos vía `FleetVehicle::forClient()`, dispositivos vía `ParentalDevice::forClient()`), resuelve el paquete/precio que le corresponde por rango y expone activar/suspender/reactivar vía `ContratableSubscriptionService` (modelo `ClientContratableSubscription`, tabla `client_contratable_subscriptions`) + detección de prueba gratuita vía `ContratableTrialService`. **No factura** — eso corresponde a un motor de facturación aparte (F2), hoy gateado/pendiente.
- **Nota de código muerto detectado (no tocado, fuera del alcance de esta doc):** la migración `app/Modules/Addons/Planes/migrations/2026_06_01_000001_create_contractable_services_table.php` crea una tabla `contractable_services` (con "c", overlay de manifiestos de módulo pensado para un `ServiceCatalogService` que nunca se implementó) que **no tiene modelo, servicio ni consumidor** en el código actual — es distinta de `contratable_services` (sin "c", la que sí se usa arriba). Parece deuda de un diseño abandonado.

## 4. Qué EXPONE / qué CONSUME
**Expone**
- **Rutas web** (middleware `web`+`auth`+`check_route_permission`, sin prefijo de módulo — legacy):
  - `/internet/*`, `/voz/*`, `/custom/*`, `/paquetes/*` — CRUD completo (index, crear, editar, add, update, destroy, table) de cada catálogo.
  - `/planes/contratables/*` — CRUD del catálogo de servicios contratables (index, data, modulos, form, show, add, update, destroy).
  - `/cliente/contratables/{clientId}/*` — data/activar/suspender/reactivar para la pestaña de la ficha del cliente.
- **21 permisos**: `plan_view/add/edit/delete/export_{internet,voz,custom,package}` (20) + `contratables.manage`.
- **`client_tab`** declarado en `module.json`: componente Vue `ContratablesClientTab`, se integra en la ficha del cliente vía la infraestructura genérica de pestañas extensibles (gate `contratables.manage`).
- **`service_type`** declarado en `module.json` (capacidades del tipo "internet": configurable en precio, soporta promociones, combinable en bundle) — metadato consumido por el catálogo/documentación, no por lógica de negocio activa (el `ServiceCatalogService` que lo fusionaría no existe).

**Consume**
- **Módulo Flotas** — `FleetVehicle::forClient()` para contar vehículos del cliente (métrica `vehiculos` del catálogo contratable).
- **Módulo MegaFamilia** — `ParentalDevice::forClient()` para contar dispositivos del cliente (métrica `dispositivos`).
- **`PromotionService`** (servicio compartido) — crea/actualiza promociones al guardar planes de Internet.
- **`ImportdDBService`** — importación de filas de planes desde un dump/BD anterior (import legacy, no SmartImport).
- **Ficha del cliente** — las relaciones `client_internet_services`/`client_custom_services`/`client_bundle_services` en `App\Models\Internet` ligan estos planes al servicio contratado de un cliente real (fuera de este módulo).

## 5. Campos de cada catálogo
Columnas reales de las tablas (verificadas contra la base de dev el 2026-12-30). Los modelos usan `$guarded = []`; qué campos pide cada formulario lo define la base (`table_filed_modules`), no el controller.

- **Internet** (`internets`): `title`, `service_name`, `update_description`, `price`, **`a_la_venta`**, `update_service`, `tax_include`, `tax`, `download_speed`/`upload_speed` (**en kbps**), `guaranteed_speed_limit`, `priority`, `aggregation`, `burst`/`burt_umbral`/`burt_time`, `rates_to_change`, `prepaid_period`, `transaction_category`, `amount_days`, `available_when_register_by_social_network`, `cost_activation`, `cost_instalation` (+ `cost_instalation_enable`), y los campos de promoción (`promotion_enable`, `init_date_discount`, `end_date_discount`, `discount_value_fixed`, `discount_value`, `discount_period`). Relaciones múltiples: `partners`, `types_of_billing`.
- **VoIP** (`voises`): lo común (título, precio, impuestos, `prepaid_period`, `amount_days`, costos de activación/instalación, promoción) más `type`, `partners`, `bandwidth`, `priority`, `available_in_self_registration` y tres categorías de transacción (`transaction_category_for_calls`/`_messages`/`_data`).
- **Custom** (`customs`): lo común más `partners`, `bandwidth`, `available_in_self_registration` y las casillas que deciden qué datos se piden al contratarlo (`cost_activation_enable`, `bandwidth_enable`, `password_enable`, `user_enable`, `serial_number_enable`, `router_id_enable`, `mac_enable`).
- **Paquetes** (`bundles`): `title`, `service_description`, `price`, impuestos, `transaction_category`, `amount_days`, `activation_fee`, `get_activation_fee_when`, `emit_invoice`, `contract_duration`, `automatic_renewal`, `auto_reactivate`, `cancellation_fee`, `prior_cancellation_fee`, promoción. Relaciones: `partners`, `types_of_billing`; planes incluidos con cantidad (`planes_internet`, `planes_voz`, `planes_custom`) e izquierda/derecha de bundle (`BundleLeft`/`BundleRight`).
- **Servicios contratables**: ver §3 (`contratable_services` + `contratable_packages` por rango).

## 6. Flujo de contratación
1. El equipo da de alta el plan en su catálogo (`/internet`, `/voz`, `/custom`, `/paquetes`). Al guardar Internet, el precio se **trunca** a 2 decimales y `PromotionService` crea o actualiza la promoción si está encendida.
2. En la ficha del cliente se elige un plan del catálogo; queda en `client_internet_services` / `client_custom_services` / `client_bundle_services` (fuera de este módulo).
3. Los servicios contratables (Flotas, MegaFamilia) se activan desde la pestaña «Servicios contratados» (`/cliente/contratables/{clientId}/*`); el precio sale del paquete que cubre el conteo real de unidades. No facturan por sí solos.
4. **Borrar un plan de Internet** (`InternetController::destroy`) también borra los `ClientInternetService` ligados, es decir, quita el servicio a los clientes que lo tenían; Voz, Custom y Paquetes solo borran el plan. No hay aviso de «plan en uso».

## 7. Interruptor «A la venta» (#2363)
- Solo existe en **Internet**: columna `internets.a_la_venta` (migración `2026_12_10_100000_planes_internet_a_la_venta.php`, aditiva). Un plan nuevo nace encendido; al crearse la columna se encendieron los de precio mayor a $0 salvo los que dicen EMPLEADO, y la migración repetida no pisa lo ajustado a mano.
- Regla única en `Services/CatalogoPlanesInternet::soloALaVenta`: se vende si `price > 0` **y** `a_la_venta = true` (si la columna aún no existe, basta el precio).
- Consumidores: `GET /internet/catalogo` (permiso `plan_view_internet`; planes a la venta con precio, IVA, Mbps y clientes, y los demás aparte), JARVIS (`LectorPlanes`) y los bots de WhatsApp de Soporte y Ventas.
- No afecta a quién puede contratarlo desde la ficha ni a los clientes que ya lo tienen: solo a lo que se **ofrece**.

## 8. Pruebas existentes
- `tests/Feature/Planes/PlanesALaVentaTest.php` (7 casos): migración inicial (precio y EMPLEADO), casilla en formulario y lista, catálogo separado, bots de WhatsApp, JARVIS, permiso del catálogo y tablas vacías por falta de columnas.
- No hay pruebas de los CRUD de Voz, Custom, Paquetes, del catálogo/pestaña de contratables ni de la validación de velocidad; están propuestas en la auditoría `docs/auditoria/completitud/planes.md` (ej. `InternetValidacionVelocidadTest`). Correr siempre por nombre de archivo y contra `megaisp_test`.

## 9. Referencias en la Hoja de Ruta
- **#2363** — JARVIS decía «no encontré planes» y ofrecía planes internos → interruptor «A la venta» y catálogo (`docs/bitacora/2026-12-10-item-2363.md`).
- **#1169** — corrigió datos de velocidad (kbps vs Mbps) de planes existentes; la **captura** todavía no se valida (`docs/auditoria/completitud/planes.md`, fila 14). Las velocidades se guardan en kbps y `CatalogoPlanesInternet::mbps()` las anuncia en Mbps.
- #6 motor de contratables, #223, #387, #391, #393, #1004: completados (ver auditoría de completitud).

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._
