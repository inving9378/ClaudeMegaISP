## 2026-12-21 10:19 — Panel de Tickets: error 500 y gráfica por responsable

**Qué se veía:** al abrir `/tickets`, la gráfica «tickets por responsable» no salía. La consulta
`/tickets/get-tickets-new-by-date/{inicio}/{fin}/{estado}` respondía 500 («Trying to access array
offset on value of type null», `DashboardController.php:178`).

**Causa:** `DashboardController::getTicketsByDateAndStatus` leía `assign.name` sin revisar que el
responsable existiera. Un ticket sin asignar (126 en dev) o de un usuario borrado (8) lo tumbaba. Además
agrupaba por `assigned_to` **y** `created_at`: cada ticket salía como su propia rebanada, en vez de
sumarse por persona. En «Todo», el porcentaje se calculaba contra todos los tickets de la historia y
no contra los del rango.

**Arreglo** (rama `fix/tickets-panel-sin-asignar`, commits 6df934592 y faac98927; merges c1e72de0a
y d2466d403):
- agrupa solo por responsable;
- los que no tienen responsable, o cuyo usuario ya no existe, van como «Sin asignar»;
- el porcentaje es sobre los tickets del mismo rango, con un decimal.

**Pruebas:** `tests/Feature/TicketsPanelResponsablesTest.php`, 3 pruebas y 9 aserciones en verde contra
`megaisp_test`.

**Verificación en el 80:** el endpoint responde 200 con 13 responsables, y los 134 sin responsable salen
juntos. La pantalla carga sin errores HTTP y la tabla muestra «24.2».

**Visto en el mismo recorrido:** `/scheduling/project` hace una consulta que responde 422. Ya pasaba
antes de estos cambios. Se corrigió aparte: `docs/bitacora/2026-12-21-proyectos-422-categoria.md`.
