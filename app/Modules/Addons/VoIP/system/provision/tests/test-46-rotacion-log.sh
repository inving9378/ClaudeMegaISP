#!/usr/bin/env bash
# =============================================================================
# test-46-rotacion-log.sh — prueba de lib/46-rotacion-log.sh (logrotate del log de Asterisk)
# =============================================================================
# logrotate es el DE VERDAD (rota un log de un directorio temporal); apt-get y asterisk son
# simulados. No necesita root ni toca /etc ni /var/log.
#
#   bash app/Modules/Addons/VoIP/system/provision/tests/test-46-rotacion-log.sh   # exit 0 = OK
# =============================================================================
set -uo pipefail
LIB="$(cd "$(dirname "${BASH_SOURCE[0]}")/../lib" && pwd)"
export PATH="/usr/sbin:/sbin:$PATH"
command -v logrotate >/dev/null || { echo "sin logrotate en esta máquina: no se puede probar"; exit 1; }
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
PASS=0; FAIL=0
ok()   { echo "  ✔ $*"; PASS=$((PASS+1)); }
bad()  { echo "  ✘ $*"; FAIL=$((FAIL+1)); [[ -f "$T/out" ]] && sed 's/^/      /' "$T/out"; }
check(){ if eval "$1"; then ok "$2"; else bad "$2"; fi; }

mkdir -p "$T/bin" "$T/astlog" "$T/lr.d"; chmod 755 "$T" "$T/astlog"
printf '#!/usr/bin/env bash\necho "asterisk $*" >> "%s/log"\n' "$T" > "$T/bin/asterisk"
printf '#!/usr/bin/env bash\necho "apt-get $*" >> "%s/log"\nexit 100\n' "$T" > "$T/bin/apt-get"
chmod +x "$T/bin/"*
printf 'include %s/lr.d\n' "$T" > "$T/logrotate.conf"
LOG="$T/astlog/messages.log"; CONF="$T/lr.d/megaisp-asterisk"; : > "$T/env"

run() {
    : > "$T/log"
    env PATH="${RUTA:-$T/bin:$PATH}" MEGAISP_ROOT="$T" MEGAISP_USER="$(id -un)" MEGAISP_ENV="$T/env" ASTERISK_LOG_DIR="$T/astlog" \
        ASTERISK_BIN="$T/bin/asterisk" LOGROTATE_DIR="$T/lr.d" LOGROTATE_CONF="$T/logrotate.conf" \
        bash -c "set -euo pipefail; source '$LIB/common.sh'; source '$LIB/45-proteccion-sip.sh'; source '$LIB/46-rotacion-log.sh'; $1; echo \"FALLA=\$ROTACION_FALLA\"" > "$T/out" 2>&1
}

echo "1) Sin log todavía"
run provision_rotacion_log; rc=$?
check '[[ $rc == 0 && ! -f "$CONF" ]] && grep -q "FALLA=0" "$T/out"' "no hace nada ni marca falla"

echo "2) Con log: escribe la regla y logrotate la acepta"
seq 1 5000 > "$LOG"; chmod 640 "$LOG"
run provision_rotacion_log; rc=$?
check '[[ $rc == 0 && -f "$CONF" ]] && grep -q "FALLA=0" "$T/out"' "deja la regla"
check 'grep -q "^$LOG {$" "$CONF" && ! grep -q "\*" "$CONF"' "solo para ese log, sin comodines"
check '[[ $(wc -l < "$LOG") == 5000 ]]' "instalar no toca el log"
run provision_rotacion_log
check 'grep -q "OMITIDO (ya existe): rotación" "$T/out"' "segunda vez no la reescribe"

echo "3) Rotación de verdad"
logrotate -f -s "$T/estado" "$CONF" > "$T/out" 2>&1; rc=$?
gz="$(ls "$T/astlog"/messages.log-*.gz 2>/dev/null | head -n1)"
check '[[ $rc == 0 && -n "$gz" ]] && [[ $(zcat "$gz" | wc -l) == 5000 ]]' "lo de antes queda completo y comprimido"
check '[[ -f "$LOG" && ! -s "$LOG" && $(stat -c %a "$LOG") == 640 ]]' "el log nuevo empieza vacío, con los mismos permisos"
check 'grep -q "asterisk -rx logger reload" "$T/log"' "le avisa a Asterisk que abra el nuevo"

echo "4) Otro archivo de logrotate ya lo rota"
rm -f "$CONF"; printf '%s/astlog/*.log {\n  daily\n  rotate 3\n}\n' "$T" > "$T/lr.d/asterisk"
run provision_rotacion_log
check '[[ ! -f "$CONF" ]] && grep -q "ya la hace otro archivo" "$T/out" && grep -q "FALLA=0" "$T/out"' "no pone una segunda regla (logrotate fallaría)"
printf '%s/astlog/*.log {\n  daily\n}\n' "$T" > "$T/lr.d/asterisk"; echo "algo de log" >> "$LOG"
run 'ROTACION_SOSPECHA=5; provision_rotacion_log'
check '[[ ! -f "$CONF" ]] && grep -q "FALLA=1" "$T/out" && grep -q "no está funcionando" "$T/out"' "si el otro lo rota pero el log sigue enorme, lo dice"
printf '%s/astlog/messages {\n  daily\n}\n' "$T" > "$T/lr.d/asterisk"; touch "$T/astlog/messages"
run provision_rotacion_log
check '[[ -f "$CONF" ]]' "si el otro rota otro archivo («messages», sin .log), sí la pone"
check 'logrotate -d -s "$T/estado2" "$T/logrotate.conf" > "$T/out" 2>&1 && ! grep -q "^error:" "$T/out"' "las dos reglas conviven sin error"

echo "4b) Una regla que logrotate rechaza no se queda puesta"
rm -f "$CONF" "$T/lr.d/asterisk"
run '_rotacion_conf() { printf "%s {\n  su nadie-existe nadie-existe\n  daily\n}\n" "$1"; }; provision_rotacion_log'; rc=$?
check '[[ $rc == 0 && ! -f "$CONF" ]] && grep -q "FALLA=1" "$T/out" && grep -q "no aceptó la regla" "$T/out"' "la quita y dice el motivo"

echo "5) Sin logrotate y sin poder instalarlo"
rm -f "$CONF" "$T/lr.d/asterisk"; mkdir -p "$T/solo"
for c in bash env id stat sed grep cat mkdir chmod rm du cut tail head hostname awk dirname date; do ln -sf "$(command -v "$c")" "$T/solo/$c"; done
cp "$T/bin/"* "$T/solo/"
RUTA="$T/solo" run provision_rotacion_log; rc=$?
check '[[ $rc == 0 && ! -f "$CONF" ]] && grep -q "FALLA=1" "$T/out" && grep -q "va a seguir creciendo" "$T/out"' "lo dice y la instalación sigue"

echo "6) Desinstalar"
run provision_rotacion_log; run quitar_rotacion_log
check '[[ ! -f "$CONF" && -f "$LOG" ]]' "quita la regla y deja el log"
run quitar_rotacion_log
check 'grep -q "Nada que quitar" "$T/out"' "segunda vez no hay nada que quitar"

echo; echo "Resultado: ${PASS} bien, ${FAIL} mal"
[[ $FAIL == 0 ]]
