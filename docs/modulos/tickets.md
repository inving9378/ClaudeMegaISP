# Módulo Tickets

> Mesa de ayuda y soporte técnico del ISP. `app/Modules/Addons/Tickets/` · slug `addon-tickets` · addon activo.

**En simple:** es el buzón donde los clientes reportan sus problemas y el equipo de soporte los atiende, los resuelve y los cierra sin perder el historial.

## 1. Qué es
Sistema de **mesa de ayuda / tickets de soporte**: registra incidencias y solicitudes de clientes, las lleva por el ciclo **abierto → cerrado → papelera (reciclados)**, con hilo de mensajes por ticket y un dashboard de KPIs.

## 2. Para qué sirve
Le da al equipo de **soporte/mostrador** un lugar único para atender problemas de clientes (fallas de servicio, dudas, solicitudes): crear el ticket, asignarlo a un responsable, conversar en su hilo, cambiar su estado y cerrarlo, sin perder el histórico. El **dashboard** resume la carga (cuántos abiertos, asignados a mí, por estado) para priorizar el trabajo del día.

## 3. Cómo funciona
- **Modelo:** `App\Models\Ticket` (tabla `tickets`); campos clave `estado`, `customer_lead` (responsable asignado), `client_id`. El hilo de mensajes vive en su propia tabla, gestionada por `TicketThreadController` (mensajes padre/hijo de un ticket).
- **Controllers** (`app/Modules/Addons/Tickets/Controllers/`):
  - `DashboardController` — pantalla `/tickets`: tarjetas por estado, «asignados a mí», «asignados a» y consulta por rango de fechas y estado (`get-tickets-new-by-date`).
  - `TicketController` — bandejas `abiertos`, `cerrados` y `reciclados` (las dos primeras aceptan `/{client_id}` para ver solo un cliente), `crear`/`add`, `success`, `editar`/`update`, `ver`, `destroy`, `table` (DataTable en servidor vía `TicketsDatatableHelper`) y consultas AJAX (`get-ticket-by-id`, `get-time-lapsed`, `get-user-data-by-ticket-id`, `set-status-ticket-by-id`, `get-data-client`, `notifica/{id}`).
  - `TicketThreadController` — hilo del ticket: `mensaje/add`, `mensaje/update` y las consultas de hilo (`get-ticket-thread-by-id`, `get-parent-ticket-by-id`, `get-child-ticket-by-id`). Al responder se despacha `SendTicketNotificationJob` (cola, `TicketOpen`).
- **Servicios** (`Services/`):
  - `TicketPlazoService` — plazo de resolución por tipo y prioridad (tabla `ticket_plazos`; la fila más específica gana). Devuelve `en_tiempo`, `por_vencer` (80 % del plazo) o `vencido`; sin plazo configurado no devuelve nada. Reloj corrido 24/7.
  - `MisTicketsService` — lista «mis tickets» (asignados al usuario o creados por él, sin reciclados ni los del portal de clientes). Lo consume Talento en `GET /talento/portal/mis-tickets`.
- **Repositorio:** `App\Http\Repository\TicketRepository`.
- **Rutas:** todas bajo `/tickets/*` en `Tickets/routes.php`, con `['web','auth','check_route_permission']`. La autorización por URL sale de `config/route_permission.php` (claves `ticket_*`), no del `module.json`.
- **Ciclo de vida:** un ticket nace *abierto* → se atiende en su hilo → se *cierra* → puede mandarse a *papelera* y, con permiso, eliminarse en definitiva. Cada etapa tiene sus propios permisos de ver/crear/editar/eliminar/exportar.

## 4. Qué EXPONE / qué CONSUME
**Expone**
- **Rutas web** `/tickets`, `/tickets/abiertos`, `/tickets/cerrados`, `/tickets/reciclados`, `/tickets/crear`, `/tickets/ver/{id}`, + endpoints POST de datos (tabla, estado, hilo, KPIs).
- **16 permisos** declarados en `module.json`: `ticket_{view,add,edit,delete,export}_{open,close,recycling}` + `ticket_view_dashboard` (no existe `export` en las rutas: hoy ninguna ruta lo exige).
  - `ticket_view_dashboard`: dashboard, `ver/{id}`, hilo, estado, datos del cliente y las consultas del dashboard.
  - `ticket_view_open` / `_close` / `_recycling`: su bandeja y `table`.
  - `ticket_add_open` (y `_close`, `_recycling`): `crear`, `add`, `success` y `mensaje/add`.
  - `ticket_edit_*`: `editar`, `update` y `mensaje/update`. `update/{id}` solo entra bajo `ticket_edit_open` con la bandera `UNIFICACION_TICKETS_G1`.
  - `ticket_delete_open` y `ticket_delete_recycling`: `destroy/{id}` (`ticket_delete_recycling` es la acción sensible para la IA).
- **Menú** declarado en `module.json` (Dashboard / Abiertos / Cerrados / Papelera, cada uno con su permiso `view`), tarjeta en `/admin/administracion` y pestaña «Tickets» en la ficha del cliente (`ticket_view_open`).
- **Pantallas** (permiso para verlas): `/tickets` dashboard (`ticket_view_dashboard`), `/tickets/abiertos` (`ticket_view_open`), `/tickets/cerrados` (`ticket_view_close`), `/tickets/reciclados` (`ticket_view_recycling`), `/tickets/crear` (`ticket_add_open`), `/tickets/ver/{id}` (`ticket_view_dashboard`).
- **Comandos:** el módulo no trae comandos propios ni tareas programadas.

**Consume**
- **Clientes** (`client_id`) — a quién pertenece el ticket (módulo Core/Clientes).
- **Usuarios** (`customer_lead` = responsable asignado) — para asignación y "asignados a mí".
- **Notificaciones** — `notificationsReadMarked` marca como leídas las notificaciones del ticket.
- **Config de campos/columnas** — `config('constants.model.Ticket.FIELDS'/'DATATABLE_FIELDS')` para el formulario y la DataTable.

## 5. Banderas (`config/unificacion.php` y `config/unificacion.d/`, todas apagadas por defecto)
| Bandera (`.env`) | Qué cambia al encenderla |
|---|---|
| `UNIFICACION_TICKETS_G1` | «Asignados a mí» usa `assigned_to` (apagada: `customer_lead`); al editar avisa al responsable nuevo ya guardado; el hilo se crea aunque el ticket no tenga mensaje raíz; habilita `update/{id}` bajo `ticket_edit_open`. |
| `UNIFICACION_TICKETS_FECHAS_G3A` | Guarda `first_responded_at` en la primera respuesta y `closed_at` al cerrar (se limpia al reabrir). |
| `UNIFICACION_TICKETS_PLAZOS_G3C` | `get-time-lapsed` agrega el estado del plazo de resolución (`TicketPlazoService`). |
| `UNIFICACION_ORDENES_DESDE_TICKET_G2` | «Asignar trabajo» desde un ticket crea la orden de Talento ligada (`tasks.ticket_id`). |
| `UNIFICACION_CIERRE_ORDEN_CIERRA_TICKET_G3B` | Al completar la última orden abierta de un ticket, el ticket pasa a «Cerrado». |
| `UNIFICACION_MI_ESPACIO_LISTAS_N3` | Activa `GET /talento/portal/mis-tickets` (apagada responde 404; también exige el addon Tickets activo). |

> _Servicios compartidos únicos: este módulo no monta WhatsApp/IA/Mapas propios; si en el futuro notifica por WhatsApp debe usar el gateway único `WhatsAppGateway` (ver #308 / contratos inter-módulos)._

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._
