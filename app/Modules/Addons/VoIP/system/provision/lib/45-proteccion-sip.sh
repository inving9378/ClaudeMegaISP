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
#   - el bloqueo corta TCP **y UDP** (2026-12-19): fail2ban solo corta TCP si no se le dice otra
#     cosa, y los ataques SIP entran por UDP. La IP salía «bloqueada» y seguía entrando (en prod
#     una mandaba 72 intentos por minuto, con el límite en 20). Una recarga no cambia la regla que ya está
#     puesta en el firewall: se reinicia la jaula (los bloqueos se conservan) y se revisa la regla;
#   - nunca bloquea: la red local (10/8, 172.16/12, 192.168/16, ASTERISK_LOCAL_NET), los servidores
#     de los proveedores de las troncales (`php artisan voip:ips-confiables`) ni los DNS del servidor
#     (en UDP el origen se puede falsificar). Si no se pudo saber quiénes son los proveedores, se
#     quedan también los que ya tenía la jaula: bloquear al proveedor deja sin llamadas 24 h;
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
: "${RESOLV_CONF:=/etc/resolv.conf}"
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

# Red local + DNS + proveedores, separados por espacio, sin repetir. Los avisos van a stderr.
_proteccion_ignoreip() {
    local -a ips=(127.0.0.1/8 ::1 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16)
    local linea salida dudas=""
    while IFS= read -r linea; do
        [[ "$linea" =~ ^[0-9a-fA-F.:]+$ ]] && ips+=("$linea")
    done < <(awk '$1 == "nameserver" { print $2 }' "$RESOLV_CONF" 2>/dev/null || true)

    if salida="$(run_as "$MEGAISP_USER" bash -c "cd '${MEGAISP_ROOT}' && ${PHP_BIN:-php} artisan voip:ips-confiables" 2>/dev/null)"; then
        dudas="$(sed -n 's/^# sin IP: //p' <<<"$salida" | paste -sd, - | sed 's/,/, /g')"
        [[ -z "$dudas" ]] || log_warn "Estos servidores de proveedores no se pudieron resolver por DNS: ${dudas}. Se conservan las IPs que la protección ya tenía."
    else
        dudas=todo
        log_warn "MegaISP no pudo decir las IPs de los proveedores (voip:ips-confiables). Se conservan las que la protección ya tenía."
    fi
    while IFS= read -r linea; do
        [[ "$linea" =~ ^[0-9a-fA-F.:/]+$ ]] && ips+=("$linea")
    done <<<"$salida"
    if [[ -n "$dudas" && -f "$(_proteccion_jail_path)" ]]; then
        while IFS= read -r linea; do
            [[ "$linea" =~ ^[0-9a-fA-F.:/]+$ ]] && ips+=("$linea")
        done < <(sed -n 's/^ignoreip = //p' "$(_proteccion_jail_path)" | tr ' ' '\n')
    fi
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

# Qué protocolos corta. Sin esto fail2ban usa «tcp» y el SIP por UDP pasa de largo.
# iptables-allports de versiones viejas de fail2ban no acepta una lista, pero «all» sí.
_proteccion_protocolo() {
    case "$1" in
        nftables*) printf 'tcp,udp' ;;
        *)         printf 'all' ;;
    esac
}

# ¿El firewall tiene puesta la regla vieja de la jaula, la que solo corta TCP? Sin bloqueos todavía
# no hay regla (fail2ban la pone con el primero): entonces no hay nada que corregir.
_proteccion_regla_solo_tcp() {
    local reglas=""
    if have nft; then
        reglas="$(nft list ruleset 2>/dev/null | grep -E "@addr-set-${PROTECCION_JAULA}([[:space:]]|$)" || true)"
        [[ -n "$reglas" ]] && ! grep -q 'udp' <<<"$reglas"
    elif have iptables; then
        reglas="$(iptables -S INPUT 2>/dev/null | grep -E -- "-j f2b-${PROTECCION_JAULA}$" || true)"
        [[ -n "$reglas" ]] && grep -q -- '-p tcp' <<<"$reglas"
    else
        return 1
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
    local log="$1" ignoreip="$2" banaction="$3" protocolo="$4"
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
protocol = ${protocolo}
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

# Lo que dice fail2ban de la jaula; espera un momento a que la levante. Vacío = no está.
_proteccion_estado() {
    local i estado=""
    for (( i = 0; i < ${PROTECCION_ESPERA:-10}; i++ )); do
        estado="$(fail2ban-client status "$PROTECCION_JAULA" 2>/dev/null || true)"
        [[ -n "$estado" ]] && break
        sleep 1
    done
    printf '%s' "$estado"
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
    local nuevo; nuevo="$(_proteccion_jail "$log" "$(_proteccion_ignoreip)" "$banaction" "$(_proteccion_protocolo "$banaction")")"
    local cambio=0
    mkdir -p "$(dirname "$jail")"
    if [[ -f "$jail" ]] && [[ "$(cat "$jail")" == "$nuevo" ]]; then
        log_skip "jaula ${PROTECCION_JAULA} (${jail})"
    else
        printf '%s\n' "$nuevo" > "$jail"
        chmod 644 "$jail"
        cambio=1
        log_ok "Jaula ${PROTECCION_JAULA}: bloquea 24 h tras ${PROTECCION_MAXRETRY} fallos en ${PROTECCION_FINDTIME} s (${jail})"
    fi

    systemctl enable fail2ban >/dev/null 2>&1 || true
    if systemctl is-active --quiet fail2ban; then
        # La recarga no toca la regla del firewall que ya está puesta: se reinicia la jaula. Los
        # bloqueos vigentes se conservan (fail2ban los guarda en su base). Va ANTES de recargar: la
        # recarga cambia los datos con los que fail2ban quitaría la regla vieja, y se quedaría puesta.
        if (( cambio == 1 )) || _proteccion_regla_solo_tcp; then
            fail2ban-client reload --restart "$PROTECCION_JAULA" >/dev/null 2>&1 \
                || systemctl restart fail2ban >/dev/null 2>&1 || true
        fi
        fail2ban-client reload >/dev/null 2>&1 || systemctl restart fail2ban >/dev/null 2>&1 || true
    else
        systemctl start fail2ban >/dev/null 2>&1 || true
    fi

    local i estado; estado="$(_proteccion_estado)"
    if [[ -n "$estado" ]] && _proteccion_regla_solo_tcp; then
        systemctl restart fail2ban >/dev/null 2>&1 || true
        for (( i = 0; i < ${PROTECCION_ESPERA:-10}; i++ )); do _proteccion_regla_solo_tcp || break; sleep 1; done
        estado="$(_proteccion_estado)"   # lo de antes del reinicio ya no vale: pudo no volver a arrancar
    fi
    if [[ -z "$estado" ]]; then
        log_warn "fail2ban no levantó la jaula ${PROTECCION_JAULA}; revisa: fail2ban-client status ${PROTECCION_JAULA} (o el log /var/log/fail2ban.log)."
        PROTECCION_FALLA=1
        return 0
    fi
    if _proteccion_regla_solo_tcp; then
        log_warn "La regla del firewall de ${PROTECCION_JAULA} solo corta TCP y los ataques SIP entran por UDP: las IPs salen bloqueadas pero siguen entrando. Reinicia el servidor o fail2ban y vuelve a instalar."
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
