# Módulo Clientes

> Gestión integral de clientes activos del ISP. `app/Modules/Core/Clientes/` · slug `core-clientes` · módulo **core** (siempre activo).

**En simple:** es la ficha central de cada cliente del ISP — ahí se ve y se gestiona todo lo suyo: sus datos, sus servicios contratados, sus pagos y su estado.

## 0. En simple
Es la ficha central de cada cliente del ISP: ahí viven sus datos, sus servicios contratados, su facturación y su estado (activo, moroso, suspendido).

## 1. Qué es
Módulo **core** que modela al **cliente** del ISP (`Client` + `ClientMainInformation`) y todo lo que cuelga de él: servicios contratados (Internet, VoIP, Custom, Bundle), facturación, pagos, documentos, red (IP/Mikrotik), tickets y estadísticas. Es el módulo más consumido del sistema — casi todos los demás módulos (Facturación, Pagos, Tickets, CRM, Talento, Embajadores, PortalCliente, CobranzaBlaster, etc.) referencian al `Client` para saber "de quién estamos hablando".

## 2. Para qué sirve
Le da a mostrador/administración/cobranza un lugar único para: dar de alta un cliente nuevo (datos + domicilio + servicio contratado), buscarlo y abrir su ficha, ver su saldo y estado de morosidad, gestionar sus servicios y promociones, subir/generar sus documentos y contratos, y consultar sus pagos/facturas/estadísticas de ping — todo desde una sola pantalla con pestañas.

## 3. Cómo funciona
- **Modelo central:** `App\Modules\Core\Clientes\Models\Client` (tabla `clients`, soft-deletes) — es el "hub": relaciones a `client_main_information` (datos personales/contacto/domicilio, modelo `ClientMainInformation`), `billing_configuration`, `billing_address`, `payments`, `client_invoices`/`invoices`, `transactions`, `balance`, `tickets`, `internet_service`/`voz_service`/`custom_service`/`bundle_service` (los 4 tipos de plan), `documents`, `network_ip`, `mikrotik_client_ppoe`/`mikrotik_client_hostpot_user`, `pingStatistics`, `commissions_details`, `boxes`, `inventoryItemStocks`, entre otras.
- **Controllers** (`app/Modules/Core/Clientes/Controllers/`, 32 archivos: 31 en la carpeta + `Helpers/ComponentSearchServiceController`): `ClientController` (alta/edición/listado/borrado/saldo/promociones), `DashboardController` (indicadores), `ClientInformationController` (ficha con saldo, estado, tickets abiertos), `ClientHelperController`, `ClientServiceController`, `ClientBundleServiceController`/`ClientCustomServiceController`/`ClientInternetServiceController`/`ClientVozServiceController` (los 4 tipos de servicio), `ClientBillingConfigurationController`/`ClientBillingRemindersConfigurationController`/`ClientBillingPauseController`, `ClientFiscalDataController`, `ClientInvoiceController`/`ClientInvoiceServiceController`/`ClientInvoiceCfdiController`, `ClientPaymentController`/`ClientPaymentServiceController`, `ClientPlanPromotionController`, `ClientPingController`, `ClientStatisticsController`, `ClientTransactionController`, `ClientContratoController`, `ClientHistorialCambiosController`, `ClientEstadoCuentaController`, `ServicioDatosRedController`, `DedicadoMonitoreoController`, `NomenclaturaCajaBuscadorController`, `NomenclaturaOnuController`, `TicketCajaController`, `DocumentClientController` (documentos + generación de contrato), `Helpers/ComponentSearchServiceController` (búsqueda de servicios por cliente para formularios de otros módulos).
- **Repositorio:** `app/Modules/Core/Clientes/Repositories/` (uno por sub-entidad: `ClientRepository`, `ClientMainInformationRepository`, `ClientBundleServiceRepository`, etc.) — capa sobre Eloquent para queries no triviales, siguiendo el patrón repositorio del proyecto.
- **Servicios:** `app/Modules/Core/Clientes/Services/` — lógica de dominio pesada: `ClientBillingService`, `ClientMainInformationService`, `BillingExpirationService`, `BillingPaymentDateService`, `BillingPauseService` (pausa de cobro), `CorteRecurrenteCalculator`/`GraciaRecurrenteCalculator` (corte y gracia del cobro recurrente), `BuscadorNomenclaturaService`/`CajaDeNomenclaturaClienteService` (nomenclatura de caja), `ContractClientService` (generación de contratos), `PromisePaymentClientService` (promesas de pago), `SuspendService` (suspensión por morosidad), `UpdateStartAndFinishDateService`, más un servicio por tipo de plan (`ClientBundleService`/`ClientCustomService`/`ClientInternetService`/`ClientVozService`).
- **Rutas:** todas bajo `/cliente/*` (`app/Modules/Core/Clientes/routes.php`), con middleware `['web','auth','check_route_permission']` (autorización por URL vía spatie/laravel-permission).
- **Frontend:** un solo árbol de componentes Vue en `resources/js/components/module/client/` — `ClientCrud.vue` es la ficha con pestañas (info, billing, document, service, statistics...), `AddClientCrud.vue` el alta, `DatatableClient.vue`/`ClientFilters.vue` el listado, `DashboardClient.vue` los KPIs. Otros módulos extienden la ficha vía el mecanismo `client_tab` (infra documentada en memoria del proyecto).

## 4. Qué EXPONE / qué CONSUME
**Expone**
- **Rutas web** bajo `/cliente/*`: dashboard (`/cliente`), listado (`/cliente/listar`), alta (`/cliente/crear`), edición, saldo, promociones, servicios por tipo, documentos/contratos, y decenas de endpoints AJAX de soporte (filtros, estatus, periodo de pago, etc.).
- **54 líneas** `client_*` en `config/route_permission.php` (45 permisos distintos; view/add/edit/delete por sub-entidad — dashboard, cliente, servicios, documentos, facturación...).
- El **modelo `Client`** en sí: es el punto de anclaje (`client_id`) que consumen prácticamente todos los demás módulos de negocio.
- **Menú** Clientes en el sidebar (Dashboard / Listar / Crear).

**Consume**
- **Usuarios** (`user`, `user_seller`, `user_system`) — dueño de cuenta, vendedor asignado, usuario de sistema.
- **Facturación/Pagos** — `Invoice`, `Payment`, `Transaction`, `Balance`, `Receipt` (módulos de facturación/pagos).
- **Red** — `NetworkIp`, `MikrotikClientPpoe`, `MikrotikClientHostpotUser`, `PingStatistic`/`DailyPingStatistic` (integración MikroTik).
- **Tickets** — relación `tickets`/`tickets_open`/`tickets_closed` (módulo Tickets).
- **Inventario** — `InventoryItemStock` (custodia de equipo instalado en el cliente).
- **Comisiones** — `CommissionDetail` (módulo de vendedores/comisiones).
- **Config de campos/columnas** — `getRequestAndStoreMethod()` para integración con SmartImport (import/export de módulos).

> _Servicios compartidos únicos: este módulo no monta WhatsApp/IA/Mapas propios; consume los adaptadores existentes cuando los necesita (p. ej. geolocalización del domicilio vía el mapa compartido)._

## 4 bis. Funciones por pestaña
Rutas bajo `/cliente/…` (middleware `check_route_permission`).
- **Contrato:** ver contrato y activar/desactivar autorrenovación — `GET /contrato/{id}`, `POST /contrato/{id}/autorrenovacion` (`ClientContratoController`); el documento firmado sale por `GET /document/contrato/{documentId}`.
- **Historial de cambios:** cambios de estado y de contrato, solo lectura — `GET /historial-cambios/{id}`.
- **Facturación · datos fiscales:** ver, guardar, constancia, historial y timbrar — `/billing/datos-fiscales/{clientId}[/constancia|/historial|/timbrar]`.
- **Facturación · estados de cuenta:** lista y PDF, solo lectura — `/billing/estados-cuenta/{clientId}[/{id}/pdf]`.
- **Facturación · pausa de cobro:** estado, crear, cancelar y reanudar — `/billing/pause/estado|crear|cancelar|reanudar` (`BillingPauseService`).
- **Pagos:** técnicos, crear, editar, borrar, tabla, PDF y ticket de caja (ver, PDF, enviar) — `/billing/payment/*`.
- **Transacciones y facturas:** `/billing/transaction/*`, `/billing/invoice/*`; adjuntar CFDI a una factura — `/facturacion/cfdi*` (solo super-administrator/DESARROLLADOR).
- **Estadísticas:** conexiones activas, consumo, uso diario, FUP, historial, ping (estado, historial, diario, reporte mensual) — `/statistics/*`.
- **Dedicados:** resumen, estado e histórico por servicio — `/statistics/dedicado/*` (`DedicadoMonitoreoController`).
- **Datos de red del servicio de internet:** ver, guardar, probar e identidad — `/servicio-internet/{servicioId}/datos-red[/probar|/identidad]`.
- **Nomenclatura de caja:** buscador y caja ligada al cliente — `/nomenclatura-cajas/buscar`, `/nomenclatura-cajas/de-cliente/{id}`.
- **Reconciliación de nomenclatura ONU:** vista, pendientes, regla (previsualizar/aplicar) y actualizar por cliente — `/cliente/nomenclatura-onu/*`.
- **Corte y gracia recurrente:** `CorteRecurrenteCalculator` y `GraciaRecurrenteCalculator` fijan fecha de corte y días de gracia del cobro recurrente.

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._
