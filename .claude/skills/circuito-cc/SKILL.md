---
name: circuito-cc
description: >
  Memoria operativa del "Circuito CC" del proyecto MegaISP: el lazo cerrado
  Claude (Cowork) ⇄ Hoja de Ruta (Roadmap) ⇄ Claude Code, con la API externa
  del roadmap como memoria compartida. Usar SIEMPRE que la tarea mencione el
  "Circuito CC", el "circuito cc", la "Hoja de Ruta", el "Roadmap" de MegaISP,
  leer o escribir items del roadmap, la API `roadmap-externo`, o coordinar
  trabajo entre Cowork y Claude Code sobre MegaISP — aunque el usuario (Irving)
  no la nombre explícitamente. Cubre la topología dev/prod, el guardrail de
  producción, los endpoints de la API, el flujo del lazo y cómo leer/escribir
  el roadmap desde una sesión con red permitida. Combínala con la skill
  `megaisp-conventions`.
---

# Circuito CC — memoria operativa

El **Circuito CC** es un lazo cerrado de trabajo entre tres piezas, con la
**Hoja de Ruta (módulo Roadmap de MegaISP)** como memoria y fuente de verdad
compartida. Su gracia: ninguna pieza depende de recordar la sesión anterior —
todo el estado vive en la Hoja de Ruta.

## El lazo

1. **Irving + Claude (Cowork)** proponen y nutren una idea; dejan indicaciones listas.
2. Esas indicaciones se registran como **item en la Hoja de Ruta**.
3. **Claude Code (CC)** recibe la orden, ejecuta en el servidor de dev y **escribe su reporte de vuelta en la Hoja de Ruta**.
4. **Claude (Cowork)** lee ese reporte desde la Hoja de Ruta y deja la siguiente tarea.
5. **Cowork → CC** le indica a Claude Code que ejecute esa tarea.
6. El circuito gira indefinidamente.

## Topología — dev y prod son MÁQUINAS DISTINTAS (guardrail crítico)

- **DEV** (donde trabaja el circuito):
  - IP local `192.168.105.11` · IP pública `38.123.192.199`
  - Dominio `dev.meganett.com.mx` (HTTPS/443 con cert Let's Encrypt)
  - Base de datos **propia** (local, 127.0.0.1)
- **PROD** (vivo al público — **NUNCA TOCAR**):
  - IP local `192.168.105.108` · IP pública `38.123.192.198`
  - Dominio `v1megaisp.com.mx` · base de datos **propia** separada

**Guardrail duro:** trabajar SOLO en la máquina de dev. Nunca conectar ni
escribir hacia `192.168.105.108` / `v1megaisp.com.mx` ni su BD. `192.168.105.11`
es la IP local de dev (no es prod); un error común es confundir un vhost del
propio server de dev con prod.

**Guardrail de la propia API (código, #9991016):** las rutas de
`api/roadmap-externo/*` sólo se registran si `app()->environment('local','dev')`
(`app/Modules/Addons/Roadmap/routes.php`) y un middleware
(`ValidateRoadmapExternoHost`) rechaza con 403 cualquier request cuyo `Host:`
no esté en `config('circuito.roadmap_externo_hosts')` — mitiga que quede
montada en prod por error o que un proxy reenvíe con un Host falso. Detalle y
prueba manual en
`docs/roadmap-externo-guardrail-entorno-item-9991016-verificacion.md`.

## La API externa de la Hoja de Ruta

- **Base URL:** `https://dev.meganett.com.mx/api/roadmap-externo`
- **Auth: token en el PATH** (no header `Authorization`), porque el fetcher de
  Cowork no puede mandar cabeceras. Hay dos tokens: **RO** (lectura) y **RW**
  (escritura acotada). Comparación timing-safe, rate limit por verbo, cada
  acceso auditado en el canal `roadmap_externo`.
- **Los tokens son secretos y NO están en esta skill.** Irving los provee al
  inicio de la sesión, o los inyecta un conector MCP. Nunca los escribas en
  archivos versionados, logs, ni PRs.

### Endpoints (con `{RO}` o `{RW}` = el token correspondiente)

Lectura (token RO, ~60/min):
- `GET /{RO}` — resumen + lista paginada. Query: `solo=manual|items`, `id`, `estado`, `nivel`, `modulo`, `page`, `per_page` (máx 100).
- `GET /{RO}/item/{id}` — detalle completo de un item (variante PATH, a prueba de fetchers).
- `GET /{RO}/q/{estado}/{nivel}/{page}/{perpage}` — lista filtrada por PATH; `-` = comodín.

Escritura (token RW, ~30/min), **acotada a 3 campos**: `estado_aprobacion`, `nivel_riesgo`, `comentarios_claude`:
- `POST /{RW}/item/{id}` — body con los 3 campos.
- `GET /{RW}/item/{id}/set?estado_aprobacion=..&nivel_riesgo=..&comentarios_claude=..` — escritura por query.
- `GET /{RW}/item/{id}/set/{estado}/{nivel}/{comentario?}` — escritura por PATH; `-` = no cambiar.

Enums:
- `nivel_riesgo`: `A` `B` `C`
- `estado_aprobacion`: `pendiente_revision` `aprobado_claude` `requiere_irving` `rechazado` `en_progreso` `completado`

Guards server-side: solo nivel `A` puede quedar `aprobado_claude`; `nivel_riesgo`
solo se endurece (A→B→C), nunca degrada; B/C topan en `requiere_irving`.

**Limitación actual (deuda):** la escritura pisa `comentarios_claude` y **no
crea items ni guarda historial de reportes**. Extender esto (endpoints de
creación + `roadmap_item_reports`) es la "Opción 2" pendiente.

## Cómo leer/escribir el roadmap desde una sesión

Requisito: estar en una sesión/entorno con **red permitida hacia
`dev.meganett.com.mx`** (allowlist "Custom" del entorno; aplica a sesiones
nuevas). Desde ahí, usar **Bash + `curl`** (ignora `robots.txt`, a diferencia
del lector web). Ejemplo de lectura de un item:

```
curl -s -w "\nHTTP:%{http_code}\n" \
  "https://dev.meganett.com.mx/api/roadmap-externo/<TOKEN_RO>/item/300"
```

Si `curl` devuelve `HTTP:000` con "CONNECT tunnel failed, response 403", el
dominio no está permitido en ese entorno: hay que agregar `dev.meganett.com.mx`
al allowlist del entorno (Network access → Custom) y abrir una sesión nueva.

## Convenciones del proyecto

Aplica siempre la skill **`megaisp-conventions`** (git selectivo, Paso 0 de
confirmación, permisos Spatie, fechas legacy DD/MM/YYYY, caché/warm-up, etc.).
Todo pendiente, bug o decisión diferida se registra de inmediato como item en
la Hoja de Ruta. Respuestas y commits en español.

## Regla — permisos (#1880, incidente 19-nov)

«Las terminales nunca hacen `chmod`/`chown`/`chgrp`/`rm -r` fuera de su worktree ni sobre `storage/` o `bootstrap/cache` del principal. Para sesiones de navegador: `php deploy/circuito/sesion-navegador.php <login_user>` (usa el manejador de sesión de Laravel; la carpeta tiene setgid www-data, no hace falta chmod). Las pruebas usan `SESSION_DRIVER=array` (ya en `phpunit.xml`).»

Incidente: un `chmod 660 "$f"` con `$f` vacía dejó `storage/framework/sessions` en 2660 y dev dio 500. El guardia es `deploy/circuito/guardia-permisos.py`, que bloquea en las vueltas del circuito (prueba: `python3 -B deploy/circuito/prueba-guardia-permisos.py`; detalle en `docs/contexto/08-circuito.md` §8.Y). Si bloquea algo que de verdad hace falta fuera del worktree, se anota en el item y lo hace la guardia.

## Pendientes vigentes del circuito

1. Allowlistear `dev.meganett.com.mx` en el entorno de Cowork que actúe como lector.
2. Exentar de la **detección de DOS del MikroTik** el tráfico a `dst=38.123.192.199 dport=443` (o whitelistear el rango de salida de Anthropic), para que el polling del circuito no se auto-blocklistee.
3. **Renovar el cert** de `dev.meganett.com.mx` antes de su expiración (se emitió con `--manual`, no auto-renueva): repetir certbot DNS-01 o montar hook.
4. Extender la API de escritura (Opción 2): crear items + historial de reportes.

## Infraestructura de referencia

- Proyecto Laravel en `/var/www/megaisp` (docroot `/var/www/megaisp/public`), vhost dev `megaisp-dev-tls.conf`.
- DNS del dominio en Neubox (cPanel Zone Editor). Cert Let's Encrypt vía DNS-01 (registro TXT `_acme-challenge.dev`).
- MikroTik de borde: regla forward que permite `tcp dst=38.123.192.199 dport=80,443`.

## Reparto estándar de la clasificación con >20 items (#1788 → #1806, doc #1807)

**Regla permanente (Irving, 2026-11-18):** cuando hay **más de 20 items por clasificar** (backlog
`pendiente_revision`, `nivel_riesgo` nulo o B, tomables por el circuito), la clasificación del
revisor **se reparte entre las terminales libres**: **un grupo de módulos por terminal, sin
traslapes** (un módulo completo cae en un solo grupo). Con ≤20 todo sigue igual que antes.

**Qué cambió (código en #1806):**
- `RepartoClasificacionService` (`app/Modules/Addons/Roadmap/Services/`): función pura y
  determinista — mismo backlog ⇒ mismo plan, así dos terminales calculan lo mismo sin
  coordinarse. Umbral `UMBRAL = 20`. Agrupa por `modulo`, ordena los módulos de mayor a menor
  (desempate por nombre) y cada uno va al grupo más ligero. Máx. grupos = terminales libres.
- `circuito:revisar-backlog` ganó `--grupo=K` y `--terminales=N` (default 3): con `--grupo` y >20
  por clasificar solo toma los módulos del grupo K. Sin `--grupo` (o con ≤20) no cambia nada.
- Ejemplo con 3 terminales libres: `circuito:revisar-backlog --grupo=1 --terminales=3 --apply`,
  `--grupo=2 …`, `--grupo=3 …`.

**Cómo revertirlo:** es aditivo. Dejar de pasar `--grupo` restaura el comportamiento anterior; para
quitarlo del todo, revertir el commit de #1806 (borra el servicio y las dos opciones del comando).
No toca BD, `.env`, dinero, permisos ni producción.

## Encadenar sobre el previo que espera merge (#1824, orden de Irving 18-nov)

**Regla:** si una terminal queda libre y hay algo tomable o encadenable, lo toma; no se espera a
Irving para nada que sea solo desarrollo. Nunca debe haber una terminal sin trabajo.

Cuando un item depende (`depende_de`) de otro TERMINADO (`completado`) cuya rama espera el merge
visual de Irving (`esperando_merge_irving`):
1. **Empezar sí:** `RoadmapCircuitoService::estaListoParaEmpezar()` lo cuenta como satisfecho en la
   compuerta de dependencias (despacho y texto de la Torre). «Cerrado para mezclar»
   (`estaCerradoParaDependencia`: completado + `merge_commit`) no cambia.
2. **Rama encadenada:** `circuito:rama` crea la rama desde main y mezcla primero la del previo
   (`previosPendientesDeMerge()`); queda en el log (`rama_encadenada_sobre_previo`). Si hay
   conflicto lo aborta (`encadenado_fallido`) y la rama sigue desde main.
3. **Mezclar en orden:** `MergeRunner::performMerge` rechaza (sin escalar, se reintenta solo) al
   dependiente mientras la rama del previo no sea ancestro de main: primero el previo, luego el
   que encadenó.

Reversible: revertir los tres commits de #1824; no toca BD, `.env`, dinero ni producción.
