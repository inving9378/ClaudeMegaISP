#!/usr/bin/env bash
# =============================================================================
# 45-proteccion-sip.sh — Bloquear a quien ataca la central por SIP (fail2ban)
# =============================================================================
# Se hace `source` desde install.sh (ya cargó common.sh).
#
# Por qué (2026-12-03): el puerto SIP de la central está abierto a internet y recibe
# barridos de contraseñas. En dev una sola IP mandó ~40 intentos de registro por segundo
# todo el día: Asterisk se saturó, una recarga de PJSIP tardó 9 minutos y mientras tanto
# ninguna troncal nueva se podía cargar («se quedan como creando y nunca se crean»).
#
# Qué hace:
#   - instala fail2ban si falta;
#   - jaula «megaisp-asterisk» con el filtro «asterisk» que trae fail2ban: lee el log de
#     Asterisk y bloquea por 24 h (en todos los puertos) a la IP que falle 20 veces en un
#     minuto. Un teléfono mal configurado falla unas cuantas veces por minuto; un ataque,
#     miles;
#   - nunca bloquea: la red local (10/8, 172.16/12, 192.168/16, ASTERISK_LOCAL_NET) ni los
#     servidores de los proveedores de las troncales (`php artisan voip:ips-confiables`);
#   - se prueba solo: le pasa a fail2ban-regex una línea de ataque de ejemplo y no activa la
#     jaula si el filtro no la reconoce.
#
# Si algo falla NO detiene la instalación: deja PROTECCION_FALLA=1, dice qué pasó y sigue.
# Overrides: VOIP_PROTECCION_SIP=no (no tocar fail2ban).
# =============================================================================

: "${F2B_DIR:=/etc/fail2ban}"
: "${ASTERISK_LOG_DIR:=/var/log/asterisk}"
: "${PROTECCION_JAULA:=megaisp-asterisk}"
: "${PROTECCION_MAXRETRY:=20}"
: "${PROTECCION_FINDTIME:=60}"
: "${PROTECCION_BANTIME:=86400}"
: "${AUTH_LOG:=/var/log/auth.log}"
PROTECCION_FALLA=0

_proteccion_jail_path() { printf '%s/jail.d/%s.conf' "${F2B_DIR%/}" "$PROTECCION_JAULA"; }

# Log que escribe Asterisk (messages.log en Asterisk 22; «messages» en instalaciones viejas).
_proteccion_log() {
    local f
    for f in "${ASTERISK_LOG_DIR%/}/messages.log" "${ASTERISK_LOG_DIR%/}/messages"; do
        [[ -f "$f" ]] && { printf '%s' "$f"; return 0; }
    done
    return 1
}

# Red local + proveedores, separados por espacio, sin repetir.
_proteccion_ignoreip() {
    local -a ips=(127.0.0.1/8 ::1 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16)
    local linea
    while IFS= read -r linea; do
        [[ "$linea" =~ ^[0-9a-fA-F.:/]+$ ]] && ips+=("$linea")
    done < <(run_as "$MEGAISP_USER" bash -c "cd '${MEGAISP_ROOT}' && ${PHP_BIN:-php} artisan voip:ips-confiables" 2>/dev/null || true)
    printf '%s\n' "${ips[@]}" | awk '!visto[$0]++' | paste -sd' ' -
}

# Cómo bloquear: Debian 12 trae nftables y no iptables, pero fail2ban usa iptables por omisión
# (los bloqueos fallarían en silencio).
_proteccion_banaction() {
    if have nft; then printf 'nftables[type=allports]'
    elif have iptables; then printf 'iptables-allports'
    else return 1
    fi
}

# Debian 12 enciende la jaula de SSH leyendo /var/log/auth.log, que no existe sin rsyslog: fail2ban
# entero no arranca («Have not found any log file for sshd jail»). Solo en ese caso se ajusta: que
# lea el journal de systemd, o se apaga si tampoco se puede.
_proteccion_sshd() {
    [[ -f "$AUTH_LOG" ]] && return 0
    if python3 -c 'import systemd.journal' >/dev/null 2>&1; then
        printf '\n# Sin /var/log/auth.log: la jaula de SSH de Debian lee el journal (si no, fail2ban no arranca).\n[sshd]\nbackend = systemd\n'
    else
        printf '\n# Sin /var/log/auth.log ni python3-systemd la jaula de SSH de Debian impide arrancar a fail2ban.\n[sshd]\nenabled = false\n'
    fi
}

_proteccion_jail() {
    local log="$1" ignoreip="$2" banaction="$3"
    cat <<JAIL
# Generado por el instalador de VoIP de MegaISP (paso 45). Se reescribe en cada instalación.
# Bloquea 24 h a quien falle ${PROTECCION_MAXRETRY} veces en ${PROTECCION_FINDTIME} s contra la central.
[${PROTECCION_JAULA}]
enabled  = true
filter   = asterisk
logpath  = ${log}
backend  = auto
maxretry = ${PROTECCION_MAXRETRY}
findtime = ${PROTECCION_FINDTIME}
bantime  = ${PROTECCION_BANTIME}
banaction = ${banaction}
ignoreip = ${ignoreip}
JAIL
    _proteccion_sshd
}

# ¿El filtro reconoce una línea de ataque como las del 3-dic (formato de Asterisk 22)?
_proteccion_filtro_ok() {
    have fail2ban-regex || return 0   # sin la herramienta no se puede probar; se confía en el paquete
    local filtro="${F2B_DIR%/}/filter.d/asterisk.conf"
    [[ -f "$filtro" ]] || return 1
    local muestra; muestra="$(mktemp)"
    printf '[%s] NOTICE[1948] res_pjsip/pjsip_distributor.c: Request '"'"'REGISTER'"'"' from '"'"'"82" <sip:82@192.0.2.1>'"'"' failed for '"'"'203.0.113.77:5204'"'"' (callid: 1616993540) - No matching endpoint found\n' \
        "$(LC_ALL=C date '+%b %e %H:%M:%S')" > "$muestra"
    local salida; salida="$(fail2ban-regex "$muestra" "$filtro" 2>&1 || true)"
    rm -f "$muestra"
    grep -Eq 'Failregex: 1 total|^Lines: 1 lines, 0 ignored, 1 matched' <<<"$salida"
}

provision_proteccion_sip() {
    log_step "Protección contra ataques SIP — fail2ban bloquea a quien ataque la central"

    if [[ "${VOIP_PROTECCION_SIP:-}" == no ]]; then
        log_info "VOIP_PROTECCION_SIP=no: no se toca fail2ban."
        return 0
    fi

    if ! have fail2ban-client; then
        log_info "Instalando fail2ban…"
        if ! DEBIAN_FRONTEND=noninteractive apt-get install -y -q fail2ban >/dev/null 2>&1; then
            log_warn "No pude instalar fail2ban (apt-get). La central sigue expuesta a ataques SIP."
            PROTECCION_FALLA=1
            return 0
        fi
    fi

    local log
    if ! log="$(_proteccion_log)"; then
        log_warn "No encuentro el log de Asterisk en ${ASTERISK_LOG_DIR}: sin él fail2ban no ve los ataques."
        PROTECCION_FALLA=1
        return 0
    fi

    if ! _proteccion_filtro_ok; then
        log_warn "El filtro «asterisk» de fail2ban no reconoce los ataques de este Asterisk; no activé la jaula para no dar una protección falsa."
        PROTECCION_FALLA=1
        return 0
    fi

    local banaction
    if ! banaction="$(_proteccion_banaction)"; then
        log_warn "El servidor no tiene nftables ni iptables: fail2ban no tendría con qué bloquear."
        PROTECCION_FALLA=1
        return 0
    fi

    local jail; jail="$(_proteccion_jail_path)"
    local nuevo; nuevo="$(_proteccion_jail "$log" "$(_proteccion_ignoreip)" "$banaction")"
    mkdir -p "$(dirname "$jail")"
    if [[ -f "$jail" ]] && [[ "$(cat "$jail")" == "$nuevo" ]]; then
        log_skip "jaula ${PROTECCION_JAULA} (${jail})"
    else
        printf '%s\n' "$nuevo" > "$jail"
        chmod 644 "$jail"
        log_ok "Jaula ${PROTECCION_JAULA}: bloquea 24 h tras ${PROTECCION_MAXRETRY} fallos en ${PROTECCION_FINDTIME} s (${jail})"
    fi

    systemctl enable fail2ban >/dev/null 2>&1 || true
    if systemctl is-active --quiet fail2ban; then
        fail2ban-client reload >/dev/null 2>&1 || systemctl restart fail2ban >/dev/null 2>&1 || true
    else
        systemctl start fail2ban >/dev/null 2>&1 || true
    fi

    # fail2ban tarda un momento en levantar las jaulas.
    local i estado=""
    for (( i = 0; i < ${PROTECCION_ESPERA:-10}; i++ )); do
        estado="$(fail2ban-client status "$PROTECCION_JAULA" 2>/dev/null || true)"
        [[ -n "$estado" ]] && break
        sleep 1
    done
    if [[ -z "$estado" ]]; then
        log_warn "fail2ban no levantó la jaula ${PROTECCION_JAULA}; revisa: fail2ban-client status ${PROTECCION_JAULA} (o el log /var/log/fail2ban.log)."
        PROTECCION_FALLA=1
        return 0
    fi
    local bloqueadas; bloqueadas="$(sed -n 's/.*Currently banned:[[:space:]]*\([0-9][0-9]*\).*/\1/p' <<<"$estado" | head -n1)"
    log_ok "Protección activa: fail2ban vigila ${log} (IPs bloqueadas ahora: ${bloqueadas:-0})"
}

# Al desinstalar VoIP: sin Asterisk la jaula vigilaría un log que deja de crecer (o que se borra,
# y entonces fail2ban entero no arranca). Se quita la jaula; fail2ban se queda (puede proteger SSH).
quitar_proteccion_sip() {
    log_step "Protección contra ataques SIP — quitar la jaula ${PROTECCION_JAULA}"
    local jail; jail="$(_proteccion_jail_path)"
    if [[ ! -f "$jail" ]]; then
        log_gone "${jail}"
        return 0
    fi
    rm -f "$jail"
    if have fail2ban-client && systemctl is-active --quiet fail2ban; then
        fail2ban-client reload >/dev/null 2>&1 || systemctl restart fail2ban >/dev/null 2>&1 || true
    fi
    log_ok "Jaula ${PROTECCION_JAULA} quitada (fail2ban sigue instalado)"
}
