# Auditoría de completitud — Centro de Proyecto (parte de #3609, item #3658)

Fecha: 2026-12-29. Solo lectura del código; sin cambios de app. Addon `addon-centro-proyecto`
(`app/Modules/Addons/CentroProyecto/`, versión 0.1.0), nacido del item #810 (reconstruido en #329).

## Inventario
- Pantallas: una sola, `GET /centro-proyecto` → `CentroProyectoController::index` (`routes.php`, middleware `web`,`auth`),
  vista `views/index.blade.php` (23 líneas): una tarjeta con texto «se construye por fases». No tiene Vue, JS ni datos.
- Endpoints: ninguno más. Sin POST ni API.
- Permisos: `centro-proyecto.view` (module.json y migración `2026_08_19_000000_seed_centro_proyecto_permission_and_registry.php`).
  Se comprueba en el controlador (`abort_unless(... can ...)`, null-safe desde #3450). No se agregan ni cambian.
- Menú y tarjeta de admin: declarados en `module.json`; sidebar legacy en `resources/views/module-sidebar/centro-proyecto.blade.php`.
- Pruebas: ninguna (ni `tests/Feature` ni `tests/js`).
- Documentación: no existe `docs/modulos/centro-proyecto.md`.
- Items previos de la Hoja de Ruta: #329 (reconstruido de #810, completado), #3450 (null-safety, completado).
- Fuentes de datos ya existentes que el módulo prometía mostrar: `App\Services\ServerInfoService` (salud del servidor),
  `App\Services\Finance\Billing\IndicadoresFacturacionService` (KPIs de facturación), tabla `roadmap_items` (Roadmap).

## Funciones: hecha / parcial / falta
| Función | Estado | Nota |
|---|---|---|
| Ruta, permiso, menú y tarjeta de administración | hecha | |
| Pantalla de entrada protegida por permiso | hecha | solo texto |
| Panel «Salud del sistema» (disco, memoria, CPU, última salva) | falta | `ServerInfoService` existe y ya lo usa el Dashboard |
| Panel «Salud de colas y tareas programadas» | falta | |
| Panel «KPIs de negocio» (clientes, cobranza, tickets) | falta | |
| Panel «Mapa de arquitectura» (módulos activos y dependencias) | falta | `module.json` de cada módulo |
| Panel «Superficie de trabajo del Roadmap» (conteos por estado) | falta | `RoadmapItem` |
| Estados de carga / error / vacío | falta | |
| Botón «Actualizar» y hora de última actualización | falta | |
| Componente Vue y registro en `resources/js/registro/` | falta | la vista es Blade puro |
| Pruebas del acceso (200 con permiso, 403 sin él, login sin sesión) | falta | 0 pruebas |
| Pruebas de los endpoints de datos | falta | no hay endpoints |
| Documentación `docs/modulos/centro-proyecto.md` | falta | |
| Texto de la pantalla al día | parcial | promete paneles que no existen |
| Modo oscuro | falta | sin estilos propios |

Hechas 2 · parciales 1 · faltan 12 de 15 → avance real = (2 + 1×0.5) / 15 ≈ **17 %**.

## Items nuevos
ITEM | Proyectos · Endpoint y panel «Salud del sistema» | A | Agregar en CentroProyectoController.php el método `salud()` (GET `/centro-proyecto/salud`, dentro del grupo de routes.php, mismo permiso `centro-proyecto.view` comprobado como en `index`) que devuelve JSON con lo que ya entrega App\Services\ServerInfoService (disco, memoria, CPU, última salva), sin tocar MikroTik, SmartOLT ni escribir nada. Si el servicio falla, responde 200 con `{error: true}`, nunca 500. Decisión recomendada: reutilizar ServerInfoService tal cual, sin crear servicio nuevo. Prueba que lo da por terminado: tests/Feature/CentroProyecto/SaludSistemaTest.php (nuevo, base de pruebas) con caso 200 con permiso y 403 sin él.
ITEM | Proyectos · Endpoint «Salud de colas y tareas programadas» | A | Agregar `colas()` (GET `/centro-proyecto/colas`, mismo permiso) que devuelve solo lectura: trabajos pendientes y fallidos de las tablas `jobs` y `failed_jobs`, y la fecha de la última ejecución de `backup_db:process` leída del log `storage/logs/backup-db-*.log` más reciente. Decisión recomendada: conteos simples, sin listar el contenido de los trabajos (puede traer datos). Prueba: tests/Feature/CentroProyecto/SaludColasTest.php (nuevo) con 2 jobs y 1 failed_job inventados que verifica los conteos 2 y 1.
ITEM | Proyectos · Endpoint y panel «KPIs de negocio» | A | Agregar `kpis()` (GET `/centro-proyecto/kpis`, mismo permiso) con totales de solo lectura: clientes por estado (tabla `client_main_information`), tickets abiertos y facturas del mes leídas de `IndicadoresFacturacionService`. Solo conteos y totales, sin nombres ni datos de personas. Decisión recomendada: reutilizar las mismas consultas del Dashboard sin duplicar lógica (extraer a un método de servicio solo si hace falta). Prueba: tests/Feature/CentroProyecto/KpisNegocioTest.php (nuevo) con 10 clientes inventados (3 Online) y verifica los conteos.
ITEM | Proyectos · Endpoint y panel «Mapa de arquitectura» | A | Agregar `arquitectura()` (GET `/centro-proyecto/arquitectura`, mismo permiso) que lista módulos activos y sus dependencias leyendo `ModuleRegistry` (los `module.json`) agrupados por tipo core/addon. Solo lectura. Decisión recomendada: lista agrupada con dependencias, sin dibujar grafo. Prueba: tests/Feature/CentroProyecto/MapaArquitecturaTest.php (nuevo) que verifica que `addon-centro-proyecto` aparece como addon activo.
ITEM | Proyectos · Endpoint y panel «Superficie de trabajo del Roadmap» | A | Agregar `roadmap()` (GET `/centro-proyecto/roadmap`, mismo permiso) con conteos de `roadmap_items` por `estado_aprobacion` y por `nivel_riesgo`, y los 10 items en curso más antiguos (id y título). Solo lectura, sin cambiar estados. Decisión recomendada: solo conteos y lista corta. Prueba: tests/Feature/CentroProyecto/SuperficieRoadmapTest.php (nuevo) con 3 items inventados en estados distintos y verifica los conteos.
ITEM | Proyectos · Pantalla Vue con los cinco paneles, carga/error/vacío y botón «Actualizar» | A | Crear resources/js/components/module/centroproyecto/CentroProyecto.vue y registrarlo con una línea en un nuevo resources/js/registro/centro-proyecto.js (como `raiz`, ver registro/dashboard.js); usarlo en views/index.blade.php dentro de `<div id="init-vue">`. Cada panel pide su endpoint, muestra «Cargando…», «No se pudo cargar. Reintentar» o «Sin datos», y un botón «Actualizar» con «Actualizado a las HH:MM». La lógica de petición va en un helper `helper/cargarPaneles.js` para poder probarla. Depende de los cinco items de endpoints (se hace después de ellos). Decisión recomendada: paneles con texto y números simples, sin gráficas. Prueba: tests/js/centroProyectoPaneles.test.mjs (nuevo) sobre el helper con un fallo seguido de un éxito. Compilar con bash deploy/circuito/npm-build.sh.
ITEM | Proyectos · Corregir el texto de la pantalla para que diga solo lo que existe | A | views/index.blade.php líneas 14-19 prometen paneles «que se irán habilitando». Tras los items de paneles, reemplazar ese párrafo por la lista real de paneles disponibles; si se hace antes, cambiarlo a «Paneles disponibles: …» según lo ya integrado. Decisión recomendada: texto fijo corto, sin mencionar números de items. Prueba: tests/Feature/CentroProyecto/AccesoCentroProyectoTest.php (nuevo) que verifica que la respuesta no contiene «se irán habilitando».
ITEM | Proyectos · Pruebas de acceso a Centro de Proyecto | A | Escribir tests/Feature/CentroProyecto/AccesoCentroProyectoTest.php (nuevo, base megaisp_test, usuarios inventados): `GET /centro-proyecto` responde 200 con usuario con `centro-proyecto.view`, 403 con usuario sin él y redirige a login sin sesión. Sin tocar rutas ni permisos. Decisión recomendada: un caso por situación; si la prueba del texto va en el mismo archivo, se agrega ahí.
ITEM | Proyectos · Documentar docs/modulos/centro-proyecto.md | A | Crear docs/modulos/centro-proyecto.md siguiendo el formato de docs/modulos/dashboard.md: propósito, ruta, permiso, endpoints (los 5 nuevos), fuentes de datos, pruebas y limitaciones. Solo documentación; si los endpoints aún no existen, documentar lo actual (una pantalla, un permiso) y marcar el resto «pendiente». Decisión recomendada: escribir lo que existe al momento y actualizar con cada item. Prueba: `git grep -n "centro-proyecto.view" docs/modulos/centro-proyecto.md` devuelve resultado y `php artisan route:list --path=centro-proyecto` coincide con las rutas del documento.
ITEM | Proyectos · Modo oscuro y estilos de la pantalla | A | Dar estilos a los paneles con las clases `tc-*` ya usadas por el Dashboard (incluida la variante `tc-dark`) en un `.css` que importe el propio componente CentroProyecto.vue (ver regla de CSS por página). No cambiar quién ve qué. Depende de la pantalla Vue, por eso va después. Decisión recomendada: reutilizar clases existentes, sin colores nuevos. Prueba: tests/js/centroProyectoEstilos.test.mjs (nuevo) que verifica que el componente importa su css y usa solo clases `tc-` o `cp-`.
ITEM | Proyectos · Consolidar permiso y rutas en un solo lugar | A | El permiso se comprueba a mano en el controlador pero la ruta ya va bajo `auth` solamente; verificar contra config/route_permission.php si `centro-proyecto/*` está cubierto por `check_route_permission` y, si no lo está, documentarlo en docs/modulos/centro-proyecto.md con la comprobación explícita en cada método nuevo (sin cambiar quién ve qué). Decisión recomendada: mantener la comprobación explícita en cada método y no agregar permisos. Prueba: tests/Feature/CentroProyecto/PermisosEndpointsTest.php (nuevo) que recorre las 5 rutas de datos y exige 403 sin permiso.

## Para Irving (un solo item, requiere_irving)
DECISIONES | Proyectos · Decisiones de Irving (auditoría de completitud) | B | (1) Alcance real del módulo: recomendado mantener los cinco paneles de solo lectura y no agregar acciones (aprobar, pausar el circuito) desde aquí. (2) Si el menú «Centro de Proyecto» sigue siendo una pantalla propia o se funde con la Torre (`/releases`): recomendado dejarlo propio hasta que existan los cinco paneles. (3) Quién ve los KPIs de negocio: hoy sería quien tenga `centro-proyecto.view`; recomendado crear después `centro-proyecto.kpis.view` aparte porque toca quién ve qué, por eso es tuya.
