# Auditoría de completitud — KPIs / War Room (parte de #3609, item #3664)

Fecha: 2026-12-29. Solo lectura del código; no se cambió nada de la app.
El módulo «KPIs» de la Hoja de Ruta es el addon **War Room** (`app/Modules/Addons/WarRoom/`, slug `addon-warroom`): tableros de KPIs por área, insights IA, juntas con agenda y planes de ataque. Las pestañas «Ideas» (#3244/#3279) quedan para Irving y no se tocan aquí.

## 1. Inventario
- **Pantalla (GET con vista):** `/warroom` (`DashboardController::index` → Blade `views/warroom/index.blade.php` → Vue `WarroomDashboard.vue`, vistas en `resources/js/components/module/warroom/views/` y `meeting/`).
- **Endpoints** (`routes.php`, todos bajo `permission:warroom.view`): `/api/kpis/{view}/{period?}` (7 vistas), `/api/insights/...` (+regenerate), `/api/meetings*` (active, historial, detalle, notas, start, next/previous, pause, resume, end, suggestion), `/api/desempeno` y `/serie`, `/api/action-items` (CRUD), `/api/users`.
- **Permisos:** `warroom.view`, `warroom.meeting.create|moderate|delete`, `warroom.action_items.assign`, `warroom.insights.regenerate`, `warroom.snapshots.regenerate` (`module.json`; mapeo URL en `config/route_permission.php:2430-2447`).
- **Comando:** `warroom:refresh` (`Console/RefreshWarRoomCommand.php`), programado 23:55 en `app/Console/Kernel.php:307`.
- **Pruebas:** ninguna PHP del módulo (`git ls-files tests | grep -i warroom` vacío); ninguna JS. Solo `tests/js/colorPrincipal.test.mjs` lo menciona de pasada.
- **Documentación:** `docs/modulos/warroom.md` (60 líneas). Desfasada: dice que Claude se llama por HTTP directo, pero `InsightsService` ya usa `App\Modules\Addons\IA\Services\IA`.
- **Hoja de Ruta existente:** #133, #134, #135 (bugs, completados), #237 (doc), #867 (consumidores de `tasks`), #3448 (api_endpoints), #3133 (diagnóstico de desempeño diario, aprobado), #3244/#3279 (Ideas, Irving), #3820 (Proyectos · KPIs de negocio, otro módulo).

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | Tablero de 7 vistas de KPIs (resumen, finanzas, operaciones, ventas, red, marketing, talento) | hecha |
| 2 | Comparación período actual vs. anterior y series | hecha |
| 3 | Insights IA con respaldo por reglas | hecha |
| 4 | Juntas: agenda cronometrada, pausa, avance, cierre | hecha |
| 5 | Notas de junta e historial de juntas | hecha |
| 6 | Planes de ataque → ticket + WhatsApp | hecha |
| 7 | Minutas por WhatsApp al cerrar | hecha |
| 8 | Panel y serie de desempeño de colaboradores | hecha |
| 9 | Snapshot diario de KPIs (`warroom_kpi_snapshots`) | parcial: se escribe pero nada lo lee (`grep KpiSnapshot` solo en el comando); cada vista recalcula en vivo |
| 10 | Histórico/tendencia de varios meses | parcial: solo mes actual vs. anterior |
| 11 | Pruebas de KPIs (cálculos y regex de vista) | falta |
| 12 | Pruebas de juntas (ciclo de vida) | falta |
| 13 | Pruebas de action items (observer: ticket) | falta |
| 14 | Pruebas de insights (caché y respaldo) | falta |
| 15 | Pruebas de `warroom:refresh` | falta |
| 16 | Pruebas de desempeño | falta |
| 17 | Pruebas JS de utilidades (`utils.js`, composables) | falta |
| 18 | Guardas `authorize()` coherentes: `ActionItemController::update` usa `assign` y `destroy` usa `meeting.delete` | parcial |
| 19 | WhatsApp por el gateway único (hoy `EvolutionApiService` directo en `ActionItemObserver:46` y `SendMeetingMinutesJob:48`) | parcial |
| 20 | Exportar tablero/minuta (PDF/CSV) | falta |
| 21 | Metas/objetivos por KPI y semáforo | falta |
| 22 | Caché de KPIs en vivo (`KpiController` 796 líneas, queries directas) | falta |
| 23 | Doc actualizada | parcial |
| 24 | Vista Desempeño con estados vacíos cuando Talento no está instalado | parcial (`Schema::hasTable` en backend, sin prueba) |

**Avance real: 8 hechas + 6 parciales×0.5 = 11 de 24 → ≈ 46 %.**

## 3. Items nuevos
ITEM | KPIs · Pruebas de los 7 tableros de KPIs | A | Crear `tests/Feature/WarRoom/KpiTablerosTest.php` sobre `KpiController::show/raw` (`app/Modules/Addons/WarRoom/Controllers/KpiController.php:17-37`): cada vista (`resumen|finanzas|operaciones|ventas|red|marketing|talento`) responde 200 con la estructura esperada contra la base de pruebas vacía; vista inválida da 404 (regex de `routes.php:28-29`); período `YYYY-MM` explícito. No cambia código de la app. Terminado = `KpiTablerosTest.php` en verde. Decisión recomendada: probar el comportamiento actual sin modificarlo.
ITEM | KPIs · Pruebas del ciclo de vida de una junta | A | Crear `tests/Feature/WarRoom/JuntaCicloTest.php` sobre `MeetingController` (start l.25, nextSection, previousSection, pause, resume, end l.176-195) con usuario inventado con los permisos `warroom.*`: secciones desde plantillas, tiempos, cierre marca pendientes como `skipped`, estados `in_progress/paused/ended`. Mockear `SendMeetingMinutesJob` con `Queue::fake()`. Terminado = `JuntaCicloTest.php` en verde.
ITEM | KPIs · Pruebas de notas e historial de juntas | A | Crear `tests/Feature/WarRoom/JuntaNotasHistorialTest.php` sobre `MeetingNoteController` (index/store) y `MeetingHistoryController` (index/show): nota ligada a sección, historial solo de juntas cerradas, detalle con secciones, notas, asistentes. Terminado = `JuntaNotasHistorialTest.php` en verde.
ITEM | KPIs · Pruebas de planes de ataque y su observer | A | Crear `tests/Feature/WarRoom/ActionItemsTest.php` sobre `ActionItemController` (CRUD) y `ActionItemObserver`: al crear se genera la `Task` con prefijo «War Room:» y `source='warroom'`, `linked_task_id` enlazado; con `Http::fake()`/mock de `EvolutionApiService` (sin enviar WhatsApp real) y responsable sin teléfono no falla. Terminado = `ActionItemsTest.php` en verde.
ITEM | KPIs · Pruebas de insights (caché y respaldo por reglas) | A | Crear `tests/Feature/WarRoom/InsightsTest.php` sobre `InsightsService` (242 líneas) e `InsightsController`: sin IA configurada cae al generador por reglas, se guarda en `warroom_insights_cache`, segunda lectura sale de caché, `regenerate` exige `warroom.insights.regenerate`. Mockear la clase `IA`. Terminado = `InsightsTest.php` en verde.
ITEM | KPIs · Pruebas de warroom:refresh y desempeño | A | Crear `tests/Feature/WarRoom/RefreshYDesempenoTest.php`: `warroom:refresh --skip-insights --period=2026-11` crea una fila en `warroom_kpi_snapshots` con las 7 vistas y repetirlo no duplica (`updateOrCreate`, `RefreshWarRoomCommand.php:64`); `/warroom/api/desempeno` y `/serie` responden vacío sin error si no existe `talento_colaboradores` (`DesempenoController.php:20`). Terminado = el archivo en verde.
ITEM | KPIs · Pruebas JS del tablero | A | Crear `tests/js/warroomUtils.test.mjs` sobre `resources/js/components/module/warroom/utils.js` y las funciones puras de `composables/useKpis.js`/`useMeeting.js` (formato de moneda/porcentaje, variación vs. período anterior, cronómetro). Si una función no es pura, probar solo las que lo son. Terminado = la prueba corre en verde con el runner de `tests/js`.
ITEM | KPIs · Leer el snapshot diario para el histórico de 6 meses | B | Hoy `warroom_kpi_snapshots` se escribe (`RefreshWarRoomCommand.php:64`) pero nada lo lee. Agregar `GET /warroom/api/kpis/{view}/historial` (bajo el permiso existente `warroom.view`, añadiendo la URL a `warroom.view` en `config/route_permission.php:2434`) que devuelve el valor principal de cada vista de los últimos 6 snapshots, y una mini-serie en `ViewResumen.vue`. Sin tabla nueva. Prueba: `tests/Feature/WarRoom/KpiHistorialTest.php`. Decisión recomendada: solo lectura de lo ya guardado; si faltan meses, devolver los que haya.
ITEM | KPIs · WhatsApp de War Room por el gateway único | B | Reemplazar `EvolutionApiService::phoneToJid`+envío directo en `Observers/ActionItemObserver.php:46` y `Jobs/SendMeetingMinutesJob.php:48` por `WhatsAppGateway` (regla «Servicios compartidos únicos» de CLAUDE.md), conservando el mismo texto. Prueba: `tests/Feature/WarRoom/WhatsAppGatewayTest.php` con el gateway falseado. Decisión recomendada: mismo mensaje, mismo destinatario, solo cambia el canal; en dev el envío sigue apagado.
ITEM | KPIs · Alinear permisos de update/destroy de planes de ataque | B | `ActionItemController::update` (l.51) usa `warroom.action_items.assign` y `destroy` (l.72) usa `warroom.meeting.delete`. Documentar y fijar con prueba el comportamiento actual en `tests/Feature/WarRoom/ActionItemsPermisosTest.php` (quién puede editar/borrar) y agregar a los mensajes 403 el nombre del permiso requerido. Sin permisos nuevos ni cambio de quién ve qué. Decisión recomendada: no cambiar los permisos, solo fijar con prueba y mejorar el mensaje.
ITEM | KPIs · Caché corta de los KPIs en vivo | B | `KpiController::show` recalcula en cada petición queries pesadas sobre otros módulos (796 líneas). Envolver `raw()` en `Cache::remember("warroom.kpi.{$view}.{$period}", 300, ...)` solo para períodos distintos del mes actual y 60 s para el actual; el comando `warroom:refresh` salta la caché (`raw` directo). Prueba: `tests/Feature/WarRoom/KpiCacheTest.php`. Decisión recomendada: 60 s para el mes actual, 300 s para meses cerrados; sin invalidación manual.
ITEM | KPIs · Exportar minuta de junta a PDF/CSV | A | Agregar `GET /warroom/api/meetings/{meeting}/exportar` (bajo `warroom.view`, URL añadida a `config/route_permission.php`) que devuelve CSV con secciones, tiempos, notas y planes de ataque, y un botón «Descargar» en `MeetingHistoryView.vue`. Prueba: `tests/Feature/WarRoom/MinutaExportarTest.php`. Decisión recomendada: CSV simple (sin PDF) reutilizando `MeetingHistoryController::show`.
ITEM | KPIs · Metas y semáforo por KPI | B | Agregar a `config/warroom.php` (archivo nuevo, sin tabla) metas por KPI clave (cobranza, tickets abiertos, clientes nuevos) y mostrar en `KpiCard.vue` un borde verde/ámbar/rojo según cercanía a la meta; sin meta definida no cambia nada. Prueba: `tests/js/warroomSemaforo.test.mjs` sobre una función pura `semaforo(valor, meta)` en `utils.js`. Decisión recomendada: metas en config con valores vacíos por defecto (no cambia lo existente).
ITEM | KPIs · Actualizar la documentación del módulo | A | Actualizar `docs/modulos/warroom.md`: corregir que la IA ya va por `App\Modules\Addons\IA\Services\IA` (no HTTP directo), indicar que el snapshot aún no se lee (o ya sí, si el item de histórico se hizo), listar las pruebas `tests/Feature/WarRoom/*` y `tests/js/warroomUtils.test.mjs`, y enlazar esta auditoría. Terminado = doc revisado contra el código. Decisión recomendada: solo docs.

## 4. Decisiones para Irving
Ninguna que toque dinero, llaves, permisos nuevos ni producción. Los items de nivel B cambian comportamiento visible o canal interno pero no quién ve qué; se deciden con la opción recomendada. No se crea item «Decisiones de Irving».
