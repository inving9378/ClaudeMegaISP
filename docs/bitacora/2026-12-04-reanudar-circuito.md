## 2026-12-04 14:24 — Circuito: se reactiva el cron del despachador (pausado desde el 29-nov)

Pedido de Irving. Solo dev; producción no se tocó.

### Por qué no latía
- No fue una caída: el 29-nov a las 13:33 otra sesión comentó a mano 12 líneas del crontab de `meganet` con la
  marca `# PAUSADO-20261129-tokens:`, por consumo de tokens, y dejó el respaldo
  `/home/meganet/circuito/crontab-antes-pausa-20261129.txt`. No quedó bitácora de esa pausa en el repo.
- Último latido del scheduler: 29-nov 13:33:04. Último registro de `cron-wrap-errores.log`:
  `circuito:disparo-check` rc=143 a las 13:33:10 (cortado al pausar).
- La vigilia de JARVIS (`vigilia-wrap.sh`) nunca se pausó: `latido.json` seguía al día.
- El freno de la Torre ya estaba suelto (`circuito_pausado=0`, 14:11) y había un «Jalar trabajo» de las 14:09
  sin atender: sin `disparo-check` ni `scheduler` en el cron, nadie lo consumía.

### Qué se hizo
- Respaldo del crontab actual: `/home/meganet/circuito/crontab.bak.REANUDAR_20261204_142139`.
- Se quitó la marca a las 12 líneas (14:21:39). El crontab quedó **idéntico** al respaldo de antes de la pausa
  (disparo-check, scheduler, revisar-backlog, brief-c, reap-stuck, destrabe, watchdog, priorizar-seguridad, digest,
  reactivar-agendados, liberar-cascada-mapa-red, barrido), todas con `cron-wrap.sh`.
- **No** se usó `cron-wrap-scheduler.sh`: necesita el checkout `/var/www/megaisp-scheduler`, que nunca se creó
  (#9991026/#9991029 quedaron a medias), y con él `base_path()` sería esa copia: la compilación tras cada mezcla
  (`npm-build.sh`) y la puesta al día del checkout principal irían ahí y no al puerto 80. Decisión de Irving:
  restaurar las 12 líneas tal como estaban.
- Antes de aplicar, en seco: `circuito:destrabar-bandeja` → 0 mezclas, 0 decisiones; cola de mezclas vacía; los
  items en `listo-para-ver` (#2318, #2324, #2331–#2334, #2337) no los toma ningún carril automático.

### Verificación
- 14:22:03 primer latido del scheduler (y del watchdog); la bandera de disparo de las 14:09 se consumió.
- 14:22:16 vueltas lanzadas: #1133 → wt-1 (Firebase MegaFamilia, nivel C, aprobado por Irving el 3-dic; espera
  credenciales suyas) y #2345 → wt-2 (nomenclatura fase 2). Es el mismo plan que mostró `circuito:scheduler --dry`.
- Compuertas de la Torre: cron verde «12 líneas activas», pausa verde «suelto», ejecutor verde «2 vueltas vivas»,
  `cron_vivo=true` → desaparece el aviso «Posible cron detenido». `disparo-check` vuelve a correr cada minuto.
- Sin errores nuevos en `cron-wrap-errores.log`.

### A tener en cuenta
- #2370 (decisión de #2318) lo aprobó Irving hoy 13:52 y le quitó la exclusión del pool: una terminal lo tomará
  cuando haya lugar; su opción recomendada es mezclar #2318 tal cual.
- Vuelve el gasto de tokens que motivó la pausa. Para pausar de nuevo: comentar las mismas líneas con la marca
  `# PAUSADO-<fecha>-<motivo>:` (la sonda de la Torre las cuenta como pausa deliberada).
