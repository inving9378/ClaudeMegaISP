#!/usr/bin/env bash
# Modo revisión (#3162): mientras una persona revisa en pantalla, las pruebas y las compilaciones
# pesadas van DE UNA EN UNA en la máquina. No mata ni pausa nada, no cambia cuántas terminales hay
# y se apaga solo al vencer. Sin activarlo, todo corre igual que siempre.
#
#   bash deploy/circuito/modo-revision.sh on [minutos]   # 30 por default, máximo 120
#   bash deploy/circuito/modo-revision.sh off
#   bash deploy/circuito/modo-revision.sh estado         # exit 0 = activo
#
# Quien espera turno (npm-build.sh y tests/TurnoPesado.php) lo hace como máximo 10 min y después
# sigue: es una cortesía de CPU/disco, no un candado de seguridad.
set -uo pipefail
RUNTIME="${MEGAISP_RUNTIME_CIRCUITO:-/home/meganet/circuito}"
ARCHIVO="$RUNTIME/modo-revision"   # contiene la hora (epoch) en que vence
# #3170: el botón de la Torre lo enciende desde la web (www-data no escribe en $RUNTIME), así que
# guarda su vencimiento aquí; cuenta el que venza más tarde.
ARCHIVO_WEB="${MEGAISP_MODO_REVISION_WEB:-/var/www/megaisp/storage/app/circuito/modo-revision}"

_lee() { local v; v="$(cat "$1" 2>/dev/null)"; [[ "$v" =~ ^[0-9]+$ ]] && echo "$v" || echo 0; }
vence() { local a b; a="$(_lee "$ARCHIVO")"; b="$(_lee "$ARCHIVO_WEB")"; [ "$a" -gt "$b" ] && echo "$a" || echo "$b"; }

case "${1:-estado}" in
  on)
    MIN="${2:-30}"
    [[ "$MIN" =~ ^[1-9][0-9]{0,3}$ ]] || { echo "Minutos no válidos: $MIN" >&2; exit 2; }
    [ "$MIN" -gt 120 ] && MIN=120
    echo "$(( $(date +%s) + MIN * 60 ))" > "$ARCHIVO" || exit 2
    echo "Modo revisión ACTIVO por $MIN min (hasta las $(date -d "@$(vence)" +%H:%M))."
    ;;
  off)
    rm -f "${ARCHIVO:?}" "${ARCHIVO_WEB:?}" 2>/dev/null
    echo "Modo revisión apagado."
    ;;
  estado)
    if [ "$(vence)" -gt "$(date +%s)" ]; then
      echo "Modo revisión ACTIVO hasta las $(date -d "@$(vence)" +%H:%M)."
    else
      echo "Modo revisión apagado."; exit 1
    fi
    ;;
  *)
    echo "Uso: $0 on [minutos] | off | estado" >&2; exit 2
    ;;
esac
