# Auditoría de completitud — Vendedores (parte de #3609, item #3662)

Fecha: 2026-12-29. Solo lectura del código; no se cambió nada de la app. Sin comisiones ni montos: lo económico queda fuera.

## 1. Inventario
- **Código:** `app/Modules/Addons/Vendedores/` — `routes.php` (161 líneas, dos prefijos: `sellers/*` legacy y `vendedores/*`), controladores `Controllers/Sellers/*` (SellerController, BoxController y 4 líneas del corte) y `Controllers/Vendors/*` (VendorController, SellerController, SaleController, ProspectController, 5 de Billing), `Services/DescomisionService.php`, `Models/SellerDecommissionEvent.php`. Carpetas `Services/`, `Repositories/`, `Controllers/`, `views/`, `migrations/` solo con `.gitkeep`.
- **Pantallas (GET con vista):** `/vendedores` (lista), `/vendedores/seguimiento-me`, `/vendedores/{id}/seguimiento-vendedor/{user}`, `/vendedores/dashboard`, `/vendedores/prospectos`, `/vendedores/ventas`, `/vendedores/payments`, `/sellers/seller`. Vue en `resources/js/components/module/vendors/` (registro `resources/js/registro/vendedores.js`).
- **Endpoints:** ~70 rutas; mapa de permisos en `config/route_permission.php:338-404` (`seller_*`, ~34 permisos).
- **Pruebas:** `tests/Feature/Vendedores/` (CortesCajaAcceso, ListaVendedoresEstado, PermisosRutasVendedores, ProspectosDueno, RutasVendedoresCrmPermiso) y `tests/Unit/DescomisionServiceTest.php` (1 prueba, flag apagado). Sin pruebas JS.
- **Docs:** `docs/modulos/vendedores.md` (vigente, sin sección de pantallas ni de flujo del panel).
- **Hoja de Ruta existente:** #13, #585, #682, #700, #873, #893–#897, #907, #1199, #1216–#1222 (completados); #1208, #1217, #1218 (descomisión, aprobados), #2126/#2129/#2133 (rutas CRM y `/vendedores/ventas`).

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Alta/edición/estatus/tipo de vendedor | hecha |
| 2 | Lista de vendedores con estado y filtros | hecha |
| 3 | Panel propio del vendedor (`seguimiento-me`) | hecha |
| 4 | Corte de caja mensual (instalaciones, gastos, ingresos, observaciones, cierre, PDF) | hecha |
| 5 | Acceso al corte solo propio o con alcance | hecha |
| 6 | Prospectos del vendedor con dueño | hecha |
| 7 | Estadísticas y ranking de ventas por periodo | hecha |
| 8 | Credencial PDF del vendedor | hecha |
| 9 | Reglas de comisión y rangos de venta (config) | hecha |
| 10 | Estado de cuenta y pagos al vendedor | hecha |
| 11 | Descomisión (motor, flag apagado) | parcial (F2/F3 #1217/#1218 pendientes) |
| 12 | Pruebas del motor de descomisión | parcial (1 prueba trivial) |
| 13 | Pruebas de ventas/estadísticas, prospectos (JSON) y rutas de pagos | falta |
| 14 | Pruebas JS de los componentes del panel | falta |
| 15 | Exportar lista de vendedores/prospectos a Excel | falta |
| 16 | Pestaña «Vendedor» en la ficha del cliente (`client_tab.deferred`) | falta |
| 17 | Documentación de pantallas, flujo y permisos | parcial |
| 18 | Estructura modular sin carpetas vacías ni dos prefijos | parcial |
| 19 | Filtro de fechas validado en estadísticas (`startDate/endDate` sin validar) | parcial |
| 20 | Estado vacío/errores uniformes en pantallas | parcial |
| 21 | Historial de cambios de estatus/tipo del vendedor visible | parcial |
| 22 | Seguimiento de prospecto con recordatorios | falta |

**Avance real: 10 hechas + 6 parciales×0.5 = 13 / 22 ≈ 59 %.**

## 3. Items nuevos
ITEM | Vendedores · Pruebas de SaleController (ventas por vendedor, por medio, por mes, ranking, totales) | A | Crear tests/Feature/Vendedores/VentasEstadisticasTest.php con datos inventados: salesByMedium, salesByMonth, rankingSales y getTotalSales/getTotalProspects/getLostSales (Controllers/Vendors/Sales/SaleController.php:101-197) devuelven 200 y estructura esperada con rango de fechas válido y vacío. Terminado = VentasEstadisticasTest en verde. Decisión recomendada: solo se prueba, no se cambia el controlador.
ITEM | Vendedores · Validar fechas de estadísticas (startDate/endDate) | A | En SaleController.php:101-165 y ProspectController::statusProspects (línea 71) validar formato Y-m-d y orden de fechas; fecha inválida responde 422 JSON en vez de error 500. Prueba: ValidacionFechasEstadisticasTest. Decisión recomendada: 422 con mensaje en español, sin cambiar rutas ni permisos.
ITEM | Vendedores · Pruebas del motor DescomisionService con datos inventados | A | Ampliar tests/Unit/DescomisionServiceTest.php y crear tests/Feature/Vendedores/DescomisionServiceTest.php: con flag encendido en la prueba, una venta pendiente se descomisiona, una ya pagada se omite, es idempotente y deja evento en SellerDecommissionEvent (Services/DescomisionService.php). Terminado = ambas en verde. Decisión recomendada: el flag solo se enciende dentro de la prueba, nunca en config.
ITEM | Vendedores · Pruebas de ProspectController (lista, getById, statusProspects) | A | Crear tests/Feature/Vendedores/ProspectosApiTest.php: index con paginación, getById de un prospecto propio y de uno ajeno (404/403 según hoy), statusProspects con rango (Controllers/Vendors/Prospects/ProspectController.php:41-71). Solo se documenta el comportamiento actual. Terminado = ProspectosApiTest en verde.
ITEM | Vendedores · Pruebas del alta y edición de vendedor (Sellers\SellerController y Vendors\SellerController::update) | A | Crear tests/Feature/Vendedores/AltaEdicionVendedorTest.php: store, update, destroy en /sellers/seller y update de estado/tipo en /vendedores/{id}/update (Vendors/SellerController.php:153) con usuario con permiso y sin permiso (403). Terminado = prueba en verde. Decisión recomendada: no se cambian reglas, solo se fija el comportamiento.
ITEM | Vendedores · Pruebas JS de los componentes del panel y la lista | A | Crear tests/js/vendedoresPanel.test.mjs (formato de tests/js/arrastreSeparador.test.mjs) que cubra las funciones puras de resources/js/components/module/vendors/status-sellers/helper/helper.js y billing/helper/cutSuppliersExpenses.js. Terminado = `node --test tests/js/vendedoresPanel.test.mjs` en verde. Decisión recomendada: solo helpers puros, sin montar Vue.
ITEM | Vendedores · Exportar la lista de vendedores a Excel | B | Botón «Exportar» en VendedorListar.vue y ruta GET /vendedores/exportar que reutilice el filtro de Vendors/SellerController::index (línea 45), con las columnas que ya muestra la tabla (sin montos). Usa el helper cargarExcel() (helpers/excel.js). Prueba: ExportarVendedoresTest. Decisión recomendada: bajo el permiso de ver vendedores ya existente, sin permiso nuevo. Nivel B por tocar quién descarga datos.
ITEM | Vendedores · Retirar carpetas vacías y documentar el doble prefijo sellers/vendedores | A | Quitar los .gitkeep de Controllers/, Services/, Repositories/, views/ que ya no son vacías o no se usan, y escribir en MIGRATION.md la tabla sellers/* ↔ vendedores/* (routes.php:34 y :69). Sin mover rutas ni controladores. Prueba: PermisosRutasVendedoresTest sigue en verde. Decisión recomendada: solo documentación y limpieza.
ITEM | Vendedores · Completar docs/modulos/vendedores.md (pantallas, flujo del panel, permisos) | A | Añadir a docs/modulos/vendedores.md la lista de pantallas con su ruta y componente Vue (registro/vendedores.js), el flujo vendedor→prospecto→venta y la tabla ruta→permiso de config/route_permission.php:338-404. Terminado = secciones añadidas y `git grep` sin datos reales. Decisión recomendada: sin cambiar código.
ITEM | Vendedores · Estados vacío y de error uniformes en lista, prospectos y panel | A | En VendedorListar.vue, prospects/ListProspects.vue y Panel.vue mostrar mensaje «Sin resultados» y «No se pudo cargar, reintentar» cuando la petición falla o viene vacía. Verifica con bash deploy/circuito/npm-build.sh. Decisión recomendada: reusar los componentes de mensaje existentes, sin estilos globales.
ITEM | Vendedores · Historial visible de cambios de estatus y tipo del vendedor | A | Mostrar en la ficha de seguimiento (Vendors/SellerController::edit, línea 76) la lista de activity_log del vendedor (cambios de estatus/tipo), solo lectura, con LogActivities.vue ya existente (components/LogActivities.vue). Prueba: HistorialVendedorTest. Decisión recomendada: sin tabla nueva.
ITEM | Vendedores · Pruebas de rutas de pagos y estado de cuenta del vendedor (acceso, sin montos nuevos) | A | Crear tests/Feature/Vendedores/RutasPagosVendedorAccesoTest.php: cada ruta de /vendedores/payments-sellers/* y /vendedores/payments/* (routes.php:118-150) responde 403 sin permiso, 200/redirección con él y no devuelve datos de otro vendedor. Solo prueba, sin cambiar cálculos. Terminado = prueba en verde.
ITEM | Vendedores · Recordatorio de seguimiento de prospecto (fecha próxima acción) | B | Campo aditivo `next_followup_at` en prospect_followups (migración con down(), guard hasColumn) y su captura en ListProspects.vue; los vencidos se marcan en rojo. Prueba: SeguimientoProspectoRecordatorioTest. Decisión recomendada: solo marca visual, sin enviar WhatsApp ni correo. Nivel B por migración.

## 4. Decisiones para Irving
Ninguna que bloquee: no se encontró nada de dinero, llaves, permisos o producción en el alcance. Pendiente fuera de esta auditoría: la pestaña «Vendedor» de la ficha del cliente (fila 16) es decisión de producto y no se registró como item.
