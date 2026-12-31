# Auditoría de completitud — Dashboard (parte de #3609, item #3645)

Fecha: 2026-12-29. Solo lectura del código; sin cambios de app. Módulo core `core-dashboard`
(`app/Modules/Core/Dashboard/`, `resources/js/components/module/dashboard/`).

## Inventario
- Pantallas: `GET /`, `/index`, `/home` → `HomeController::index` (staff: `started-page` con `<dashboard>`; cliente: placeholder).
- Endpoints POST del dashboard (7): tarjetas por estado, tarjeta de texto (facturas/transacciones de hoy), bloques cliente, ticket, finanzas, facturación (FAC-11), servidor.
- Endpoints `/statics/*` (11) en `StaticsController`, consumidos por estadísticas de vendedores (no por el dashboard).
- Permisos `dashboard_view_*` (10, ya en `config/route_permission.php`). No se agregan ni cambian.
- Pruebas: ninguna propia (ni `tests/Feature` ni `tests/js` para HomeController, StaticsController o Dashboard.vue).
- Documentación: `docs/modulos/dashboard.md` (desactualizada en varios puntos, ver tabla).
- Items previos: #492, #530, #1298, #2019 (completados).

## Funciones: hecha / parcial / falta
| Función | Estado | Nota |
|---|---|---|
| Vista staff y vista cliente | hecha | |
| Tarjetas clientes en línea / nuevos / tickets nuevos | hecha | |
| Tarjeta «Dispositivos sin respuesta» | parcial | `Devices.total` nunca se calcula: siempre 0 (HomeController.php:82) |
| Bloque clientes (estados, toca cobrar/suspender) | hecha | |
| Bloque tickets por estado | hecha | |
| Bloque finanzas mes actual vs anterior | hecha | |
| Bloque facturación FAC-11 | hecha | |
| Bloque servidor con refresco | parcial | sin `catch` ni pausa; un error corta el refresco; recarga fija a 500 vueltas; «última salva» muestra un «%» sobrante (HomeController.php, `lastBackupDb . "%"`) |
| Tarjeta de texto facturas/transacciones de hoy | parcial | endpoint y `CardTextDashboard.vue` existen, `Dashboard.vue` no lo usa |
| Estados de carga / error / vacío por bloque | falta | el bloque queda vacío sin aviso |
| Botón «Actualizar» manual y hora de última actualización | falta | |
| Pruebas de endpoints y permisos | falta | 0 pruebas |
| Prueba de la vista Vue | falta | |
| Estadísticas de ventas en el dashboard | falta | `/statics/*` solo las usa vendedores |
| Documentación al día | parcial | dice «registrado en app.js»; hoy es `resources/js/registro/dashboard.js` |
| Modo oscuro | hecha | `tc-dark` |
| Contrato de widgets para otros módulos | falta | deuda declarada en MIGRATION.md; es decisión de arquitectura |

Hechas 9 · parciales 4 · faltan 6 de 19 → avance real = (9 + 4×0.5) / 19 ≈ **58 %**.

## Items nuevos
ITEM | Dashboard · Calcular el total de la tarjeta «Dispositivos sin respuesta» | A | En HomeController.php:82-91 la tarjeta Devices nunca recibe total ni porcentaje (siempre 0). Calcularlos desde la tabla de routers/dispositivos ya usada por «/red/router/listar» (solo lectura; leer su controlador para el campo de estado) con identificador de estado, sin llamar a MikroTik ni SmartOLT. Decisión recomendada: contar los sin respuesta según el estado ya guardado en BD. Prueba que lo da por terminado: tests/Feature/Dashboard/TarjetasDashboardTest.php (nuevo, datos inventados) con un caso de 0 y uno de 2 dispositivos sin respuesta.
ITEM | Dashboard · Quitar el «%» sobrante en «Fecha de última salva de la base de datos» | A | En HomeController.php, getStatsCardServerInDashBoard, la fila «Fecha de Ultima Salva de la Base de Datos» concatena `. "%"` a una fecha. Quitar el «%». Decisión recomendada: solo borrar la concatenación. Prueba: tests/Feature/Dashboard/BloqueServidorDashboardTest.php (nuevo) que simula ServerInfoService y verifica que el total no termina en «%».
ITEM | Dashboard · Refresco del bloque servidor tolerante a errores | A | Dashboard.vue:116-130: getStatsServerCardInDashBoard no tiene try/catch, así que una respuesta 500 detiene el refresco para siempre, y a las 500 vueltas recarga toda la página. Envolver en try/catch, reintentar tras 3 s y 10 s de espera si falla, sustituir `location.reload()` por reiniciar el contador. Decisión recomendada: reintentar sin recargar. Prueba: tests/js/dashboardRefrescoServidor.test.mjs (nuevo, extrae la lógica a helper/refresco.js) con un fallo seguido de un éxito.
ITEM | Dashboard · Estados de carga, error y vacío en cada bloque | A | Dashboard.vue y request.js: hoy un fallo deja el bloque en blanco. Cada request devuelve `{datos, error}`; cada bloque muestra «Cargando…», «No se pudo cargar. Reintentar» o «Sin datos», sin cambiar los permisos que lo muestran. Decisión recomendada: texto simple con la clase del estilo existente `tc-*`. Prueba: tests/js/dashboardEstadosBloque.test.mjs (nuevo) sobre el helper de request.
ITEM | Dashboard · Botón «Actualizar» y hora de última actualización | A | Dashboard.vue: botón que vuelve a pedir tarjetas y bloques (misma lógica de onMounted, extraída a una función `cargarTodo`) y muestra «Actualizado a las HH:MM». Decisión recomendada: botón arriba a la derecha, sin recarga de página. Prueba: tests/js/dashboardActualizar.test.mjs (nuevo) sobre `cargarTodo`.
ITEM | Dashboard · Mostrar la tarjeta de facturas y transacciones de hoy | A | CardTextDashboard.vue y el endpoint `/get-home-statistics-for-text-card-in-dashboard-c` existen pero Dashboard.vue no los usa (requestStatisticsForTextCardInDashBoard sin consumidor). Montarla bajo el permiso ya existente dashboard_view_info_invoice_transaction. Sin permisos nuevos. Decisión recomendada: mostrarla debajo de las tarjetas KPI. Prueba: tests/Feature/Dashboard/TarjetaTextoDashboardTest.php (nuevo) que crea 2 facturas y 1 transacción de hoy y 1 de ayer inventadas y verifica los conteos.
ITEM | Dashboard · Pruebas de los endpoints de tarjetas y bloques de HomeController | A | No hay pruebas de HomeController. Escribir tests/Feature/Dashboard/HomeControllerEndpointsTest.php (nuevo, base megaisp_test, datos inventados): cada POST responde 200 con la estructura esperada para un usuario con el permiso, y 403 para un usuario sin él (usando check_route_permission tal como está). Sin tocar rutas. Decisión recomendada: un caso por endpoint.
ITEM | Dashboard · Pruebas de los porcentajes de clientes y tickets | A | Cubrir la corrección de #492 en HomeController.php:99-117: tests/Feature/Dashboard/PorcentajesDashboardTest.php (nuevo) con 10 clientes (3 Online, 2 Nuevo) y 5 tickets (1 Nuevo) inventados, y el caso de base vacía (sin división entre cero). Decisión recomendada: aserciones exactas 30.0, 20.0 y 20.0.
ITEM | Dashboard · Pruebas del bloque de facturación y finanzas | A | Cubrir getStatsCardFacturacionInDashBoard y getStatsCardFinanceInDashBoard: tests/Feature/Dashboard/BloquesFinanzasDashboardTest.php (nuevo) con facturas y pagos inventados del mes actual y del anterior; verifica claves y valores de IndicadoresFacturacionService contra docs/manual/indicadores-facturacion.md. Decisión recomendada: verificar claves y 2 valores numéricos, no el texto completo.
ITEM | Dashboard · Pruebas de StaticsController (ventas y prospectos) | A | Los 11 endpoints `/statics/*` no tienen pruebas y los usa estadísticas de vendedores. tests/Feature/Dashboard/StaticsControllerTest.php (nuevo) con prospectos y ventas inventados: salesAndProspects, salesByMedium, compareSales (mes actual/anterior), prospectsByStatus, rankingSales, totales y perdidas, con y sin `{id}`. Sin cambiar código. Decisión recomendada: caracterizar el comportamiento actual.
ITEM | Dashboard · Prueba de la vista según rol (staff / cliente) | A | HomeController::index decide entre started-page y started-page-client por isClient(). tests/Feature/Dashboard/VistaInicioPorRolTest.php (nuevo): usuario staff ve la vista con `<dashboard>`, usuario con rol client ve el placeholder, y /home sin sesión redirige al login. Decisión recomendada: aserciones sobre la vista devuelta, no sobre el HTML completo.
ITEM | Dashboard · Actualizar docs/modulos/dashboard.md | A | Corregir en docs/modulos/dashboard.md: registro Vue en `resources/js/registro/dashboard.js` (no app.js), 7 endpoints POST (falta el de facturación FAC-11), 10 permisos con su mapa a ruta (incluye block_server_status, card_identidad_cobertura y block_finance para facturación), los 4 permisos que ya no son deuda, y las limitaciones anotadas en esta auditoría. Solo documentación. Prueba: `git grep -n "app.js" docs/modulos/dashboard.md` no devuelve la frase vieja y las 7 rutas del doc coinciden con `php artisan route:list --path=dashboard-c`.
ITEM | Dashboard · Manejar el usuario sin ningún permiso del dashboard | A | Con un staff sin ningún dashboard_view_*, Dashboard.vue muestra pantalla en blanco. Mostrar un mensaje fijo «No tienes tarjetas asignadas; pide acceso a un administrador», decidido con `allViewHasPermission` que ya se carga. Sin cambiar quién ve qué. Decisión recomendada: mensaje simple dentro del `tc-wrap`. Prueba: tests/js/dashboardSinPermisos.test.mjs (nuevo) sobre la función que decide si hay algún permiso.

## Para Irving (un solo item, requiere_irving)
DECISIONES | Dashboard · Decisiones de Irving (auditoría de completitud) | B | (1) Contrato DashboardWidget para que otros módulos aporten tarjetas: recomendado, hacerlo después de cerrar los items de arriba, con un solo widget piloto. (2) Mostrar las estadísticas de ventas/prospectos (`/statics/*`) en el Dashboard: recomendado NO, mantenerlas en Vendedores. (3) El bloque «servidor» hoy cuelga de dashboard_view_block_finance: recomendado crear aparte dashboard_view_block_server_status en el front (el permiso ya existe en route_permission.php) — toca quién ve qué, por eso es tuya.
