#!/usr/bin/env bash
# =============================================================================
# Quita lo que puso instalar.sh. Corre como root; lo llama system/purge.sh (desinstalar el
# módulo sin conservar datos). Se puede correr aunque la instalación haya quedado a medias.
#
# Quita la tabla «inet megaisp_seguridad» de nftables, así que TODOS los bloqueos del panel
# dejan de aplicarse. No toca fail2ban, ni el paquete nftables, ni otras reglas del firewall.
#
# Variables para las pruebas: SEG_RAIZ y SEG_PRUEBA=1 (ver instalar.sh).
# =============================================================================
set -euo pipefail

RAIZ="${SEG_RAIZ:-}"
LIB_DIR="$RAIZ/usr/local/lib/megaisp-seguridad"
ETC_DIR="$RAIZ/etc/megaisp-seguridad"
DATOS="$RAIZ/var/lib/megaisp-seguridad"
UNIDADES="$RAIZ/etc/systemd/system"
TABLA="megaisp_seguridad"
USUARIO="${MEGAISP_USER:-www-data}"

ok()   { printf '[ok] %s\n' "$*"; }
nada() { printf '[--] Nada que quitar: %s\n' "$*"; }

if [[ "${SEG_PRUEBA:-}" != 1 && "$(id -u)" -ne 0 ]]; then
    printf '[XX] Hace falta root.\n' >&2
    exit 1
fi

quitadas=0
for u in megaisp-seguridad-recolector.timer megaisp-seguridad-recolector.service megaisp-seguridad.service; do
    if [[ -f "$UNIDADES/$u" ]]; then
        systemctl disable --now "$u" >/dev/null 2>&1 || systemctl stop "$u" >/dev/null 2>&1 || true
        rm -f "$UNIDADES/$u"
        quitadas=1
        ok "Servicio $u detenido y quitado"
    fi
done
if [[ "$quitadas" == 1 ]]; then
    systemctl daemon-reload
else
    nada "servicios de megaisp-seguridad"
fi

if command -v nft >/dev/null 2>&1 && nft list table inet "$TABLA" >/dev/null 2>&1; then
    nft delete table inet "$TABLA"
    ok "Tabla «inet $TABLA» quitada del firewall (los bloqueos del panel ya no se aplican)"
else
    nada "tabla «inet $TABLA» en nftables"
fi

# Permisos de lectura de logs que agregó instalar.sh (solo los que anotó).
if [[ -f "$ETC_DIR/acl-logs.txt" ]] && command -v setfacl >/dev/null 2>&1; then
    while IFS= read -r d; do
        [[ -n "$d" && -d "$d" ]] || continue
        setfacl -x "u:$USUARIO" "$d" 2>/dev/null || true
        setfacl -d -x "u:$USUARIO" "$d" 2>/dev/null || true
        find "$d" -maxdepth 1 -type f -exec setfacl -x "u:$USUARIO" {} + 2>/dev/null || true
        ok "Permiso de lectura de $USUARIO quitado de $d"
    done < "$ETC_DIR/acl-logs.txt"
fi

for d in "$LIB_DIR" "$ETC_DIR" "$DATOS"; do
    if [[ -e "$d" ]]; then
        rm -rf "$d"
        ok "$d quitado"
    else
        nada "$d"
    fi
done
