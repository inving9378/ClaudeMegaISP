## 2026-12-10 16:28 — Carga de la base de producción en dev (bitácora PREVIA)

**Pedido:** David, 10-dic: «ya esta la copia ponla aca». Decisiones de David: ensayar antes en `megaisp_restore`; pausar
el circuito durante la carga y reanudarlo al terminar. Lo corre la sesión de david en dev (192.168.105.11), base
`megaisp`. Producción no se toca.

### Origen
Respaldo automático de producción del 10-dic 02:01 (`meganet_prod_claude`, MySQL 8.4.6), copiado por David a
`/var/backups/mysql/prod-copia/megaisp-202612100201.sql.gz` (700, fuera de la web). Íntegro (`gzip -t`, «Dump
completed»), 820 tablas, un disparador (`update_column_is_first_payment`, se deja fuera como el 10-nov: pide SUPER).

### Ensayo (hecho, sin tocar dev)
`megaisp_restore` (copia vieja e incompleta del 24-ago, ya descartada el 20-nov) se reemplazó con el respaldo: 13 min,
820 tablas, 5,942 clientes, 5,070 usuarios, 142,792 pagos. Sobre ella: tablas conservadas de dev copiadas, 12
migraciones marcadas, 6 corridas sin error, 9 cuentas de prueba recreadas sin roles ni permisos faltantes, 0 pendientes.

### Qué se conserva de dev (137 tablas)
- Las de siempre: `roadmap_*`, `circuito_*`, `settings` (producción solo difiere en claves del circuito),
  `api_integration*` (llaves del Hub de dev), `releases`/`release_*`/`deployment_logs`, `talento_app_releases` (1.60
  activa), `marketing_settings`, `jobs`/`failed_jobs`.
- **Nuevo:** `mapared_*` — el dibujo del Mapa de red que se trabaja en dev (empalmes, áreas de cobertura,
  asignaciones de hilos, raquetas…). Producción también editó su mapa desde el 10-nov; esas ediciones quedan solo en
  producción.
- **Nuevo:** `ia_asignaciones` (van con las llaves del Hub de dev), `module_migrations`, `devctl_*`, `torre_*`,
  `api_externo_claves`, `cobranza_sandbox_contactos`, `dc_accesos_log` y las 22 tablas que solo existen en dev
  (`ia_*` de la base de conocimiento, `seguridad_*`, `olt_acciones`, `mapared_raqueta*`, respaldos).

### Qué entra de producción
Todo lo demás (683 tablas): clientes, servicios, pagos, facturas, personal, permisos, órdenes, Talento, VoIP,
inventario, routers y OLTs. Lo escrito en dev en esas tablas desde el 10-nov se pierde (pruebas).

### Pasos (script en el scratchpad de la sesión, fuera del repo)
1. Circuito pausado (`circuito:pausar --quien=david`), dev en mantenimiento, colector de métricas detenido
   reteniendo su candado (sin tocar el crontab).
2. Respaldo completo de dev: `/var/backups/mysql/preservados/pre-carga-prod-20261210-<hora>-megaisp-completo.sql.gz`
   (`--single-transaction --routines --triggers --events`, `gzip -t`, 600). Restaurar: base vacía + `zcat | mysql megaisp`.
3. Borrar las tablas no conservadas y cargar el respaldo sin el disparador ni las tablas conservadas.
4. Marcar 12 migraciones cuyas tablas son conservadas; correr las 6 que dev tiene y producción no (permisos de CRM
   documentos, baja lógica de OLTs y su permiso, permisos de la base de conocimiento IA, planes a la venta, comida en
   la asistencia).
5. Recrear `prueba_admin`, `prueba_mostrador`, `revision_play` (con sus 3 órdenes de ejemplo) y las 6 `demo_*`.
6. `permission:cache-reset`, limpiar caché, `queue:restart`, quitar el mantenimiento y reanudar el circuito.

## 2026-12-10 16:43 — Carga ejecutada (resultado)

- 16:29:44 circuito pausado, colector detenido y dev en mantenimiento. Respaldo completo de dev:
  `/var/backups/mysql/preservados/pre-carga-prod-20261210-1629-megaisp-completo.sql.gz` (165 MB, `gzip -t` ok).
- 16:31 borradas las 705 tablas que entran de producción (quedaron las 137 conservadas); 16:31–16:42 carga del
  respaldo: 842 tablas.
- 12 migraciones marcadas (lote 573) y 6 corridas sin error; `migrate:status` sin pendientes.
- 9 cuentas de prueba recreadas con su misma contraseña cifrada (9/9), sin roles ni permisos faltantes;
  `revision_play` con sus 3 órdenes de ejemplo.
- 16:42:19 fin del mantenimiento (13 min fuera); 16:42:24 circuito reanudado. Web de dev responde 200 por la LAN y por
  dev.meganett.com.mx. Colector de métricas liberado.
- Dev queda con 5,942 clientes, 5,079 usuarios (5,070 de producción + 9 de prueba), 142,792 pagos (último del
  9-dic 20:50), `roadmap_items` 2,639 y el Mapa de red de dev intacto (7,050 capas, 29 áreas de cobertura); app 1.60
  activa. El mapa de la app con la cobertura funciona sobre los datos nuevos.
- Notas: el segundo `permission:cache-reset` del script dijo «Unable to flush cache» solo porque la caché ya estaba
  vacía; repetido después, limpió bien. La regeneración del manual que encola una de las migraciones falló porque
  «Generador del manual» no tiene IA hija asignada (las tablas `ia_*` son las de dev, sin cambio por la carga).
- Quedan: `megaisp_restore` con la copia de producción del ensayo (datos reales; sirve para ensayos) y el respaldo de
  producción en `/var/backups/mysql/prod-copia/`, a borrar cuando ya no hagan falta.
