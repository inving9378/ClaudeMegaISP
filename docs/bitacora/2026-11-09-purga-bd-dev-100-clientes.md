## 2026-11-09 20:10 — Purga de la base de DEV: se quedan 100 clientes con datos falsos (bitácora PREVIA)

**Quién lo pide:** Irving (sesión interactiva de Claude Code, persona `irving`).
**Quién lo corre:** Claude Code desde `/var/www/megaisp` con el usuario MySQL de la app.
**Base de datos:** `megaisp` en DEV (192.168.105.11). **No toca producción** (`meganet_prod_claude` en .108).

### Pedido
"Borra la bd de dev, solo deja unos 100 usuarios de prueba" + "pero deja todos los mapas".
Aclarado con Irving antes de ejecutar:
- "Usuarios" = **clientes (abonados)**. Las cuentas del personal no se tocan.
- Los 100 que se quedan son **clientes reales con datos personales cambiados por datos inventados**
  (nombre, apellidos, correo, teléfonos, calle, contraseña WEB, contraseñas wifi, comentarios).
- **Respaldo completo antes**, guardado en el servidor.

### Respaldo tomado ANTES de escribir
`/var/backups/mysql/preservados/purga-dev-20261109-megaisp-completo.sql.gz`
(mysqldump `--single-transaction --routines --triggers --events`, 164 MB, 714 tablas, `gzip -t` OK,
"Dump completed", permisos 600). Fuera de la carpeta web y fuera del patrón `megaisp-*.sql.gz` que
borra la retención de 14 días de `backup_db:process`.

**Restaurar todo:** `zcat <respaldo> | mysql megaisp` (sobre la base vacía o recreada).

### Estado antes
5,864 clientes · 5,854 fichas (`client_main_information`) · 4,984 cuentas de acceso (46 sin cliente =
personal) · ~100k facturas · ~138k pagos · ~300k transacciones · 714 tablas, 1.28 GB.

### Qué se conserva intacto
- **Mapas completos**: `map_*` y `mapared_*` (capas, cajas, fibras, puertos, proyectos). Solo se
  **desliga** el puerto del cliente borrado (`client_id = NULL`) en `map_devices_ports`, `map_ports`,
  `mapared_devices_ports`, `mapared_ports` — sin eso, el `ON DELETE CASCADE` de `map_devices_ports`
  y `map_ports` hacia `client_main_information` borraría los puertos del mapa.
- Circuito/Torre (`roadmap_*`, `circuito_*`), catálogos (colonias, permisos, roles, módulos, planes),
  configuración, integraciones, manual, releases.
- Cuentas del personal (46) y las cuentas ligadas a cliente que tienen rol de staff, son vendedor,
  colaborador de Talento o de sistema: se conservan y solo se les quita `client_id` si su cliente se va.
- Infraestructura que mencionaba al cliente: ONUs (`olt_onus`) e IPs (`network_ips`) se conservan,
  se desligan del cliente borrado y se les quita el dato personal (nombre/dirección/contacto).

### Qué se borra
Todo lo de los clientes que no están en los 100: fichas, servicios (internet/voz/bundle/custom),
facturas y sus partidas, pagos, recibos, transacciones, saldos, comisiones por venta, tickets e hilos,
tareas/órdenes, documentos (filas), métricas y pings, recordatorios, correos enviados, bitácora de
actividad del cliente y sus cuentas de portal (+ sus roles/permisos).
De los 100 que se quedan se borran además los registros que guardan sus datos reales y no se pueden
cambiar campo por campo: `activity_log` del cliente, correos enviados (`invoice_emails`,
`proforma_invoice_emails`, `payment_emails`) y filas de documentos (contratos/INE).

### Selección de los 100
Obligatorios (para no romper pruebas de otros): 17 y 6810 (citados en la documentación), 27 (ficha
ligada a una cuenta de staff), 4981 (órdenes de Talento de las cuentas demo), 6696-6699 y 7503
(colaboradores de Talento con cuenta de cliente), clientes de Flotas, MegaFamilia y monitoreo, y dos
embajadores con sus referidos. El resto, muestra variada por estado (Activo/Bloqueado/Inactivo/Nuevo/
Cancelado) priorizando que tengan voz, bundle, custom, tickets, ONU, liga al mapa y facturas.
La lista final queda en este archivo al cerrar.

### Fuera de alcance (se reporta, no se toca)
Archivos físicos de documentos en `storage/` (la purga es de la base), prospectos de CRM/ventas y
conversaciones de Marketing/WhatsApp (no son clientes).

## 2026-11-09 20:45 — Purga ejecutada (resultado)

Scripts (fuera del repo, en el scratchpad de la sesión): `01_seleccion.php` (arma `_purga_keep`),
`02_purga.php dry|run` (se corrió primero en `dry` = solo conteos, luego `run`), `03_anonimizar.php`,
`04_verificar.php`. Sin `FOREIGN_KEY_CHECKS=0`: las llaves foráneas se respetaron; lo que tenía
`ON DELETE CASCADE` hacia el mapa se desligó antes de borrar.

**Resultado de la purga:** 1,720,834 filas borradas · 16,109 desligadas · exit 0, sin errores.
- Quedan **100 clientes / 100 fichas / 129 cuentas de acceso** (las 46 de personal + 3 de staff que
  estaban ligadas a un cliente borrado, ahora sin `client_id` + las cuentas de portal de los 100).
- Borrado (principal): 136,093 pagos · 98,634 facturas + 97,012 partidas · 303,429 transacciones ·
  566,779 detalles de comisión · 136,305 recibos · 116,034 `client_invoices` · 51,898 `activity_log` ·
  33,930 correos enviados · 9,242 documentos · 5,562 servicios de internet · 830 tareas · 849 tickets ·
  4,855 cuentas de portal (+1,277 asignaciones de rol).
- Desligado (se conserva la fila): 3,185 puertos del mapa viejo · 3,183 puertos de mapared ·
  1,125 nomenclaturas · 3,047 ONUs (nombre → `ONU <serie>`, sin dirección/contacto) ·
  5,566 IPs liberadas (`used=0`).

**Mapas verificados contra el respaldo:** las 23 tablas `map_*` / `mapared_*` tienen exactamente el
mismo número de filas que antes (p. ej. `mapared_devices` 9,735 · `mapared_devices_ports` 20,626 ·
`mapared_fibers` 18,994 · `map_devices_ports` 20,643). También iguales: `olt_onus` 3,176,
`network_ips` 45,807, `nomenclatures` 91,914, `roadmap_items` 1,070.

**Datos falsos en los 100:** nombre/apellidos (primer apellido siempre PRUEBA, DEMO, EJEMPLO, …),
correo `cliente<id>@prueba.meganet.local`, teléfono `55` + 8 dígitos derivados del id, calle
`Calle Prueba N`, contraseña WEB del portal = una sola contraseña de prueba común (se dio en el chat,
**no** se escribe aquí: el repo es público). Se conservan colonia, municipio, coordenadas, plan,
servicios, facturas, pagos y saldos. 74 cuentas de portal de esos clientes con los mismos datos
falsos (no se tocaron cuentas de personal, vendedores ni colaboradores). Además se reemplazó el
nombre/teléfono/correo viejo en 809 textos ligados a ellos (avisos de cobro, recordatorios, ONUs…).

**Los 100 (ids de `clients`):**
- citados en docs: 17, 6810 · ficha de cuenta staff: 27 · órdenes Talento demo: 4981
- colaboradores Talento: 6696, 6697, 6698, 6699, 7503 · Flotas: 19, 7737 · MegaFamilia: 7504
- monitoreo: 6876, 7753 · embajadores: 6703, 6841 · referidos: 6707-6710, 6842-6851
- muestra completa: 1966, 2172, 2248, 2325, 2386, 2544, 2563, 2630, 2729, 2731, 2847, 2898, 2899,
  3134, 3145, 3191, 3317, 3606, 3978, 4304, 4907, 4941, 4999, 5004, 5022, 5805, 5989, 6545, 6667,
  6829, 7016, 7182, 7297, 7745, 7748
- muestra al azar: 712, 991, 1160, 2043, 2054, 2148, 2397, 2773, 3014, 3287, 3802, 3981, 4273, 4653,
  4944, 4994, 5206, 5292, 5296, 5433, 5650, 6563, 6752, 7174, 7239, 7276, 7549, 7561, 7595, 7603,
  7624, 7746, 7762 · relleno: 6575, 7234

## 2026-11-09 21:50 — Corrección: restaurar identificadores de red de los 100 (bitácora PREVIA)

Al revisar lo anonimizado contra el respaldo apareció un error: el cambio de nombres tocó campos que **no son
datos personales sino identidades de red**, y eso rompe el vínculo con consumo/MikroTik/VoIP:
- `client_internet_services.client_name` (103 filas): es la identidad PPPoE (`Meganet…`), por la que el Portal
  liga el consumo (`daily_internet_consumptions.client_name`). Se le había puesto el nombre falso.
- `client_internet_services.user` y `client_users.user` (1 fila cada uno): usuario PPPoE que contenía el nombre.
- `client_voz_services.phone` (32) y `.password` (11): número de la línea VoIP y contraseña SIP, que coincidían
  con el teléfono del cliente.

**Comando:** `UPDATE … JOIN megaisp_dryrun.<tabla>` restaurando SOLO esas columnas, solo en las filas de los 100
(las únicas que quedan), desde la copia del respaldo `purga-dev-20261109-megaisp-completo.sql.gz` cargada en
`megaisp_dryrun` (4 tablas; se borra al terminar). Base: `megaisp` (DEV). Corre: Claude Code, sesión de Irving.
El nombre de las ONUs **no** se restaura: en el respaldo son nombres de personas (3,174 de 3,176), no identidades.

## 2026-11-09 22:00 — Complemento: consumo de internet de los clientes borrados (bitácora PREVIA)

`daily_internet_consumptions` e `internet_consumptions` no tienen `client_id`: se ligan por la identidad PPPoE
(`client_name` = `client_internet_services.client_name`, o el patrón legado `Meganet{id}`/`Meganet__{id}`), así
que la purga genérica no las alcanzó. No traen nombres de personas, pero son datos de los clientes borrados.
**Comando:** `DELETE` de las filas cuyo `client_name` no es de los 100 (tabla auxiliar `_purga_consumo_keep` con
las identidades de los servicios que quedan + `Meganet{id}`/`Meganet__{id}` de los 100). Quedan 13,667 + 7,028
filas; se borran 368,806 + 191,311. Base `megaisp` (DEV), respaldo ya tomado. Corre: Claude Code, sesión de Irving.

## 2026-11-09 22:15 — Segunda pasada de limpieza (bitácora PREVIA)

Pedido de Irving tras la lista de hallazgos. Base `megaisp` (DEV), respaldo completo ya tomado. Corre: Claude Code.
Decisiones de Irving: prospectos de CRM = **100 con datos falsos** y el resto borrado; JARVIS = **todo el historial del
robotsito**, y de la Torre **solo lo afectado** (revisado: los 2 mensajes marcados eran falsos positivos — resúmenes
de items sin datos de clientes —, así que de la Torre no se borra nada).

1. `activity_log`: borrar (a) los cambios de las cuentas de portal de los 100 (traen correo/teléfono reales),
   (b) los de pagos y saldos que ya no existen (5,725 + 13,866), (c) los avisos sin sujeto que nombran a un
   «Cliente #N» que ya no existe.
2. `log_activities` (log viejo de CRM, 3,991 filas con copia de los datos del prospecto): borrar todo.
3. Robotsito: borrar `asistente_conversaciones`/`asistente_mensajes` (5 / 72) y lo que haya en recuerdos/acciones.
4. CRM: quedan 100 `crms` (obligatorios: el prospecto origen de una comisión que sigue y el de una orden de Talento;
   el resto, muestra por estado), con nombre, correo, teléfono, calle, RFC/pasaporte, nombre comercial y notas de
   `source` inventados o vacíos. Se borran los demás `crms` (cascada a `crm_main_information`,
   `crm_lead_information`, `document_crms`) y TODOS los documentos de prospectos (`document_crms` + sus `files`:
   INE/contratos reales). Las órdenes que apunten a un prospecto borrado quedan sin prospecto.

## 2026-11-09 22:30 — Segunda pasada: resultado, lo que queda y red

**Hecho:** activity_log: borradas 75,980 (7 de cuentas de portal, 5,725 de pagos y 13,866 de saldos que ya no existen,
56,382 avisos de «Cliente #N» borrados) → quedan 2,948. `log_activities` vacía (3,991). Robotsito: 5 conversaciones
y 72 mensajes borrados. CRM: quedan 100 prospectos con datos falsos (`PROSPECTO`, `prospecto<id>@prueba.meganet.local`,
teléfono `56…`, `Calle Prospecto N`); borrados 2,182 `crms` con su ficha y lead, 123 documentos y 277 archivos de
documento (filas). Verificado contra el respaldo que no se perdió ninguna comisión en cascada (566,780 = 566,779
borradas en la purga 1 + 1 que queda).

**Tablas auxiliares:** `_purga_anon`, `_purga_keep`, `_purga_feat`, `_purga_users_del`, `_purga_consumo_keep`,
`_purga_keep_crm` y la base `megaisp_dryrun` borradas. `_purga_anon` no está en ningún respaldo (el único respaldo
del día es de las 19:59, antes de crearla, y no hubo otro después), ni en git (historial y ramas), ni en
migraciones, ni en esta bitácora (aquí solo hay ids). **Sí queda en el binlog de MySQL** (`log_bin=ON`, ROW): ahí
están también las imágenes de todas las filas borradas hoy. Caduca sola a las 24 h (`binlog_expire_logs_seconds=86400`);
borrarlo antes requiere `PURGE BINARY LOGS` como root.

**Sigue con datos personales reales (no pedido en esta pasada):** cuentas de personal/colaboradores ligadas a alguno
de los 100 (correo/teléfono propios del empleado); órdenes sin cliente ligado (784) y sus observaciones; 6 tickets
sin cliente; `notifications` (14,948); `ventas_prospectos` (58, módulo Vendedores); Marketing/WhatsApp (50 leads,
52 conversaciones, 631 mensajes); 52 ONUs que ya estaban sin cliente con nombre de persona; 49 IPs sin cliente con
título; números VoIP y contraseñas SIP de las líneas de los 100 (`client_voz_services`, `olt_onus.voip_ports`) que
son configuración de red; nombres de cajas en el mapa y su bitácora `transaction_logs` (se conserva el mapa).

**Red desde DEV (verificado 22:20, solo conexión TCP, sin login):**
- MikroTik **ADMIN2 (`<IP pública del router>:<puerto API>`) ABIERTO**; en la BD de dev el router está activo («API OK / up») con sus
  credenciales. **95 de los 103 servicios de los 100 clientes están en ese router.** Hoy no hubo ninguna acción
  hacia MikroTik (0 en `mikrotik_item_to_excecute_actions`, 0 notificaciones, 0 líneas en logs). Hay workers de
  cola corriendo en dev (`queue:work` default) que ejecutarían cualquier trabajo de router que se encole.
- OLT Huawei **`<IP de la OLT>:23` (telnet) ABIERTO**, credenciales en `.env` (`OLT_HUAWEI_*`); ninguna OLT de la BD usa
  ese driver (solo los comandos manuales de sondeo y captura: `HuaweiProbe`, `MultioltCapture*`). SmartOLT **no configurado** en dev (sin dominio ni
  token): la activación de ONU de «completar orden» falla antes de salir.
- Asterisk de dev **activo y registrado** (AMI, solo lectura): `trunk_reg_2` → `sip:sip.serv.net.mx` (Servnet)
  *Registered* y `trunk_reg_3` → `192.168.105.9` *Registered*; escucha SIP en `0.0.0.0:5060` (incluye la IP pública).
- PROD `192.168.105.108:22` alcanzable (ya conocido).
