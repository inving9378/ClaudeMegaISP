## 2026-11-18 20:40 — #1756 (F1 de #1730) GestionRed/OLTs: tabla ruta → permiso de las rutas sin gate

Solo lectura: no se modificó código, config, permisos ni BD. Insumo para decidir F2 (#1757).

### Hallazgo clave (cambia la lectura del item)
Las rutas «sin gate» **no están abiertas**: `CheckRoutePermission` (paso 5) **deniega todo lo que no
aparece en `config/route_permission.php`** a quien no sea admin/developer/super-admin. Hoy están en
fail-closed: solo las alcanzan admin/DESARROLLADOR/super-admin. El efecto real de la brecha es el
inverso: roles con `olt_view` (Mostrador, SUPERVISOR_MOSTRADOR) ven `/olts` pero **sus llamadas AJAX a
estas rutas dan 403**. Mapearlas = habilitar, no cerrar. Por eso F2 debe asignarse con cuidado de a quién se abre.

### Tabla (verificada con la misma regex del middleware; todas «SIN GATE»)
Fuente: `app/Modules/Addons/GestionRed/routes.php` (middleware `web, auth, check_route_permission`).

| # | Ruta | Método | Controlador@acción | Tipo | Permiso propuesto (existente) |
|---|---|---|---|---|---|
| 1 | `/olts/dashboard` | GET | OLTsController@dashboard | lectura | `olt_view` (ya es el `scope` del menú en module.json) |
| 2 | `/olts/geo-capas` | GET | OltGeoController@getCapas | lectura | `olt_view` |
| 3 | `/olts/cards/{id}` | POST | OLTsController@oltCardsDetails | lectura | `olt_view` |
| 4 | `/olts/pon-ports/{id}` | POST | OLTsController@getOltPonPortsDetails | lectura | `olt_view` |
| 5 | `/olts/uplink-ports/{id}` | POST | OLTsController@getOltUplinkPortsDetails | lectura | `olt_view` |
| 6 | `/olts/vlans/{id}` | POST | OLTsController@getVLANs | lectura | `olt_view` |
| 7 | `/olts/dashboard-interruptions` | POST | OLTsController@getDashboardInterruptions | lectura | `olt_view` |
| 8 | `/olts/settings/smartolt-config` | GET | OLTsConfigController@getSmartoltConfig | lectura (config con credenciales) | `olt_edit` (no `olt_view`: expone configuración de integración) |
| 9 | `/olts/settings/smartolt-config/status` | GET | OLTsConfigController@connectionStatus | lectura | `olt_view` |
| 10 | `/olts/settings/smartolt-config` | POST | OLTsConfigController@saveSmartoltConfig | escritura (credenciales) | `olt_edit` |
| 11 | `/olts/settings/smartolt-config/test` | POST | OLTsConfigController@testSmartoltConnection | acción externa | `olt_edit` |
| 12 | `/olts/settings/smartolt-config/import` | POST | OLTsConfigController@importInventory | escritura masiva | `olt_edit` (candidato a permiso nuevo si Irving quiere separarlo) |
| 13 | `/olts/settings/odbs/store` | POST | OLTsODBsController@store | escritura | `odb_add` (existe en module.json; hoy en `route_permission` está mal apuntado a `/olts/settings/zones/store`) |
| 14 | `/red/router/mikrotik/table` | POST | MikrotikController@table | lectura | `router_view_router` |
| 15 | `/red/router/mikrotik/read-notification/{id}` | GET | RouterController@readNotification | escritura menor (marca leída) | `router_view_router` |
| 16 | `/read-notification/{id}` | GET | Utils\NotificationController@readNotification (routes/web.php:239) | escritura menor, propia del usuario | sin permiso de módulo: es de notificaciones del usuario autenticado → candidata a `PUBLIC_ROUTES`/permiso común (decisión de F2) |

(El item cuenta 15; `smartolt-config*` agrupa 5 URIs y el listado completo suma 16 filas.)

### Roles afectados hoy (consulta en BD de dev, 2026-11-18)
- `olt_view`: super-administrator, Super Administrador, DESARROLLADOR, ADMINISTRADOR_COMPLETO, **Mostrador, SUPERVISOR_MOSTRADOR**, Solo lectura.
- `olt_add` / `olt_edit`: los mismos salvo Mostrador (SUPERVISOR_MOSTRADOR sí). `olt_remove`: sin SUPERVISOR_MOSTRADOR.
- `router_view_router`: super-administrator, Super Administrador, DESARROLLADOR, ADMINISTRADOR_COMPLETO, Solo lectura.
- `odb_add`: no verificado por rol (no hay datos de asignación en esta consulta) — comprobarlo en F2.
- Al mapear 1–7 y 9: Mostrador/SUPERVISOR_MOSTRADOR **ganan** acceso real a esas llamadas (hoy 403). Al mapear 8/10–12 a `olt_edit`: lo ganan SUPERVISOR_MOSTRADOR y «Solo lectura» (que ya tiene `olt_edit`; revisar si es intencional).

### Pendiente de decisión de Irving para F2 (#1757, q2/q3 del item)
1. Granularidad: reutilizar los permisos de arriba (propuesta) vs. crear permisos nuevos.
2. Si SUPERVISOR_MOSTRADOR / «Solo lectura» deben poder usar `smartolt-config` (guarda credenciales).
3. Corregir el mapeo erróneo `odb_add → /olts/settings/zones/store` en `config/route_permission.php`.
4. Regla permanente: todo permiso nuevo en su propia migración, `givePermissionTo`, sin `permissions:sync-roles`.
