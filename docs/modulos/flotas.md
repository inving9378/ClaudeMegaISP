# Módulo Flotas

> Gestión de flota vehicular. `app/Modules/Addons/Flotas/` · slug `addon-flotas` (id 200) · addon activo. Uso interno Meganet + producto SaaS vendible a clientes ISP.

## 0. En simple
Es el sistema donde se controlan los vehículos de la empresa (y de clientes que lo contraten): quién los trae, cuándo les toca servicio, si sus papeles están vigentes, cuánto gastan en gasolina y, si tienen GPS, dónde están en el mapa en este momento.

## 1. Qué es
Módulo de administración de flota vehicular: alta de vehículos, asignación de operadores, mantenimientos, documentos (con semáforo de vencimientos), bitácora de combustible, fotos, tracking GPS en vivo, geocercas con alertas de entrada/salida y un modelo de suscripción SaaS (planes por vehículo/mes) para vender el mismo módulo a clientes ISP.

## 2. Para qué sirve
A Meganet le sirve para llevar el control de sus propios vehículos (camionetas de instalación, unidades de reparto, etc.): quién los tiene asignados, cuándo vence la verificación/tenencia/seguro, cuánto rinden en combustible y, si llevan GPS, dónde están y si salieron de su zona de trabajo. Como producto SaaS, el mismo módulo se ofrece a clientes ISP bajo 3 planes por tamaño de flota (`Básico` hasta 5 vehículos, $99/mes; `Medio` hasta 15, $199; `Pro` hasta 30, $349; $15 por vehículo excedente y 15 días de demo; ver `Support/FleetPlans.php`). Los nombres anteriores («Gestión Plus», «Gestión Plus + Tracking», «Empresa») **ya no aplican**. Modelo **BYOD** (el cliente compra su propio GPS de la marca que quiera; el software es agnóstico de marca).

## 3. Cómo funciona
- **Modelos/tablas principales** (prefijo `fleet_*`):
  - `FleetVehicle` (`fleet_vehicles`) — ficha del vehículo (marca/modelo/año/placas/estado), `client_id` nullable (null = flota interna Meganet; con valor = flota de un cliente SaaS).
  - `FleetAssignment` (`fleet_assignments`) — historial de qué operador (`users`) trae cada vehículo, con fecha de inicio/fin.
  - `FleetMaintenance` / `FleetMaintenanceFile` — mantenimientos y sus archivos adjuntos.
  - `FleetDocument` — documentos del vehículo (tarjeta de circulación, seguro, verificación…) con fecha de vencimiento.
  - `FleetFuelLog` — cargas de combustible (litros/costo, calcula km/L).
  - `FleetProvider` — talleres/proveedores de servicio.
  - `FleetPhoto` — fotografías del vehículo.
  - `FleetDevice` / `FleetPosition` / `FleetDeviceEvent` — dispositivo GPS vinculado, histórico de posiciones (pings) y eventos crudos del dispositivo.
  - `FleetGeofence` / `FleetGeofenceEvent` / `FleetGeofenceRule` — zonas geográficas (polígono), eventos de entrada/salida detectados y reglas opcionales (horario/día) que filtran cuándo notificar.
  - `FleetNotificationPreference` / `FleetNotificationLog` — a quién avisar por evento de geocerca y bitácora de cada envío.
  - `FleetSubscription` / `FleetSubscriptionEvent` — suscripción SaaS de un cliente (plan, estado, trial, vehículos contratados) y su historial de cambios.
  - `FleetDriverPushToken` — token push del dispositivo del conductor (APK).
  - `FleetDocumentOcrRun` — corridas de lectura de documentos con IA (OCR), con marca de «revisado».
  - `FleetClientAlertContact` / `FleetClientAlertDelivery` / `FleetClientWhatsappUsage` / `FleetClientOperator` — contactos de alerta del cliente SaaS, bitácora de envíos, uso mensual de WhatsApp y operadores del cliente.
- **Flujo principal (interno/gestión):** alta de vehículo (`FleetVehicleController`) → asignación de operador (`FleetAssignmentController`) → registro de mantenimientos/documentos/combustible/fotos por sus respectivos controllers. `flotas:check-document-expirations` (cron diario 08:00; opción `--dry-run` solo reporta) revisa vencimientos (umbrales de 30 y 7 días) y dispara alertas por los canales configurados (correo con `FleetDocumentAlertMail`, etc.). Al subir un documento, `POST /flotas/api/documentos/ocr` lo lee con IA (`Services/Ocr`, ver «Banderas») y queda «revisar manualmente» si la fecha de vencimiento viene con poca confianza.
- **Flujo GPS:** un dispositivo (Ruptela u otra marca compatible) envía posiciones vía TCP al listener `flotas:gps-listen`, que las guarda con `FleetPositionService`. Cada posición nueva se evalúa contra las geocercas asignadas al vehículo (`GeofenceDetectionService`, algoritmo punto-en-polígono) y, si hay entrada/salida, se genera un `FleetGeofenceEvent`. El job `SendGeofenceNotificationsJob` despacha las notificaciones a quienes tengan preferencia activa para ese vehículo/geocerca, filtradas primero por `FleetGeofenceRule` (horario/día, opt-in) si el usuario definió alguna.
- **Flujo SaaS:** `FleetSubscriptionService` administra el ciclo de vida de la suscripción de un cliente (prueba gratuita, cambio de plan, cancelación) sobre el catálogo fijo de `Support/FleetPlans.php`. El cron `flotas:check-subscriptions` (diario 07:00) mantiene el estado (recordatorios de trial a 30/15/7/1 días, expiración, cobros vencidos; datos retenidos 90 días tras expirar). El cobro dentro de la factura (`Services/Billing/FlotasProrrateoService`, enganche en `ClientRepository::calculateAmounts`) solo opera con `FLOTAS_BILLING_ENABLED=true`.
- **Alertas al cliente SaaS:** el cron `flotas:check-client-rules` (cada 15 min) evalúa las reglas del cliente que no dependen de un ping (sin conexión, documento, mantenimiento) con `ClientRuleEngine`.
- **Rutas:** todas bajo `/flotas/*` con middleware `web`, `auth` y `check_route_permission` (mapa en `config/route_permission.php`, bloque «Flotas»: `fleet.view` cubre `/flotas/api/**` en GET; los verbos de escritura los valida cada controller con `autorizar()`). Las de «Flotas de clientes» (`fleet.clients.view`) y suscripciones SaaS (`fleet.subscriptions.manage`) llevan además `permission:` de Spatie directo.
- **Frontend:** pantallas Vue 3 con Bootstrap 5 + Leaflet (mapa/geocercas), NO Quasar — consistente con la pantalla original del módulo.

## 4. Qué EXPONE / qué CONSUME
**Expone**
- **Rutas web** bajo `/flotas/*`: dashboard (`/flotas`, `/flotas/vehiculos`), alta (`/flotas/nuevo`), ficha (`/flotas/{id}`), mapa (`/flotas/mapa`), geocercas (`/geocercas`, `/nueva`, `/{id}`, `/{id}/editar`), log de notificaciones (`/notificaciones-log`), reglas (`/reglas`), documentos (`/documentos`), comparativo (`/comparativo`), «Flotas de clientes» (`/clientes`, `/clientes/{id}`) y suscripciones (`/flotas/suscripciones`). El menú del módulo muestra Dashboard, Vehículos, Documentos (`fleet.documents.manage`), Geocercas y Flotas de clientes; `/flotas/proveedores` no tiene pantalla web (solo su API), así que se quitó del menú (#3620): el alta de proveedores se hace desde la pestaña Mantenimientos.
- **API REST** bajo `/flotas/api/*`: `vehiculos`, `gps` (estado/historial/activar dispositivo/eventos de geocerca), `notificaciones-log`, `reglas`, `geocercas`, `mantenimientos`, `documentos`, `proveedores`, `combustible`, `fotos`, `conductores/{id}` (ficha del conductor), `push-tokens` (APK conductor), `clientes-flota` (vista del personal) y `suscripciones` (dashboard, catálogo, alta de trial, cambio de plan, cancelación por cliente y alta/edición/baja de vehículos y GPS del cliente). Otras: `vehiculos/data/{dashboard,costo-km,alertas,operadores}`, `vehiculos/{id}/prediccion-servicios`, `vehiculos/{id}/restore`, `vehiculos/{id}/notification-preference`, `documentos/{id}/descargar|renovar/prefill|ocr/revisado`, `reglas/{id}/toggle`, `geocercas/{id}/vehiculos`, `mantenimientos/{id}/files`.
- **Permisos** `fleet.*`: 19 declarados en `module.json` (view, manage, assign, maintenance.manage, documents.view/manage, fuel.manage, providers.manage, clients.view/manage, gps.view/manage, geofences.view/manage, notifications.view/manage, rules.view/manage, push.manage) más `fleet.subscriptions.manage`, que usan las rutas y la pestaña «Plan Flotas» de la ficha del cliente pero no figura en esa lista.
- **Comandos artisan**: `flotas:gps-listen` (listener TCP de dispositivos GPS), `flotas:simulate-gps`/`flotas:simulate-ruptela` (datos de prueba sin hardware), `flotas:reprocess-geofences {vehicle_id} [--hours=24]`, `flotas:test-notification`, `flotas:test-rule`, `flotas:check-document-expirations [--dry-run]` (cron diario 08:00), `flotas:check-subscriptions` (cron diario 07:00) y `flotas:check-client-rules` (cron cada 15 min). `flotas:gps-listen` acepta `--host` (0.0.0.0), `--port` (5027) y `--read-timeout`; `flotas:simulate-gps` acepta `--interval` y `--duration`; `flotas:simulate-ruptela {imei}` acepta `--host`, `--port`, `--count`, `--lat`, `--lng`, `--corrupt-crc`.
- **Banderas** (`config/flotas.php` y `config/flotas_billing.php`): `FLOTAS_BILLING_ENABLED` (false; cobro de Flotas en la factura, solo Irving); `FLOTAS_OCR_ENABLED` (true), `FLOTAS_OCR_CONFIANZA_MINIMA` (media); `FLOTAS_PORTAL_MAX_GEOCERCAS` y `FLOTAS_PORTAL_MAX_REGLAS` (50 cada una); `FLOTAS_ALERTAS_MAX_CONTACTOS` (5), `FLOTAS_ALERTAS_WHATSAPP_TOPE` (100 al mes) y `FLOTAS_ALERTAS_ANTIREPETICION_MIN` (15). El OCR usa el servicio único de IA, sin llave propia.
- Menú "Flotas" en el sidebar: se arma desde `menu[]` de `module.json` (el parcial `module-sidebar.flotas` lo incluye `sidebar.blade.php`). La nota anterior de que se agregaba a mano **ya no aplica**. También tiene tarjeta en `/admin/administracion` (`admin_cards`).

**Consume**
- **Módulo Marketing** — el canal WhatsApp de las notificaciones de geocerca reusa `App\Modules\Addons\Marketing\Services\EvolutionApiService` (instancia Evolution de la empresa del cliente), no monta su propia integración.
- **Correo del sistema** (`Mail`) — para alertas de documentos por vencer y eventos de geocerca (`FleetDocumentAlertMail`, `FleetGeofenceEventMail`).
- **Módulo Clientes** — `client_id` en `fleet_vehicles`/`fleet_geofences` liga la flota SaaS a un cliente existente; las suscripciones se administran por `client_id`.
- **Disco `local` privado** — almacena documentos, fotos y archivos de mantenimiento (sin symlink público; se sirven vía endpoint controlado).
- Dispositivos GPS físicos (protocolo Ruptela u otras marcas vía `Services/Gps/Drivers/*`: hoy solo `RuptelaDriver` y `MockDriver`; Concox/GT06 están como «futuro» en `DeviceFactory`, aunque la descripción del comando los menciona) por conexión TCP directa al listener — no depende de una API externa de terceros.

## Modelo de dueño: flota interna vs. flota de cliente (#639)

**Regla única:** `fleet_vehicles.client_id` NULL = unidad interna de Meganet; con valor = unidad de ese cliente. Geocercas, reglas, contactos de alerta y suscripciones llevan su propio `client_id` con el mismo significado. Dispositivos GPS, posiciones, documentos, mantenimientos, combustible y eventos de geocerca heredan el dueño **por el vehículo**.

**Dónde se aplica cada scope**
- **Modelos:** trait `BelongsToClientTenant` → `scopeForClient($clientId)`; `forClient(null)` = solo internos, `forClient(N)` = solo del cliente N (el cliente nunca ve filas con `client_id` NULL). `FleetVehicle::scopeInterno()` = solo internas.
- **Controladores:** `FleetBaseController::clientId()` decide el dueño; `autorizar()` es el punto único de permisos; `vehicleForClient($id)` resuelve una unidad ya acotada (ajena → 404).
- **Panel `/flotas`** (guard `web`): roles internos → `clientId()` NULL → solo flota interna. Ignora la sesión del portal.
- **Portal `/portal/flotas/api/*`** (guard `cliente`, middleware `flotas.portal`): el `client_id` sale SIEMPRE de `CurrentClientResolver`, nunca de la petición; exige suscripción usable. No existen allí proveedores, suscripción, comparativo, clientes-flota ni reenvío de notificaciones (`PORTAL_DENEGADOS` + rutas ausentes).
- **"Flotas de clientes"** (`/flotas/clientes`, `/flotas/api/clientes-flota`): única vista del personal sobre unidades de clientes; permiso `fleet.clients.view`/`manage`, `client_id` explícito, auditoría en `fleet_client_audit_log`.
- **Alertas:** las unidades de cliente notifican solo a sus contactos (`fleet_client_alert_contacts`), con bitácora (`fleet_client_alert_deliveries`) y tope de WhatsApp por cliente.

**Cómo agregar una vista/endpoint nuevo sin romper el aislamiento**
1. Toda consulta parte de un modelo con `forClient($this->clientId())` (o `vehicleForClient()`); nunca `Model::find($id)` suelto.
2. Autoriza con `$this->autorizar('permiso')`, no con `authorize()` directo; si la función no debe existir para el cliente, agrégala a `PORTAL_DENEGADOS` y no la registres en `/portal/flotas/api`.
3. Una tabla nueva con dueño lleva `client_id` (o cuelga de `vehicle_id`) y el trait del scope.
4. Agrega el caso a `php artisan portal:test-idor` (clientes A/B + unidad interna, intentando leer/modificar por id) y corre la prueba: debe quedar todo en verde.

**Verificación de aislamiento:** `php artisan portal:test-idor` (34 pruebas, transacción con rollback): unidades, GPS/IMEI, posiciones, recorridos, geocercas, reglas, alertas, contactos, documentos, mantenimientos, combustible y bitácora vía HTTP real; más el panel interno sin datos de cliente y "Flotas de clientes" con/sin permiso.

**Pendientes de root para Irving:** activar `megaisp-gps-listener.service` (`deploy/README-gps-listener.md`, abrir puerto 5027 y `GPS_LISTENER_PUBLIC_IP`); `permission:cache-reset` en el checkout principal tras migrar permisos; `FLOTAS_BILLING_ENABLED` sigue en `false` (solo Irving).

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._
