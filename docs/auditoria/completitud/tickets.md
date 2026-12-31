# Auditoría de completitud — Tickets (parte de #3609, item #3661)

Fecha: 2026-12-29. Solo lectura del código; no se cambió nada de la app.

## 1. Inventario
- **Código:** `app/Modules/Addons/Tickets/` (3 controladores: `TicketController` 313 líneas, `TicketThreadController` 122, `DashboardController` 175; `Services/TicketPlazoService.php`, `Services/MisTicketsService.php`; `routes.php` 51 líneas; sin migraciones propias). Vue en `resources/js/components/module/tickets/` (`DashboardTicket`, `TicketCrud`, `VerTicket`).
- **Pantallas (GET con vista):** `/tickets`, `/tickets/abiertos[/{client_id}]`, `/tickets/cerrados[/{client_id}]`, `/tickets/reciclados`, `/tickets/crear[/{clientId}]`, `/tickets/success/{id}`, `/tickets/editar/{id}`, `/tickets/ver/{id}`.
- **Endpoints POST:** `add`, `update/{id}`, `destroy/{id}`, `table`, `mensaje/add|update`, `set-status-ticket-by-id`, `get-*` y las 3 consultas del dashboard.
- **Permisos:** `ticket_{view,add,edit,delete,export}_{open,close,recycling}` + `ticket_view_dashboard` (16; `export` no lo exige ninguna ruta).
- **Pruebas:** `tests/Feature/Tickets/ConsultasTicketsListadoTest.php` (#3533), `ValidacionTicketsTest.php` (#3515), `tests/Feature/TicketPlazoServiceTest.php`, `TicketsPanelResponsablesTest.php`. Ninguna de JS.
- **Docs:** `docs/modulos/tickets.md` (vigente, #3497).
- **Hoja de Ruta existente:** completados #306, #332, #891, #922, #923, #937, #1084, #1086–#1088, #2191, #3497, #3515, #3533. Abiertos: #930, #2192 (Mis tickets), #3491 (humo de GET), #3528 (HumoRutasTickets), #3547/#3564/#3565 (estado del ticket), #3681 (porcentajes del dashboard, módulo Dashboard).

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Alta de ticket (con adjuntos y validación) | hecha |
| 2 | Edición de ticket | hecha |
| 3 | Bandejas abiertos / cerrados / papelera con DataTable | hecha |
| 4 | Hilo de mensajes y notificación al responder | hecha |
| 5 | Dashboard de KPIs, «asignados a mí» y consulta por fechas | hecha |
| 6 | Cambio de estado (`set-status-ticket-by-id`) | parcial: acepta cualquier texto, sin historial (#3547/#3564/#3565 solo prueban) |
| 7 | Plazos de resolución por tipo/prioridad | parcial: servicio hecho, sin pantalla de captura ni columna en bandejas |
| 8 | Fechas de primera respuesta y cierre | parcial: tras bandera apagada |
| 9 | Orden de trabajo desde un ticket | parcial: tras bandera apagada |
| 10 | Pestaña «Tickets» en la ficha del cliente | hecha |
| 11 | Mis tickets en Talento | parcial: tras bandera, UI #2192/#930 abiertos |
| 12 | Exportar tickets (permiso `export` existe) | falta (sin ruta) |
| 13 | Borrado: `destroy` hace `delete()` directo | parcial: sin confirmar que sea reciclado/papelera ni restaurar |
| 14 | Restaurar un ticket de la papelera | falta |
| 15 | `getTimeLapsed` / `setStatusTicketById` con `find` sin `findOrFail` (500 con id inexistente) | parcial |
| 16 | Prioridad y tipo visibles/filtrables en bandejas | parcial |
| 17 | Pruebas de hilo (`mensaje/add`, `update`) | falta |
| 18 | Pruebas de `destroy`, `table` y `getDataClient` | falta |
| 19 | Pruebas del dashboard (3 consultas) | falta |
| 20 | Pruebas de `MisTicketsService` | parcial (solo el panel de responsables) |
| 21 | Pruebas JS (hilo, dashboard) | falta |
| 22 | Reapertura de ticket cerrado con regla clara | parcial |
| 23 | Doc: flujos y banderas | hecha |
| 24 | Historial de cambios de un ticket | falta |

**Avance real: 7 hechas + 11 parciales×0.5 = 12.5 de 24 → ≈ 52 %.**

## 3. Items nuevos
ITEM | Tickets · Pruebas del hilo de mensajes | A | Crear `tests/Feature/Tickets/HiloTicketTest.php` sobre `TicketThreadController::store` (l.69) y `update` (l.45): responder crea el mensaje con `ticket_thread_id` del padre, despacha `SendTicketNotificationJob` (con `Queue::fake`), con la bandera `tickets_g1` encendida crea raíz si no hay padre, y `getParentTicketById`/`getChildTicketById` devuelven lo esperado. Terminado = `HiloTicketTest.php` en verde. Decisión recomendada: solo prueba, sin tocar el controlador.
ITEM | Tickets · Pruebas de borrado y de la bandeja table | A | Crear `tests/Feature/Tickets/BorradoYTablaTicketsTest.php`: `TicketController::destroy` (l.282) elimina y redirige con mensaje; `table` (l.288) devuelve JSON del DataTable con un ticket inventado; `getDataClient` (l.309) responde 404 con id inexistente. Terminado = archivo en verde. Decisión recomendada: fijar el comportamiento actual.
ITEM | Tickets · Pruebas de las consultas del dashboard | A | Crear `tests/Feature/Tickets/DashboardTicketsTest.php` sobre `DashboardController` (`getStatisticsForTarjetsByStatus` l.80, `getTicketAssignedToMe` l.31, `getTicketAssignedTo` l.48, `getTicketsByDateAndStatus` l.146): conteos por estado con tickets inventados, rango de fechas inclusivo. Terminado = archivo en verde. Decisión recomendada: solo prueba; si un conteo difiere de lo esperado, anotarlo en la bitácora sin corregir.
ITEM | Tickets · Pruebas de MisTicketsService | A | Crear `tests/Feature/Tickets/MisTicketsServiceTest.php` sobre `Services/MisTicketsService.php` (59 líneas): incluye asignados y creados por el usuario, excluye reciclados y los del portal de clientes, filtro por estado y fecha. Terminado = archivo en verde. Decisión recomendada: solo prueba.
ITEM | Tickets · Estado del ticket: id inexistente y estado inválido | B | En `TicketController::setStatusTicketById` (l.91) y `getTimeLapsed` (l.298) usar `findOrFail` (404 en vez de 500) y validar `statusTicket` contra los estados que ya usa la bandeja (`Abierto`, `Cerrado`, y los de `config/constants`). Si #3564/#3565 ya lo hicieron, solo se verifica. Prueba: `tests/Feature/Tickets/EstadoIdInexistenteTest.php`. Decisión recomendada: lista de estados tomada del config existente, sin estados nuevos ni cambio de permisos.
ITEM | Tickets · Historial de cambios de estado | B | Migración aditiva con `down()` `ticket_historial` (`ticket_id`, `estado_anterior`, `estado_nuevo`, `user_id`, timestamps) y registro en `setStatusTicketById` (l.91-103), reutilizando el estado ya validado. Mostrar la lista en `VerTicket.vue` solo lectura. Prueba: `tests/Feature/Tickets/HistorialEstadoTicketTest.php`. Decisión recomendada: tabla propia, sin tocar `activity_log`; depende de que #3564 esté mezclado, por eso va en un solo item.
ITEM | Tickets · Restaurar un ticket de la papelera | B | Ruta `POST /tickets/restaurar/{id}` en `routes.php` bajo el permiso ya existente `ticket_edit_recycling` (mapeo en `config/route_permission.php`, sin permiso nuevo), método `TicketController::restore` con `withTrashed`/`restore`, y botón en `reciclados`. Prueba: `tests/Feature/Tickets/RestaurarTicketTest.php`. Decisión recomendada: solo restaurar, no cambia quién ve qué.
ITEM | Tickets · Columna de plazo en las bandejas | A | Mostrar en `fetch_datatable_data` (helper `TicketsDatatableHelper`) una columna solo lectura «Plazo» (`en_tiempo`/`por_vencer`/`vencido`) usando `TicketPlazoService::estado` cuando la bandera `tickets_plazos_g3c` esté encendida; apagada no cambia nada. Prueba: `tests/Feature/Tickets/PlazoEnBandejaTest.php`. Decisión recomendada: sin filtros nuevos.
ITEM | Tickets · Filtro por prioridad y tipo en las bandejas | A | Agregar a `TicketCrud`/DataTable filtros de prioridad y tipo (campos ya existentes en `tickets`) enviados a `table` (l.288) y aplicados en el helper. Prueba: `tests/Feature/Tickets/FiltroPrioridadTipoTest.php`. Decisión recomendada: filtros opcionales, por defecto sin filtro.
ITEM | Tickets · Ruta de exportar a Excel de las bandejas | B | Hoy el permiso `ticket_export_*` no lo usa ninguna ruta. Agregar `GET /tickets/exportar/{bandeja}` (abiertos/cerrados/reciclados) bajo esos permisos ya existentes, con `cargarExcel()` en el cliente y datos del `table` actual, sin datos personales extra del cliente. Prueba: `tests/Feature/Tickets/ExportarTicketsTest.php`. Decisión recomendada: exportar las columnas visibles de la bandeja, nada más.
ITEM | Tickets · Pruebas JS del dashboard y la ficha del ticket | A | Crear `tests/js/ticketsVista.test.mjs` con la lógica pura que ya viva en `DashboardTicket.vue` y `VerTicket.vue` (formateo de estado, color de plazo, orden del hilo); si no hay lógica extraíble, moverla a `resources/js/components/module/tickets/helper/` sin cambiar comportamiento. Terminado = `ticketsVista.test.mjs` en verde. Decisión recomendada: extraer solo funciones puras.
ITEM | Tickets · Reabrir un ticket cerrado: pruebas y mensaje | A | Prueba `tests/Feature/Tickets/ReabrirTicketTest.php` de `setStatusTicketById` (l.91): con `tickets_fechas_g3a` encendida, cerrar fija `closed_at` y reabrir lo limpia; apagada no toca fechas. Terminado = archivo en verde. Decisión recomendada: solo prueba.

## 4. Decisiones para Irving
Un solo item «Tickets · Decisiones de Irving (auditoría de completitud)» (requiere_irving, fuera del pool):
1. ¿Encender `UNIFICACION_TICKETS_G1`, `_FECHAS_G3A` y `_PLAZOS_G3C` en prod? Recomendada: sí, en ese orden, tras validarlas en dev unos días (hoy apagadas).
2. ¿Quién puede restaurar de la papelera? Recomendada: quien ya tiene `ticket_edit_recycling`.
3. ¿El permiso `ticket_export_*` se mantiene sin ruta o se retira? Recomendada: mantenerlo y activarlo con el item de exportar.
