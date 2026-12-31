# Auditoría de completitud — Mapa de red (parte de #3609, item #3651)

Fecha: 2026-12-29. Solo lectura: no se cambió código de la app. Datos del inventario medidos en esta rama.

## 1. Inventario (lo que existe)

- **Backend** `app/Modules/Addons/MapaRed`: 353 rutas en `routes.php`, 78 controladores, 88 servicios, 50 modelos, 45 comandos `mapared:*`, 6 vistas Blade (`index`, `catalogos`, `equipos-catalogo`, `zonas-cobertura`, `caja-ficha-movil`, `cajas-etiquetas`) + `empalmes/carta_pdf`.
- **Frontend** `resources/js/components/module/mapared`: ~45 componentes en `components/` + `LeafletMapRed.vue`, catálogos y zonas.
- **Pruebas:** 185 archivos en `tests/Feature/MapaRed` (incluye la compuerta de rendimiento #1320: `RendimientoApiTest`, `RendimientoCajaServicioTest`, `RendimientoDisenadorPuertosTest`) y 39 `tests/js/mapaRed*.test.mjs`.
- **Documentación:** `docs/modulos/mapas.md` (sección Mapa de red), `mapa-de-red-caja-servicio.md`, `mapa-de-red-disposicion.md`.
- **Hoja de Ruta:** 1,549 items del módulo (1,169 completados, 145 listo-para-ver, ~173 aprobados esperando turno, 5 requiere_irving).

## 2. Funciones esperadas y estado

| # | Función | Estado |
|---|---|---|
| 1 | Mapa con árbol lateral, capas, búsqueda, barra de herramientas | hecha |
| 2 | Alta/edición de cajas NAP, empalme, servicio, postes, ductos, drops | hecha |
| 3 | Cables, hilos, asignaciones, empalmes y carta de empalme PDF | hecha |
| 4 | Sites: racks, U, rejillas, ODF, entradas, latiguillos, SFP | hecha |
| 5 | Ruta encendida / trazabilidad de luz y cadena de luz | hecha |
| 6 | Potencia: mediciones, historial, captura automática, esperada vs real | hecha |
| 7 | Ficha de caja por QR, etiquetas, fotos y evidencias | hecha |
| 8 | Nomenclatura automática y conciliación | hecha |
| 9 | Cobertura declarada y zonas de cobertura (admin y consulta pública) | hecha |
| 10 | Catálogos de cables, cajas, conectores, splitters, equipos | hecha |
| 11 | Ligar clientes a puerto/ONU/OLT desde la copia local | hecha |
| 12 | Proyectos → red (paso a red, proyecto activo) | hecha |
| 13 | Importador KML/GeoJSON/CSV y sectores inalámbricos | parcial (funciona, sin pruebas de parsers ni de endpoints CSV/GeoJSON/sectores) |
| 14 | Salud y ocupación de NAP (dashboard, lote) | parcial (sin prueba de `/naps/salud` ni de su documentación) |
| 15 | Presupuesto óptico (servicio y comando) | parcial (sin prueba del servicio) |
| 16 | Comandos de auditoría de solo lectura | parcial (7 sin prueba) |
| 17 | Comandos de potencia programados | parcial (3 sin prueba) |
| 18 | Comandos de datos/limpieza con `--aplicar` | parcial (5 sin prueba de simulación) |
| 19 | Impacto de servicio (MRR) y enlaces de servicio | parcial (`MapaRedEnlaceMrrService` sin prueba) |
| 20 | Pantalla de Orden de caja, etiqueta y propuesta de zona | parcial (3 servicios sin prueba directa) |
| 21 | Estructura de cable, snap y conversión a red | parcial (3 servicios sin prueba directa) |
| 22 | Documentación de importador, regiones-zona y NAP salud | falta |
| 23 | Pruebas JS de asistentes de importación y Zonas admin | falta |

Avance real = (12 hechas + 11 parciales × 0.5) / 23 ≈ **76 %** (funcional ~100 % de lo que el módulo promete; la brecha es cobertura de pruebas y documentación).

## 3. Items nuevos

ITEM | Mapa de red · Pruebas de los parsers y del importador KML, GeoJSON y CSV | A | Alcance: `KmlParserService`, `GeoJsonParserService`, `CsvParserService`, `ImportadorController` (`/mapa-red/api/import/{kml,geojson,csv}/{preview,commit}`, routes.php:440-450). Prueba nombrada: `tests/Feature/MapaRed/ImportadorParsersTest.php` (archivos mínimos inventados creados en la propia prueba; preview no escribe, commit crea las capas y rechaza archivo vacío o mal formado). Decisión recomendada: probar solo preview+commit con 2 elementos inventados por formato; no tocar los parsers.
ITEM | Mapa de red · Pruebas de sectores inalámbricos (CRUD e importación CSV/GeoJSON) | A | Alcance: `SectoresController` (routes.php:534-540) y `SectorInalambricoImportadorService`. Prueba nombrada: `tests/Feature/MapaRed/SectoresInalambricosApiTest.php` (alta, edición, borrado, preview CSV y GeoJSON, commit, y que un usuario sin `mapa_red.escribe:sectores` recibe 403). Decisión recomendada: datos inventados; sin cambiar permisos.
ITEM | Mapa de red · Pruebas de salud y ocupación de NAP | A | Alcance: `NapSaludController` (`/naps/salud`, `/naps/salud-lote`, `/naps/{id}/potencia-instalacion`, `/naps/{id}/potencia-historial`, routes.php:340-343), `NapOcupacionController` y `MapaRedNapOcupacionService`. Prueba nombrada: `tests/Feature/MapaRed/NapSaludOcupacionTest.php` (dashboard con 2 NAP inventadas, lote, actualización de potencia de instalación escribe historial). Decisión recomendada: sin SmartOLT; usa solo la copia local.
ITEM | Mapa de red · Pruebas del presupuesto óptico (servicio y comando) | A | Alcance: `Services/OpticalBudgetService.php`, `PresupuestoCajaController`, comando `mapared:validar-presupuesto-optico`. Prueba nombrada: `tests/Feature/MapaRed/PresupuestoOpticoServicioTest.php` (suma de pérdidas por tramo, splitter y conectores contra un valor calculado a mano; el comando en simulación no escribe). Decisión recomendada: valores de catálogo inventados en la prueba.
ITEM | Mapa de red · Pruebas del impacto por enlace de servicio y su MRR | A | Alcance: `Services/MapaRedEnlaceMrrService.php`, `ImpactoController`, `EnlacesServicioController`. Prueba nombrada: `tests/Feature/MapaRed/EnlaceMrrServicioTest.php` (cliente resuelto por nombre, nunca por id; MRR agregado de 3 enlaces inventados; enlace sin cliente suma cero). Decisión recomendada: clientes ficticios y montos inventados; no leer facturación real.
ITEM | Mapa de red · Pruebas de órdenes de caja, etiquetas y propuesta de zona | A | Alcance: `CajaOrdenesService`, `EtiquetaCajaService`, `CajasZonaPropuestaService` y sus controladores (`CajaFotosOrdenesService` ya tiene prueba, no duplicar). Prueba nombrada: `tests/Feature/MapaRed/CajaOrdenesEtiquetaPropuestaTest.php`. Decisión recomendada: una caja inventada por caso; la propuesta de zona solo se lee, no se aplica.
ITEM | Mapa de red · Pruebas de estructura de cable, snap y conversión de elemento a red | A | Alcance: `CableStructureService`, `SnapService`, `ConvertirElementoARedService`, `ConvertirRedPrincipalController`. Prueba nombrada: `tests/Feature/MapaRed/CableSnapConversionTest.php` (snap a la caja más cercana dentro del radio y no fuera; convertir un elemento de proyecto lo pasa a red sin duplicar). Decisión recomendada: coordenadas inventadas.
ITEM | Mapa de red · Pruebas de los comandos de auditoría de solo lectura sin cobertura | A | Alcance: `mapared:huecos-red`, `cadena-luz-auditar`, `luz-esperada-vs-real`, `diagnostico-racks`, `etiquetas-cajas-anomalias`, `estimar-fusiones-piloto`, `comparar-clave-con-distrito` (carpeta `Console/`). Prueba nombrada: `tests/Feature/MapaRed/ComandosAuditoriaSoloLecturaTest.php` (cada comando corre sobre datos inventados, sale con 0 y no cambia el conteo de filas de las tablas `mapared_*`). Decisión recomendada: una sola prueba parametrizada.
ITEM | Mapa de red · Pruebas de los comandos de captura de potencia | A | Alcance: `mapared:potencia-capturar`, `potencia-auto-capturar`, `potencia-historial-capturar` y `Services/PotenciaAutoService.php`. Prueba nombrada: `tests/Feature/MapaRed/PotenciaComandosTest.php` (con `potencia_auto.habilitado=false` no hace nada; con él encendido y un lector falso inventado guarda una medición; historial sin `--aplicar` no escribe). Decisión recomendada: lector falso inyectado, sin red real ni SmartOLT.
ITEM | Mapa de red · Pruebas de simulación de los comandos con --aplicar sin cobertura | A | Alcance: `mapared:limpiar-nomenclatura`, `anotar-dueno-nomenclatura`, `entradas-distancia-recalcular`, `reacomodar-u-rack`, `solo-proyectos-plan` y `LigadoNomenclaturaService`. Prueba nombrada: `tests/Feature/MapaRed/ComandosSimulacionTest.php` (sin `--aplicar` no cambia nada; con `--aplicar` en la base de pruebas cambia solo lo esperado; el candado de producción `CandadoAplicarProduccion` sigue exigido). Decisión recomendada: solo `megaisp_test`, jamás ejecutar estos comandos contra datos reales.
ITEM | Mapa de red · Pruebas de simulación de importar-legacy y backfill | A | Alcance: `ImportarLegacyCommand` (751 líneas) y `BackfillCommand` (336). Prueba nombrada: `tests/Feature/MapaRed/ImportarLegacyBackfillSimulacionTest.php` (con datos legacy inventados en la base de pruebas, la simulación informa conteos y no escribe; `--aplicar` fuera de dev exige el candado). Decisión recomendada: solo simulación y base de pruebas; la regla de CLAUDE.md sobre escrituras en producción queda intacta.
ITEM | Mapa de red · Documentar importador, regiones-zona, NAP salud y comandos sin mención | A | Alcance: agregar a `docs/modulos/mapas.md` (sección Mapa de red) una subsección por cada una: importador KML/GeoJSON/CSV y sectores, `/regiones-zona` (municipio y puerto PON), `/naps/salud` y `/naps/ocupacion-lote`, y el comando `mapared:huecos-red` hoy sin explicar. Prueba nombrada: `tests/Feature/MapaRed/DocumentacionMapaRedTest.php` (que cada URL citada exista en `routes.php` y cada comando citado esté registrado). Decisión recomendada: texto en español, sin nombres ni datos de clientes reales.
ITEM | Mapa de red · Pruebas JS de los asistentes de importación y de Zonas de cobertura admin | A | Alcance: `ImportKmlWizard.vue`, `ImportCsvWizard.vue`, `ZonasCoberturaAdmin.vue`, `FichaPuertoPon.vue` en `resources/js/components/module/mapared/components`. Prueba nombrada: `tests/js/mapaRedAsistentesImportacion.test.mjs` (mismo estilo que `mapaRedImportsExisten.test.mjs`: importa, monta lógica pura y verifica pasos y mensajes de error). Decisión recomendada: probar solo la lógica extraída, sin montar Leaflet.
