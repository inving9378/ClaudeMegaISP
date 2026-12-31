# Módulo Mapas y Mapa de red

> Este archivo cubre **dos addons**: `Mapas` (legacy, `/mapas` y `/maps`) y **`MapaRed`** (el mapa vigente, `/mapa-red`). La sección «Mapa de red (addon `MapaRed`)» está al final de la parte de Mapas y es lo que manda hoy; las secciones 1–4 describen el addon legacy y siguen siendo ciertas para él. Revisado contra el código el 2026-12-29 (#3508).

> Mapa GIS de la red FTTH (postes, rutas de fibra, NAPs, cajas, equipos activos/pasivos, clientes) + capa legacy de proyectos/zonas georreferenciadas. `app/Modules/Addons/Mapas/` · slug `addon-mapas` · addon, depende de `core-configuracion`, activo.

**En simple:** es el mapa donde el equipo técnico ve y dibuja toda la red de fibra óptica (postes, cables, cajas, cuadros de distribución) y ubica a cada cliente sobre el terreno.

## 1. Qué es (addon legacy `Mapas`)
Addon que agrupa dos sub-dominios georreferenciales: **Mapas** (infraestructura física FTTH — postes, rutas de fibra, cajas, equipos activos/pasivos, splitters, puertos) y **Geo/Zonas** (capa legacy de proyectos/carpetas con capas, marcadores y rutas, incluida la carga de planos KMZ/KML).

## 2. Para qué sirve
Le da al equipo de red un único mapa interactivo (Leaflet + Google Maps) para trazar y mantener la planta externa de fibra: dar de alta postes, gabinetes, cajas de empalme/distribución (NAP), rutas de fibra y equipos (activos/pasivos, splitters, transceivers), ubicar clientes sobre el mapa y ver las zonas de cobertura. También sirve como bandeja de entrada para importar planos externos en formato KMZ/KML y organizarlos por proyecto/capa.

## 3. Cómo funciona
- **Sub-dominio "Mapas" — infraestructura física FTTH** (`Controllers/Mapas/`, prefix `/mapas`):
  - `MapasController` — controlador central: vista principal (`index`), formularios dinámicos por tipo de objeto (`getForm`/`getDataForm`), alta/edición genérica de objetos del mapa (`objectCreate`/`updatePosition`), ventanas de info, listados para selects y catálogo de cortes de fibra (`fiberCutStore/Update/Destroy`).
  - Controladores por entidad (uno por tipo de elemento del mapa): `PoleController`/`PoleAccessoryController` (postes), `BoxController`/`BoxTypeController`/`BoxInputController` (cajas de distribución/NAP), `SiteController` (sitios de red), `SplitterController` (divisores ópticos), `PortController`/`EquipmentLinkController` (puertos y sus conexiones/fusiones), `ActiveEquipmentController`/`PassiveEquipmentController` (+ sus `*TypeController` de catálogo), `RackController`/`CardController`/`TrayController`/`TransceiverController` (equipo activo en rack), `TrenchController`/`TrenchTypeController`/`TubeController`/`TubeTypeController` (obra civil/ductos), `FiberController`/`BufferController` (hilos y buffers de fibra), `PointController`/`PointAccessoryController` (puntos genéricos), `MaplinkController`/`MapRouteController` (enlaces y rutas trazadas sobre el mapa), `BrandController`/`TableController` (catálogos de marca/tabla).
  - `MapCredentialController` — CRUD de la credencial de mapa (`api_key`, latitud/longitud/zoom por defecto) y el endpoint compartido `renderConfig()`, consumido por cualquier componente que renderice un mapa en el sistema (ver sección 4).
  - Modelos en `App\Models\*` (no en `Mapas/Models/`, que está vacío): `Pole`, `Box`, `BoxInput`, `Site`, `Splitter`, `Port`, `ActiveEquipment`, `PassiveEquipment`, `Tray`, `Transceiver`, `Trench`, `Point`, `PoleAccessory`, `Table`, `Color`, `CutFiber`, `MapCredential`, entre otros.
- **Sub-dominio "Geo/Zonas" — legacy** (`Controllers/Geo/`, prefix `/maps`):
  - `ProyectsController` (`MapProyectRepository`) — árbol de proyectos/carpetas (`MapProyect`); lista clientes con/sin proyecto asignado y zonas de cobertura (`ConnectionsController::zones`).
  - `LayersController` (`MapLayerRepository`, traits `LayerConfig`/`LayerRoutes`) — CRUD de capas (`MapLayer`) dentro de un proyecto: marcadores, coordenadas, rutas de fibra asociadas (`MapLayerRoute`/`MapFiber`), conversión de capas desde proyectos/tickets y clasificación de elementos.
  - `KMZController` — parsea archivos `.kmz`/`.kml` (vía `XMLReader`) y los convierte en capas/marcadores del proyecto.
  - `ConnectionsController`/`DevicesController` — conexiones entre dispositivos de red (`MapDevicePortConnection`) y catálogo de dispositivos (`MapDevice`/`MapDevicePort`).
  - `ServiceBoxController` — asignación/remoción de clientes a una caja de servicio y su puerto.
- **Frontend:** `resources/js/components/module/maps/LeafletMap.vue` (mapa Leaflet reusable) + `ApiKey.vue` (config de credencial); helpers `googleMapsConfig.js`/`googleMapsVariables.js` y composables `useNodeMap.js`/`useMapConnections.js` consumen `renderConfig()` para pintar el mapa con la key/posición configurada.
- **Rutas:** ambas familias (`/maps/*` y `/mapas/*`) declaradas en `Mapas/routes.php` bajo `Route::middleware(['web','auth','check_route_permission'])` (el `web` explícito es necesario porque `loadRoutesFrom()` no aplica ese grupo automáticamente).

## 4. Qué EXPONE / qué CONSUME
**Expone**
- **Rutas** bajo `/mapas/*` (infraestructura FTTH, ~90 endpoints por tipo de entidad) y `/maps/*` (proyectos/capas/KMZ/conexiones/dispositivos/service-box), vista principal `GET /mapas` y `GET /maps/zones`.
- **Permisos** (`maps_view_maps`, `maps_pole_*`, `maps_route_*`, `maps_pack_*` NAP, `maps_cupboard_*` gabinete, `maps_folder_*`/`maps_junction_box_*`/`maps_service_box_*` cajas, `maps_kmz_load/edit/remove`, `maps_change_classification`, entre otros — ver `module.json`).
- **Menú sidebar** "Mapas" (Mapa de Red, Zonas) y tarjeta de administración "Mapas de Red".
- **Servicio de credencial de mapa COMPARTIDO** (designado en CLAUDE.md como único para todo el sistema): `MapCredentialController::renderConfig()` — registrado en `Core/Configuracion/routes.php` como `GET /configuracion/credenciales-google-maps/render-config` — devuelve la `api_key` real (de cliente, viaja al navegador) + posición/zoom por defecto. Lo consumen `LeafletMap.vue`, MegaFamilia y cualquier widget de posición geo del sistema; **nadie más debe montar su propio cliente de Google Maps ni su propia key**.
- **Config section** `/configuracion/credenciales-google-maps` (alta/edición/borrado de la credencial).

**Consume**
- **`ClientMainInformation`** (Clientes) — para listar clientes con/sin proyecto y ubicarlos en el mapa.
- **`Module`** (catálogo `modules`) — resolución de formularios dinámicos por tipo de objeto (`getForm`/`getDataForm`).
- Middleware estándar `check_route_permission` (mismo gating que el resto del sistema, sin verificador propio).

> _Servicios compartidos únicos respetados: Mapas ES el proveedor designado de credenciales/mapas para todo el sistema (no lo consume de otro módulo). No monta cliente HTTP propio de IA ni de WhatsApp. Sin entrada propia en el registro de contratos inter-módulos (`docs/contratos/`) al momento de esta doc._

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._

## Mapa de red (addon `MapaRed`) — el mapa vigente
`app/Modules/Addons/MapaRed/` · slug `addon-mapa-red` · addon activo, etiqueta «beta» en el menú. Trabaja sobre las tablas `mapared_*` (no sobre las `map_*` del legacy). El addon `Mapas` sigue registrado y sus rutas `/mapas` y `/maps` siguen vivas, pero ya no es donde se trabaja la red. Detalle por pantalla en `docs/modulos/mapa-de-red-caja-servicio.md` y `docs/modulos/mapa-de-red-disposicion.md`.

### Pantallas y quién las ve
Todas van por `auth` + `check_route_permission`; el permiso de cada URL sale de `config/route_permission.php`.

| Pantalla | URL | Permiso |
|---|---|---|
| Mapa (árbol lateral, cajas, sites, rutas, cobertura, zonas) | `/mapa-red` | `mapa_red_view` |
| Ficha de caja por QR (con login, nunca pública) | `/mapa-red/c/{codigo}` | `mapa_red_view`; el técnico con solo `mapa_red_medicion_registrar` entra únicamente a la ficha y a sus mediciones |
| Etiquetas imprimibles (QR + nombre + código) | `/mapa-red/cajas/etiquetas` | `mapa_red_view` |
| Catálogos (cables, cajas, conectores, splitters) | `/mapa-red/catalogos` | menú: `mapa_red_catalogo_view`; editar: `mapa_red_catalogo_manage` |
| Catálogo de equipos (marcas, modelos, plantillas de puertos) | `/mapa-red/equipos-catalogo` | `mapa_red_equipos_catalogo_manage` |
| Zonas de cobertura (solo las publicadas + consulta por dirección, sin el mapa de red) | `/zonas-cobertura` | `mapared.zona_cobertura.view` |
| Carta de empalme en PDF | `/mapa-red/empalmes/carta-pdf` | `mapa_red_view` |

- **Lectura y escritura:** `mapa_red_view` sobre la URL no distingue verbo. Por eso cada ruta de `/mapa-red/api/*` que escribe pide además el middleware `mapa_red.escribe:<grupo>` (`Middleware\ExigePermisoEscritura`, grupos y permisos en `Support\PermisoEscritura`), que reutiliza los permisos `maps_*_add/edit/remove` del addon legacy (p. ej. `contenido-site` exige alguno de `maps_site_edit`, `maps_cupboard_edit`, `maps_junction_box_edit`, `maps_service_box_edit`). Fotos, catálogos, sectores, enlaces, cobertura declarada y órdenes traen su propio permiso.
- **Otros permisos del módulo** (todos en `module.json`): `mapa_red.cable.crear_rapido`, `mapa_red_historial_ver`, `mapa_red_trazar`, `mapa_red_fotos_ver/subir/eliminar`, `mapa_red_sectores_manage`, `mapa_red_medicion_registrar` (técnico: registra y corrige sus mediciones de potencia), `mapa_red_medicion_marcar_dudosa` (supervisor), `mapa_red.clientes_sin_ubicacion.ver` (lista y CSV de clientes sin ubicación de una ruta encendida) y los de caja de servicio `mapa_red.caja.*` (ver `route_permission.php`).
- **Menú:** «MAPA DE RED» (Mapa, Catálogos, Catálogo de equipos) y «ZONAS DE COBERTURA»; tarjeta de administración «Mapa de Red». Ya no aplica el texto de `module.json` «pantalla base, sin funcionalidad todavía»: el módulo está completo (la descripción quedó vieja).

### Qué hace el mapa
- Árbol lateral por proyectos y grupos (`/mapa-red/api/arbol/*`, `/projects*`), búsqueda, y una zona por bbox+zoom (conteos por cuadrícula bajo el zoom umbral, puntos desde ahí).
- Sites con racks, equipos (router, switch, splitter, OLT, organizador), puertos, conexiones/latiguillos, entradas de troncales y ODF; cajas de empalme y de servicio (NAP) con vista «Banderas», charola, potencia por hilo, presupuesto óptico, nomenclatura y QR; rutas, cables, hilos, drops, ductos/túneles; sectores inalámbricos; fotos y evidencias; mediciones de potencia; historial; impacto de cortes.
- OLT: los datos de OLT (tarjetas, puertos PON, ONU) se leen de la copia local a través del contrato `FuenteDatosOlt`; hoy la fuente es `smartolt` (`mapared.fuente_olt`). El mapa no habla directo con SmartOLT.
- Cobertura: círculo de cobertura vendible alrededor de cada NAP con puertos libres (`MapaRedCoberturaService`), más zonas de cobertura declaradas y publicadas.
- **API externa de cobertura** (#1159): ver la sección «Consulta pública de cobertura» más abajo; no usa sesión.

### Banderas de `config/mapared.php`
| Bandera (env) | Por defecto | Efecto |
|---|---|---|
| `MAPARED_CINTA_HABILITADA` | `true` | Cinta de herramientas con pestañas; `false` regresa la barra anterior |
| `MAPARED_ARBOL_ESQUELETO` | `true` | Árbol ligero; `false` vuelve al árbol completo de `/projects` |
| `MAPARED_FUENTE_OLT` | `smartolt` | Fuente de datos de OLT |
| `MAPARED_OCULTAR_ADMINISTRAR_CLIENTES` | `true` | Oculta el botón «Administrar clientes» de las cajas |
| `MAPARED_BANDEJA_LLEGADA_HABILITADA` | `true` | Bandeja de llegada nueva en la vista trasera |
| `MAPARED_RUTAS_DOS_COLORES` | `true` | Rutas encendidas en dos colores por tramo |
| `MAPARED_CAJA_IR_OTRO_EXTREMO` | `true` | Botón «Ir al otro extremo» en la caja |
| `MAPARED_CAJA_ZOOM` | `true` | Zoom en la charola de la caja |
| `MAPARED_CAJA_SERVICIO_VISTA_BANDERAS` | `true` | La caja de servicio usa la vista Banderas |
| `MAPARED_FRANJA_DROPS_ENABLED` | `true` | Franja de drops en la caja de empalme |
| `MAPARED_LIBERAR_DEJA_DROP` | `true` | Liberar una salida deja el drop «dejado» en vez de retirarlo |
| `MAPARED_ORDEN_CAPAS` | `true` | Herramienta «Orden de capas» |
| `MAPARED_FLUJO_ANIMADO_ENABLED` / `_PILOTS` | `true` / 4 rutas de ejemplo | Flujo animado en rutas piloto (los ids de ruta de la lista son de la red cargada de producción) |
| `MAPARED_REJILLAS_VISIBLES` | `false` | Rejillas del site; su pantalla se retiró en #2088 (datos y API siguen) |
| `MAPARED_BOTON_EMPALMES_ANTIGUO` | `false` | Botón «Empalmes» del modelo antiguo (`mapared_empalmes`, vacío) |
| `MAPARED_CAJA_MOSTRAR_EQUIPOS` | `false` | Pestaña «Equipos y puertos» de la caja de empalme |
| `MAPARED_CAJA_MOSTRAR_PANELES_ENTRADA` | `false` | Paneles laterales «Entrada» |
| `MAPARED_CAJA_SERVICIO_MOSTRAR_DERIVACION` | `false` | Pestaña «Derivación» de la caja de servicio |
| `MAPARED_LIGADO_AUTOMATICO_NOMENCLATURA` | `false` | Al asignar puerto NAP al cliente, ligarlo en el mapa (deshacer: `mapared:deshacer-ligados-automaticos`) |
| `MAPARED_DROP_AUTOMATICO` | `false` | Crea el drop al ligar por nomenclatura (`MAPARED_DROP_UMBRAL_REVISION_M`=300 marca «revisar») |
| `MAPARED_AUTO_DROP` | `false` | Al activar un servicio de internet, encola `CrearEnlaceServicioActivacionJob` para crear el drop |
| `MAPARED_LIGAR_NOMENCLATURA_CLAVE_CON_DISTRITO` | `false` | La identidad de la caja al ligar incluye el distrito |
| `MAPARED_POTENCIA_AUTO_HABILITADO` | `false` | Lectura automática de potencia por caja (intervalo, ventana horaria, lote y reintentos configurables, `MAPARED_POTENCIA_AUTO_*`) |
| `MAPARED_PERMITIR_APLICAR_PRODUCCION` | `false` | Candado de los comandos de datos fuera de dev (ver abajo); se quita al cerrar la ventana |

Valores numéricos: cobertura `MAPARED_COBERTURA_RADIO_METROS` (300 m), troncales cercanas 200 m (tope 1000), pérdidas ópticas `MAPARED_OPTICA_*` y de caja `MAPARED_CAJA_PERDIDA_*`, margen real contra declarado 1,5 dB, carga de OLT 128 ONU por puerto PON, rack de 42 U. Las claves `MAPARED_CAJA_MOSTRAR_FUSIONES` y `_SINCRONIZAR` **ya no existen** (el código se retiró en #2458). Los defaults «encendido» de varias banderas son de la V1.126: producción arranca igual que dev.

### Comandos
- **Programados** (`app/Console/Kernel.php`): `mapared:potencia-capturar` diario 04:30; `mapared:potencia-auto-capturar` diario 01:00 (no hace nada con `potencia_auto.habilitado=false`); `mapared:potencia-historial-capturar --aplicar` el día 1 de enero, abril, julio y octubre a las 05:30.
- **De datos, a mano** (todos simulan por defecto y escriben solo con `--aplicar`): carga e importación (`mapared:backfill`, `importar-legacy`, `importar-postes`, `importar-limites-municipio`, `zonas-cobertura-copiar`), proyectos a red (`proyectos-a-red`, `reclasificar-proyectos-a-red`, `solo-proyectos-plan`), nomenclatura y clientes (`ligar-nomenclatura`, `ligar-nomenclatura-cajas`, `ligar-clientes-lotes` y su `ligar-clientes-revertir`, `conciliar-nomenclatura`, `limpiar-nomenclatura`, `anotar-dueno-*`, `conector-asumir`, `backfill-conector-tipo`), entradas (`entradas-renumerar`, `entradas-unir`, `entradas-cables-backfill`, `entradas-distancia-recalcular`) y racks (`disposicion-reconfigurar`, `reacomodar-u-rack`).
- **Auditoría, solo lectura:** `cajas-auditar`, `nomenclatura-auditar`, `descuadres-nomenclatura`, `etiquetas-cajas-anomalias`, `huecos-red`, `uniones-sin-dato`, `drops-sin-cliente`, `entradas-fuera-del-trazo`, `cadena-luz-auditar`, `luz-esperada-vs-real`, `validar-presupuesto-optico`, `diagnostico-racks`, `disposicion-inventario`, `comparar-clave-con-distrito`. Además `cajas-qr` (asigna códigos QR con `--aplicar`) y `respaldar-tablas`.
- **Solo para datos de prueba:** `clientes-ficticios`, `caja-prueba`.
- **Candado doble en producción** (#2461, `Support\CandadoAplicarProduccion`): fuera de dev, `--aplicar` exige `MAPARED_PERMITIR_APLICAR_PRODUCCION=true` (temporal), la frase de confirmación en el comando y un respaldo de `mapared:respaldar-tablas` con menos de `respaldo_minutos` (60). Queda registro en `storage/logs/mapared-aplicar-produccion.log`. Ninguna escritura manual en producción sin bitácora previa (regla de CLAUDE.md).

### Salud y ocupación de NAP, y huecos de la red (#4086)
- **`GET /mapa-red/api/naps/salud`** — semáforo de salud de UNA NAP (alimentado por MultiOLT). Pide `puertable_type` y `puertable_id` (id fijo). Solo lectura, bajo `mapa_red_view`. Su versión por lote es `/mapa-red/api/naps/salud-lote`.
- **`GET /mapa-red/api/naps/ocupacion-lote`** — ocupación de puertos de varias NAP en una sola llamada. Pide `puertable_type` y `ids[]` (enteros, al menos uno) y devuelve el semáforo de ocupación de cada una. Solo lectura, bajo `mapa_red_view`.
- **`php artisan mapared:huecos-red [--csv=archivo]`** — auditoría de **solo lectura** (#3195): lista las cajas sin enlazar (`caja_sin_entradas`, `caja_sin_ruta`) y las entradas con ruta pero sin hilos o con buffer incompleto (`entrada_sin_hilos`, `buffer_incompleto`). Complementa a `mapared:uniones-sin-dato`. Imprime una tabla (`caja_id`, `entrada_id`, `motivo`, `detalle`) y el total; con `--csv` escribe el mismo contenido (ruta relativa = `storage/app`). Usa solo ids fijos, sin nombres de clientes, y no corrige nada.

### Criterio de diseño (Irving, 2026-12-16)
Todo cambio nuevo usa identificadores fijos (nunca el nombre), lee OLT/tarjeta/puerto/ONU de la copia local y guarda el vínculo caja–puerto–ONU–cliente en nuestra base. Los cambios de Mapa de red con `modulo=MapaRed` pasan por la compuerta de rendimiento de CLAUDE.md (`RendimientoApiTest`).

### Importador KML / GeoJSON / CSV y sectores (MR-25, MR-26)
Todas las rutas cuelgan de `/api/...` del módulo `MapaRed` (`routes.php`) y comparten el contrato **previsualizar → confirmar**: el primer paso solo lee el archivo y **no escribe nada**; el segundo recibe la misma lista de elementos (el usuario pudo corregir el tipo o marcar `forzar_duplicado`) y es el único que guarda. Las confirmaciones exigen el permiso de escritura `mapa_red.escribe:kmz` (sectores: `sectores`).

| Formato | Previsualizar | Confirmar | Servicio |
|---|---|---|---|
| KML / KMZ | `POST /import/kml/preview` | `POST /import/kml/commit` | `ImportadorRedService` |
| GeoJSON | `POST /import/geojson/preview` | `POST /import/geojson/commit` | `ImportadorRedService` |
| CSV | `POST /import/csv/preview` | `POST /import/csv/commit` | `ImportadorRedService` |

- **Entrada:** campo `file` (multipart). El `commit` recibe `items` (lista ya clasificada) y, opcional, `project_id` (proyecto existente de `mapared_proyects`). Un archivo ilegible responde 400 con `error`.
- **Tipo detectado:** cada elemento sale con un tipo (NAP, caja, poste…) deducido del nombre y de la carpeta; si no se reconoce cae al tipo genérico según su geometría. El CSV puede traer una columna `tipo` que sirve de pista. El usuario lo corrige en la previsualización.
- **Duplicados:** para puntos se busca otro elemento en un radio de 5 m. El duplicado «exacto» se omite al confirmar (reporte con motivo `duplicado`) salvo `forzar_duplicado`; el «cercano» solo se avisa.
- **CSV (más estricto):** detecta solas las columnas lat / lng / nombre / tipo y valida **todo** antes de aceptar; si una fila falla, el preview responde **422** con `errores` por fila y no se importa nada. El `commit` corre en una sola transacción, todo o nada, en lotes de 500.
- **Sectores inalámbricos** (`SectoresController`, `SectorInalambricoImportadorService`): CRUD en `/sectores` y carga masiva por `POST /sectores/import/csv/preview`, `/sectores/import/geojson/preview` y `POST /sectores/import/commit`. Cada sector pide punto (lat/lng) más `azimut_grados` (0–360), `apertura_grados` (mayor a 0, hasta 360) y `alcance_metros` (mayor a 0); acepta alias como `azimut`/`azimuth`, `apertura`/`beamwidth`, `alcance`/`range`. Mismas reglas de error por fila (422).

### Regiones-zona: municipio y puerto PON (#3098, #3251)
Las «regiones-zona» son las capas de `mapared_layers` con `dialog=region`. Todo se liga **por id**, nunca por nombre; las ediciones quedan en el historial del mapa (`MapaRedHistorial`) y piden el permiso de escritura `elemento-edit`.
- **Municipio** (`MunicipioZonaController`): `GET /regiones-zona` (con `?municipality_id=` filtra), `GET /regiones-zona/municipios` (los que tienen zonas y cuántas; con `?todos=1`, el catálogo completo con su estado), `GET /regiones-zona/elementos` (elementos dentro de las zonas dadas, `zonas[]` hasta 1000) y `PUT /regiones-zona/{id}/municipio` con `municipality_id` (o `null` para quitarlo).
- **Puerto PON** (`RegionPuertoPonController`): `GET /regiones-zona/puertos-pon` (puertos PON de las OLT del mapa, para el selector), `GET /regiones-zona/{id}/puerto-pon` y `PUT /regiones-zona/{id}/puerto-pon` con `device_port_id` (o `null`). El vínculo se captura a mano en `mapared_layer_pon_port`; si el puerto no es PON de una OLT del mapa responde 422, y una región sin renglón queda sin puerto.

---

## Consulta pública de cobertura (item #1159, módulo MapaRed)
- `GET /api/externo/cobertura?lat=..&lng=..` con `Authorization: Bearer <clave>` → `{"cobertura": true|false, "distancia_m": 143}`. Para sistemas de fuera (el asistente Sofía, en Vercel). Sin sesión ni cookies.
- Misma regla que el mapa (`MapaRedCoberturaService::consultarPunto`): hay cobertura si la caja con puertos libres más cercana está a `mapared.cobertura.radio_metros` (300 por defecto) o menos. `distancia_m` es a esa caja, redondeada; `null` si no hay ninguna caja con puertos libres. No devuelve nada de la red.
- Claves en `api_externo_claves` (solo la huella sha256; la clave se ve una vez): `php artisan api-externo:clave crear "<nombre>"`, `listar`, `revocar <n>`. Alta y revocación quedan en `activity_log` (`log_name=api_externo`).
- Límites (`config/api_externo.php`): 60 por minuto por clave y 120 por minuto por IP; si se pasan, 429 con `Retry-After`. Errores: 401 sin clave o clave mala o revocada, 422 si faltan `lat`/`lng`.
- En dev el candado de nginx pide contraseña desde fuera de la oficina: para llamarla desde internet contra dev habría que sumar `api/externo` a `deploy/nginx/dev-acceso/server-excepciones.conf` (requiere sudo). Producción (Apache) no tiene ese candado.
