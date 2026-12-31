# Módulo Gestión de Red

> Gestión de routers MikroTik, OLTs/ONUs de fibra y subredes IPv4. `app/Modules/Addons/GestionRed/` · slug `addon-gestion-red` · addon, sin dependencias, activo. Revisado contra el código el 2026-12-29 (#3500).

**En simple:** es el panel donde el equipo técnico controla los routers, las cajas de fibra óptica (OLTs) y los aparatos de internet de los clientes (ONUs), y organiza las direcciones IP de la red.

## 1. Qué es
Addon que agrupa cuatro áreas de infraestructura de red del ISP: **Router** (integración con MikroTik RouterOS), **Network/IPv4** (subredes y pools de IP), **OLTs/ONUs** (fibra GPON/EPON; SmartOLT es hoy el conector principal y hay una OLT Huawei por Telnet) y dos reportes de control: **Sync Mikrotik** y **Discrepancias SN**.

## 2. Para qué sirve
Le da al equipo técnico un solo lugar para: sincronizar y administrar los routers MikroTik que controlan el ancho de banda de los clientes, dar de alta y monitorear OLTs y ONUs (altas, reinicios, resincronización, señal óptica, VLANs, interrupciones PON, baja de una OLT), llevar el control de las subredes IPv4 e IPs asignadas, ver qué servicios no lograron sincronizarse con su router y detectar series (SN) de módem mal capturadas contra lo que reporta la OLT.

## 3. Pantallas y rutas

| Pantalla | Ruta | Permiso que la protege |
|---|---|---|
| Routers (listado, alta, edición) | `/red/router/listar`, `/crear`, `/editar/{id}` | `router_view_router`, `router_add_router`, `router_edit_router`, `router_delete_router` |
| Red IPv4 (subredes, IPs de una subred, calculadora) | `/red/ipv4/listar`, `/crear`, `/ver/{id}`, `/calculator` | `ipv4_view_ipv4`, `ipv4_add_ipv4`, `ipv4_edit_ipv4`, `ipv4_delete_ipv4` |
| Sync Mikrotik (servicios pendientes o fallidos + reintento manual) | `/red/mikrotik-sync` | `mikrotik_sync_view_dashboard`; reintentar: `mikrotik_sync_retry` |
| Discrepancias SN (3 pestañas + CSV) | `/red/discrepancias-sn` | `red.discrepancias.ver` |
| Panel de OLTs | `/olts` | `olt_view` |
| Dashboard de OLTs (interrupciones PON, estado de ONUs) | `/olts/dashboard` | `gestion-red.olts.ver` |
| Mapa de red de fibra | `/olts/mapa-red` (capas en `/olts/geo-capas`) | `gestion-red.olts.ver` |

Rutas MikroTik sin prefijo `red` (acciones del router en vivo; permiso `router_edit_router`): `/status-by-router/{id}`, `/remove-rules-by-router/{id}`, `/create-rules-by-router/{id}`, `/request-clone-client-to-mikrotik/{id}`.

## 4. Cómo funciona
- **Network / IPv4** (`Controllers/Network/`): `NetworkController` (subredes con cálculo de rango), `NetworkIpController` (IPs de una subred), `Ipv4CalculatorController` (calculadora CIDR sin guardar nada).
- **Router (MikroTik)** (`Controllers/Router/`):
  - `RouterController` — CRUD de routers.
  - `MikrotikController` — conexión a RouterOS con `App\Services\MikrotikService`: estatus, crear/quitar reglas, clonar cliente. Lanza los jobs `MikrotikRulesJob`, `MicrotikDeleteRulesJob` (`app/Jobs/Mikrotik/`) y `RectifyClientsInRouterJob` (`app/Jobs/`).
  - `MikrotikConfigController` — configuración por router.
  - `MikrotikItemToExcecuteActionController` — cola de acciones pendientes contra un router.
  - `MikrotikSyncController` — pantalla **Sync Mikrotik** (lista los servicios con `mikrotik_sync_status` pendiente o fallido y deja reintentar uno).
- **OLTs/ONUs** (`Controllers/OLTs/`):
  - `OLTsController` — panel, dashboard de interrupciones, zonas, tipos de ONU, VLANs, tarjetas, puertos, ONUs no configuradas y acciones sobre ONU (habilitar/deshabilitar, reiniciar, resincronizar, mover).
  - `OLTsOnuController` — operaciones de una ONU: crear, sincronizar, IP, puertos ethernet/wifi, VLANs, VoIP, tipo, credenciales web, CATV, gráficas, prueba de velocidad (`/olts/onus/velocidad/{id}`) y configuración en ejecución.
  - `OltServicioController` — **pantalla nueva «ONUs configuradas»** sobre la copia local (`/olts/servicio/onus*`: listado, filtros, ficha, sincronizar, reiniciar, cambiar perfil, estado de la acción). Las acciones corren como job (`Olt/Jobs/EjecutarAccionOlt`) con reintentos. Se enciende o apaga con `OLTS_PANTALLA_ONUS_NUEVA` (por defecto encendida; apagada vuelve la pantalla anterior).
  - `OLTsProvisionController` — vista previa del aprovisionamiento de una ONU nueva (`/olts/provision/preview`).
  - `OltBajaController` + `Services/BajaOltService` — baja lógica y reactivación de una OLT (`/olts/settings/olts/{id}/baja` y `/reactivar`, lista en `/olts-bajas`). Solo marca la fila de la OLT: no borra ONUs, tarjetas ni puertos y no habla con el equipo.
  - Catálogos: `OLTsCardsController`, `OLTsPonPortsController`, `OLTsUplinkPortsController`, `OLTsVlansController`, `OLTsZonesController`, `OLTsODBsController`, `OLTsTypeONUsController`, `OLTsProfilesController`, `OLTsBillingController`.
  - `OLTsConfigController` — credenciales SmartOLT (guardar, probar conexión, importar inventario) en `/olts/settings/smartolt-config*`.
  - `OltGeoController` — capas del mapa de red.
- **Capa propia de OLTs** (`Olt/`): contrato `Contratos/ConectorOlt` y su vocabulario, estados normalizados (`Estados`), `ResultadoOlt` y `ServicioOlt`. El conector activo se declara en `config/olts.php` → `conector` (hoy `ConectorSmartOlt`); uno nativo se enchufa implementando el contrato. Los datos se leen de la copia local (`olt_onus` y tablas relacionadas), no directo de SmartOLT.
- **Servicios**: `OltAlertService` (alertas de interrupción PON), `OltLecturaSshService` (lectura SSH de solo lectura, ver banderas), `DiscrepanciaSnService` (compara `client_additional_information.modem_sn` contra `olt_onus.sn`; categorías `no-normaliza`, `difiere-olt`, `sin-cliente-activo`), `BajaOltService`.
- **Modelos**: `Olt`, `OltOnu`, `OltCard`, `OltPonPort`, `OltUplinkPort`, `OltVlan`, `OltZone`, `OltOdb`, `OltTypeONU`, `OltSpeedProfile`, `OltUnconfiguredOnu`, `OltInterruptionPon`, `OltBilling`, `OltAccion`, `OltSmartoltConfig`, `OltCredencial`, `OltLectura`, `OltLecturaConfig`.

## 5. Comandos y tareas programadas

| Comando | Cuándo corre (`app/Console/Kernel.php`) | Qué hace |
|---|---|---|
| `app:mikrotik-sync-command` | cada 5 min | Sincroniza clientes y estados con los routers |
| `mikrotik:sync-consumption` | cada 10 min | Consumo por cliente |
| `mikrotik:sync-ping` | cada 5 min, si `metricas.ping_legacy_activo` | Ping a clientes |
| `mikrotik:sync-ping-externo` | cada 5 min, si `ping_externo.enabled` | Ping externo |
| `mikrotik:reintentar-sync` | cada 30 min | Reintenta servicios que quedaron pendientes o fallidos (ver `config/mikrotik.php` → `retry`) |
| `smartolt:sync-critical {--only=}` | cada 10 min; el candado dura `SMARTOLT_SYNC_LOCK_MINUTES` (15) | Señales, estados, temperaturas, no configuradas e interrupciones; al final corre `OltAlertService` |
| `smartolt:sync-inventory {--only=} {olt?}` | diario 05:00 | OLTs, tarjetas, VLANs, zonas, perfiles, tipos, ONUs, ODBs, puertos y facturación |
| `smartolt:sync-clients-with-ont` | diario 05:30 | Liga clientes con su ONU |
| `smartolt:sync-promotions` | cada hora | Revierte promociones vencidas |
| `gestionred:sync-huawei {olt_id?}` | cada 10 min | Inventario y señales de las OLT Huawei por Telnet (una sesión por corrida) |
| `olts:dedupe-onus`, `olt:cifrar-password-onus`, `olt:huawei:probe*`, `multiolt:w3-write` | a mano | Mantenimiento y pruebas; revisar antes de correr |

## 6. Banderas y configuración
- **`config/olts.php`**: `conector` (clase del conector de OLT), `pantalla_onus_nueva` (`OLTS_PANTALLA_ONUS_NUEVA`, default `true`), `acciones.intentos` (3) y `acciones.espera_segundos` (30 y 120).
- **`config/red.php`** (solo lectura de red): `solo_lectura` (`RED_SOLO_LECTURA`; sin definir se pone solo fuera de producción y MikroTik, SmartOLT y la OLT Huawei rechazan todo cambio) y `routers_reales_en_dev` (`RED_ROUTERS_REALES_EN_DEV`, default `false`: dev lee los routers reales).
- **`config/mikrotik.php`**: `retry.*` (`MIKROTIK_RETRY_SYNC_ENABLED`, `…_BATCH_LIMIT`, `MIKROTIK_RETRY_PENDING_AFTER_MIN`, `MIKROTIK_RETRY_SYNC_CIRCUIT_BREAKER`), `reconnect_sync.*` (`MIKROTIK_RECONNECT_SYNC_ENABLED`, `…_BATCH_LIMIT`), `enforce_input_drop_rest` (`MIKROTIK_ENFORCE_INPUT_DROP_REST`), listas de acceso de administración (`MIKROTIK_MANAGEMENT_ALLOWLIST_WINBOX/SSH/MONITOREO`) y el router de laboratorio de dev (`MIKROTIK_DEV_LOGIN`, `MIKROTIK_DEV_PASSWORD`).
- **`config/services.php`** → `smartolt.sync_lock_minutes`.
- **En base de datos**: `olt_smartolt_config.alertas_olt_activas` (alertas PON; apagada = solo registra en el log, no notifica) y `alertas_rol_destino`; `olt_lectura_config.activa` (interruptor global de la lectura SSH de OLTs; apagado por defecto).
- **Ambiente**: `ROUTER_LOCAL` y `CONECTION_MIKROTIK` (este último ya leído en `config/megafamilia.php`).

## 7. Quién puede qué

Permisos declarados en `module.json`: `ipv4_*` (ver, agregar, editar, eliminar, exportar), `router_*` (ídem), `olt_view`/`olt_add`/`olt_edit`/`olt_remove`, `onu_add`/`onu_edit`/`onu_remove`/`onu_enable_disable`/`onu_reboot`/`onu_resync`/`onu_default`/`onu_type_add`, `mikrotik_sync_view_dashboard`, `mikrotik_sync_retry`, `red.discrepancias.ver`.

Otros permisos de OLTs registrados en `config/route_permission.php` por migraciones del sistema (no listados en `module.json`): `gestion-red.provision.preview`, `gestion-red.olts.ver`, `gestion-red.olts.editar`, `gestion-red.olts.configurar` (credenciales SmartOLT), `gestion-red.olts.sincronizar` (importar inventario), `gestion-red.olts.baja`, más `sync_from_api`, `zone_add`, `odb_add`, `vlan_add`.

Las rutas `/olts/*` pasan por `check_route_permission` con el mapa de `config/route_permission.php` (por ruta, no por método). Además varios controladores vuelven a exigir el permiso adentro con `can(...)` (`OLTsOnuController`: `onu_add`, `onu_edit`, `onu_remove`; `OltServicioController`: `sync_from_api`, `onu_reboot`, `onu_edit`; `OltBajaController`: `gestion-red.olts.baja`), porque el middleware deja pasar a los roles administradores sin mirar permisos.

Acciones sensibles marcadas para el asistente (`module.json` → `ai.sensitive_actions`): `onu_reboot`, `onu_default`, `onu_enable_disable`.

## 8. Qué EXPONE / qué CONSUME
**Expone**
- **Menú «Red»**: Routers, Red IPv4, Sync Mikrotik y Discrepancias SN (cada hijo con su permiso). Tarjeta «Gestión de Red» en administración.
- **Secciones de configuración** (`/configuracion`): `red_mikrotik` (permiso `router_add_router`) y `red_smartolt` (permiso `olt_add`).
- **Jobs**: `MikrotikRulesJob`, `MicrotikDeleteRulesJob`, `RectifyClientsInRouterJob`, `EjecutarAccionOlt`.
- **Comandos**: los de la sección 5.

**Consume**
- `App\Services\MikrotikService` y `App\Http\Traits\RouterConnection` (conexión a RouterOS).
- `App\Services\OLTsService` (cliente HTTP de SmartOLT) y `App\Services\OltDriver\OltDriverManager` (driver por marca, incluye Huawei).
- `App\Support\Red\SoloLectura` (candado de solo lectura).
- Modelos de Clientes (`Client`, `ClientUser`, `ClientInternetService`, `ClientMainInformation`) y `ClienteSearchService` (normaliza SN).
- Notificaciones del sistema para las alertas PON.

> _Servicios compartidos únicos respetados: no monta cliente HTTP propio de IA ni de WhatsApp. No hay entrada en `docs/contratos/` para Gestión de Red._

---
_Doc viva del Circuito CC (pool de documentación del sistema). Solo lectura sobre el código. Sin secretos ni datos de clientes._
