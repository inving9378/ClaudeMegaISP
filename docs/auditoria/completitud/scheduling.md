# Auditoría de completitud — Scheduling (parte de #3609, item #3652)

Fecha: 2026-12-29. Solo lectura del código; no se cambió nada de la app.

## 1. Inventario
- **Código:** `app/Modules/Addons/Scheduling/` (2 controladores: `TaskController` ~800 líneas, `ProjectController` ~165; `routes.php` 58 líneas; `module.json`). Modelos compartidos en `app/Models/` (`Task`, `Project`, `TemplateTask`, `ObservationTask`, `TaskClosure`).
- **Vue:** `resources/js/components/module/scheduling/` (`task/` Listar, Crud, Edit, TableGrid; `project/` Listar, Crud; `calendar/CalendarIndex.vue`; `CrearTareaModal.vue`).
- **Pantallas (GET con vista):** `/scheduling/task`, `/task/crear`, `/task/editar/{id}`, `/task/calendar`, `/task/show-archived`, `/task/horario` (JSON), `/scheduling/project`, `/task-templates` (redirige a Configuración).
- **Endpoints POST:** alta/edición/baja de tarea y proyecto, `table`, `update-task-to-calendar`, `archive`/`unarchive`, notas, adjuntos (subir, bajar, quitar), checklist, notificaciones, equipos del proyecto.
- **Permisos:** `scheduling_*` y `task_*` en `module.json` (incluye `task_export_task`, `module.json:28`).
- **Pruebas:** 7 archivos en `tests/Feature/Scheduling/` (acceso por id, escritura por permiso, calendario por rango y atrasadas, reprogramación, nombre asignado, media de Talento). Pruebas JS: ninguna. Ninguna prueba toca `ProjectController`.
- **Docs:** `docs/modulos/scheduling.md` (vigente).
- **Hoja de Ruta existente:** ~25 items ya hechos (UNI-T B4, E3, F1–F4, D5a, #691/#692/#697/#698, #3549). Abiertos: **#1205** «Retirar Scheduling» (aprobado, no ejecutado), #931 y #2255 (agenda del equipo, Talento).

## 2. Tabla de funciones
| # | Función | Estado |
|---|---|---|
| 1 | CRUD de tareas con asignados, plantilla de descripción y tiempo estimado | hecha |
| 2 | Calendario con arrastrar para reprogramar y carga por rango | hecha |
| 3 | Lo atrasado conserva su fecha (#888) | hecha |
| 4 | Choque de agenda por técnico (`/task/horario`) | hecha |
| 5 | Control por registro y lista blanca de campos (B4) | hecha |
| 6 | Borrado recuperable de tareas (E3) | hecha |
| 7 | Notas/observaciones por tarea | hecha |
| 8 | Adjuntos con streaming de video | hecha |
| 9 | Checklist de verificación | hecha |
| 10 | Archivar / desarchivar | hecha |
| 11 | Notificaciones a asignados | hecha |
| 12 | Proyectos con equipos y usuarios por proyecto | hecha |
| 13 | Pestaña «Tareas» en la ficha del cliente | falta: `module.json:119-123` declara `SchedulingClientTab` pero no existe el componente |
| 14 | Exportar tareas (permiso `task_export_task`) | falta: el permiso existe, no hay ruta ni botón |
| 15 | Borrado de proyecto | parcial: `ProjectController::destroy` (l.103) borra sin revisar tareas ligadas y sin permiso por registro |
| 16 | Pruebas de proyectos (alta, edición, baja, equipos, usuarios) | falta |
| 17 | Pruebas de notas, archivar/desarchivar y checklist | parcial: no hay archivo propio |
| 18 | Pruebas de adjuntos (subir, bajar, quitar, rango de video) | parcial: solo acceso por id |
| 19 | Pruebas de notificaciones (`read`/`unread`, `sendNotifications`) | falta |
| 20 | Pruebas del choque de agenda `/task/horario` y la plantilla de descripción | parcial |
| 21 | Pruebas JS de calendario, listado y helper | falta (`tests/js` sin Scheduling) |
| 22 | Vista de agenda por técnico (semana) | parcial: calendario general con filtros, sin vista por técnico |
| 23 | Tareas recurrentes | falta |
| 24 | Aviso de tareas por vencer/atrasadas al asignado | parcial: atrasadas se ven; no hay recordatorio |
| 25 | Documentación de flujos y pruebas | parcial: doc sin flujos ni tabla de pruebas |
| 26 | Guía de JARVIS del módulo | falta (`asistente:aprender scheduling`) |
| 27 | Retiro del módulo (#1205) frente a su uso real | parcial: decisión abierta, ver sección 4 |

**Avance real: 12 hechas + 8 parciales×0.5 + 7 faltan×0 = 16 de 27 ≈ 59 %.**

## 3. Items nuevos
ITEM | Scheduling · Pruebas del CRUD de proyectos | A | Crear `tests/Feature/Scheduling/ProyectosCrudTest.php` sobre `ProjectController` (`routes.php:21-30`): alta, edición, baja, `table`, `usersForProject` y `syncTeams`/`getTeams` (l.124-165). Datos inventados y base de pruebas. Terminado = ese archivo en verde. Decisión recomendada: la prueba solo fija el comportamiento actual, sin tocar el controlador salvo que revele un fallo real.
ITEM | Scheduling · No borrar proyectos con tareas ligadas | B | `ProjectController::destroy` (l.103-107) hace `delete()` sin revisar `tasks.project_id`. Rechazar con mensaje claro si el proyecto tiene tareas (activas o archivadas) y conservar el borrado si está vacío; mismo patrón de mensaje que `TaskController::destroy` (l.458). Terminado = `tests/Feature/Scheduling/ProyectoBorradoTest.php` en verde (con tareas: rechaza; vacío: borra). Decisión recomendada: bloquear, no archivar el proyecto; sin permisos nuevos.
ITEM | Scheduling · Pruebas de notas, archivar y checklist de tareas | A | Crear `tests/Feature/Scheduling/NotasArchivadoChecklistTest.php` sobre `addNote`, `getNotesByTask`, `archive` (fuerza `status=Done`, l.535), `unArchive` (l.551) y `getListTemplateVerification` (l.474). Terminado = archivo en verde. Decisión recomendada: incluir el caso de usuario sin acceso a la tarea (404/403 como en `AccesoTareasPorIdTest`).
ITEM | Scheduling · Pruebas de adjuntos de tarea | A | Crear `tests/Feature/Scheduling/AdjuntosTareaTest.php` sobre `uploadFile` (l.709), `download` (l.614) y `removeFile` (l.767) usando `Storage::fake`: tipo permitido, tipo rechazado, descarga del dueño, `Range` de video (`streamVideo`, l.683) y borrado. Terminado = archivo en verde. Decisión recomendada: archivos de bytes inventados, nada de fotos reales.
ITEM | Scheduling · Pruebas de notificaciones de tareas | A | Crear `tests/Feature/Scheduling/NotificacionesTareaTest.php`: crear una tarea con asignados dispara `Task::sendNotifications()` (un `TaskNotification` por usuario), `readNotification` (l.585) marca y redirige, `unreadNotification` (l.609) desmarca; el que no está asignado no recibe. Terminado = archivo en verde. Decisión recomendada: `Notification::fake()`.
ITEM | Scheduling · Pruebas del choque de agenda y la plantilla de descripción | A | Crear `tests/Feature/Scheduling/HorarioChoqueTest.php`: `GET /scheduling/task/horario` (l.207) valida `fecha`/`user_id`, devuelve las franjas ocupadas y `store` rechaza una tarea que choca (`agendaDelTicket`, l.180); y `store` con plantilla de descripción (`DocumentTemplateService`). Terminado = archivo en verde. Decisión recomendada: reutilizar los datos de `ReprogramacionOrdenesTest`.
ITEM | Scheduling · Pruebas JS del calendario y el listado de tareas | A | Crear `tests/js/schedulingTareas.test.mjs` con el estilo de `tests/js/fichaArticulo.test.mjs`: extraer a funciones puras (sin cambiar comportamiento) lo que `resources/js/components/module/scheduling/task/helper.js` y `calendar/CalendarIndex.vue` calculan (colores por estado, agrupación por día, formato de rango). Terminado = el archivo corre en verde con el runner de `tests/js`. Decisión recomendada: solo funciones puras; no se prueba Quasar.
ITEM | Scheduling · Pestaña «Tareas» en la ficha del cliente | B | `module.json:119-123` declara `client_tab` con `SchedulingClientTab` y permiso `scheduling_task_view_task`, pero el componente no existe, así que la pestaña no aparece. Crear `resources/js/components/module/scheduling/SchedulingClientTab.vue` (lista de solo lectura de las tareas del cliente por `client_main_information_id`: título, estado, fecha, asignado), registrarlo en `resources/js/registro/` (global) y un endpoint GET bajo el permiso ya existente. Terminado = `tests/Feature/Scheduling/TareasDeClienteTest.php` en verde (solo las del cliente, filtradas por `TaskDatatableHelper`) y `bash deploy/circuito/npm-build.sh` limpio. Decisión recomendada: solo lectura, máximo 50 tareas; si #1205 retira el módulo, este item se cancela (ver sección 4).
ITEM | Scheduling · Exportar tareas a CSV | A | El permiso `task_export_task` (`module.json:28`) existe sin ruta. Agregar `GET /scheduling/task/exportar` en `routes.php` (junto a l.37-56) con los mismos filtros y alcance de `TaskDatatableHelper` (sin `task_view_full_task` solo las propias), mapeado en `config/route_permission.php` al permiso existente. Terminado = `tests/Feature/Scheduling/ExportarTareasTest.php` en verde (cabecera, filas, filtro por estado, sin permiso 403). Decisión recomendada: CSV con punto y coma, UTF-8 con BOM, tope de 5,000 filas, sin datos de contacto del cliente.
ITEM | Scheduling · Agenda semanal por técnico | B | El calendario (`/scheduling/task/calendar`) mezcla a todos. Agregar el filtro «Técnico» con vista semana de solo lectura reutilizando `showCalendar` (l.491) y el filtro `user_id` que ya usa `horario` (l.207); sin ruta ni permiso nuevo. Terminado = `tests/Feature/Scheduling/AgendaPorTecnicoTest.php` en verde (solo tareas del técnico en el rango) y build limpio. Decisión recomendada: sin arrastrar en esa vista; quien no ve todas solo se ve a sí mismo.
ITEM | Scheduling · Aviso de tareas por vencer | B | Hoy lo atrasado se ve pero nadie recibe aviso. Agregar el comando `scheduling:avisar-por-vencer` (`app/Console/Commands/Active/`) que notifique, con `Task::sendNotifications()`, a los asignados de tareas `ToDo`/`InProgress` que vencen en las próximas 24 h, una sola vez por tarea (marca en `task_notifications`), registrado en `app/Console/Kernel.php` apagado por defecto detrás de un interruptor de `config/`. Terminado = `tests/Feature/Scheduling/AvisoPorVencerTest.php` en verde (avisa una vez, no avisa a archivadas ni hechas). Decisión recomendada: interruptor apagado; sin WhatsApp, solo la notificación interna.
ITEM | Scheduling · Ampliar la documentación con flujos y pruebas | A | Ampliar `docs/modulos/scheduling.md` con una sección «Flujos» (crear proyecto y tarea, reprogramar en calendario, archivar, adjuntar evidencia) y una tabla «Pruebas por función» que apunte a `tests/Feature/Scheduling/` y a las pruebas nuevas; aclarar el estado de `client_tab` y de #1205. Terminado = documento commiteado sin referencias rotas (`git grep` de cada ruta citada).
ITEM | Scheduling · Regenerar la guía de JARVIS del módulo | A | Correr `php artisan asistente:aprender scheduling` tras la doc anterior y commitear solo `resources/asistente/guia/modulos/scheduling.md` y `_temas.md` si cambian (nunca editar el .md a mano). Terminado = guía commiteada. Decisión recomendada: si la llave de IA no está en dev, dejar la nota y no inventar contenido.

## 4. Decisiones para Irving
1. **#1205 «Retirar Scheduling» (aprobado, sin ejecutar) frente a completar el módulo.** Los items de arriba asumen que el módulo sigue vivo: otros addons (Talento, Tickets, WarRoom, MegaFamilia) escriben en `tasks`. Recomendada: conservar Scheduling y que #1205 no avance hasta que Irving lo decida; las pruebas nuevas protegen la tabla compartida en cualquier caso.
2. **Tareas recurrentes (función 23).** Recomendada: no construir hasta que Irving lo pida.
3. **Recordatorios por WhatsApp de tareas.** Recomendada: solo notificación interna; WhatsApp va por el gateway único y es decisión de producto.
