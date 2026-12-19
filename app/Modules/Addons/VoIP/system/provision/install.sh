#!/usr/bin/env bash
# =============================================================================
# install.sh — Asterisk para el add-on VoIP (nativo, compilado), idempotente
# =============================================================================
# Deja la central de MegaISP lista en un servidor de PRODUCCIÓN:
#   10 base realtime `asterisk` + usuario MySQL `asterisk_rt` (y sus ASTERISK_RT_DB_*
#      en el .env de MegaISP)
#   15 teléfonos fuera de la oficina: si el servidor sale por IP privada y tiene
#      una pública en la interfaz, ASTERISK_BIND_EXTERNO=<pública>:5080
#   20 Asterisk vía `php artisan voip:provisionar` (descarga verificada por sha256,
#      compilación, Alembic, configuración, credenciales AMI/ARI, plan de numeración,
#      arranque y validación)
#   30 el usuario web en el grupo `asterisk` (config generada y grabaciones)
#   40 /ws en el vhost de MegaISP (nginx o Apache) para el mini-teléfono web
#   cierre: config:clear + queue:restart y verificación (CLI, ARI y /ws)
#   45 protección contra ataques SIP: fail2ban bloquea 24 h a la IP que falle 20 veces
#      en un minuto (nunca a la red local ni a los proveedores de las troncales)
#   60 sincronizar MegaISP con Asterisk (extensiones, troncales, colas, plan de
#      marcado con salida a la calle)
#   50 servicio del asistente de voz «María» (megaisp-bot-voz); va DESPUÉS de
#      sincronizar para que la telefonía nunca dependa de ella
#   55 Campañas/Blaster: carpeta de audios, ffmpeg y el servicio que pone el
#      estado a las llamadas (megaisp-campanas-ami); solo si el módulo está activo
#   revisión final (troncales registradas, salida, teléfonos de fuera, María)
#
# Si fallan la sincronización o María, la instalación sigue hasta el final (lo
# demás queda hecho y revisado) y entonces termina con error diciendo qué faltó.
#
# Volver a correrlo en una central que ya funciona es la forma de aplicarle lo
# nuevo de una versión: el paso 20 reinicia Asterisk, así que el preflight se
# detiene si hay llamadas en curso.
#
# NO instala MySQL (se asume presente) ni el servidor TURN (coturn) del
# mini-teléfono: eso depende de la IP pública y de los puertos del router.
#
# Lo normal es que lo corra la página de add-ons (VoIP → Dependencias del
# servidor → Instalar), vía app/Modules/Addons/VoIP/system/install.sh. A mano:
#   sudo env ALLOW_PROVISION=1 MEGAISP_ROOT=/var/www/ClaudeMegaISP \
#        bash app/Modules/Addons/VoIP/system/provision/install.sh
#
# Overrides (vía `sudo env`, que es lo que sobrevive a env_reset):
#   MEGAISP_ROOT / MEGAISP_USER      raíz de MegaISP / usuario web (www-data)
#   WEB_SERVER=nginx|apache          forzar el servidor web
#   NGINX_VHOST / APACHE_VHOST       forzar el vhost
#   SKIP_WEB_PROXY=1                 plan B: omitir /ws (el resto funciona)
#   ALLOW_PROVISION=1                salta SOLO el check de hostname (prod comparte
#                                    'meganet' con dev); APP_URL sigue abortando en dev
#   VOIP_FORCE_ROTATE_DB_PASSWORD=1  rota el password MySQL de asterisk_rt a juego
#                                    con el .env cuando no coinciden (si no, aborta)
#   VOIP_BIND_EXTERNO=IP:puerto|no   paso 15: fijar a mano el transporte de fuera, o no tocarlo
#   VOIP_REINICIAR_CON_LLAMADAS=1    seguir aunque haya llamadas en curso (se cortan)
#   VOIP_PROTECCION_SIP=no           paso 45: no instalar ni tocar fail2ban
#
# Paso por paso: cada paso dice OMITIDO / [ok] / [XX]. Si uno falla, deshace lo
# suyo, se detiene y deja el motivo a la vista; reintentar retoma desde ahí.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"
# shellcheck source=lib/10-base-realtime.sh
source "${SCRIPT_DIR}/lib/10-base-realtime.sh"
# shellcheck source=lib/15-transporte-externo.sh
source "${SCRIPT_DIR}/lib/15-transporte-externo.sh"
# shellcheck source=lib/20-asterisk.sh
source "${SCRIPT_DIR}/lib/20-asterisk.sh"
# shellcheck source=lib/30-acceso-web.sh
source "${SCRIPT_DIR}/lib/30-acceso-web.sh"
# shellcheck source=lib/40-proxy-ws.sh
source "${SCRIPT_DIR}/lib/40-proxy-ws.sh"
# shellcheck source=lib/45-proteccion-sip.sh
source "${SCRIPT_DIR}/lib/45-proteccion-sip.sh"
# shellcheck source=lib/46-rotacion-log.sh
source "${SCRIPT_DIR}/lib/46-rotacion-log.sh"
# shellcheck source=lib/50-bot-voz.sh
source "${SCRIPT_DIR}/lib/50-bot-voz.sh"
# shellcheck source=lib/55-campanas.sh
source "${SCRIPT_DIR}/lib/55-campanas.sh"
# shellcheck source=lib/60-sincronizar.sh
source "${SCRIPT_DIR}/lib/60-sincronizar.sh"

# --- Preflight ---------------------------------------------------------------
# _quien_escucha PROTO PUERTO — proceso que escucha en ese puerto (vacío si nadie).
_quien_escucha() {
    local flag=-ltnp; [[ "$1" == udp ]] && flag=-lunp
    ss -H "$flag" "sport = :$2" 2>/dev/null | sed -n 's/.*users:(("\([^"]*\)".*/\1/p' | head -n1
}

preflight() {
    log_step "Preflight"
    is_root || die "Se requieren privilegios de root. Corre: sudo env ALLOW_PROVISION=1 bash ${BASH_SOURCE[0]}"
    [[ -f "$MEGAISP_ENV" ]] || die "No encuentro el .env del sistema en ${MEGAISP_ENV} (fija MEGAISP_ROOT)."
    [[ -f "${MEGAISP_ROOT}/artisan" ]] || die "No encuentro ${MEGAISP_ROOT}/artisan (fija MEGAISP_ROOT)."

    abort_if_dev_server

    have apt-get   || die "Este instalador usa apt-get (Debian/Ubuntu); no lo encuentro en el servidor."
    have systemctl || die "Se requiere systemd (systemctl) para el servicio de Asterisk."
    require php    "Se requiere php (CLI)"
    require mysql  "Se requiere el cliente 'mysql' (MySQL ya debe estar instalado)"
    id "$MEGAISP_USER" >/dev/null 2>&1 || die "No existe el usuario web '${MEGAISP_USER}' (fíjalo con MEGAISP_USER=...)."

    # Puertos: si otro programa ya los tiene, Asterisk arrancaría sin poder
    # escuchar y la validación fallaría al final de media hora de compilación.
    local quien
    for par in udp:5060 "tcp:$(voip_ari_port)"; do
        quien="$(_quien_escucha "${par%%:*}" "${par#*:}")"
        if [[ -n "$quien" && "$quien" != asterisk ]]; then
            die "El puerto ${par#*:}/${par%%:*} ya lo usa '${quien}'. Asterisk lo necesita; libéralo (o cambia ASTERISK_ARI_PORT) y reintenta."
        fi
    done

    # El paso 20 reinicia Asterisk: con llamadas en curso, se cortarían.
    if [[ -x "$ASTERISK_BIN" ]] && systemctl is-active --quiet asterisk 2>/dev/null; then
        local llamadas
        llamadas="$("$ASTERISK_BIN" -rx 'core show channels count' 2>/dev/null | sed -n 's/^\([0-9][0-9]*\) active call.*/\1/p' | head -n1 || true)"
        if [[ "$llamadas" =~ ^[0-9]+$ ]] && (( llamadas > 0 )); then
            [[ "${VOIP_REINICIAR_CON_LLAMADAS:-}" == 1 ]] \
                || die "Hay ${llamadas} llamada(s) en curso y la instalación reinicia Asterisk: se cortarían. No se tocó nada; reintenta cuando no haya llamadas."
            log_warn "Hay ${llamadas} llamada(s) en curso; VOIP_REINICIAR_CON_LLAMADAS=1 → se cortarán al reiniciar Asterisk."
        fi
    fi

    log_ok "Preflight OK — MegaISP en ${MEGAISP_ROOT}, usuario web '${MEGAISP_USER}'"
}

# --- Cierre ------------------------------------------------------------------
_ari_codigo() {
    local u p
    u="$(get_env_value ASTERISK_ARI_USER)"; u="${u:-medussa}"
    p="$(get_env_value ASTERISK_ARI_PASS)"
    p="${p//\\/\\\\}"; p="${p//\"/\\\"}"
    # Credenciales por stdin (-K -), nunca en argv.
    printf 'user = "%s:%s"\n' "$u" "$p" \
        | curl -s -o /dev/null -w '%{http_code}' -m 10 -K - "http://127.0.0.1:$(voip_ari_port)/ari/asterisk/info" 2>/dev/null \
        || echo 000
}

finalize() {
    log_step "Cierre — refrescar config de MegaISP y verificación"
    # NADA de config:cache (item #520): MegaISP lee env() en runtime.
    log_info "php artisan config:clear + queue:restart (usuario ${MEGAISP_USER})"
    run_as "$MEGAISP_USER" bash -c "cd '${MEGAISP_ROOT}' && php artisan config:clear && php artisan queue:restart" \
        || die "No pude refrescar la config de MegaISP como ${MEGAISP_USER}. Asterisk quedó instalado; córrelo a mano: php artisan config:clear && php artisan queue:restart"
    log_ok "Config de MegaISP refrescada (las colas toman el grupo asterisk al reiniciar)"

    local v code host
    v="$("$ASTERISK_BIN" -rx 'core show version' 2>/dev/null | head -n1 || true)"
    if [[ "$v" == Asterisk* ]]; then log_ok "La central responde: ${v}"; else log_warn "La central no respondió por su CLI; revisa: systemctl status asterisk"; fi

    if have curl; then
        code="$(_ari_codigo)"
        if [[ "$code" == 200 ]]; then
            log_ok "ARI responde en 127.0.0.1:$(voip_ari_port) con las credenciales del .env (HTTP 200)"
        else
            log_warn "ARI respondió HTTP ${code} (se esperaba 200): MegaISP no podrá consultar la central. Revisa ASTERISK_ARI_* en el .env y /etc/asterisk/ari.conf"
        fi
        if [[ "${SKIP_WEB_PROXY:-}" != "1" ]]; then
            host="$(get_env_value APP_URL)"; host="${host#*://}"; host="${host%%/*}"; host="${host%%:*}"
            # --resolve: que entre al vhost de MegaISP (SNI correcto) sin salir a la red.
            code="$(curl -sk -o /dev/null -w '%{http_code}' -m 10 --resolve "${host}:443:127.0.0.1" "https://${host}/ws" 2>/dev/null || true)"
            [[ -z "$code" || "$code" == 000 ]] && code="$(curl -s -o /dev/null -w '%{http_code}' -m 10 --resolve "${host}:80:127.0.0.1" "http://${host}/ws" 2>/dev/null || true)"
            code="${code:-000}"
            case "$code" in
                400|426) log_ok "/ws llega a Asterisk por el servidor web (HTTP ${code} sin WebSocket = correcto)" ;;
                *)       log_warn "/ws respondió HTTP ${code} (se esperaba 426/400): el mini-teléfono no podrá registrarse. Revisa el bloque /ws del vhost." ;;
            esac
        fi
    fi
}

summary() {
    log_step "Resumen"
    printf '  %s\n' "Asterisk $("$ASTERISK_BIN" -V 2>/dev/null | sed 's/^Asterisk //' || echo '?') instalado como servicio (arranca en boot)."
    printf '  %s\n' "Base realtime: $(voip_db_name) (usuario $(voip_db_user)); credenciales en el .env de MegaISP (no se muestran)."
    printf '  %s\n' "Grabaciones: $(voip_grabaciones_dir)"
    (( BOT_VOZ_FALLA == 0 )) \
        && printf '  %s\n' "Asistente de voz «María»: servicio ${BOT_VOZ_SERVICIO} en $(_bot_voz_host):$(_bot_voz_port) (arranca en boot)."
    local bind; bind="$(get_env_value ASTERISK_BIND_EXTERNO)"
    [[ -n "$bind" ]] \
        && printf '  %s\n' "Teléfonos de fuera (Zoiper, celulares): servidor ${bind}, con el transporte «transport-externo» en su extensión."
    (( MARIA_APAGADA == 1 )) \
        && printf '  %s\n' "María está lista pero apagada: contesta cuando se encienda en VoIP → Asistente IA."
    (( CAMPANAS_FALLA == 0 )) && [[ -f "$(_campanas_unit_path)" ]] \
        && printf '  %s\n' "Campañas/Blaster: audios en $(_campanas_audio_dir) y servicio ${CAMPANAS_SERVICIO} (arranca en boot)."
    (( PROTECCION_FALLA == 0 )) && [[ -f "$(_proteccion_jail_path)" ]] \
        && printf '  %s\n' "Protección SIP: fail2ban bloquea 24 h a quien falle ${PROTECCION_MAXRETRY} veces en un minuto (jaula ${PROTECCION_JAULA})."

    # Pendiente = solo lo que la revisión final encontró mal, no una lista fija.
    if (( ${#VERIF_PENDIENTES[@]} == 0 && SINCRONIZAR_FALLAS == 0 && BOT_VOZ_FALLA == 0 && CAMPANAS_FALLA == 0 && PROTECCION_FALLA == 0 && ROTACION_FALLA == 0 )); then
        printf '\n'
        log_ok "Nada pendiente: la central quedó configurada."
    elif (( ${#VERIF_PENDIENTES[@]} > 0 )); then
        printf '\n  %s\n' "Pendiente (lo encontró la revisión final):"
        printf '    - %s\n' "${VERIF_PENDIENTES[@]}"
    fi
    (( ROTACION_FALLA == 0 )) \
        || log_warn "El log de Asterisk se quedó sin rotación (paso 46): va a seguir creciendo. El motivo está arriba."
}

main() {
    log_step "== Instalación de Asterisk para VoIP (idempotente) =="
    preflight
    provision_base_realtime   # 10 — base + usuario MySQL + ASTERISK_RT_DB_*
    provision_transporte_externo  # 15 — ASTERISK_BIND_EXTERNO (teléfonos de fuera), antes de generar pjsip.conf
    provision_asterisk        # 20 — php artisan voip:provisionar
    provision_acceso_web      # 30 — usuario web en el grupo asterisk
    provision_proxy_ws        # 40 — /ws en el vhost (nginx o Apache)
    finalize                  # cierre — config + verificación
    provision_proteccion_sip  # 45 — fail2ban contra ataques SIP; si falla, sigue
    provision_rotacion_log    # 46 — logrotate del log de Asterisk; si falla, sigue
    provision_sincronizar     # 60 — MegaISP ↔ Asterisk (extensiones, troncales, colas, plan)
    provision_bot_voz         # 50 — servicio del asistente de voz (María); si falla, sigue
    provision_campanas        # 55 — Campañas/Blaster: audios, ffmpeg, servicio de estados; si falla, sigue
    verificar_telefonia       # revisión final (solo avisa)
    summary
    local -a fallas=()
    (( SINCRONIZAR_FALLAS == 0 )) || fallas+=("la sincronización (paso 60)")
    (( BOT_VOZ_FALLA == 0 ))      || fallas+=("el servicio de María (paso 50)")
    (( CAMPANAS_FALLA == 0 ))     || fallas+=("Campañas/Blaster (paso 55)")
    (( PROTECCION_FALLA == 0 ))   || fallas+=("la protección contra ataques SIP (paso 45)")
    if (( ${#fallas[@]} > 0 )); then
        local que="${fallas[0]}" i
        for (( i = 1; i < ${#fallas[@]}; i++ )); do
            if (( i == ${#fallas[@]} - 1 )); then que+=" y ${fallas[i]}"; else que+=", ${fallas[i]}"; fi
        done
        die "La central quedó instalada y lo demás configurado, pero falló ${que}: el motivo está arriba. Corrígelo y vuelve a instalar."
    fi
    log_ok "Listo."
}

main "$@"
