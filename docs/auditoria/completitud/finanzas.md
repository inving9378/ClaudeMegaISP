# Auditoría de completitud — Finanzas (parte de #3609, item #3668)

Fecha: 2026-12-30. Solo lectura del código; no se cambió nada de la app. Módulo que toca dinero: los items nuevos son solo de documentación y de pruebas que no modifican código; lo demás va al item de decisiones de Irving.

## 1. Inventario
- **Código:** `app/Modules/Addons/Finanzas/` (controladores en `Invoice/`, `Payment/`, `Transaction/`, `GeneralAccounting/{Income,Expense,Operation,Category}`, `Correcciones/`; sin Models/Services propios). Servicios compartidos en `app/Services/Finance/`.
- **Pantallas (GET):** `/finanzas/facturas`, `/finanzas/pagos`, `/finanzas/transacciones`, `/finanzas/invoices`, `/finanzas/general-accounting`, `/finanzas/correcciones-pendientes`. Vue en `resources/js/components/module/finance/` (`invoice`, `payment`, `general_accounting`, `correcciones`, `config`, `ManualPaymentCapture`, `ReconciliationQueue`, `PaymentMethods`).
- **Endpoints:** `routes.php` líneas 29-97 (tablas, acciones de factura: crear proforma, enviar, imprimir, prefactura, marcar pagada, editar periodo, borrar; contabilidad general: datos/barras/dona, altas y bajas de ingreso, gasto, operación y categoría; correcciones: listar, aprobar, descartar).
- **Permisos:** `finance_*` declarados en `module.json` y mapeados en `config/route_permission.php`. `finance_edit_payments`/`finance_delete_payments` siguen inertes (ver doc del módulo).
- **Pruebas:** `tests/Feature/Finanzas/RutasFacturacionPermisoTest.php` (5, permisos de contabilidad general); en `tests/Feature/Facturacion/` 26 archivos (correcciones, envío de factura, proformas, folio, tickets de caja, etc.). Sin pruebas de `InvoiceController::markAsPaid`/`editPeriod`/`destroy`, de `GeneralAccountingController` (datos del dashboard) ni de los listados `Finance*Controller::table`. Sin pruebas JS de `finance/`.
- **Docs:** `docs/modulos/finanzas.md` (48 líneas, vigente; no cubre Correcciones pendientes ni lista de pruebas), `payments.md`, `portalpago.md`.
- **Hoja de Ruta existente:** #35, #117, #208, #304, #335, #473, #519, #525, #526, #571-#573, #1089, #1090 (completados); #2135, #2358, #2359 (aprobados); #3684 (pruebas del bloque de facturación del Dashboard).

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Listado de facturas con filtros y exportación | hecha |
| 2 | Crear proforma manual por cliente | hecha |
| 3 | Enviar factura por correo (con evidencia) | hecha |
| 4 | Imprimir factura/prefactura en PDF | hecha |
| 5 | Marcar factura como pagada (liga a pago) | hecha |
| 6 | Editar periodo de factura y pago asociado | hecha |
| 7 | Borrar factura | parcial (sin prueba; borrado de dinero) |
| 8 | Listado de pagos | hecha |
| 9 | Listado de transacciones | hecha |
| 10 | Contabilidad general: ingresos, gastos, categorías, operaciones | hecha |
| 11 | Dashboard de balance, barras y dona por mes | hecha |
| 12 | Correcciones pendientes (aprobar/descartar) | hecha |
| 13 | Captura manual de pago y cola de conciliación | hecha (vive en Payments) |
| 14 | Permisos `finance_edit/delete_payments` efectivos | parcial (inertes, #9991171) |
| 15 | Exportar pagos y transacciones (permisos `finance_export_*`) | parcial (verificar ruta) |
| 16 | Pruebas de acciones de factura (marcar pagada, periodo, borrar) | falta |
| 17 | Pruebas del dashboard de contabilidad general | falta |
| 18 | Pruebas de listados `Finance*Controller::table` | falta |
| 19 | Pruebas JS de `finance/` | falta |
| 20 | Doc de Correcciones pendientes y de pruebas existentes | parcial |
| 21 | Conciliación bancaria automática de movimientos | falta (decisión de producto) |
| 22 | Reporte de cartera vencida/antigüedad de saldos | falta (decisión de producto) |

**Avance real: 11 hechas + 4 parciales×0.5 = 13 de 22 → ≈ 59 %.**

## 3. Items nuevos
ITEM | Finanzas · Documentar Correcciones pendientes y pruebas existentes | A | Ampliar `docs/modulos/finanzas.md` con una sección «Correcciones pendientes» (rutas `routes.php:31-36`, `CorreccionesController` listar/aprobar/descartar, relación con `CorreccionesFacturacion` y su prueba `tests/Feature/Facturacion/CorreccionesFacturacionTest.php`) y una lista de las pruebas de `tests/Feature/Facturacion/` y `tests/Feature/Finanzas/` que cubren el módulo. Solo documentación; no toca código. Terminado = doc actualizado y revisado contra el código. Decisión recomendada: describir lo que hace hoy, sin juzgarlo.
ITEM | Finanzas · Documentar permisos inertes y huecos de pruebas | A | Agregar a `docs/modulos/finanzas.md` una tabla «Huecos conocidos»: permisos `finance_edit_payments`/`finance_delete_payments` inertes, `markAsPaid`/`editPeriod`/`destroy` (`InvoiceController.php` l.483, 543, 600) sin pruebas, dashboard (`GeneralAccountingController` getData/getBarData/getDonutData) sin pruebas y falta de pruebas JS de `finance/`. Solo documentación; no se cambia el mapeo de permisos. Terminado = tabla presente en el doc. Decisión recomendada: documentar el hueco y dejar la decisión a Irving.

## 4. Decisiones para Irving
Se crea el item «Finanzas · Decisiones de Irving (auditoría de completitud)» (requiere_irving, fuera del pool automático, sin origen) con:
1. **Pruebas de `markAsPaid`, `editPeriod` y `destroy` de facturas** (tocan dinero): recomendado escribirlas solo con datos inventados contra la base de pruebas, sin cambiar código.
2. **Pruebas del dashboard de contabilidad general** (`getData`, `getBarData`, `getDonutData`): recomendado, mismo criterio.
3. **Permisos `finance_edit_payments`/`finance_delete_payments` inertes**: recomendado dejarlos como están (cambiarlos altera quién puede editar/borrar pagos).
4. **Exportar pagos y transacciones** (`finance_export_*`): recomendado confirmar si existe la ruta y, si no, decidir si se agrega.
5. **Borrado de facturas** (`InvoiceController::destroy`): recomendado bloquear si la factura tiene pago ligado (cambia dinero).
6. **Cartera vencida/antigüedad de saldos y conciliación bancaria automática**: decisión de producto; recomendado diferir.
