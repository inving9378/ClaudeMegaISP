#!/usr/bin/env bash
# =============================================================================
# test-45-proteccion-sip.sh — prueba de lib/45-proteccion-sip.sh (fail2ban)
# =============================================================================
# fail2ban-client, fail2ban-regex, systemctl, apt-get, nft, iptables, python3 y php
# SIMULADOS (shims en PATH que registran lo que se les pide); la configuración de
# fail2ban y el log de Asterisk van a un directorio temporal. No necesita root ni toca /etc.
#
#   bash app/Modules/Addons/VoIP/system/provision/tests/test-45-proteccion-sip.sh   # exit 0 = OK
# =============================================================================
set -uo pipefail
LIB="$(cd "$(dirname "${BASH_SOURCE[0]}")/../lib" && pwd)"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
PASS=0; FAIL=0
ok()   { echo "  ✔ $*"; PASS=$((PASS+1)); }
bad()  { echo "  ✘ $*"; FAIL=$((FAIL+1)); [[ -f "$T/out" ]] && sed 's/^/      /' "$T/out"; }
check(){ if eval "$1"; then ok "$2"; else bad "$2"; fi; }

mkdir -p "$T/bin" "$T/root" "$T/f2b/filter.d" "$T/astlog"
cat > "$T/bin/systemctl" <<'SH'
#!/usr/bin/env bash
echo "systemctl $*" >> "$FAKE_LOG"
[ "$1" = is-active ] && { [ "${FAKE_F2B_ACTIVO:-0}" = 1 ] && exit 0 || exit 3; }
exit 0
SH
cat > "$T/bin/apt-get" <<'SH'
#!/usr/bin/env bash
echo "apt-get $*" >> "$FAKE_LOG"
[ "${FAKE_APT_FALLA:-0}" = 1 ] && exit 100
printf '#!/bin/sh\nexit 0\n' > "$(dirname "$0")/fail2ban-client.instalado"; exit 0
SH
cat > "$T/bin/fail2ban-client" <<'SH'
#!/usr/bin/env bash
echo "fail2ban-client $*" >> "$FAKE_LOG"
if [ "$1" = status ]; then
    [ "${FAKE_JAULA_NO:-0}" = 1 ] && exit 255
    printf 'Status for the jail: megaisp-asterisk\n|- Filter\n`- Actions\n   |- Currently banned:\t3\n'
fi
exit 0
SH
cat > "$T/bin/fail2ban-regex" <<'SH'
#!/usr/bin/env bash
echo "fail2ban-regex $*" >> "$FAKE_LOG"
cp "$1" "$FAKE_LOG.muestra"
if [ "${FAKE_FILTRO_NO:-0}" = 1 ]; then echo "Lines: 1 lines, 0 ignored, 0 matched, 1 missed"; else echo "Lines: 1 lines, 0 ignored, 1 matched, 0 missed"; fi
SH
cat > "$T/bin/nft" <<'SH'
#!/usr/bin/env bash
exit 0
SH
cat > "$T/bin/python3" <<'SH'
#!/usr/bin/env bash
# Solo lo usa la revisión de «import systemd.journal».
[ "${FAKE_JOURNAL:-1}" = 1 ] && exit 0 || exit 1
SH
cat > "$T/bin/php" <<'SH'
#!/usr/bin/env bash
# `php artisan voip:ips-confiables`
echo "198.51.100.20"
echo "192.168.105.0/24"
echo "esto-no-es-ip; rm -rf /"
SH
chmod +x "$T/bin/"*
mv "$T/bin/fail2ban-client" "$T/bin/fail2ban-client.real"
export PATH="$T/bin:/usr/bin:/bin" FAKE_LOG="$T/fake.log"
YO="$(id -un)"
touch "$T/f2b/filter.d/asterisk.conf" "$T/astlog/messages.log"
JAIL="$T/f2b/jail.d/megaisp-asterisk.conf"

run() {
    : > "$FAKE_LOG"
    MEGAISP_ROOT="$T/root" MEGAISP_USER="$YO" MEGAISP_ENV="$T/env" PHP_BIN="$T/bin/php" \
    F2B_DIR="$T/f2b" ASTERISK_LOG_DIR="$T/astlog" AUTH_LOG="${AUTH:-$T/no-existe}" PROTECCION_ESPERA=2 \
    bash -c "set -euo pipefail; source '$LIB/common.sh'; source '$LIB/45-proteccion-sip.sh'; $1" > "$T/out" 2>&1
}
: > "$T/env"
con_f2b() { cp "$T/bin/fail2ban-client.real" "$T/bin/fail2ban-client"; }
sin_f2b() { rm -f "$T/bin/fail2ban-client"; }

echo "1) Sin fail2ban: lo instala, escribe la jaula y la levanta"
sin_f2b
cat > "$T/bin/apt-get" <<SH
#!/usr/bin/env bash
echo "apt-get \$*" >> "\$FAKE_LOG"
[ "\${FAKE_APT_FALLA:-0}" = 1 ] && exit 100
cp "$T/bin/fail2ban-client.real" "$T/bin/fail2ban-client"; exit 0
SH
run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'; rc=$?
check '[[ $rc == 0 ]] && grep -q "FALLA=0" "$T/out"' "termina bien, sin falla"
check 'grep -q "apt-get install -y -q fail2ban" "$FAKE_LOG"' "instala fail2ban"
check '[[ -f "$JAIL" ]]' "escribe la jaula"
check 'grep -q "^filter   = asterisk$" "$JAIL" && grep -q "^logpath  = $T/astlog/messages.log$" "$JAIL"' "usa el filtro asterisk sobre el log de Asterisk"
check 'grep -q "^maxretry = 20$" "$JAIL" && grep -q "^findtime = 60$" "$JAIL" && grep -q "^bantime  = 86400$" "$JAIL"' "20 fallos en 60 s → 24 h"
check 'grep -q "^banaction = nftables\[type=allports\]$" "$JAIL"' "bloquea con nftables (Debian 12 no trae iptables)"
check 'grep -q "^ignoreip = .*192.168.0.0/16.*198.51.100.20 192.168.105.0/24$" "$JAIL"' "no bloquea la red local ni a los proveedores"
check '! grep -q "rm -rf" "$JAIL"' "descarta lo que no es IP"
check 'grep -q "^\[sshd\]$" "$JAIL" && grep -q "^backend = systemd$" "$JAIL"' "sin auth.log: la jaula de SSH lee el journal"
check 'grep -q "systemctl enable fail2ban" "$FAKE_LOG" && grep -q "systemctl start fail2ban" "$FAKE_LOG"' "habilita y arranca fail2ban"
check 'grep -q "IPs bloqueadas ahora: 3" "$T/out"' "dice cuántas IPs bloqueó"
check 'grep -q "REGISTER.*failed for .203.0.113.77:5204. (callid: [0-9]*) - No matching endpoint found" "$FAKE_LOG.muestra"' "se prueba con una línea de ataque real"

echo "2) Segunda corrida igual (idempotente)"
FAKE_F2B_ACTIVO=1 run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'; rc=$?
check '[[ $rc == 0 ]] && grep -q "FALLA=0" "$T/out" && grep -q "OMITIDO (ya existe): jaula" "$T/out"' "no reescribe la jaula"
check '! grep -q "apt-get" "$FAKE_LOG" && grep -q "fail2ban-client reload" "$FAKE_LOG"' "no reinstala; recarga fail2ban"

echo "3) Con auth.log: no toca la jaula de SSH"
rm -f "$JAIL"; touch "$T/auth.log"
AUTH="$T/auth.log" run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'
check 'grep -q "FALLA=0" "$T/out" && ! grep -q "sshd" "$JAIL"' "sin sección [sshd]"

echo "4) Sin auth.log ni python3-systemd: apaga la jaula de SSH para que fail2ban arranque"
rm -f "$JAIL"
FAKE_JOURNAL=0 run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'
check 'grep -q "FALLA=0" "$T/out" && grep -A1 "^\[sshd\]$" "$JAIL" | grep -q "^enabled = false$"' "sshd apagada"

echo "5) El filtro no reconoce el ataque → no activa una protección falsa"
rm -f "$JAIL"
FAKE_FILTRO_NO=1 run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'; rc=$?
check '[[ $rc == 0 ]] && grep -q "FALLA=1" "$T/out" && [[ ! -f "$JAIL" ]] && grep -q "no reconoce" "$T/out"' "marca la falla y no escribe la jaula"

echo "6) Sin log de Asterisk → falla marcada"
mv "$T/astlog/messages.log" "$T/astlog/otro"
run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'; rc=$?
check '[[ $rc == 0 ]] && grep -q "FALLA=1" "$T/out" && grep -q "No encuentro el log de Asterisk" "$T/out"' "dice por qué"
mv "$T/astlog/otro" "$T/astlog/messages"
run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'
check 'grep -q "FALLA=0" "$T/out" && grep -q "^logpath  = $T/astlog/messages$" "$JAIL"' "usa «messages» (instalaciones viejas)"

echo "7) fail2ban no se puede instalar → falla marcada, la instalación sigue"
sin_f2b; rm -f "$JAIL"
FAKE_APT_FALLA=1 run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'; rc=$?
check '[[ $rc == 0 ]] && grep -q "FALLA=1" "$T/out" && grep -q "No pude instalar fail2ban" "$T/out"' "lo marca y dice por qué"
con_f2b

echo "8) La jaula no levanta → falla marcada"
FAKE_JAULA_NO=1 run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'; rc=$?
check '[[ $rc == 0 ]] && grep -q "FALLA=1" "$T/out" && grep -q "no levantó la jaula" "$T/out"' "lo marca y dice dónde mirar"

echo "9) Sin nftables ni iptables → no promete bloquear"
rm -f "$T/bin/nft" "$JAIL"
run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'; rc=$?
check '[[ $rc == 0 ]] && grep -q "FALLA=1" "$T/out" && grep -q "no tiene nftables ni iptables" "$T/out" && [[ ! -f "$JAIL" ]]' "lo marca sin escribir la jaula"

echo "10) VOIP_PROTECCION_SIP=no → no toca nada"
VOIP_PROTECCION_SIP=no run 'provision_proteccion_sip; echo "FALLA=$PROTECCION_FALLA"'
check 'grep -q "FALLA=0" "$T/out" && [[ ! -s "$FAKE_LOG" ]]' "ni instala ni configura"

echo "11) Desinstalar: quita la jaula, deja fail2ban"
touch "$T/bin/nft"; chmod +x "$T/bin/nft"; printf '#!/usr/bin/env bash\nexit 0\n' > "$T/bin/nft"
run provision_proteccion_sip >/dev/null
FAKE_F2B_ACTIVO=1 run quitar_proteccion_sip; rc=$?
check '[[ $rc == 0 && ! -f "$JAIL" ]] && grep -q "fail2ban-client reload" "$FAKE_LOG"' "quita la jaula y recarga fail2ban"
check '! grep -q "apt-get\|remove\|purge" "$FAKE_LOG"' "no desinstala fail2ban"
run quitar_proteccion_sip; rc=$?
check '[[ $rc == 0 ]] && grep -q "Nada que quitar" "$T/out"' "segunda vez no hay nada que quitar"

echo; echo "Resultado: ${PASS} bien, ${FAIL} mal"
[[ $FAIL == 0 ]]
