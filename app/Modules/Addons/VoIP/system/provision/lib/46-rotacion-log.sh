#!/usr/bin/env bash
# =============================================================================
# 46-rotacion-log.sh — Que el log de Asterisk no crezca sin límite (logrotate)
# =============================================================================
# Se hace `source` desde install.sh (después de 45-proteccion-sip.sh: usa _proteccion_log).
#
# Por qué (2026-12-19): Asterisk se compila desde el código y nadie le configuraba la rotación del
# log. En prod messages.log llegó a 9.9 GB (casi todo, ataques SIP): llena el disco y hace lento
# buscar algo en él.
#
# Qué hace: deja /etc/logrotate.d/megaisp-asterisk solo para ese archivo — a diario, comprimido y
# con 14 días de historia. Si otro archivo de logrotate ya lo rota, no toca nada (dos reglas para
# el mismo log hacen que logrotate falle). No borra nada al instalar: el log grande lo comprime
# logrotate en su vuelta de esa noche. Las grabaciones de llamadas no pasan por aquí.
#
# Si algo falla NO detiene la instalación: deja ROTACION_FALLA=1, dice qué pasó y sigue.
# =============================================================================

: "${LOGROTATE_DIR:=/etc/logrotate.d}"
: "${LOGROTATE_CONF:=/etc/logrotate.conf}"
: "${ROTACION_DIAS:=14}"
ROTACION_FALLA=0

_rotacion_path() { printf '%s/megaisp-asterisk' "${LOGROTATE_DIR%/}"; }

_rotacion_conf() {
    local log="$1" usuario="$2" grupo="$3" modo="$4"
    cat <<ROTA
# Generado por el instalador de VoIP de MegaISP (paso 46). Se reescribe en cada instalación.
${log} {
    su ${usuario} ${grupo}
    daily
    maxsize 200M
    rotate ${ROTACION_DIAS}
    missingok
    notifempty
    compress
    dateext
    create ${modo} ${usuario} ${grupo}
    postrotate
        ${ASTERISK_BIN:-/usr/sbin/asterisk} -rx 'logger reload' >/dev/null 2>&1 || true
    endscript
}
ROTA
}

# Desde qué tamaño se sospecha que la rotación de otro no está funcionando (bytes).
: "${ROTACION_SOSPECHA:=1073741824}"

# ¿Otro archivo de logrotate ya rota este log? (-d solo simula; si otra regla del servidor tiene un
# error, logrotate sale con error aunque sí liste este log: por eso no se mira su código)
_rotacion_de_otro() {
    local salida; salida="$(logrotate -d "$LOGROTATE_CONF" 2>&1 || true)"
    grep -qE "^considering log ${1//./\\.}[[:space:]]*$" <<<"$salida"
}

provision_rotacion_log() {
    log_step "Log de Asterisk — rotación diaria (logrotate)"

    local log
    if ! log="$(_proteccion_log)"; then
        log_info "Asterisk todavía no tiene log en ${ASTERISK_LOG_DIR}: no hay nada que rotar."
        return 0
    fi
    if ! have logrotate && ! DEBIAN_FRONTEND=noninteractive apt-get install -y -q logrotate >/dev/null 2>&1; then
        log_warn "No pude instalar logrotate (apt-get): ${log} va a seguir creciendo."
        ROTACION_FALLA=1
        return 0
    fi

    local conf; conf="$(_rotacion_path)"
    if [[ ! -f "$conf" ]] && _rotacion_de_otro "$log"; then
        log_skip "rotación de ${log} (ya la hace otro archivo de ${LOGROTATE_DIR})"
        # Esa regla puede existir y no servir (logrotate se salta el archivo si los permisos de la
        # carpeta no le gustan). No se pone una segunda: se dice.
        if (( $(stat -c %s "$log") > ROTACION_SOSPECHA )); then
            log_warn "Aun así ${log} mide $(du -h "$log" | cut -f1): esa rotación no está funcionando. Revisa: logrotate -d ${LOGROTATE_CONF}"
            ROTACION_FALLA=1
        fi
        return 0
    fi

    local usuario grupo modo nuevo
    read -r usuario grupo modo < <(stat -c '%U %G %a' "$log")
    nuevo="$(_rotacion_conf "$log" "$usuario" "$grupo" "0${modo}")"
    if [[ -f "$conf" ]] && [[ "$(cat "$conf")" == "$nuevo" ]]; then
        log_skip "rotación de ${log} (${conf})"
        return 0
    fi

    mkdir -p "$LOGROTATE_DIR"
    printf '%s\n' "$nuevo" > "$conf"
    chmod 644 "$conf"
    # Lo del archivo de estado no es de esta regla (solo pasa si se prueba sin ser root).
    local error; error="$(logrotate -d "$conf" 2>&1 | grep '^error:' | grep -v 'state file' | head -n1 || true)"
    if [[ -n "$error" ]]; then
        rm -f "$conf"
        log_warn "logrotate no aceptó la regla del log de Asterisk y la quité: ${error#error: }"
        ROTACION_FALLA=1
        return 0
    fi
    log_ok "Log de Asterisk: se rota a diario, comprimido, ${ROTACION_DIAS} días (${conf}). Ahora mide $(du -h "$log" | cut -f1)."
}

quitar_rotacion_log() {
    log_step "Log de Asterisk — quitar la rotación"
    local conf; conf="$(_rotacion_path)"
    if [[ ! -f "$conf" ]]; then
        log_gone "${conf}"
        return 0
    fi
    rm -f "$conf"
    log_ok "Rotación del log de Asterisk quitada"
}
