#!/usr/bin/env bash
# #2059 — mide una compilación del circuito: tiempo total y por etapa, memoria máxima
# (RSS y swap de todos los procesos node de ESTE checkout), carga y swap del servidor.
# Uso (desde la raíz del checkout):  bash deploy/circuito/medicion/medir-build.sh <etiqueta>
# Espera a que no haya otra compilación (el `mix watch` no cuenta).
set -uo pipefail
ETQ="${1:?falta la etiqueta}"
DIR="${MEDIR_DIR:-storage/logs/medicion-build}"
mkdir -p "$DIR"
PERFIL="$PWD/$DIR/$ETQ.etapas.tsv"
RES="$DIR/$ETQ.resumen.txt"
: > "$PERFIL"

otra_compilacion() {
  pgrep -f '^bash [^ ]*npm-build\.sh' >/dev/null && return 0
  # El proceso del `mix watch` también se llama «webpack»: se descarta por su padre.
  for p in $(pgrep -f '^webpack( |$)'); do
    padre=$(awk '/^PPid/{print $2}' "/proc/$p/status" 2>/dev/null)
    tr '\0' ' ' < "/proc/${padre:-0}/cmdline" 2>/dev/null | grep -q -- '--watch' || return 0
  done
  return 1
}
while otra_compilacion; do sleep 20; done

{
  echo "etiqueta=$ETQ"
  echo "commit=$(git rev-parse --short HEAD)"
  echo "inicio=$(date '+%F %T')"
  echo "carga_inicio=$(cut -d' ' -f1-3 /proc/loadavg)"
  free -m | awk '/Mem/{print "mem_disponible_mb_inicio="$7} /Swap|Inter/{print "swap_usado_mb_inicio="$3}'
} > "$RES"

T0=$(date +%s)
MIX_PROFILE="$PERFIL" CIRCUITO_BUILD_MODE="${CIRCUITO_BUILD_MODE:-prod}" \
  bash deploy/circuito/npm-build.sh > "$DIR/$ETQ.log" 2>&1 &
PID=$!

PICO_RSS=0; PICO_SWAP=0; PICO_TOTAL=0; PICO_CARGA=0
while kill -0 "$PID" 2>/dev/null; do
  RSS=0; SWP=0
  # Árbol de procesos del build (npm → mix → webpack → workers de terser).
  PIDS="$PID"; COLA="$PID"
  while [ -n "$COLA" ]; do
    HIJOS=""
    for p in $COLA; do HIJOS="$HIJOS $(pgrep -P "$p" 2>/dev/null | tr '\n' ' ')"; done
    COLA="$(echo $HIJOS)"; PIDS="$PIDS $COLA"
  done
  for p in $PIDS; do
    read -r r s < <(awk '/^VmRSS/{r=$2} /^VmSwap/{s=$2} END{print r+0, s+0}' "/proc/$p/status" 2>/dev/null || echo "0 0")
    RSS=$((RSS + ${r:-0})); SWP=$((SWP + ${s:-0}))
  done
  [ $RSS -gt $PICO_RSS ] && PICO_RSS=$RSS
  [ $SWP -gt $PICO_SWAP ] && PICO_SWAP=$SWP
  [ $((RSS + SWP)) -gt $PICO_TOTAL ] && PICO_TOTAL=$((RSS + SWP))
  PICO_CARGA=$(awk -v a="$PICO_CARGA" '{print ($1>a)?$1:a}' /proc/loadavg)
  sleep 3
done
wait "$PID"; RC=$?
T=$(( $(date +%s) - T0 ))

{
  echo "rc=$RC"
  echo "segundos=$T"
  echo "memoria_pico_rss_mb=$((PICO_RSS / 1024))"
  echo "memoria_pico_swap_mb=$((PICO_SWAP / 1024))"
  echo "memoria_pico_total_mb=$((PICO_TOTAL / 1024))"
  echo "carga_pico=$PICO_CARGA"
  echo "carga_fin=$(cut -d' ' -f1-3 /proc/loadavg)"
  echo "app_js_bytes=$(stat -c %s public/js/app.js 2>/dev/null)"
  echo "cache_mb=$(du -sm .webpack-cache 2>/dev/null | cut -f1)"
} >> "$RES"
cat "$RES"; echo '--- etapas ---'; cat "$PERFIL"
exit $RC
