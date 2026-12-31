# CONTEXTO MEGAISP — §8. CIRCUITO CC — cómo trabaja HOY (mapa estructural, #507)

> Sección del mapa técnico que antes vivía en `CONTEXTO-MEGAISP.md` (dividido el 2026-11-12, #1372, sin cambiar el
> texto). Si algo aquí contradice el código, el código gana: corregirlo aquí. Índice: `CONTEXTO-MEGAISP.md`.

## 8. CIRCUITO CC — cómo trabaja HOY (mapa estructural, #507)

> Esto se re-investigó desde cero en la sesión del 2026-08-04 porque el modelo mental "el circuito
> corre por rondas cada 30 min" **es falso**. No volver a asumirlo.

### 8.1 Ejecución: CONTINUA, una vuelta POR ITEM

- El cron corre **`circuito:scheduler` cada minuto** (no cada 30). Cada corrida busca slots libres
  (`wt-1..wt-N`, flock por slot), toma items módulo-disjuntos y lanza `deploy/circuito/vuelta.sh` en
  el worktree del slot, **una vuelta por item**.
- **Orden de cada corrida de `circuito:scheduler`** (`SchedulerCommand::handle`, todo dentro de
  `scheduler.lock`; si otra corrida lo tiene, esta sale sin hacer nada):
  1. sella el latido `circuito_scheduler_beat` (antes del candado, así el cron se ve vivo aunque esté pausado);
  2. en pausa (`circuito_pausado`) → sale sin repartir;
  3. **`MergeRunner::drain()` — vacía la cola de merges ANTES de repartir** (hallazgo de #3511).
     Va dentro del candado del scheduler, así que lo recién integrado ya está en `main` cuando se
     reparten items nuevos. `drain()` toma su propio `merge.lock` (si ya hay otro drain devuelve
     `null`), respeta la pausa dentro de sí (devuelve `[]` sin mergear) y dispara UN solo rebuild del
     bundle por drain, desacoplado (`triggerRebuildAsync`), para no retener el candado ~4 min.
     Un fallo del merge no tumba al scheduler. El mismo drain se puede lanzar a mano con `circuito:merge-run`;
  4. consume la bandera del disparo manual (`clearDisparo`);
  5. colisiones en vuelo (#438), tick de Jarvis, destrabe de la bandeja (#547, con su intervalo),
     auditor (#559) y cuello de botella: todo best-effort, nunca frena el reparto;
  6. **recién entonces reparte**: slots libres (`wt-1..wt-N` sin flock), recortados por el **ritmo**
     (`RitmoCircuitoService`, según la cuota del plan; sin medición cae a 4), items módulo-disjuntos
     (`ejecutablesParalelo`), reclamo atómico y `vuelta.sh` por item. Si no hay slots, ritmo o items
     elegibles, deja un `VEREDICTO: 0 vueltas — …` y registra la ociosidad.
- **«Disparar» / «Jalar trabajo ahora» no reparte por sí mismo.** Solo deja una bandera;
  `circuito:disparo-check --watch=58 --poll=3` (cron, como `meganet`) la ve en ≤3 s e invoca a
  `circuito:scheduler`, que sigue siendo el ÚNICO despachador: el botón solo adelanta la corrida
  del minuto (y por tanto también el drain de merges). En pausa no adelanta nada.
- Una terminal que termina **jala el siguiente sin esperar a nadie** (`circuito:claim-next`,
  serializado por `claim.lock`).
- **NO existe cron de rondas ni ventana de tiempo.** `config('circuito.interval_min')` está
  **DEPRECADO**: solo alimentaba la estimación "próxima vuelta" de la UI y hoy solo se usa si se
  apaga `circuito.continuo` (default true, que hace `proximaVueltaAt()` devolver null).
- **Exclusión mutua** (dos terminales nunca toman el mismo item): `flock` + `UPDATE ... WHERE
  estado_aprobacion IN (aprobado_*)` — gana quien afecta 1 fila. **Decisión de Irving: NO migrar a
  `SELECT ... FOR UPDATE SKIP LOCKED`**; el mecanismo actual ya cumple y es el punto más caliente.
- **Orden de la cola** = `scopeOrdenCola` (distinto de `ordered()`, que ordena la BANDEJA):
  urgente → por concluirse/reanudables (`branch` no null o `colision_pausada_por` no null) →
  prioridad → antigüedad.
- **Lease**: `roadmap_items.claimed_at` se sella al reclamar y lo **renueva el latido**
  (`circuito:vivo --watch` → `liveBeat` → `renovarLease`) con un UPDATE crudo que **no toca
  `updated_at`**. `circuito:reap-stuck` libera solo si **AMBAS** señales están frías (antes bastaba
  `updated_at` y mataba workers vivos que llevaban rato sin escribir en su item).

### 8.2 Decisión: Revisor → AUTOPILOT → bandeja de Irving

Cadena de triaje, de más automático a más humano:

1. **Revisor** (#338, `RevisorService`): clasifica y autoriza B técnicos (`aprobado_revisor`). Tiene
   una **denylist de frontera dura** (dinero/seguridad/permisos/prod/destructivo/negocio) que escala
   **sin gastar IA**.
2. **Autopilot** (#507, `AutopilotService`): corre **al escribirse cada brief**
   (`RevisorService::aplicarPreguntas` → `intentar()`, best-effort). Toma la opción `recomendada`
   solo si hay **dato explícito**: `confianza >= umbral` y (nivel A **o** `reversible === true`).
   Config en `config/circuito.php` → `autopilot.*` (`max_nivel` **C** desde 2026-08-04 por decisión
   de Irving —máxima autonomía—, `umbral_confianza` alta, `requiere_reversible` true,
   `ventana_gracia` 0).
   Escribe A→`aprobado_claude`, B→`aprobado_revisor`, y deja rastro en `log` con
   `decidido_por='autopilot'` + la política vigente al decidir.
   **Kill switch = el de siempre** (`circuito_pausado`): en pausa no decide nada.
3. **Bandeja de Irving** (`RoadmapItem::scopeBandeja`): todo lo demás.

**Regla de oro del autopilot:** ausencia, ambigüedad o error → **el item va a Irving, nunca se
ejecuta**. Por eso los briefs viejos (sin `confianza`/`reversible`) NO califican: hay que regenerarlos
con `circuito:rebrief-bandeja` (ver 8.4).

**`guard()` NO es del flujo interno.** Sus únicos consumidores son `RoadmapExternalController` y
`RoadmapMcpController` = la **vía externa** (token Cowork/MCP). Relajarlo para el autopilot sería
abrirle a un token externo la aprobación de B/C. No tocarlo.

### 8.2-bis Qué puede reclamar un worker (guard ÚNICO de despacho, 6e46d55a)

**`RoadmapItem::scopeElegibleParaPool()` es la única puerta.** La usan `ejecutablesParalelo()`
(scheduler + `claim-next`), `scopeAutoEjecutable()` y `circuito:destrabe`; `claimNextParalelo()`
repite las mismas condiciones en el `UPDATE` como candado atómico. Deja FUERA:

- Rótulos de frontera dura **`[BLOCKED-…]` / `[PARKED-…]`** (antes solo se excluía `[PARKED-PROD]`).
  **Desbloquear un item rotulado = QUITARLE el rótulo al título**, nunca re-aprobarlo con el rótulo
  puesto (aprobarlo así solo reabre el ciclo; el endpoint `decidir` lo avisa en la respuesta).
- **`esperando_merge_irving`** = estado TERMINAL de despacho: nivel C (o auto-merge OFF) cuya rama
  **tiene commits** ya no vuelve a `requiere_irving` desde `circuito:integrar` — se parquea con
  `excluir_pool_automatico=1`, sale de la bandeja y vive en **Integración** hasta que Irving mergea
  (`MergeRunner` → `completado` con `merge_commit`). Rama VACÍA = sí es decisión suya.
- **`excluir_pool_automatico`** (master switch: lo activan `bloqueado_por_bucle` y
  `requiere_sesion_supervisada`).
- **Anti-bucle**: 3 escalaciones seguidas a `requiere_irving` con la MISMA huella
  (`escalaciones_fingerprint` = rama + opción elegida + nivel + preguntas) → `bloqueado_por_bucle`
  + fuera del pool. Un cambio material reinicia el contador.
- **Tope de nivel del autopilot**: lo aprobado AUTOMÁTICAMENTE no puede superar
  `autopilot.max_nivel`; `aprobado_irving` (aprobación explícita) siempre pasa.

Re-aprobar un item parqueado desde la Torre responde **422** con la acción que sí lo mueve
(mergear / destrabar); `forzar=true` limpia el parqueo a propósito. El cierre manual de Irving
(`cerrar`/`cancelar`) se respeta siempre (bandera transitoria `cierreManualIrving`).

**Por qué existe esto:** sin el guard, un `[BLOCKED-NEGOCIO]` aprobado o un C que solo esperaba
merge seguía siendo reclamable → el worker lo tomaba, leía el rótulo, lo re-escalaba sin ejecutar y
volvía a la bandeja → se aprobaba otra vez. **#117 dio 13 vueltas idénticas; #99, dieciséis.** Cada
vuelta quema un slot de terminal y tokens para no hacer nada.

### 8.3 Contrato del brief (`roadmap_items.preguntas`, JSON)

```
[{ id:"q1", pregunta:"…", fase:null, requiere_irving:false,
   opciones:[{ texto:"…", recomendada:true, confianza:"alta|media|baja", reversible:true }],
   opcion_elegida:null }]
```

- `confianza`/`reversible` en **null = SIN DATO** (briefs viejos) → el autopilot no los toma.
- Los booleanos se leen con **`RoadmapItem::boolEstricto`**: la coerción de PHP falla hacia el lado
  peligroso (`(bool)"si"` y `!empty("false")` dan TRUE). Ante cualquier ambigüedad: false.
- `preguntasNormalizadas()` conserva el fallback `stripos('RECOMENDADA')` para los items legacy.
- ⚠️ **Los IDs de pregunta son POSICIONALES** (`q1`, `q2`…). `aplicarPreguntas` conserva las
  respuestas por ID, así que **re-briefear un item ya respondido pega la respuesta vieja a una
  pregunta nueva**, con una clave de opción que ya no existe. Por eso el backfill los salta.

### 8.4 Comandos útiles

| Comando | Para qué |
|---|---|
| `circuito:autopilot --dry` | **Auditar la política** sin escribir (ignora la pausa a propósito) |
| `circuito:rebrief-bandeja --solo-resumen` | Checkpoint: cuántos calificarían al autopilot, por nivel |
| `circuito:rebrief-bandeja --apply` | Backfill de briefs viejos (**exige kill switch activo**) |
| `circuito:proponer-opciones --todos --apply` | Brief para B/C de la bandeja sin brief |
| `circuito:thomas --diagnostico` | Estado del reparto: libres/ocupadas, cola, colisiones, ocio-con-cola |
| `circuito:thomas --dry` | Evalúa consultas colgadas sin escribir |
| `circuito:reap-stuck --minutes=N` | Libera reclamos huérfanos de workers muertos (**ojo**: los manda a `requiere_irving`) |
| `circuito:auditor` | **DRY-RUN** del Motor de Auditoría: qué items crearía y por qué (no escribe) |
| `circuito:auditor --dod` | Qué módulos están en su DoD de Fase 1 (sin gaps mecánicos) |
| `circuito:auditor --apply` | Genera trabajo en vivo (respeta umbral, intervalo y los dos kill-switches) |

### 8.4-ter MOTOR DE AUDITORÍA CONTINUA — el generador de trabajo (#559, 2026-08-08)

> El circuito sabía **repartir** (scheduler) y **juzgar** (Thomas/revisor/autopilot), pero no
> **generar**: con la cola vacía, las 6 terminales quedaban ociosas hasta que un humano escribiera
> items. Este motor cierra ese hueco. Manual completo: **`docs/motor-auditoria.md`**.

- **Dónde vive:** `AuditorService` + `circuito:auditor` + `config/circuito.auditor` +
  `Support/InventarioSemilla.php`. Enganchado DENTRO de `circuito:scheduler` (mismo motivo que
  Thomas: el scheduler es el único despachador), **antes** de calcular slots → lo que genera se
  reparte en esa misma vuelta.
- **Corre si:** motor encendido **Y** circuito sin pausar **Y** cola < `umbral_cola` (3) **Y** pasó
  `min_intervalo_minutos` (15). **Kill-switches:** `auditor.enabled` (propio, `--forzar` NO lo salta)
  y `circuito_pausado` (global). **Cap** duro: 10 items/ciclo.
- **La cola se mide con `ejecutablesParalelo()`**, la misma puerta del scheduler — NO contando
  `aprobado_irving`: al 2026-08-08 había 87 aprobados y **0 reclamables** (35 fuera del pool, 26
  esperando merge, 25 rotulados). Contar en bruto = creer que hay cola con la flota parada.
- **Round-robin entre módulos, no un módulo a la vez.** `modulo` es el footprint con el que el
  scheduler serializa: 10 items del mismo módulo ocupan UNA terminal y dejan 5 ociosas.
- **Seis detectores:** hueco ruteado (ruta activa + cuerpo vacío) · enlace de `module.json` que no
  resuelve · TODO/FIXME en comentario · andamiaje resource sin ruta (1 item por módulo) · items sin
  footprint · semilla del inventario (con `vigente` auto-verificable).
- **Clasificación:** frontera dura de Thomas (reusada, no duplicada) → producto; texto que pide
  decidir → producto; resto → mecánico nivel A. Producto = `requiere_irving` + `preguntas` con
  `requiere_irving: true`, jamás reclamable.
- **Dedup en 3 capas:** huella `roadmap_items.auditor_fingerprint` (abiertos Y cerrados) · título
  contra lo que crearon Irving/Cowork/terminales · re-chequeo pre-escritura. ⚠️ **El módulo es parte
  de la identidad**: sin ese guard, "GestionRed: eliminar 1 método de andamiaje" mataba a "Mapas:
  eliminar 93 métodos de andamiaje" (primera corrida creó 6 de 10).
- **Fase 2 (enganche listo):** `AuditorService::medirContraSpec()` devuelve `[]` a propósito. Cuando
  existan los spec items por módulo con su DoD, se llena ahí y no se toca nada más; `InventarioSemilla`
  se retira.

### 8.4-bis TORRE V2 — Thomas, la autoridad intermedia (2026-08-08)

> Antes, la ÚNICA salida de una terminal que dudaba era `requiere_irving`: no había nadie entre las
> seis terminales e Irving, así que cualquier titubeo lo despertaba. Thomas es ese eslabón.

- **`ThomasService`** + `config/circuito.php → thomas`. La política es **DETERMINISTA** (coincidencia
  de términos, sin llamada a IA): la terminal corre `circuito:consultar` y recibe respuesta **en el
  acto**. El contrato es el **exit code**: `0` procede, `1` detente. No espera turnos del loop.
- **Conjunto de escalamiento** (lo único que llega a Irving): **producción · borrar datos · gastar
  dinero · credenciales/seguridad**, más el spec contradictorio. Todo lo demás lo decide Thomas.
  Si ninguna opción propuesta es `reversible`, esa ausencia es la señal → escala.
- **Thomas NO reparte trabajo.** El reparto (slots, módulo-disjunto, reclamo atómico, lease) sigue
  siendo del `circuito:scheduler`, único despachador desde #432 B1. La vuelta de Thomas va
  **enganchada** al scheduler (que ya corre cada minuto), NO en un cron paralelo — uno aparte abriría
  una segunda carrera sobre los mismos items. Respeta el kill switch como el autopilot.
- **Prompt del ejecutor** (`deploy/circuito/prompt-item.txt`): la **regla de oro** va al frente —
  ante duda, opción recomendada → avanza → registra (`circuito:reportar --tipo=decision`); revisión
  POSTERIOR, no previa. La terminal **ya no puede escalar a Irving por su cuenta**.
  `deploy/circuito/prompt.txt` (modo backlog) conserva la política vieja pero está **inalcanzable**:
  el scheduler siempre pasa `CIRCUITO_ITEM`.
- **Kit de la terminal:** `circuito:consultar`, `circuito:reportar`, `circuito:sub-item`.
- Doc de la política: `docs/politica-thomas.md` (se anexa al manual que sirve la API externa).

### 8.4-ter API EXTERNA extendida — alta de items e historial (2026-08-08)

- **Alta:** `POST /{token}/item` y `GET /{token}/crear/{modulo}/{titulo_b64}/{spec_b64?}` (base64url,
  porque el fetcher de Cowork solo hace GET y descarta el query string — mismo motivo que `/setb64`).
  Punto único **`RoadmapIntakeService`**, compartido por la vía externa, las terminales (sub-items) y
  Thomas. **Candado: el item nace SIEMPRE `pendiente_revision`** — crear no aprueba. El nivel
  declarado se sella con su origen real, así el guard #260 sigue impidiendo el auto-aprobado externo.
- **Historial append-only:** tabla `roadmap_item_reports` + `RoadmapReportService`
  (`POST /{token}/item/{id}/reporte`, `GET /{token}/item/{id}/historial`). Antes cada terminal
  concatenaba a mano sobre `comentarios_claude` y con seis escribiendo se pisaban. Esa columna
  ahora es un **espejo legible acotado**, no la fuente.
- **`estado_cola`** es un accessor **DERIVADO, no una columna** (a propósito: los datos ya viven en
  `estado_aprobacion`/`worker_sid`/`branch`/`merge_commit`, y un espejo almacenado se
  desincronizaría entre scheduler, reaper, merge-runner y las seis terminales):
  `en_cola|asignado|en_progreso|en_verificacion|completado|esperando_irving|sin_triar`.
- Token `create_token` propio y rotable; **cae al `write_token`** si no se define (no rompe a Cowork).

### 8.4-quinquies CARRIL MECÁNICO y crear=ejecutar (#566, 2026-08-08)

- **Carril mecánico** (`ThomasService::clasificarMecanico`): auto-aprueba lo que **no tiene nada que
  decidir** (hueco ruteado, andamiaje muerto, ruta 404, clasificar footprint) sin exigir brief, que
  es lo que dejaba items obvios parados en la bandeja. **Cuatro puertas**: (1) fuera del conjunto de
  escalamiento —se reusa el MISMO `thomas.escalamiento` de las consultas, no una copia—, (2) sin
  negocio/producto, (3) **allowlist** de señales mecánicas (sin señal conocida → se queda con
  Irving), (4) nivel ≤ B (un C es decisión de diseño). Tope diario 25 + kill switch de siempre.
  Reusa `aprobado_claude`/`aprobado_revisor`: no inventa estado.
- `circuito:retriar-bandeja` pasa esa política sobre la bandeja y **agrupa por motivo** lo que se
  queda. **NO toca**: `bloqueado_por_bucle` (re-aprobar sin cambio material reabre el bucle),
  items con rama empezada, ni los que sólo esperan merge.
- **Crear = ejecutar** (`RoadmapController::store`): un item creado en la Torre nace
  `aprobado_irving` y entra directo a la cola, con footprint auto-asignado. **La vía externa
  (Cowork/auditor) sigue naciendo `pendiente_revision`** — el candado de la máquina no cambió.
  Excepción: si declara frontera dura, se para y avisa qué categoría lo detuvo.
- `circuito:disparo-check` dejó de ser NO-OP: es un **watcher** que adelanta una corrida del
  scheduler (~0.45 s). **No es un segundo despachador** — invoca al scheduler, que sigue siendo el
  único y tiene su propio flock. Corre como `meganet` (dueño de los worktrees).
- **Reaper rápido**: además del camino lento por timestamps, pregunta por el **flock del slot** (el
  kernel lo suelta aunque el proceso muera de golpe) → libera en minutos, no en 25.
  `RoadmapCircuitoService::slotLibre()`, fail-closed. Cron cada 2 min.

⚠️ **DOS LECCIONES DE FORMA que ya costaron dos veces** (aplican a TODO mapa de términos del
circuito: denylist del revisor, escalamiento de Thomas, clasificador, señales mecánicas):

1. **Palabra completa, no substring.** «Portal colaborador» caía en el módulo del circuito porque
   *cola* vive dentro de *colaborador* — igual que 'login'/'token' en el denylist del revisor (#338).
   El `\b` de PCRE **no sirve con acentos** (la í de «auditoría» rompe el borde): usar
   `(?<![\p{L}\p{N}])…(?![\p{L}\p{N}])` con `/u`.
2. **No distingue mención de negación.** Un spec que dice "esto NO es decisión de negocio" contiene
   *negocio* y se escala igual. Falla hacia el lado seguro, pero castiga los specs bien escritos.

### 8.4-quater ⚠️ EL FRENO QUE QUEDA — footprint desconocido serializa TODO

- Un item con `modulo` **"Sin clasificar"/null/vacío** tiene footprint DESCONOCIDO y por diseño
  (#432 B2) **corre SOLO: bloquea a las 6 terminales** mientras esté en vuelo. Hoy son **27 de 286**
  items activos.
- Peor: un **reclamo huérfano** (worker muerto que dejó el item en `en_progreso`) mantiene ese
  bloqueo hasta que `circuito:reap-stuck` lo libera, y el reaper exige **25 min con AMBAS señales
  frías**. Media hora con la flota entera parada por un item que ya no se está trabajando.
- Es el mayor freno de throughput que queda y es territorio del item **#526** (drift de `modulo`).

### 8.4-sexies La cola de la Torre — causas de lo que NO sale (`ColaCircuitoService`)

Una sola definición para el despachador, el Panorama, Integración y Jarvis. Cada item vivo (no
cerrado ni archivado) cae en exactamente uno: **en curso** (`en_progreso`/`in_progress`/trabajo humano),
**tomable** (lo que `RoadmapCircuitoService::queSigue()` dice: `ronda` = sale ya, `en_turno` = espera
terminal o tope de módulo) o **bloqueado** con UNA causa, evaluada en este orden (`causa()`):

| Causa | Qué significa | Quién la destraba |
|---|---|---|
| `decision` / `insumo` | `requiere_irving`; `insumo` si trae `motivo_espera` distinto de `decision` | Irving |
| `paraguas` | tiene sub-items abiertos; cierra solo al terminar sus partes | solo |
| `espera_merge` | terminado, `esperando_merge_irving` sin `merge_commit` | Irving (Torre → Integración) |
| `dependencia` | `depende_de` o su posición en la fase aún abiertos | solo |
| `espera_creciente` | terminó vacío; reintenta tras una espera que crece | solo |
| `anti_bucle` | `bloqueado_por_bucle`: se repetía sin avanzar | Irving |
| `sesion` | pide trabajarse con Irving presente | Irving |
| `agendado` | `agendado_para` en el futuro | solo |
| `apartado` | fuera del pool (`no_despachable`/`fuera_del_pool`) | Irving |
| `sin_aprobar` | `pendiente_revision` o `aprobado_revisor` sin visto bueno final | Irving |
| `otra` | cualquier otro motivo de `motivoNoDespachable()` | Irving |

(`freno_humano` se cuenta como `decision`.) La foto se cachea 15 s (`circuito.cola_foto`); la lista
«lo que solo Irving puede mover» se ordena por cuántos pendientes libera. `incoherencias` lista los
items donde la Hoja de ruta («en_cola») y el despachador no coinciden.

### 8.5 UI de la Torre (`/releases`)

6 pestañas en `ReleasesIndex.vue` (Panorama, Hoja de ruta, Terminales, Integración, Historial,
Reporte). El **Panorama** (`TorreControl.vue`) ya no habla de "vuelta": muestra terminales
trabajando/libres, el **banner del autopilot**, la bandeja **una pregunta a la vez** ("Pregunta X de
Y", Aprobar deshabilitado hasta responderlas todas) y un **sidebar interno** con bombitas por módulo
(`GET /api/roadmap/torre/decisiones/contadores`) — ese sidebar es de la pantalla, **no** el sidebar
global del sistema.

⚠️ **`modulo` es texto libre** y hay *drift* (item #526): ~12 de 20 grupos no mapean a
`module_sidebar_config`, y hay duplicados (`Auth` vs `Autenticación`). Además de las bombitas, eso
degrada el pre-filtro de no-colisión, que serializa por ese mismo campo.

---

### 8.6 FASE 2A — las tres reglas que dejaron de vivir en la memoria (2026-08-18)

> Las tres nacieron del mismo diagnóstico: **una regla que vive en un solo lugar (o en ninguno) se
> cae sin que nadie se entere.** Por eso cada una tiene su candado, y el candado es un test o un
> exit code, no un párrafo.

**(1) El predicado de despacho tiene UNA definición.** `RoadmapItem::sqlElegibleParaPool()`. La
aplican el scope (`scopeElegibleParaPool`, que filtra el SELECT del scheduler) y el candado atómico
del reclamo (`RoadmapCircuitoService::claimNextParalelo` → `guardReclamoAtomico`). Llegó a vivir en
**cinco** dialectos —scope, SQL crudo del reclamo, `preg_match` del título, copia a mano de
`SupervisorService` y la Vue— y cada vez que uno cambió, los otros se quedaron atrás. La del reclamo
es la CARA: decide qué toca un worker, así que una deriva ahí es una terminal trabajando sobre algo
que no debía.
- Candado sin BD: `tests/Unit/Modules/Addons/Roadmap/PoolGuardCoherenceTest.php` (compara el SQL y
  los bindings de los dos caminos + falla si el reclamo vuelve a enumerar banderas a mano).
- Candado sobre datos reales: `php artisan circuito:coherencia-pool` (READ-ONLY, exit 1 si divergen;
  al 2026-08-18: 283 items, 211 = 211). De paso reporta cuántos dependen del fallback del rótulo:
  **0** — cuando lleve una semana así, el `LIKE` sobre `title` se puede retirar.

**(2) Los frenos son ASIMÉTRICOS** (decisión de Irving, 2026-08-18):
- `origen_bloqueo = 'clasificador'` → **caduca solo** a los `circuito.retriage.clasificador_caduca_dias`
  (14) si nadie lo confirmó. Es un consejo automático; ya no frenaba nada desde 2A.3, así que vencerlo
  sólo lo calla.
- `origen_bloqueo = 'humano'` → **NUNCA caduca.** Es una decisión de Irving y el sistema no la revoca
  por antigüedad. Se **RESURFACEA**: `circuito:digest` §4 la lista cada `resurface_dias` (7) con item,
  fecha, días en pie, **aprobaciones mudas acumuladas** y lo que decía el rótulo. Los que más mudas
  acumulan van arriba: ahí Irving decidió una cosa y quiere otra. Los 33 vivos no son items
  bloqueados por error — son decisiones que olvidó haber tomado; caducarlas se las quitaría a la mala.
- La regla vive en **tres** sitios: la AUSENCIA de la clave en `config/circuito.retriage`, el
  fail-closed de `RetriageFrenosCommand::handle()` y `RetriageNoRevocaFrenoHumanoTest`.
- ⚠️ `frenoDesde()` marca los días como **aproximados** (`38+`) cuando el freno es anterior al rastro
  más viejo del item: los 33 legacy sólo se sellaron en columna el 2026-08-18, y usar esa fecha diría
  "0 días" para todos. Es una cota inferior honesta, no una fecha inventada.

**(3) El guard #456 tiene PRECEDENCIA escrita.** Ampliado a `aprobado_irving`
(`RoadmapItem::ESTADOS_SINCRONIZABLES_DESDE_KANBAN`), las dos direcciones quedan activas a la vez:
`status → estado_aprobacion` (Kanban legado) y `estado_aprobacion → status` (hook de `completado` +
parqueo de C-con-rama). **Gana `estado_aprobacion`** — es la máquina de estados real; `status` es el
espejo Kanban. El guard corta con `if ($item->isDirty('estado_aprobacion')) return;`. Sin ese corte,
los tres callers que escriben AMBOS campos (`decidir`, `integracionRechazo`,
`MergeRunner::markMerged`) quedaban a merced del **orden de registro de los hooks**, que es frágil e
invisible en el diff. Candado: `GuardKanbanPrecedenciaTest`.
- Los veredictos (`aprobado_claude`/`aprobado_revisor`, `requiere_irving`, `completado`, `cancelado`,
  `rechazado`) quedan FUERA del set: mover una tarjeta en un tablero no deshace un veredicto.

**(5) Escalar por JUICIO y escalar por NO HABER MODELO ya no se ven igual (#807).** Es el hallazgo
más incómodo de la fase y de una familia peor que las otras cuatro: aquí **no hay un lector
equivocado que corregir** — el lector es un humano viendo una historia coherente. Con la IA caída el
circuito no se cae: escala todo, el autopilot deja de calificar, y el tablero cuenta que está siendo
prudente. Nada contradice esa historia.
- `RevisorService::CAT_SIN_MODELO` (la llamada falló, el modelo nunca contestó) y `CAT_ILEGIBLE`
  (contestó, pero no salió veredicto usable). Antes las dos se guardaban como `duda`, idéntico a un
  juicio real. **La falla-segura NO cambió** — sólo dejó de ser anónima.
- `proponerOpciones`/`proponerPreguntas` devuelven `motivo`: `'sin_modelo'` vs `'vacio'`. Ése es el
  caso caro: sin `preguntas` el autopilot no califica NADA, y eso es indistinguible de "briefs viejos
  sin confianza/reversible", que es benigno y esperado. `auditarSinModelo()` deja rastro en
  `circuito_revisiones` (misma tabla que ya cuenta el digest; no se inventó una segunda bitácora).
- `circuito:digest` §2-bis separa `autoriza` / `escala por juicio` / `escala SIN MODELO`.
  **`escala:sin_modelo > 0` es lo único que no se puede confundir con prudencia.**
- Cada llamada real es su propia sonda: no hay canario aparte que mantener (que sería, otra vez, una
  segunda definición esperando a quedarse obsoleta).

**(6) Todo proceso programado late, y el digest delata al que no (#808).** Una regla implementada y
NO agendada es un **no-op invisible**: 2A.4 dejó el caducado del clasificador escrito, probado y
fail-closed… y sin su línea de cron no caduca nada.
- `config('circuito.procesos_programados')`: scheduler · re-triage · digest · priorizar-seguridad,
  cada uno con `max_horas` y **qué se pierde** si deja de correr (un "no ha corrido" sin consecuencia
  se ignora).
- **UN solo listener** de `CommandFinished` sella el latido: nadie instrumenta comando por comando, y
  un proceso nuevo sólo necesita su fila en la config.
- `exige_opciones`/`excluye_opciones`: un `--dry` no sella latido. Sin eso, correr el comando a mano
  desde una sesión enmascararía que el cron no existe — justo la mentira que el vigilante evita.
- `agendado()` mira el crontab de verdad y separa **NO AGENDADO** (falta la línea) de *agendado pero
  sin latir* (corre y falla). Piden cosas distintas.
- Es la **§0 del digest**, lo primero que se lee.

**(7) La racha del fallback se mide, no se recuerda (2A.6).** El digest sella el día que
`contarFallbackRotulo()` llegó a 0 (**2026-08-18**), reinicia si vuelve a subir, y sólo a los 7 días
seguidos avisa que ya es seguro retirar el `LIKE` sobre `title`. Una fecha anotada en un reporte es
justo lo que nadie vuelve a mirar.

**(4) `config:cache` volvió al checklist, detrás de un exit code.** `php artisan config:auditar-env
&& php artisan config:cache`. Ver CLAUDE.md (#790). **Hallazgo que conviene no olvidar:** con la
config cacheada el circuito NO se queda sin llave (el Hub `api_integrations` responde antes que el
`env()`), pero si esa fila se cae, la degradación es **silenciosa** — el revisor escala todo con
"confianza baja" y se ve *prudente*, no roto. Item **#807**.

---

### 8.7 FASE 2B — el generador construye su propio sustrato (2026-08-18)

> `AuditorService::medirContraSpec()` dejó de devolver `[]`. Manual: `docs/circuito/directiva-2b.md`;
> la medición que lo fundamenta: `docs/fase2b-paso0-inventario-modulejson.md`.

**Por qué no se escribió el detector semántico.** El Paso 0 midió que los `module.json` describen
**5.5 %** de la superficie (117 endpoints declarados / 2,117 rutas atribuibles a un módulo). Un
detector semántico perfecto sobre ese 5.5 % habría dado dos docenas de items y se habría vuelto a
secar. La pregunta no era cómo escribirlo, era **por qué el sistema no tiene con qué medirse**.

**El primer producto son huecos de DECLARACIÓN**, y tienen la propiedad que se buscaba desde el
principio: **cada `module.json` que se completa amplía la superficie que el detector puede medir en
la vuelta siguiente.** El generador se alimenta a sí mismo porque su primer trabajo es construir el
instrumento con el que va a medir después.

Cuatro detectores, todos por LOOKUP (cada hallazgo traza a un conteo, no a un juicio):

| tipo | regla | gaps (2026-08-18) |
|---|---|---:|
| `spec_declaracion_incompleta` | declara < `umbral_cobertura` (30 %) de sus rutas | 21 |
| `spec_modulo_sin_declarar` | rutas registradas y 0 `api_endpoints` | 15 |
| `spec_desalineada` | declarado ≠ registrado, **dirección desconocida** | 5 |
| `spec_permiso_inexistente` | permiso declarado ausente de `permissions` | **0** |

- ⚠️ **`spec_desalineada` NUNCA dice "falta construir X".** Detectar la discrepancia con certeza no es
  saber qué falta: confianza 1.0 en la discrepancia, **0 en el diagnóstico**. Medido: Flotas declaraba
  `/api/flotas/*` teniendo 65 rutas bajo `flotas/api/*`, y Planes URLs que nunca existieron — los dos
  son la DECLARACIÓN envejecida. Un detector que dijera "falta construir" fabricaría trabajo para
  reconstruir lo que ya existe con otro nombre, que es peor que ruido.
- `spec_permiso_inexistente` en **0 es lo sano, no un detector roto**: su valor es de guardia contra
  regresiones (111/111 permisos declarados existen).
- **Items acotados por tanda** (`cap_por_item` = 25) y la **huella de dedup incluye el tramo**
  (`api_endpoints#tN`) → la vuelta siguiente pide la tanda siguiente. Sin progreso la huella no
  cambia y no se re-crea (falla hacia el lado bueno). Pedirle a Mapas «declara 200 endpoints» no es
  una tarea, es un proyecto.
- **`screens` NO se detecta todavía** (`detectores.sin_screens = false`): sólo 9/43 módulos las
  declaran. Enriquecerlas es el trabajo que producen los items de arriba.

**Métrica de convergencia — `circuito:digest` §5: SUPERFICIE DECLARADA.** Hoy 5.5 %. Mientras suba,
el generador tiene trabajo. El denominador son **sólo las rutas atribuibles a un módulo**: las 133 de
controllers legacy fuera de `app/Modules` no pertenecen a ningún manifiesto y no pueden declararse
por esta vía — meterlas haría la métrica inalcanzable, y una métrica con techo imposible se deja de
mirar.

**Las DOS capas del spec** (no confundirlas, ambas sirven):
- `module.json` → **estructura** (endpoints, permisos, pantallas). Vive con el código. Es lo que se
  mide hoy.
- Item `[SPEC]` → **intención** (criterios de DoD en prosa que Irving escribe desde la Torre sin
  desplegar). **Pendiente, no descartado**; hoy hay 0 items `[SPEC]`.

⚠️ **Hueco de cobertura (item #809):** `circuito.auditor.carriles` lista 26 módulos, así que **14 de
los 41 gaps son invisibles para el motor**. Y dos entradas **no resuelven a ningún directorio** —
`Roadmap / Circuito CC` es el *footprint*, no el nombre del módulo (`app/Modules/Addons/Roadmap`), y
`Reportes` no existe: `rutaModulo()` devuelve null y `detectarGaps` sale por lo bajo **sin avisar**.
Consecuencia: **el módulo del propio circuito nunca se ha auditado.**

### 8.X LA VIGILIA DE THOMAS (2026-08-25) — la mitad que NO depende de la base

`ThomasService::tick()` decide (consultas colgadas + sellado de esfuerzo) y **cuelga del cron del
scheduler**: cuando el 24-ago se comentaron las nueve líneas del circuito, Thomas se quedó **un día
sin latir sin que ninguna pantalla lo dijera**. Por eso se separó su mitad de OBSERVACIÓN:

- **`circuito:thomas-vigilar`** — mide disco, RAM/swap, carga, **los nueve `laravel.log`**,
  procesos, registro de PIDs, freno y edad del snapshot. La base va **al final y en `try/catch`**:
  si no responde, `modo: minimo`, se dice con esas palabras y la vuelta se guarda igual.
- **Cron PROPIO**: `deploy/circuito/vigilia-wrap.sh`, cada minuto. **NO cuelga de `cron-wrap.sh`**
  a propósito: un barrido de `PAUSADO-` no puede dejar ciego al vigilante.
- **Estado en ARCHIVO**, ruta absoluta (misma razón que el centinela del freno #170):
  `storage/app/circuito/thomas/{latido,estado}.json`, escritura atómica. El latido se escribe
  **después** del estado: si la medición falla, el latido envejece y el hombre muerto se dispara.
- **Hombre muerto en la Torre**: compuerta `thomas` — rojo si nunca midió o si el latido pasa de
  180 s; **ámbar** en modo mínimo (vivo pero sin base).
- **REGISTRO DE PIDs** (`storage/app/circuito/thomas/pids/<sid>.json`, lo escribe `vuelta.sh` en
  **bash** con `trap EXIT`): identidad = **PID + `starttime`** (campo 22 de `/proc/<pid>/stat`),
  porque los PID se reciclan. Es el **prerrequisito de cualquier autoridad para matar**: lo que no
  está en el registro NO es del circuito. `ps | grep claude` incluye las sesiones interactivas de
  Irving — `pkill claude` es autoinmune. `RegistroPids` **no tiene método `matar()`**.
- **UMBRALES DE DISCO: una sola política**, `config/umbrales_disco.php` (80 avisa · 85 comprime ·
  90 trunca · 95 pausa). `config/torre_salud.php` **ya no los define**, los deriva. Antes decía
  85/93 y pintaba verde al 82 %.
- **Defecto de medición corregido**: había **nueve** `laravel.log` (uno por worktree, cada uno con
  su `storage/` real) y la sonda medía uno. `wt-2` acumuló **1.86 GB** invisible.

⚠️ **El `pkill claude` autoinmune YA PASÓ de verdad (item #215, 2026-08-25):** cortar una vuelta a
mano con `pkill -TERM -f 'claude -p Eres un EJECUTOR ON-BOX...'` se mató a sí mismo (el shell que
ejecuta el `pkill` trae el patrón LITERAL en su propia línea de comando → `pkill -f` lo encuentra
también a él) y además dejó huérfano el latido `circuito:vivo --watch` (su cmdline no matchea el
patrón). **Comando seguro:** `php artisan circuito:cortar-vuelta --sid=wt-K` (dry-run por default,
`--confirmar` para cortar de verdad) — usa el registro propio (PID+`starttime`) para matar por
**PGID**, nunca por patrón de cmdline, y verifica APARTE que no sobrevive nada del grupo. Detalle y
runbook completo: `docs/circuito/cortar-vuelta-runbook.md`.

Doc: `docs/circuito/thomas-vigilia-entrega-a.md` · inventario previo:
`docs/circuito/thomas-vigilante-paso0.md` · contrato del chat: `docs/circuito/thomas-chat-contrato.md`.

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

### 8.Y Guardia de permisos de las terminales (#1880, 2026-11-19)

Incidente 19-nov 14:09: una terminal corrió `chmod 660 "$f"` con `$f` vacía; cayó sobre `/var/www/megaisp/storage/framework/sessions`
(2660, sin acceso para www-data) y dev dio 500 en todo. Regla: «Las terminales nunca hacen `chmod`/`chown`/`chgrp`/`rm -r` fuera de su worktree ni sobre `storage/` o `bootstrap/cache` del principal. Para sesiones de navegador: `php deploy/circuito/sesion-navegador.php <login_user>` (usa el manejador de sesión de Laravel; la carpeta tiene setgid www-data, no hace falta chmod). Las pruebas usan `SESSION_DRIVER=array` (ya en `phpunit.xml`).»

- **Hook:** `deploy/circuito/guardia-permisos.py hook --modo=bloquear` (PreToolUse, matcher `Bash`). Solo en sesiones del circuito.
  Bloquea (exit 2) `chmod/chown/chgrp/rm -r` con ruta resuelta (symlinks y `..` incluidos) en `storage/` o `bootstrap/cache` del
  principal, o fuera del worktree propio y de `/tmp`; con argumento vacío o variable sin garantía (usar `"${f:?}"`); y con rutas
  por stdin (`xargs`). No toca lecturas ni git. Falla abierto ante errores propios. No es hermético (un script o intérprete no pasa
  por él). Prueba: `python3 -B deploy/circuito/prueba-guardia-permisos.py`. Registro: `storage/logs/guardia-permisos.log` del principal.
- **Cableado:** `vuelta.sh` carga `deploy/circuito/hooks-circuito.json` con `claude -p --settings` (versionado, nada que editar a mano;
  surte efecto al llegar a main). Para regresar a «solo avisar»: `--modo=avisar` en ese JSON. Las terminales interactivas no lo cargan.
- **Watchdog:** `circuito:watchdog` revisa `framework/{sessions,cache,views}` y `logs` (u+rwx, g+rwx, g+s en sessions), levanta la
  alerta `permisos_storage` y la Torre la muestra. Solo alerta, no repara. Con el circuito pausado no revisa.
- Vigilante de cron (fuera del repo, sin cambios): `/home/meganet/circuito/vigila-permisos-storage.sh`.
