#!/usr/bin/env bash
# Ejecutor ON-BOX del Circuito CC — una vuelta.
# Defensa en capas: kill switch (circuito_pausado) + flock (instancia única) +
# herramientas acotadas por modo (NUNCA --dangerously-skip-permissions) + timeout + log.
# Corre bajo el usuario meganet (donde el CLI `claude` está autenticado).
set -uo pipefail

export HOME=/home/meganet
export PATH="/home/meganet/.local/bin:/usr/local/bin:/usr/bin:/bin"

# El ejecutor se autentica con el login claude.ai (OAuth, ~/.claude/.credentials.json).
# El entorno de dev trae ANTHROPIC_API_KEY (de .bashrc/.env, para las features de IA de
# MegaISP) que TIENE PRECEDENCIA y rompe el headless ("Invalid API key"). La desactivamos
# solo para esta invocación (no toca el .env ni el runtime de la app).
unset ANTHROPIC_API_KEY ANTHROPIC_AUTH_TOKEN CLAUDE_API_KEY

# #1077 — CONSTANCIA DE COBRO. Tras el unset, solo queda otra vía por la que `claude -p` se cobraría
# por API: una llave/apiKeyHelper en los settings de la CLI. Se revisa en cada arranque y se
# registra en circuito_ejecuciones.cobro (suscripcion|api). Si es "api" se avisa en el log.
COBRO="suscripcion"
for _s in "$HOME/.claude/settings.json" "$HOME/.claude/settings.local.json"; do
  if [ -r "$_s" ] && grep -aqE '"(apiKeyHelper|ANTHROPIC_API_KEY|ANTHROPIC_AUTH_TOKEN|CLAUDE_API_KEY)"' "$_s"; then COBRO="api"; fi
done
[ -r "$HOME/.claude/.credentials.json" ] || COBRO="desconocido"

PROJ="/var/www/megaisp"
RUNTIME="/home/meganet/circuito"
LOGDIR="$RUNTIME/logs"
# Aislamiento por worktree (#334 Fase 0): el ejecutor trabaja en SU worktree dedicado,
# NUNCA en el checkout principal ($PROJ) donde viven las sesiones interactivas de CC.
# PARALELO (#334 Fase 1): el scheduler pasa CIRCUITO_ITEM/WT/SID → una vuelta POR item en su
# worktree (wt-K). Sin CIRCUITO_ITEM = modo legacy (backlog completo en wt-exec).
ITEM="${CIRCUITO_ITEM:-}"
WT="${CIRCUITO_WT:-$RUNTIME/wt-exec}"
SID="${CIRCUITO_SID:-wt-exec}"           # id de sesión para el estado live por-sesión (#334)
# #211 — MODO DIRIGIDO DE UNA SOLA VUELTA. El pool continuo (más abajo) es diseño deliberado:
# mantiene el slot lleno pidiendo el siguiente item apenas termina el actual. Pero no había forma
# de pedirle "solo ESTE item y para" — cualquier verificación supervisada de un item concreto se
# llevaba trabajo ajeno detrás. CIRCUITO_ONCE=1 corta el `while` después de $ITEM sin tocar el
# comportamiento por defecto (ONCE=0 = idéntico a como era siempre).
ONCE="${CIRCUITO_ONCE:-0}"
LOCK="$RUNTIME/${SID}.lock"              # lock POR worktree → N vueltas en paralelo (una por slot)
# #170 — CENTINELA DEL FRENO DE MANO. Ruta ABSOLUTA: este script hace `cd` al worktree del slot,
# y cada worktree tiene su propio storage/ real — una ruta relativa daría un freno por terminal.
# Se consulta con `test -e`, SIN php y SIN base: es lo que lo hace fiable con MySQL caído (y lo que
# lo hace instantáneo, que es lo que permite consultarlo en cada iteración sin costo).
CENTINELA="${CIRCUITO_FRENO_CENTINELA:-/var/www/megaisp/storage/app/circuito/PAUSA}"
frenado(){ [ -e "$CENTINELA" ]; }

# CANDADO DE LA BASE DE PRUEBAS (incidente 2026-08-25 18:14). Ruta ABSOLUTA por $PROJ, misma
# razón que el centinela de arriba: este script corre sobre worktrees que pueden estar en ramas
# ANTERIORES al candado de PHP, y entonces esa capa no existe ahí. Ésta no se bifurca.
if [ -r "$PROJ/deploy/circuito/guard-bd-pruebas.sh" ]; then
  . "$PROJ/deploy/circuito/guard-bd-pruebas.sh"
else
  echo "FATAL: falta $PROJ/deploy/circuito/guard-bd-pruebas.sh — no arranco sin el candado." >&2
  exit 1
fi

PROMPT_FILE="$PROJ/deploy/circuito/prompt.txt"
PROMPT_ITEM_FILE="$PROJ/deploy/circuito/prompt-item.txt"
# #9990302 — GUARD DE VIDA MÁXIMA POR-TIPO DE BRIEF (decisión de Irving en #9990295, q2 opción 2).
# El scheduler (SchedulerCommand::lanzarVueltaItem) ya resuelve este valor por nivel_riesgo del
# item (A=600s/B=1200s/C=2700s, config('circuito.vida_maxima')) y lo manda por env; el default de
# aquí solo cubre invocaciones manuales/legacy sin scheduler (modo backlog, CIRCUITO_ITEM vacío).
TIMEOUT="${CIRCUITO_TIMEOUT:-600}"      # segundos por vuelta (10 min por default)
# Cortesía de SIGTERM→SIGKILL: si el proceso ignora el SIGTERM del timeout, `-k` manda un SIGKILL
# de respaldo tras este margen (antes no había respaldo — un proceso sordo a la señal quedaba vivo
# indefinidamente). Ver más abajo: RC=137 (necesitó el SIGKILL) es la señal que dispara la
# escalación SIEMPRE-a-la-bandeja de q3, distinta del RC=124 normal (SIGTERM bastó).
GRACE="${CIRCUITO_VIDA_MAXIMA_GRACE:-30}"
MAXTURNS="${CIRCUITO_MAXTURNS:-60}"
# MODEL se resuelve MÁS ABAJO desde `circuito:flags` (settings circuito_modelo_rutina/forzar, #336).
# CIRCUITO_MODEL sigue siendo el override manual de más prioridad (pruebas ad-hoc sin tocar settings).

mkdir -p "$LOGDIR"

# #175 — RETENCIÓN de logs de vuelta. Antes se acumulaban para siempre (uno por ejecución,
# nunca se borraban): 14 días, igual que la retención ya establecida para backup_db:process.
find "$LOGDIR" -maxdepth 1 -name 'vuelta-*.log' -mtime +14 -delete 2>/dev/null || true

TS="$(date +%Y%m%d-%H%M%S)"
LOG="$LOGDIR/vuelta-$TS-$SID.log"
LOG_MAXBYTES=$((20*1024*1024))  # 20 MB
log(){ echo "[$(date +%H:%M:%S)] $*" | tee -a "$LOG"; }

# #175 — ROTACIÓN por tamaño. Origen del incidente: en modo POOL CONTINUO el while-loop de más
# abajo puede encadenar items durante horas sin que el proceso vuelva a arrancar (un "zombie" que
# no se cae), y $LOG es un único archivo fijo desde el arranque → creció a 278 MB sin límite.
# Se llama entre items del pool: si el log activo ya pasó el tope, abre uno nuevo (mismo SID).
rotar_log_si_crecio(){
  local size
  size="$(stat -c%s "$LOG" 2>/dev/null || echo 0)"
  if [ "$size" -ge "$LOG_MAXBYTES" ]; then
    TS="$(date +%Y%m%d-%H%M%S)"
    local prev="$LOG"
    LOG="$LOGDIR/vuelta-$TS-$SID.log"
    log "Rotación por tamaño (${size} bytes >= ${LOG_MAXBYTES}). Log anterior: $prev"
  fi
}

# Lock de instancia única: si ya hay una vuelta corriendo, salgo (nunca solapar).
exec 9>"$LOCK"
if ! flock -n 9; then
  log "Otra vuelta en curso (lock ocupado). Salgo."
  exit 0
fi

cd "$PROJ" || { log "No pude cd a $PROJ"; exit 1; }

# Kill switch + modo (machine-readable).
FLAGS="$(php artisan circuito:flags 2>>"$LOG")"
PAUSED="$(printf '%s\n' "$FLAGS" | sed -n 's/^pausado=//p')"
MODO="$(printf '%s\n' "$FLAGS" | sed -n 's/^modo=//p')"
MODELO_FLAG="$(printf '%s\n' "$FLAGS" | sed -n 's/^modelo=//p')"
MODEL="${CIRCUITO_MODEL:-${MODELO_FLAG:-sonnet}}"   # #336: settings circuito_modelo_rutina/forzar; CIRCUITO_MODEL manda si viene.
[ "$COBRO" = "suscripcion" ] || log "ALERTA #1077: cobro=$COBRO — la vuelta podría cobrarse por API, no por la suscripción."
log "flags: pausado=${PAUSED:-?} modo=${MODO:-?} modelo=${MODEL:-?}"

# ── REGISTRO DE PROCESOS DEL CIRCUITO (vigilancia de Jarvis) ────────────────────────────────
# Se escribe EN BASH, no en PHP, y a propósito: tiene que existir cuando la base no responde y
# cuando la app está rota, que es justo cuando hace falta saber quién está corriendo. PHP sólo lee.
#
# POR QUÉ: el vigilante sólo puede tocar procesos que identifique como del circuito POR SU PROPIO
# REGISTRO. Sin esto, la única forma de identificarlos es el nombre del binario — y `ps | grep
# claude` incluye las sesiones interactivas de Irving. Un `pkill claude` es autoinmune.
#
# IDENTIDAD = PID + STARTTIME: los PID se reciclan. El campo 22 de /proc/<pid>/stat es inmutable
# para ese proceso; si no coincide, la entrada está muerta aunque el número siga existiendo.
# Se parsea DESPUÉS del último ')' porque el campo 2 es el nombre del ejecutable entre paréntesis.
JARVIS_PIDS="${CIRCUITO_JARVIS_PIDS:-/var/www/megaisp/storage/app/circuito/jarvis/pids}"
PIDFILE="$JARVIS_PIDS/${SID}.json"

registrar_pid(){  # $1 = item (puede venir vacío)
  mkdir -p "$JARVIS_PIDS" 2>/dev/null || return 0
  local st pgid tmp
  st="$(sed -e 's/^.*) //' "/proc/$$/stat" 2>/dev/null | awk '{print $20}')"
  pgid="$(ps -o pgid= -p $$ 2>/dev/null | tr -d ' ')"
  tmp="$PIDFILE.tmp.$$"
  # Escritura atómica (tmp+rename): el vigilante nunca lee un registro a medio escribir.
  printf '{"sid":"%s","pid":%s,"pgid":"%s","starttime":"%s","item":"%s","wt":"%s","log":"%s","modelo":"%s","timeout":%s,"desde_ts":%s,"host":"%s"}\n' \
    "$SID" "$$" "${pgid:-}" "${st:-}" "${1:-}" "$WT" "$LOG" "${MODEL:-}" "${TIMEOUT:-0}" "$(date +%s)" "$(hostname)" \
    > "$tmp" 2>/dev/null && mv -f "$tmp" "$PIDFILE" 2>/dev/null || rm -f "$tmp" 2>/dev/null
}

borrar_pid(){ rm -f "$PIDFILE" 2>/dev/null || true; }

# ── HISTÓRICO DE ARRANQUES DE claude -p (familia GASTO, #706 sub-item de #208) ──────────────
# APPEND-ONLY, a propósito distinto de $PIDFILE de arriba: ese es estado VIVO (una fila por SID,
# se borra al terminar por el trap EXIT); esto es HISTORIA (una línea por arranque, nunca se
# borra ni se trunca aquí) — es lo único que le permite a la vigilia contar "invocaciones/hora"
# más allá de la vuelta que está corriendo ahora mismo. JSONL para que el lector en PHP no tenga
# que parsear texto libre.
JARVIS_ARRANQUES="${CIRCUITO_JARVIS_ARRANQUES_LOG:-$(dirname "$JARVIS_PIDS")/arranques-claude.log}"
registrar_arranque(){  # $1 = item (puede venir vacío)
  mkdir -p "$(dirname "$JARVIS_ARRANQUES")" 2>/dev/null || return 0
  printf '{"ts":%s,"sid":"%s","item":"%s","modelo":"%s"}\n' \
    "$(date +%s)" "$SID" "${1:-}" "${MODEL:-}" >> "$JARVIS_ARRANQUES" 2>/dev/null || true
}

# El trap cubre timeout, kill y error: si la vuelta muere de cualquier forma, el registro no queda
# mintiendo. Y si aun así quedara colgado, el propio vigilante lo detecta por `starttime` y lo
# reporta como entrada colgada en vez de creerle.

# #927 — RED DE ÚLTIMO RECURSO. El bloque de fin anormal de `ejecutar_una` cubre a `claude -p`
# cuando devuelve, pero NO cubre que muera el script entero (SIGKILL del padre, OOM, kill switch a
# media vuelta): ahí el item se queda `en_progreso` con el worker_sid pegado y nadie lo suelta.
# Este trap sólo actúa si el item SIGUE reclamado por ESTE sid — si la vuelta cerró bien, o si ya
# lo parqueó el bloque de arriba, no hace nada. Best-effort: nunca cambia el código de salida.
soltar_claim_huerfano(){
  [ -z "${ITEM:-}" ] && return 0
  # #927b — DESDE EL CHECKOUT PRINCIPAL, no desde el worktree. `vuelta.sh` viene de `main` (lo
  # invoca el scheduler con `base_path()`), pero hace `cd "$WT"`, así que `php artisan` resolvía
  # contra la app del WORKTREE — que va al commit con el que se provisionó y puede ir atrasada.
  # Falla real medida el 2026-09-04 06:01: «Command "circuito:soltar-claim" is not defined», el
  # claim de #923 no se soltó y 9 min después el reaper lo escaló a la bandeja. El `|| true` lo
  # hizo fallar en SILENCIO, que es justo lo que un último recurso no debe hacer.
  # Esto es infraestructura del circuito, no trabajo del item: va contra la app canónica.
  (cd "$PROJ" && php artisan circuito:soltar-claim "$ITEM" --sid="$SID") >>"$LOG" 2>&1 \
    || log "aviso: no se pudo soltar el claim de #$ITEM (sid=$SID)."
}
limpiar_al_salir(){ borrar_pid; soltar_claim_huerfano; }
trap limpiar_al_salir EXIT

# Registra la fila de ejecución (#319). Nunca tumba la vuelta si falla.
registrar(){  # started finished modo pausado rc meta modelo
  php artisan circuito:registrar-ejecucion \
    --started="$1" --finished="$2" --modo="$3" --pausado="$4" --rc="$5" \
    --log="$LOG" --meta="$6" --modelo="${7:-}" --cobro="${COBRO:-desconocido}" --api-key-source="${API_SRC:-}" --num-turns="${NUM_TURNS:-}" --costo-usd="${COSTO_USD:-}" >>"$LOG" 2>&1 || log "aviso: no se pudo registrar la ejecución."
}

# El centinela manda sobre el flag de base: existe para funcionar cuando la base NO contesta, así
# que si `circuito:flags` falló (PAUSED vacío) esto sigue siendo verdad.
if frenado; then
  log "FRENO DE MANO PUESTO (centinela $CENTINELA). No ejecuto nada."
  cat "$CENTINELA" 2>/dev/null | tee -a "$LOG"
  php artisan circuito:vivo --end --sid="$SID" >>"$LOG" 2>&1 || true
  exit 0
fi

if [ "$PAUSED" = "1" ]; then
  NOW="$(date +%s)"
  log "Circuito EN PAUSA (kill switch activo). No ejecuto nada."
  # Cierra cualquier estado en vivo colgado (#335) para que la Torre no muestre "corriendo".
  php artisan circuito:vivo --end --sid="$SID" >>"$LOG" 2>&1 || true
  registrar "$NOW" "$NOW" "${MODO:-aviso_previo}" "1" "0" '{}' "$MODEL"
  exit 0
fi

# Herramientas por modo (opción a). aviso_previo => solo Bash; autonomo => Bash+Edit+Write
# (+Read, requisito de Edit). JAMÁS --dangerously-skip-permissions.
if [ "$MODO" = "autonomo" ]; then
  TOOLS="Bash Edit Write Read"
else
  TOOLS="Bash"
fi
log "modo=${MODO:-aviso_previo} model=$MODEL tools=[$TOOLS] timeout=${TIMEOUT}s maxturns=$MAXTURNS"

# ── Aislamiento por worktree (#334 Fase 0) ──────────────────────────────────────────────
# Provisiona (idempotente) el worktree dedicado del ejecutor y lo sincroniza a main limpio.
# Se corre DESDE $PROJ (checkout principal) para que el comando resuelva bien la fuente de
# los symlinks/vendor. Si falla, ABORTO la vuelta (no caigo al checkout principal → jamás
# vuelvo a la colisión).
if ! php artisan circuito:provision-worktree --path="$WT" >>"$LOG" 2>&1; then
  log "No pude provisionar el worktree $WT. Aborto la vuelta (no toco el checkout principal)."
  NOW="$(date +%s)"
  php artisan circuito:vivo --end --sid="$SID" >>"$LOG" 2>&1 || true
  registrar "$NOW" "$NOW" "${MODO:-aviso_previo}" "0" "1" '{}' "$MODEL" 2>/dev/null || true
  exit 1
fi
cd "$WT" || { log "No pude cd a $WT"; exit 1; }
log "Ejecutor aislado en worktree $WT (sid=$SID)."

# Ejecuta UNA vuelta para el $ITEM (o backlog) actual: sincroniza el worktree a main limpio,
# arma el prompt, corre claude -p con latido en vivo y registra la ejecución.
ejecutar_una() {
  # #213 — RESCATE DE BITÁCORA. Si la vuelta anterior dejó el worktree en HEAD DESATADO con
  # commits que main todavía no tiene (p.ej. commiteó un reporte de descomposición sin crear
  # rama — el protocolo "NO CABE" pide explícitamente NO crear rama), el `checkout --detach -f
  # main` de abajo los abandona sin ninguna referencia y el garbage collector se los come en
  # silencio; el único rastro queda enterrado en un log que nadie lee (medido en #213, incidente
  # real con #191: commit 1983a888 perdido a los 32s). Antes de saltar a main: si HEAD está
  # desatado y trae commits que main no tiene, los rescato en una rama dedicada — así nunca se
  # pierde nada, sea cual sea la razón por la que quedaron ahí (no solo la bitácora).
  if ! git -C "$WT" symbolic-ref -q HEAD >/dev/null 2>&1; then
    STRAY_SHA="$(git -C "$WT" rev-parse HEAD 2>/dev/null || true)"
    if [ -n "$STRAY_SHA" ] && ! git -C "$WT" merge-base --is-ancestor "$STRAY_SHA" main 2>/dev/null; then
      RESCUE_BRANCH="circuito/bitacora-rescate-$(date +%Y%m%d-%H%M%S)-${SID}"
      if git -C "$WT" branch "$RESCUE_BRANCH" "$STRAY_SHA" >>"$LOG" 2>&1; then
        log "RESCATE #213: HEAD desatado traía commits sin rama ($STRAY_SHA) — salvados en $RESCUE_BRANCH antes de saltar a main."
      else
        log "aviso: no pude rescatar el HEAD desatado ($STRAY_SHA) en una rama — revisar a mano."
      fi
    fi
  fi

  # Cada item arranca de MAIN fresco (con lo ya mergeado por los otros workers). `checkout
  # --detach -f main` NO checa la rama main (vive en $PROJ) → git lo permite en el worktree.
  git -C "$WT" checkout --detach -f main >>"$LOG" 2>&1 || log "aviso: no pude sincronizar $WT a main."
  git -C "$WT" clean -fdq >>"$LOG" 2>&1 || true

  # El worktree ya está en main; verifico ANTES de soltar al agente que este árbol no puede
  # borrar la base de dev. Si el agente reanuda una rama vieja, el candado de PHP que viaja en
  # main lo vuelve a atrapar dentro del proceso de phpunit. Aquí se corta el caso de raíz: un
  # árbol no apto ni siquiera llega a tener un agente encima.
  if ! guard_bd_pruebas "$WT" "$SID"; then
    log "Vuelta ABORTADA: el worktree $WT no es apto para pruebas (ver storage/app/circuito/guard-bd-pruebas.log)."
    return 1
  fi

  if [ -n "$ITEM" ]; then
    PROMPT_TEXT="$(sed -e "s/__ITEM_ID__/$ITEM/g" -e "s/__SID__/$SID/g" "$PROMPT_ITEM_FILE")"
    log "modo POR-ITEM: trabajando SOLO el item #$ITEM"

    # CIRC-02b PASO 3 (#9990901) — si el item tiene respuesta(s) de Irving sin consumir
    # (roadmap_item_respuestas), se anteponen al prompt con precedencia sobre el plan original.
    RESPUESTA_BLOQUE="$(php artisan circuito:respuesta-prompt "$ITEM" 2>/dev/null || true)"
    if [ -n "$RESPUESTA_BLOQUE" ]; then
      PROMPT_TEXT="${RESPUESTA_BLOQUE}"$'\n\n'"${PROMPT_TEXT}"
      log "PASO 3: respuesta(s) de Irving inyectada(s) con precedencia en el prompt del item #$ITEM."
    fi
    # #9991165 (Fase 3) — ADJUNTOS del item: exit 0 = bloque con rutas absolutas (se antepone);
    # exit 1 = sin adjuntos; exit 2 = FAIL-CLOSED, falta un adjunto en disco → la vuelta NO arranca
    # (el comando ya marcó el item requiere_irving/adjunto_faltante y avisó). Sin contrato no se
    # construye a ciegas (#9990934).
    ADJUNTOS_BLOQUE="$(php artisan circuito:adjuntos-prompt "$ITEM" --sid="$SID" 2>>"$LOG")"; ADJ_RC=$?
    if [ "$ADJ_RC" -eq 2 ]; then
      log "Vuelta NO ARRANCA: el item #$ITEM tiene adjuntos registrados que no están en disco (fail-closed, marcado requiere_irving/adjunto_faltante)."
      return 1
    elif [ "$ADJ_RC" -eq 0 ] && [ -n "$ADJUNTOS_BLOQUE" ]; then
      PROMPT_TEXT="${ADJUNTOS_BLOQUE}"$'\n\n'"${PROMPT_TEXT}"
      log "ADJUNTOS: bloque con las rutas absolutas de los adjuntos del item #$ITEM inyectado al inicio del prompt."
    fi
  else
    PROMPT_TEXT="$(cat "$PROMPT_FILE")"
  fi
  registrar_pid "${ITEM:-}"
  registrar_arranque "${ITEM:-}"
  log "===== inicio de la vuelta (claude -p) ====="

  local START FIN RC HB_PID META
  START="$(date +%s)"
  php artisan circuito:vivo --start --sid="$SID" --log="$LOG" >>"$LOG" 2>&1 || log "aviso: no se pudo marcar inicio live."
  php artisan circuito:vivo --watch --sid="$SID" --log="$LOG" >/dev/null 2>&1 &
  HB_PID=$!

  # #1117 — stream-json: el JSON crudo va a $LOG.jsonl (de ahí salen apiKeySource, num_turns y
  # total_cost_usd) y el TEXTO se vuelca a $LOG como siempre, en vivo, porque el resto del script
  # (CIRCUITO_META, 'Reached max turns', 'session limit', circuito:vivo --watch) lee el LOG como texto.
  local JSONL="$LOG.jsonl"; : >"$JSONL"
  # #1880 — hooks propios del circuito (guardia de permisos). Se cargan solo en las vueltas, desde el
  # archivo versionado; si no está, la vuelta corre igual.
  local HOOKS_ARGS=()
  [ -f "$PROJ/deploy/circuito/hooks-circuito.json" ] && HOOKS_ARGS=(--settings "$PROJ/deploy/circuito/hooks-circuito.json")
  timeout -k "$GRACE" "$TIMEOUT" claude -p "$PROMPT_TEXT" \
    "${HOOKS_ARGS[@]}" \
    --model "$MODEL" \
    --allowed-tools $TOOLS \
    --max-turns "$MAXTURNS" \
    --output-format stream-json --verbose \
    2>>"$LOG" | tee -a "$JSONL" | jq -Rr --unbuffered 'fromjson? | (
        if .type=="assistant" then (.message.content[]? | if .type=="text" then .text elif .type=="tool_use" then "[tool] \(.name)" else empty end)
        elif .type=="result" then (if .subtype=="error_max_turns" then "Reached max turns" else empty end), (.result // empty)
        else empty end)' >>"$LOG" 2>&1
  RC=${PIPESTATUS[0]}
  # Telemetría de la vuelta (solo el NOMBRE de la fuente de la llave, jamás un valor).
  API_SRC="$(jq -Rr 'fromjson? | select(.type=="system" and .subtype=="init") | .apiKeySource // empty' "$JSONL" 2>/dev/null | head -1)"
  NUM_TURNS="$(jq -Rr 'fromjson? | select(.type=="result") | .num_turns // empty' "$JSONL" 2>/dev/null | tail -1)"
  COSTO_USD="$(jq -Rr 'fromjson? | select(.type=="result") | .total_cost_usd // empty' "$JSONL" 2>/dev/null | tail -1)"
  case "$API_SRC" in ""|none|oauth|OAuth) ;; *) log "ALARMA: apiKeySource='$API_SRC' (no es suscripción) — esta vuelta se cobró por API."; COBRO="api";; esac
  FIN="$(date +%s)"

  if [ -n "${HB_PID:-}" ]; then kill "$HB_PID" 2>/dev/null; wait "$HB_PID" 2>/dev/null; fi
  php artisan circuito:vivo --end --sid="$SID" >>"$LOG" 2>&1 || log "aviso: no se pudo marcar fin live."

  log "===== fin de la vuelta ====="
  if [ "$RC" -eq 137 ]; then log "Vuelta forzada con SIGKILL (guard de vida máxima: ignoró SIGTERM a los ${TIMEOUT}s, ${GRACE}s de cortesía)."
  elif [ "$RC" -eq 124 ]; then log "Vuelta cortada por timeout (${TIMEOUT}s)."
  elif [ "$RC" -ne 0 ]; then log "claude terminó con código $RC."
  else log "Vuelta OK."; fi

  META="$(grep -a 'CIRCUITO_META:' "$LOG" | tail -1 | sed 's/^.*CIRCUITO_META: *//')"
  [ -z "$META" ] && META='{}'

  # PARQUEO EN TIMEOUT (#burn-fix, revisado 2026-08-20): un item que timeouteó (RC=124) no se
  # re-encola A CIEGAS — si no, re-timeoutea y vuelve a quemar 600s de Max. Pero "no a ciegas" no es
  # "nunca": el item que AVANZÓ (commits en su rama) es barato de reanudar y `scopeOrdenCola` ya lo
  # prioriza como reanudable, mientras que el que giró en vacío es el que hay que atrapar.
  # La regla vive en `circuito:parquear-timeout` (PHP, testeable) y no aquí: decide si el circuito
  # re-gasta 600s de límite, y eso no debe vivir en un string de bash.
  # Bonus que se conserva: su META quedó en blanco (no emitió CIRCUITO_META), así que el grep de
  # arriba arrastraría el META del item ANTERIOR del pool-continuo (mal-atribución real:
  # #224→#203); en timeout forzamos la atribución al item verdadero ($ITEM).
  # #927 — CIERRE POR RESULTADO, NO POR CAUSA. Antes esta rama sólo corría con RC=124 (timeout),
  # así que una vuelta muerta por `Reached max turns` (RC=1) se iba de largo: el item se quedaba
  # `en_progreso` con el worker_sid pegado, el worker seguía al siguiente item, y minutos después
  # el reaper lo veía como «reclamo huérfano» — causa equivocada en el log y un slot comido.
  # Medido el 2026-09-03: 4 claims huérfanos en un día (#842, #875, #871 x2, este último con
  # reap_count=9 rebotando entre el reaper y jarvis-ya-decidido).
  # La regla ahora es: la vuelta terminó MAL (RC != 0), sea cual sea el motivo → decide y suelta.
  # Quien decide sigue siendo `circuito:parquear-timeout` (PHP, testeable); aquí sólo se le dice
  # la causa real para que el motivo del log no mienta.
  if [ "$RC" -ne 0 ] && [ -n "${ITEM:-}" ]; then
    # #9990302 — RC=137 (necesitó el SIGKILL de respaldo, no solo SIGTERM) es la causa dedicada
    # `sigkill`: `circuito:parquear-timeout` la trata distinto (SIEMPRE escala, nunca reanuda solo
    # — decisión q3 de Irving), a diferencia de un RC=124 normal (SIGTERM bastó), que sigue la
    # reanudación-si-avanzó de siempre.
    HORA_RESET=""
    if [ "$RC" -eq 137 ]; then CAUSA="sigkill"; DESC="Guard de vida máxima: SIGKILL de respaldo (${TIMEOUT}s + ${GRACE}s de cortesía)"
    elif [ "$RC" -eq 124 ]; then CAUSA="timeout"; DESC="Timeout ${TIMEOUT}s"
    elif grep -aq 'Reached max turns' "$LOG"; then CAUSA="max_turns"; DESC="Agotó sus turnos (max-turns)"
    elif grep -aq 'session limit' "$LOG"; then
      # #9990426 — límite de sesión de la CUENTA (no del item): el texto real medido es
      # "You've hit your session limit . resets 12pm (America/Mexico_City)". Matcheamos SOLO
      # el fragmento estable 'session limit', nunca la hora/zona (cambian cada día). La hora de
      # reset es un extra best-effort: si no se puede leer con confianza, se omite el flag.
      CAUSA="limite_cuenta"; DESC="Límite de sesión de la cuenta (Claude) alcanzado"
      HORA_RESET=$(grep -aoiE 'resets [0-9]{1,2}(am|pm)' "$LOG" | head -1 | grep -oiE '[0-9]{1,2}(am|pm)')
    else CAUSA="error"; DESC="Terminó con código $RC"; fi
    META="{\"items_tocados\":[$ITEM],\"n_propuestas\":0,\"n_decisiones\":0,\"ejecuto\":false,\"resumen\":\"${DESC} — ver circuito:parquear-timeout (reanudado si la rama tiene commits; a la bandeja si no).\"}"
    # #927b — también desde el checkout principal, por el mismo desfase de versión: hoy este
    # comando SÍ existe en los worktrees, pero depende de con qué commit se provisionaron.
    HORA_RESET_FLAG=""
    if [ -n "$HORA_RESET" ]; then HORA_RESET_FLAG="--hora-reset=$HORA_RESET"; fi
    # FASE 4b (#9990418) — la CUENTA (no el item) se quedó sin límite: sin esto, `parquear-timeout`
    # solo decidía dónde volvía a la cola ESTE item, pero ningún freno detenía al resto de las
    # terminales, que seguían chocando contra el mismo límite hasta detectarlo cada una por su
    # cuenta. Pone el freno-con-expiración (FASE 4a, #9990417) ANTES de reencolar: salida limpia,
    # log claro, no aborta el resto del pool (si falla, solo queda un aviso — el item se reencola
    # igual con `parquear-timeout` de abajo).
    if [ "$CAUSA" = "limite_cuenta" ]; then
      log "Límite de cuenta detectado: pongo el freno-con-expiración (se autolimpia solo)."
      (cd "$PROJ" && php artisan circuito:freno-por-limite $HORA_RESET_FLAG) >>"$LOG" 2>&1 \
        || log "aviso: no pude poner el freno-por-límite (causa=$CAUSA); el item se reencola igual."
    fi
    (cd "$PROJ" && php artisan circuito:parquear-timeout "$ITEM" --sid="$SID" --segundos="$TIMEOUT" --causa="$CAUSA" $HORA_RESET_FLAG) >>"$LOG" 2>&1 \
      || log "aviso: no pude parquear #$ITEM tras fin anormal (causa=$CAUSA)."
  fi

  registrar "$START" "$FIN" "${MODO:-aviso_previo}" "0" "$RC" "$META" "$MODEL"

  # #1078 — si claude -p terminó bien pero el item sigue reclamado por esta vuelta, se decide AQUÍ
  # (paraguas / avanzó / «Esperan tu decisión»), no al minuto siguiente devolviéndolo a la cola.
  # Desde el checkout principal por la misma razón que soltar-claim (#927b).
  (cd "$PROJ" && php artisan circuito:cerrar-vuelta "$ITEM" --sid="$SID" --rc="$RC" --inicio="$START" --log="$LOG") >>"$LOG" 2>&1 \
    || log "aviso: no se pudo cerrar la vuelta de #$ITEM."
}

if [ -n "$ITEM" ]; then
  # #174 — TOPE DE ITERACIONES + TIMEOUT DEL PADRE + DETECCIÓN DE HUÉRFANO.
  # El `timeout $TIMEOUT` de arriba SOLO envuelve al hijo (`claude -p`) dentro de `ejecutar_una`.
  # El padre (este `while true`) podía reentrar sin límite mientras `claim-next` siguiera dando
  # trabajo — y si el proceso que lo lanzó (cron/scheduler) moría a medio camino, quedaba
  # reparentado a init (PPID=1) corriendo indefinidamente: pausar el cron ya no lo alcanzaba,
  # porque cron sólo evita relanzar, no mata lo que ya está corriendo (incidente P0 2026-08-24,
  # huérfano de 1 d 21 h). Tres candados independientes, cualquiera basta para soltar el slot:
  MAXITER="${CIRCUITO_MAXITER:-$(php artisan tinker --execute='echo (int) config("circuito.pool.max_iteraciones", 40);' </dev/null 2>/dev/null | tail -1)}"  # #3960: tope de items por invocación (config circuito.pool.max_iteraciones, default 40).
  case "$MAXITER" in ''|*[!0-9]*) MAXITER=40;; esac
  PARENT_TIMEOUT="${CIRCUITO_PARENT_TIMEOUT:-10800}"   # 3h — pared sobre TODO el proceso (no por hijo).
  PARENT_START="$(date +%s)"
  ITERS=0

  # ⚠️ NO REINTRODUCIR UN CHEQUEO DE PPID=1 AQUÍ (regresión del 2026-08-26, #174; retirado 08-27).
  # El tercer candado original preguntaba "¿mi PPID es 1?" para detectar "ya nadie me supervisa".
  # En ESTA arquitectura esa pregunta no se puede contestar: el scheduler lanza cada vuelta con
  # `setsid nohup … &` (SchedulerCommand::lanzarVueltaItem) justamente para desligarla del cron,
  # así que PPID=1 es el estado NORMAL desde el segundo cero, no la señal de un padre muerto.
  # El guard disparaba en la PRIMERA iteración, antes de tocar un solo item: 192 vueltas seguidas
  # abortadas con "suelto el slot" y el circuito parado en seco ~13 h, con el freno suelto y el
  # cron disparando cada minuto. Falla muda: se veía igual que "no hay trabajo elegible".
  # Lo que ese candado quería evitar (el huérfano de 1 d 21 h del P0 del 24-ago) YA lo acotan los
  # otros dos, que sí son medibles desde dentro del proceso: PARENT_TIMEOUT (pared de 3 h sobre
  # todo el lazo) y MAXITER (tope de items por invocación) — un runaway queda acotado a 3 h / 20
  # items en vez de días. Desde fuera siguen `circuito:reap-stuck`, `circuito:watchdog` y el freno
  # de mano en archivo, que este lazo sí consulta antes y después de cada item.

  # POOL CONTINUO (#334 F1): trabaja su item y, al terminar, PIDE el siguiente elegible SIN esperar
  # al cron → mantiene el slot lleno mientras haya trabajo seguro (mata los valles). claim-next
  # respeta el kill switch (pausa → nada que reclamar) y serializa por flock (reclamo atómico #341).
  while true; do
    ELAPSED=$(( $(date +%s) - PARENT_START ))
    if [ "$ELAPSED" -ge "$PARENT_TIMEOUT" ]; then
      log "TOPE DE TIEMPO DEL PADRE (${PARENT_TIMEOUT}s, llevo ${ELAPSED}s): suelto el slot; el scheduler relanza si hay más trabajo."
      php artisan circuito:vivo --end --sid="$SID" >>"$LOG" 2>&1 || true
      break
    fi

    ITERS=$((ITERS+1))
    if [ "$ITERS" -gt "$MAXITER" ]; then
      log "TOPE DE ITERACIONES alcanzado ($MAXITER items en esta invocación): suelto el slot y lo relanzo al instante (#3960)."
      php artisan circuito:vivo --end --sid="$SID" >>"$LOG" 2>&1 || true
      # #3960 — sin esperar al cron: pide una ronda del scheduler (respeta pausa, flock y reclamo atómico).
      if ! frenado; then
        # En segundo plano y SIN el fd 9: el candado del slot se suelta al salir este proceso; el
        # relanzo espera 2 s a que eso pase para que la vuelta nueva lo pueda tomar.
        setsid nohup sh -c 'sleep 2; exec php artisan circuito:relanzar-slot --sid="$1" --libre-desde="$2"' _ "$SID" "$(date +%s)" 9>&- >>"$LOG" 2>&1 &
      fi
      break
    fi

    # #170 — EL CHEQUEO QUE FALTABA. Antes el freno sólo se miraba al ARRANCAR la vuelta: una vez
    # dentro de este lazo, el worker seguía pidiendo items hasta secar la cola pasara lo que pasara.
    # Por eso pausar el cron no detuvo al huérfano de 1 d 21 h: el cron ya no lo relanzaba, pero el
    # lazo tampoco volvía a preguntar. Va ANTES de `ejecutar_una` para que también corte la primera.
    # `test -e` sobre un archivo: sin base, sin php, sin depender de que el padre siga vivo.
    if frenado; then
      log "FRENO DE MANO PUESTO a mitad del pool: $SID suelta el slot sin tomar otro item."
      cat "$CENTINELA" 2>/dev/null | tee -a "$LOG"
      php artisan circuito:vivo --end --sid="$SID" >>"$LOG" 2>&1 || true
      break
    fi

    ejecutar_una
    rotar_log_si_crecio

    # Y otra vez DESPUÉS de trabajar: una vuelta dura hasta 10 min, tiempo de sobra para que alguien
    # ponga el freno (o para que el padre se quede huérfano) mientras corría. Sin esto, el worker
    # reclamaría un item más antes de enterarse.
    if frenado; then
      log "FRENO DE MANO PUESTO durante la vuelta: $SID no reclama el siguiente."
      break
    fi
    ELAPSED=$(( $(date +%s) - PARENT_START ))
    if [ "$ELAPSED" -ge "$PARENT_TIMEOUT" ]; then
      log "TOPE DE TIEMPO DEL PADRE alcanzado durante la vuelta (${PARENT_TIMEOUT}s): $SID no reclama el siguiente."
      break
    fi

    # #211 — modo dirigido de una sola vuelta: no pide el siguiente item, suelta el slot tal cual.
    if [ "$ONCE" = "1" ]; then
      log "modo ONCE (CIRCUITO_ONCE=1): $SID no pide el siguiente item. Corrí solo lo que se pidió; suelto el slot."
      php artisan circuito:vivo --end --sid="$SID" >>"$LOG" 2>&1 || true
      break
    fi

    NEXT="$(php artisan circuito:claim-next --sid="$SID" 2>/dev/null)"
    if [ -z "$NEXT" ]; then
      log "Sin más trabajo elegible (o pausa): worker $SID suelta el slot; el scheduler lo relanza al haber trabajo."
      break
    fi
    ITEM="$NEXT"
    log "Pool continuo: worker $SID toma de inmediato el siguiente item #$ITEM."
  done
else
  ejecutar_una
fi

log "Log completo: $LOG"
exit 0
