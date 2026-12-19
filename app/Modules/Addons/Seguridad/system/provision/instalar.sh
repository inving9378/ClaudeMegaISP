#!/usr/bin/env bash
# =============================================================================
# Instala el servicio de protección del panel de Seguridad. Corre como root; lo llama
# system/install.sh («Instalar dependencias» del módulo, en Administración → Módulos).
#
#   1. nftables (solo el programa: NO se habilita nftables.service, que al arrancar carga
#      /etc/nftables.conf y en Debian empieza con «flush ruleset»).
#   2. Copia el agente a /usr/local/lib/megaisp-seguridad (de root). Corre desde ahí y no desde
#      el código de MegaISP: quien pudiera escribir ese código sería root.
#   3. /etc/megaisp-seguridad/agente.json y las carpetas de /var/lib/megaisp-seguridad:
#        pedido/   root:<grupo web> 0770  MegaISP deja ahí lo que hay que bloquear
#        estado/   root 0755              el agente deja lo que ve (MegaISP lo lee)
#        interno/  root 0700              memoria del agente
#   4. Servicios systemd:
#        megaisp-seguridad.service              el agente (root, se reinicia solo)
#        megaisp-seguridad-recolector.timer     cada minuto, como el usuario web:
#                                               php artisan seguridad:recolectar
#   5. Permiso de lectura (ACL) para el usuario web en las carpetas de logs que no puede leer.
#   6. Arranca, comprueba que el agente responde y que la tabla de nftables existe, y corre el
#      recolector una vez.
#
# Se puede repetir: lo que ya está igual no se toca. Cambia solo lo de este módulo; nada del
# firewall que haya puesto otro (fail2ban, Docker, reglas a mano) se modifica.
#
# Variables: MEGAISP_ROOT (obligatoria), MEGAISP_USER (usuario web, www-data por omisión).
# Para las pruebas: SEG_RAIZ antepone una carpeta a todas las rutas del sistema y
# SEG_PRUEBA=1 no exige root.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MODULO_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
RAIZ="${SEG_RAIZ:-}"

LIB_DIR="$RAIZ/usr/local/lib/megaisp-seguridad"
ETC_DIR="$RAIZ/etc/megaisp-seguridad"
DATOS="$RAIZ/var/lib/megaisp-seguridad"
UNIDADES="$RAIZ/etc/systemd/system"
LOGS_REVISAR=("$RAIZ/var/log/asterisk" "$RAIZ/var/log/nginx" "$RAIZ/var/log/apache2" "$RAIZ/var/log/httpd")

AGENTE="megaisp-seguridad.service"
RECOLECTOR="megaisp-seguridad-recolector.service"
TIMER="megaisp-seguridad-recolector.timer"
TABLA="megaisp_seguridad"

ok()    { printf '[ok] %s\n' "$*"; }
info()  { printf '[..] %s\n' "$*"; }
aviso() { printf '[!!] %s\n' "$*"; }
falla() { printf '[XX] %s\n' "$*" >&2; exit 1; }

PENDIENTES=()

[[ -n "${MEGAISP_ROOT:-}" && -f "$MEGAISP_ROOT/artisan" ]] || falla "MEGAISP_ROOT no apunta a MegaISP (falta artisan)."
if [[ "${SEG_PRUEBA:-}" != 1 && "$(id -u)" -ne 0 ]]; then
    falla "Hace falta root."
fi
USUARIO="${MEGAISP_USER:-www-data}"
id -u "$USUARIO" >/dev/null 2>&1 || falla "No existe el usuario web '$USUARIO'."
GRUPO="$(id -gn "$USUARIO")"
PHP="$(command -v php || true)"
[[ -n "$PHP" ]] || falla "No se encontró php."

# Escribe ARCHIVO con el contenido de stdin solo si cambió. rc 0 = cambió, 1 = ya estaba igual.
escribir_si_cambia() {
    local destino="$1" modo="$2" tmp
    tmp="$(mktemp)"
    cat > "$tmp"
    if [[ -f "$destino" ]] && cmp -s "$tmp" "$destino"; then
        rm -f "$tmp"
        return 1
    fi
    install -m "$modo" "$tmp" "$destino"
    chown root:root "$destino"
    rm -f "$tmp"
    return 0
}

# -----------------------------------------------------------------------------
info "1/6 nftables"
if command -v nft >/dev/null 2>&1; then
    ok "nftables ya está instalado ($(nft --version 2>/dev/null | head -n1))"
else
    info "Instalando nftables (sin habilitar nftables.service)"
    env DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends nftables
    command -v nft >/dev/null 2>&1 || falla "nftables no quedó instalado."
    ok "nftables instalado"
fi
if ! command -v ss >/dev/null 2>&1 || ! command -v ip >/dev/null 2>&1; then
    env DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends iproute2
fi

# -----------------------------------------------------------------------------
info "2/6 Agente"
"$PHP" -l "$MODULO_DIR/system/agente/agente.php" >/dev/null || falla "El agente tiene un error de sintaxis; no se instala."
install -d -m 0755 "$LIB_DIR"
chown root:root "$LIB_DIR"
AGENTE_CAMBIO=0
if escribir_si_cambia "$LIB_DIR/agente.php" 0644 < "$MODULO_DIR/system/agente/agente.php"; then
    AGENTE_CAMBIO=1
    ok "Agente copiado a $LIB_DIR"
else
    ok "El agente instalado ya es la versión actual"
fi

# -----------------------------------------------------------------------------
info "3/6 Configuración y carpetas"
install -d -m 0755 "$ETC_DIR"
chown root:root "$ETC_DIR"
# Solo lo que no es el valor de fábrica del agente: la carpeta y el usuario web.
if printf '{\n    "dir": "%s",\n    "usuario_web": "%s"\n}\n' "/var/lib/megaisp-seguridad" "$USUARIO" \
        | escribir_si_cambia "$ETC_DIR/agente.json" 0644; then
    AGENTE_CAMBIO=1
    ok "Configuración escrita en $ETC_DIR/agente.json"
else
    ok "Configuración sin cambios"
fi
install -d -m 0755 "$DATOS"
chown root:root "$DATOS"
for par in "pedido:0770:root:$GRUPO" "estado:0755:root:root" "interno:0700:root:root"; do
    IFS=: read -r sub modo duenio grupo <<< "$par"
    install -d -m "$modo" "$DATOS/$sub"
    chown "$duenio:$grupo" "$DATOS/$sub"
    chmod "$modo" "$DATOS/$sub"
done
ok "Carpetas listas en $DATOS (pedido/ la escribe $USUARIO)"

# -----------------------------------------------------------------------------
info "4/6 Servicios"
install -d -m 0755 "$UNIDADES"
UNIDAD_CAMBIO=0
if escribir_si_cambia "$UNIDADES/$AGENTE" 0644 <<EOF
# Lo instala «Instalar dependencias» del módulo Seguridad de MegaISP. No editar a mano.
[Unit]
Description=MegaISP — servicio de protección (panel de Seguridad)
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
ExecStart=$PHP /usr/local/lib/megaisp-seguridad/agente.php --config=/etc/megaisp-seguridad/agente.json
Restart=always
RestartSec=5
NoNewPrivileges=yes
ProtectSystem=full
ProtectHome=yes
PrivateTmp=yes

[Install]
WantedBy=multi-user.target
EOF
then UNIDAD_CAMBIO=1; AGENTE_CAMBIO=1; fi
if escribir_si_cambia "$UNIDADES/$RECOLECTOR" 0644 <<EOF
# Lo instala «Instalar dependencias» del módulo Seguridad de MegaISP. No editar a mano.
[Unit]
Description=MegaISP — lee los logs para el panel de Seguridad

[Service]
Type=oneshot
User=$USUARIO
Group=$GRUPO
WorkingDirectory=$MEGAISP_ROOT
ExecStart=$PHP $MEGAISP_ROOT/artisan seguridad:recolectar
Nice=10
IOSchedulingClass=idle
TimeoutStartSec=600
EOF
then UNIDAD_CAMBIO=1; fi
if escribir_si_cambia "$UNIDADES/$TIMER" 0644 <<EOF
# Lo instala «Instalar dependencias» del módulo Seguridad de MegaISP. No editar a mano.
[Unit]
Description=MegaISP — lee los logs para el panel de Seguridad, cada minuto

[Timer]
OnCalendar=minutely
AccuracySec=5s

[Install]
WantedBy=timers.target
EOF
then UNIDAD_CAMBIO=1; fi
if [[ "$UNIDAD_CAMBIO" == 1 ]]; then
    systemctl daemon-reload
    ok "Servicios escritos en $UNIDADES"
else
    ok "Servicios sin cambios"
fi

# -----------------------------------------------------------------------------
info "5/6 Lectura de logs"
# El recolector corre como el usuario web: si no puede leer una carpeta de logs, se le da
# permiso de lectura (ACL) en la carpeta y en lo que se cree después (rotaciones).
puede_leer() { runuser -u "$USUARIO" -- test -r "$1" -a -x "$1"; }
ACL_HECHAS="$ETC_DIR/acl-logs.txt"
for d in "${LOGS_REVISAR[@]}"; do
    [[ -d "$d" ]] || continue
    if puede_leer "$d"; then
        ok "$USUARIO ya puede leer $d"
        continue
    fi
    if ! command -v setfacl >/dev/null 2>&1; then
        env DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends acl
    fi
    setfacl -m "u:$USUARIO:rx" "$d"
    setfacl -d -m "u:$USUARIO:r" "$d"
    find "$d" -maxdepth 1 -type f -exec setfacl -m "u:$USUARIO:r" {} +
    grep -qxF "$d" "$ACL_HECHAS" 2>/dev/null || printf '%s\n' "$d" >> "$ACL_HECHAS"
    if puede_leer "$d"; then
        ok "$USUARIO ya puede leer $d (permiso de lectura agregado)"
    else
        aviso "$USUARIO sigue sin poder leer $d"
        PENDIENTES+=("$USUARIO no puede leer $d: los ataques de ahí no se ven")
    fi
done

# -----------------------------------------------------------------------------
info "6/6 Arranque y comprobación"
INICIO="$(date +%s)"
systemctl enable "$AGENTE" "$TIMER" >/dev/null 2>&1 || systemctl enable "$AGENTE" "$TIMER"
if [[ "$AGENTE_CAMBIO" == 1 ]] || ! systemctl is-active --quiet "$AGENTE"; then
    systemctl restart "$AGENTE"
else
    INICIO=0      # ya corría con esta versión: basta con un latido reciente
fi
systemctl start "$TIMER"

# El agente escribe estado/estado.json en cada vuelta (cada 5 s).
latido=""
for _ in $(seq 1 40); do
    if [[ -f "$DATOS/estado/estado.json" ]]; then
        latido="$("$PHP" -r '$e = json_decode((string) @file_get_contents($argv[1]), true); echo (int) ($e["latido"] ?? 0);' "$DATOS/estado/estado.json")"
        if (( latido >= INICIO && latido >= $(date +%s) - 60 )); then
            break
        fi
    fi
    latido=""
    sleep 0.5
done
if [[ -z "$latido" ]]; then
    aviso "El agente no respondió"
    systemctl status "$AGENTE" --no-pager -n 15 2>&1 | sed 's/^/    /' || true
    PENDIENTES+=("el servicio de protección no arrancó (arriba está lo que dijo)")
else
    ok "El servicio de protección responde"
    nft_error="$("$PHP" -r '$e = json_decode((string) @file_get_contents($argv[1]), true); echo empty($e["nft"]["ok"]) ? (string) ($e["nft"]["error"] ?? "sin dato") : "";' "$DATOS/estado/estado.json")"
    if [[ -n "$nft_error" ]]; then
        PENDIENTES+=("el agente no pudo crear la tabla de nftables: $nft_error")
    elif nft list table inet "$TABLA" >/dev/null 2>&1; then
        ok "Tabla de nftables «inet $TABLA» creada"
    else
        PENDIENTES+=("no aparece la tabla «inet $TABLA» en nftables")
    fi
fi
if systemctl is-active --quiet "$TIMER"; then
    ok "El recolector corre cada minuto"
else
    PENDIENTES+=("el temporizador del recolector no quedó activo")
fi

info "Leyendo los logs por primera vez (puede tardar un poco)"
if salida="$(cd "$MEGAISP_ROOT" && runuser -u "$USUARIO" -- timeout 600 "$PHP" artisan seguridad:recolectar 2>&1)"; then
    printf '%s\n' "$salida" | tail -n 8 | sed 's/^/    /'
    ok "Primera lectura hecha"
else
    printf '%s\n' "$salida" | tail -n 8 | sed 's/^/    /'
    PENDIENTES+=("la primera lectura de los logs falló (arriba está el error); se reintenta sola cada minuto")
fi

echo
if [[ ${#PENDIENTES[@]} -eq 0 ]]; then
    ok "Nada pendiente: el servicio de protección está activo y el panel de Seguridad ya puede bloquear."
    exit 0
fi
aviso "Quedó pendiente:"
for p in "${PENDIENTES[@]}"; do printf '    - %s\n' "$p"; done
exit 1
