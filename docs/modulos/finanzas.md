# Módulo Finanzas

> `app/Modules/Addons/Finanzas/` · slug `addon-finanzas` · módulo **addon** (activo).

## 0. En simple
Es donde el sistema junta el dinero del ISP: las facturas de los clientes, los pagos que entran, los movimientos de caja y los gastos/ingresos generales del negocio.

## 1. Qué es
Módulo addon que centraliza la vista de **facturación, pagos, transacciones y contabilidad general** del ISP: listados con filtros/exportación de cada rubro, acciones sobre facturas (crear proforma, enviar por email, imprimir PDF, marcar pagada, editar periodo, borrar) y captura manual de ingresos/gastos operativos con su balance.

## 2. Para qué sirve
Le da al personal de cobranza/administración (Diana, Ariana, Tere y roles con permiso `finance_*`) un solo lugar para ver cuánto se facturó, qué se cobró y qué falta por cobrar, sin tener que entrar a la ficha de cada cliente uno por uno; y a quien lleva la contabilidad, un registro simple de ingresos/gastos no automatizados con su balance para el estado de resultados.

## 3. Cómo funciona
- **Controllers** organizados en 4 sub-dominios (namespaces de 3 niveles, URL prefix `finanzas/*` preservado por compatibilidad con el frontend):
  - `Invoice/` — `FinanceInvoiceController` (listado simple de facturas, modelo `App\Models\Invoice`) e `InvoiceController` (extiende `CrudModalController`; lógica real: `createForClient` genera una proforma vía `InvoiceService::createProformaInvoice()`, `sendInvoice` renderiza y manda por email la plantilla `FacturaProforma`, `printInvoice` genera el PDF (DomPDF), `markAsPaid` liga la factura a un `Payment` existente, `editPeriod` cambia el periodo de una factura y su pago asociado, `getPendingByClient`/`getAvailablePeriodsByClient` alimentan combos del frontend, `destroy` borra).
  - `Payment/` — `FinancePaymentController`, listado de pagos (modelo `App\Models\Payment`).
  - `Transaction/` — `FinanceTransactionController`, listado de movimientos (modelo `App\Models\Transaction`).
  - `GeneralAccounting/` — `GeneralAccountingController` (dashboard: `getData`/`getBarData`/`getDonutData` agregan `GeneralAccountingIncome`/`GeneralAccountingExpense` por categoría dinámica y por mes) + sub-controllers `Income/`, `Expense/`, `Operation/`, `Category/` (altas/bajas vía datatable, cada uno con su `*DatatableHelper` en `app/Http/HelpersModule/module/finance/`).
- Los controllers de listado (`Finance*Controller`) son delgados: delegan el fetch de la tabla a un `*DatatableHelper` inyectado y usan `includeLibraryDinamic()` (patrón CRUD estándar del sistema) para resolver campos dinámicos de la vista.
- **Sin `Models/`/`Repositories/`/`Services/` propios** (carpetas reservadas vacías) — el módulo reusa modelos globales de `app/Models/` (`Invoice`, `InvoiceItem`, `Payment`, `Transaction`, `GeneralAccountingIncome/Expense/Category/Operation`, `MethodOfPayment`, `PaymentDetail`, …) y servicios de `app/Services/Finance/` (`InvoiceService`, `AvailablePeriodsService`, `BillingDocumentService`, `GeneralAccountingService`, `Timbrado/*`).
- **Rutas** (`routes.php`) bajo `['web','auth','check_route_permission']`, prefijo `finanzas`: `transacciones/*`, `facturas/*`, `pagos/*`, `invoices/*` (acciones de `InvoiceController`) y `general-accounting/*` (+ sub-prefijos `income`/`expense`/`operation`/`category`). El comentario del archivo aclara que `web` se agrega a mano porque `loadRoutesFrom()` no aplica ese grupo automáticamente.
- **Generación automática de proformas:** el comando `invoice:create-proformas` corre por cron diario a las 03:00 (`Kernel.php`) — separado del alta manual (`createForClient`) que usa este módulo.
- **Frontend:** Vue en `resources/js/components/module/finance/` — `invoice/InvoiceListar.vue`, `payment/PaymentListar.vue`, `general_accounting/GeneralAccountingIndex.vue` (+ `components/` con `Dashboard`, `Balance`, `Add{Income,Expense,Operation,Category}`), `ManualPaymentCapture.vue`, `ReconciliationQueue.vue`, `PaymentMethods.vue`. Vistas Blade en `resources/views/meganet/module/finance/{invoice,invoice_new,payment,transaction,general_accounting}/`.
- Cada tabla usa el patrón datatable estándar del sistema: vista Blade con `actions.blade.php`/columnas custom (`resources/views/meganet/shared/table/module/finance*`) + helper PHP que arma la query.

## 4. Qué EXPONE / qué CONSUME

**Expone**
- **Vistas** (`GET`): `/finanzas/facturas`, `/finanzas/pagos`, `/finanzas/transacciones`, `/finanzas/general-accounting`, `/finanzas/invoices`.
- **Endpoints de acciones sobre facturas** (bajo `/finanzas/invoices/*`): `create-for-client/{id}`, `send/{id}`, `print/{id}` (PDF), `mark-as-paid/{id}`, `edit-period/{id}`, `get-pending-by-client/{id}`, `get-available-periods-by-client/{id}`, `destroy/{id}`.
- **Endpoints de contabilidad general**: `general-accounting/get-data`, `/get-bar-data`, `/get-donut-data` (balance/series por categoría y mes) y `income|expense|operation|category` con `table`/`add`/`destroy`.
- **Permisos** `finance_view_billing`, `finance_view_invoices`, `finance_edit_billing`, `finance_delete_billing`, `finance_export_billing`, `finance_view_payments`, `finance_edit_payments`, `finance_delete_payments`, `finance_export_payments`, `finance_view_transactions`, `finance_edit_transactions`, `finance_delete_transactions`, `finance_export_transactions`, `finance_view_general_accounting[_income|_expense]`, `finance_add/edit/delete_general_accounting_income/expense` (declarados en `module.json`, gatean rutas vía `check_route_permission` y el sidebar). ⚠️ **Excepción confirmada (H9, item #9991171):** `finance_edit_payments`/`finance_delete_payments` son asignables desde el editor de roles con label "Editar pago"/"Eliminar pago" bajo Finanzas, pero **ningún route ni controller los checa** — son inertes. El enforcement real de editar/borrar un pago desde la ficha del cliente (`cliente/billing/payment/update/{id}`, `.../destroy/{id}`) usa `client_payroll_payment_edit_client`/`client_payroll_payment_delete_client` (`config/route_permission.php:198-203`, árbol de permisos de Clientes, no de Finanzas). Detalle en `docs/auditoria/h9-h10-item-9991131.md`.
- **Entradas de menú/admin card** "Finanzas" (Facturas, Pagos, Transacciones, Contabilidad) y secciones de configuración `finanzas_facturacion`/`finanzas_contabilidad` consumidas por el catálogo DB-driven de módulos (`module.json` → `config_sections`/`screens`, con términos/pasos para la IA de ayuda).

**Consume**
- **Clientes** — `ClientRepository::calculateAmounts()` (calcula subtotal/tax/total a facturar según los servicios activos del cliente) y el modelo `Client` del módulo Clientes.
- **Payments (addon separado)** — `PaymentReferenceService::ensureFor()` (asegura la referencia MEG del cliente al crear una proforma, red de seguridad para clientes que nacieron por import). La conciliación de pagos por WhatsApp/IA, captura de pago reportado y `ReconciliationTicket` viven en `app/Modules/Addons/Payments/` (módulo hermano, no documentado aquí).
- **Configuración** — `CompanyInformationRepository` (datos de la empresa para el PDF/email de la factura), `ConfigFinanceNotificationRepository` (plantilla de notificación `proforma_invoice`), `EmailConfigService` (arma el email a enviar).
- **Notificaciones** — `StandardNotification` + canal `mail` de Laravel para el envío de la factura proforma al cliente.
- **PDF** — `Barryvdh\DomPDF` para imprimir la factura (`FacturaProformaPdf`).
- **Logs** — `App\Services\LogService` registra en la bitácora del cliente cada envío/marcado-como-pagada de factura.
- **Scheduler** — el cron `invoice:create-proformas` (03:00 diario, `Kernel.php`) genera las proformas automáticas del corte mensual; este módulo solo expone la creación **manual** (`createForClient`).

## 5. Correcciones pendientes (item #571, Parte B)

Describe lo que hace hoy; no juzga si está bien.

**Qué es.** Pantalla de Finanzas con las correcciones de facturación (deuda «fantasma», reacomodo de pagos, montos de pago dudosos) que la corrida automática no aplicó sola. Cada una trae su antes y después para aprobarla o descartarla.

**Rutas** (`app/Modules/Addons/Finanzas/routes.php:31-36`, prefijo `finanzas/correcciones-pendientes`, grupo `web`, `auth`, `check_route_permission`):
- `GET /` → `CorreccionesController@index` (vista `addon-finanzas::correcciones.index`; recibe `puedeGestionar`).
- `GET /listar` → `listar`. Parámetro `vista=pendientes` (por omisión; hasta 500 filas) o cualquier otro valor para las ya resueltas (hasta 200). Devuelve las correcciones con nombre del cliente y quién resolvió, el conteo por estado y la última corrida de `facturacion_corridas`.
- `POST /{id}/aprobar` → `aprobar`. Recibe `monto` opcional, que solo aplica al tipo `monto_pago`.
- `POST /{id}/descartar` → `descartar`. Exige `motivo` (5 a 500 caracteres).

**Quién entra.** `exigirPermiso()` del controlador y del servicio piden `SuperAdministrador::es()`; los demás reciben `AuthorizationException`. `index` abre la vista sin ese chequeo, pero con `puedeGestionar` en falso. Las rutas no aparecen en `config/route_permission.php`.

**Controlador y servicio.** `CorreccionesController` (`Controllers/Correcciones/`) es delgado: la lógica está en `App\Services\Finance\Billing\CorreccionesFacturacion`. Un `InvalidArgumentException` responde 422 con el mensaje, y un `ArchivoObligatorioException` responde 500.

**Modelo.** `App\Models\FacturacionCorreccion`, tabla `facturacion_correcciones`, que es también la bitácora. Tipos: `reacomodo`, `monto_pago`, `revision`. Origen: `automatica`, `decidida`, `propuesta`. Estados: `pendiente`, `aplicada`, `descartada`, `obsoleta`.

**Cómo se llenan** (`CorreccionesFacturacion`, comando `facturacion:correcciones-automaticas`, opciones `--simular` y `--nueva`):
1. Al actualizar, una migración deja una corrida pendiente en `facturacion_corridas`. El comando la toma una sola vez, clasifica las proformas abiertas de todos los clientes con `ClasificadorDeuda` y decide por cliente.
2. Se aplica sola una fantasma cuya corrección no mueve dinero (sin montos de pago en duda y sin subir la deuda). También se aplica un caso ya decidido (`billing.correcciones.decididas`) si el reacomodo coincide exacto con el esperado.
3. Queda pendiente todo lo demás: fantasma con deuda, `REVISAR`, fantasma que subiría la deuda, caso decidido que no cuadra y pagos cuyo monto no coincide con el estado de cuenta.
4. Es idempotente: una propuesta ya descartada o aplicada con los mismos datos no se vuelve a crear.

**Aprobar** (`aprobar`):
- Solo si está `pendiente`. Una `revision` no se aprueba, solo se descarta.
- Se compara la huella de los datos del cliente. Si cambió, la propuesta pasa a `obsoleta`, se recalcula y se responde 422 pidiendo revisar la nueva.
- Para `monto_pago`, el monto debe ser una de las opciones de la propuesta.
- Antes de escribir se guarda un respaldo JSON en `storage/app/respaldos/facturacion/`. La escritura va en una transacción con el cliente bloqueado, vía `ReacomodoPagos`.
- Se guarda el SQL para deshacer, en un archivo y en `deshacer_sql`. La fila queda `aplicada` y la acción se registra en `activity_log` con `log_name='facturacion-correcciones'`.

**Descartar** (`descartar`): solo si está `pendiente`. Guarda el motivo y queda `descartada`, con registro en `activity_log`.

**Pruebas de esta parte:** `tests/Feature/Facturacion/CorreccionesFacturacionTest.php`. Cubre la fantasma sin dinero que se corrige sola con respaldo y sin repetirse, la que subiría la deuda, el caso decidido (exacto y no coincidente), el monto en duda, aprobar una propuesta vieja y que la pantalla sea solo para super-administrador. `tests/Feature/Finanzas/RutasFacturacionPermisoTest.php` comprueba que las correcciones siguen solo para administradores.

## 6. Pruebas que cubren el módulo

Correr siempre por nombre de archivo, contra `megaisp_test`, nunca un directorio.

`tests/Feature/Finanzas/`
- `RutasFacturacionPermisoTest.php`: permisos de las rutas de contabilidad general, correcciones y borrado de operaciones.

`tests/Feature/Facturacion/`
- Proformas y cobro: `CobroCajaProformasTest`, `ProformaAnticipadaComandoTest`, `InterruptorProformaAnticipadaTest`, `ProformaCandadoConcurrenciaTest`, `TicketCajaTest`, `FacturaPagadaReemplazaReciboTest`, `FolioFacturaTest`.
- Deuda y pagos: `ClasificarDeudaAbiertaTest`, `ReacomodarPagosClienteTest`, `CorreccionesFacturacionTest`.
- Estados de cliente y contrato: `CanceladoBajaDefinitivaTest`, `CapaContratoTest`, `PlazoContratoTest`, `PlazoContratoFlujoCrmTest`, `HistorialCambiosClienteTest`, `ComandosReglasFacturacionTest`, `CancelarColasCobroTest`.
- Envíos y documentos: `ColaAvisosTest`, `EnviosAutomaticosTest`, `EnviarFacturaCorreoTest`, `EstadosCuentaMensualesTest`, `EvidenciaDocumentoTest`, `LimpiarPdfsFacturacionTest`, `PortalDocumentoVigenteTest`, `DatosFacturacionUnificadosTest`.
- `PrefacturaPdfServiceFalso.php` no es una prueba, es un doble de apoyo.

> _Servicios compartidos únicos: este módulo no monta WhatsApp/IA/Mapas propios; el envío de facturas usa el canal `mail` estándar de Laravel, no una integración propia._

## 5. Huecos conocidos

> Auditoría de completitud (item #3910, 2026-12-30). Solo documenta; no cambia código ni el mapeo de permisos. Las decisiones quedan para Irving.

| Hueco | Dónde | Estado | Decisión recomendada (pendiente de Irving) |
|---|---|---|---|
| Permisos `finance_edit_payments` / `finance_delete_payments` inertes: se asignan en el editor de roles pero ninguna ruta ni controlador los checa | `module.json`; el control real es `client_payroll_payment_edit_client` / `client_payroll_payment_delete_client` | Inerte | Dejarlos como están (cambiarlos altera quién puede editar o borrar pagos) |
| `markAsPaid`, `editPeriod` y `destroy` de facturas sin pruebas (tocan dinero) | `InvoiceController.php` l.483, 543, 600 | Sin pruebas | Escribirlas con datos inventados contra la base de pruebas, sin cambiar código |
| Dashboard de contabilidad general sin pruebas | `GeneralAccountingController` → `getData`, `getBarData`, `getDonutData` | Sin pruebas | Igual: datos inventados, base de pruebas |
| Sin pruebas JS de los componentes de `finance/` | `resources/js/components/module/finance/` | Sin pruebas | Evaluar junto con el resto de pruebas JS del sistema |
| Permisos `finance_export_payments` / `finance_export_transactions` (y `finance_export_billing`) sin uso: solo existen en `module.json` y en el editor de roles (`constants.js`); ninguna ruta ni controlador los checa y `config/route_permission.php` no los mapea. No hay ruta de exportación dedicada: la exportación de la lista pasa por la misma ruta `.../table` (que exige el permiso `finance_view_*`), p. ej. `InvoiceController` l.101-122 con `export` y tope de 10,000 filas (#526) | `module.json`, `rol/helper/constants.js`, `config/route_permission.php` (verificado #4179) | Inertes | Dejarlos como están (cambiarlo altera quién puede exportar pagos); si Irving quiere gatearlos, mapear la exportación a un permiso propio |

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._
