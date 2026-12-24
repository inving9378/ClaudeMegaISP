# Propuesta: retirar el módulo «Mapas» (addon-mapas) — item #2872

**Estado:** propuesta para decisión de Irving. **No se borró ni se cambió nada** (ni rutas, ni tablas, ni prod).
Origen: #1272 q4 → #1879. Insumos previos: `docs/bitacora/2026-11-14-item-1272.md` (#1587 medición, #1588 inventario, #1589 faltantes, #1590 medición Mapa de Red).
Conteos re-medidos en dev (BD `megaisp`) el 2026-12-12.

## 1. Qué es lo que se retiraría

- Addon `app/Modules/Addons/Mapas/` (slug `addon-mapas`, v1.0.0): 305 líneas de rutas, ~177 rutas `maps/*` y `mapas/*`, 31 controladores (`Controllers/Geo`, `Controllers/Mapas`), 44 permisos `maps_*`.
- Vistas: `resources/views/meganet/module/mapas/**` (~45 parciales Blade), `resources/views/module-sidebar/mapas.blade.php`.
- Frontend: `resources/js/components/module/maps/` (`LeafletMap.vue`, `ApiKey.vue`, `helper/*`).
- Modelos/repos/traits legacy: `app/Models/Map*.php`, `app/Repositories/*` de postes/zanjas/cajas/etc., `app/Http/Traits/Maps/*`, `app/Services/MapService.php`.

## 2. Tablas `map_*` (dev, hoy) vs. su espejo `mapared_*`

| Legacy | Filas | Espejo | Filas |
|---|---|---|---|
| map_layers | 7,124 | mapared_layers | 7,051 |
| map_layers_routes | 2,416 | mapared_layers_routes | 2,322 |
| map_proyects | 1,821 | mapared_proyects | 1,797 |
| map_devices | 10,070 | mapared_devices | 9,779 |
| map_devices_ports | 21,304 | mapared_devices_ports | 23,108 |
| map_devices_ports_connections | 9,468 | mapared_devices_ports_connections | 9,194 |
| map_fibers | 18,816 | mapared_fibers | 19,138 |
| map_fibers_cut | 4,166 | mapared_fibers_cut | 5,852 |
| map_ports / map_links / map_routes | 17 / 0 / 0 | — | — |

Los espejos son copias independientes que ya divergen (±5 % o más): **no son vistas**. Mapa de Red lleva su propia vida (cortes: 5,852 vs 4,166).

## 3. Consumidores fuera del módulo (grep app/ resources/ routes/ config/)

Dependencias **vivas** que bloquean un borrado directo:

1. `app/Modules/Addons/MapaRed/Console/ImportarLegacyCommand.php`, `UnionesSinDatoService.php` y migraciones `mapared_mirror_tables` / `mapared_hilos`: leen `map_*` para el backfill/importación.
2. `app/Modules/Addons/SmartImportExport/Services/SmartImportService.php`: importa a `map_devices`, `map_layers`, `map_fibers`, etc. (módulo `'Mapas'`, líneas ~91-99, 405, 622).
3. `app/Services/Client/ClientDeletionService.php`: limpia `map_ports` / `map_devices_ports` al borrar un cliente.
4. **Helpers compartidos de `resources/js/components/module/maps/helper/`** (p. ej. `sharedMapInit`) los importan Flotas (`FleetMap`, `FleetGeofence*`), `ClientsToPromotionComponent`, `olts/OltRedMap.vue`, `composables/useNodeMap.js` y **`mapared/helper/estadoMapaRed.js`**: hay que mudarlos antes de borrar `module/maps/`.
5. `app/Modules/Core/Configuracion/routes.php:31` importa `Addons\Mapas\Controllers\Mapas\MapCredentialController` (credenciales Leaflet) — la ruta vive en Configuración.
6. Permisos/menú: `config/route_permission.php`, `config/module/administration/permission/constants.php`, `rol/helper/constants.js`, `AdminPanel.vue`, `sidebar.blade.php`, `PostLoginRedirectService` (`/mapas` → `maps_view_maps`), `DevToolsController`, `config/roadmap_modulos.php`, `routes/web.php` (comentarios).
7. Guía de JARVIS `resources/asistente/guia/modulos/mapas.md` (regenerar con `asistente:aprender` tras el retiro).
8. Los controladores de `MapaRed` (`Layers/Devices/Connections/Proyects/ServiceBox/KMZ`) son «espejo» de los de Mapas (solo comentarios; ya apuntan a `mapared_*`). `LeafletMapRed.vue` **ya no** llama a `/maps/*` ni `/mapas/*` (grep sin coincidencias).

## 4. Lo que Mapas hace y Mapa de Red aún no (de #1589)

Cortes de fibra físicos (`fiber_cut`), zanjas y tipos, tubos y tipos, accesorios de poste/punto, postes como objeto propio, enlaces compartibles (`map_link`), charolas, transceptores, CRUD de tipos de equipo activo/pasivo y tarjetas, fusiones/splitters desde ficha, ventana de info, proyectos (`map_proyect`), credenciales de mapa, posición en sesión. Los puntos 1-4 y 7 parecen planta externa que **hoy solo vive en Mapas**. Retirar antes de decidir esto pierde funcionalidad.

## 5. Plan de respaldo (prerrequisito, a ejecutar solo con visto bueno)

Escritura/borrado en prod exige bitácora previa (CLAUDE.md). Plan, sin ejecutar:

1. **Dev** (q2 elegida): `mysqldump megaisp $(tablas map_*) | gzip` a `/var/backups/mysql/map-legacy-<fecha>.sql.gz` (fuera del repo), `gzip -t`, `sha256sum`, entrada en `docs/bitacora/`.
2. **Prod**: lo corre Irving o sesión abierta en `.108` (q3 elegida), con el mismo dump + checksum, antes de cualquier migración. El circuito no toca prod.
3. **Auditoría de datos** (q4 elegida): tabla comparativa de filas de `map_*` sin equivalente en `mapared_*` (por id/coordenadas) para decidir qué se migra y qué se descarta, presentada a Irving antes del retiro.
4. La migración de retiro (cuando toque) sería aditiva en espíritu: `down()` que restaure desde el dump; **no** `DROP` hasta fin del periodo de prueba.

## 6. Recomendación

Lo elegido por Irving en q1: **retiro por fases, reversible**:

- **Fase 0 (condición previa):** decidir qué de la sección 4 se porta a Mapa de Red o se abandona; auditar datos (5.3); mover `sharedMapInit` y la ruta de credenciales Leaflet fuera de Mapas; reapuntar SmartImport y `ClientDeletionService` a `mapared_*` (o dejar `map_*` solo-lectura).
- **Fase 1:** ocultar menú, `maps_view_maps` del redirect y de los roles, detrás de un flag (`config`), sin borrar código ni tablas. Observar uso (logs de las rutas `/mapas`) un periodo acordado.
- **Fase 2:** si nadie lo usa y Mapa de Red cumple metas, borrar rutas/vistas/código (Git lo conserva). Tablas `map_*` se quedan.
- **Fase 3 (solo decisión explícita de Irving):** `DROP` de `map_*` en dev y luego prod, con el respaldo de la sección 5 verificado.

**Mapa de Red vs metas (q2/q3):** en #1590 Mapa de Red NO cumple tal cual: el arranque pesa ≈12 MB (meta <500 KB por carga, ×24), potencia de caja 13 SQL (meta <10) y búsqueda 6 SQL (meta <6). Se debe conservar y mejorar Mapa de Red (q3) y remedir antes de la Fase 2; la columna «Mapas» de esa tabla quedó pendiente de #1587.

**Decisión pedida a Irving:** ¿autorizas arrancar la Fase 0 (auditoría + respaldo dev + desacoplar consumidores)? La Fase 3 requiere un visto bueno aparte.
