#!/usr/bin/env bash
# #1998 — copia la base de DEV a la base de ENSAYO. Por defecto solo muestra el plan.
#
#   bash deploy/ensayo/poblar-bd-ensayo.sh              # revisa y dice qué haría
#   bash deploy/ensayo/poblar-bd-ensayo.sh --ejecutar   # copia (tarda decenas de minutos)
#
# El destino debe terminar en `_ensayo`, existir y estar VACÍO (no borra nada). El origen es
# siempre la base local de la app: nunca un servidor remoto, nunca producción.
# ⚠️ La copia trae datos reales hasta que corra `php artisan ensayo:anonimizar`.
set -euo pipefail

raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

morir() { echo "ABORTADO: $*" >&2; exit 1; }

ejecutar=0
case "${1:-}" in
    '') ;;
    --ejecutar) ejecutar=1 ;;
    *) morir "opción desconocida: $1" ;;
esac

cfg() { (cd "$raiz" && php artisan tinker --execute="echo config('database.connections.$1.$2');"); }

# Las variables ENSAYO_PRUEBA_* existen solo para probar las guardas sin tocar una base.
origen="${ENSAYO_PRUEBA_ORIGEN:-$(cfg mysql database)}"
origen_host="${ENSAYO_PRUEBA_ORIGEN_HOST:-$(cfg mysql host)}"
destino="${ENSAYO_PRUEBA_DESTINO:-$(cfg ensayo database)}"
destino_host="${ENSAYO_PRUEBA_DESTINO_HOST:-$(cfg ensayo host)}"

[[ "$destino" =~ ^[A-Za-z0-9_]+_ensayo$ ]] || morir "el destino «$destino» no termina en _ensayo"
[[ "$origen" =~ ^[A-Za-z0-9_]+$ && "$origen" != "$destino" ]] || morir "origen no válido: «$origen»"
for h in "$origen_host" "$destino_host"; do
    [[ "$h" == "127.0.0.1" || "$h" == "localhost" ]] || morir "solo bases locales; host recibido: «$h»"
done

echo "Origen:  $origen ($origen_host)"
echo "Destino: $destino ($destino_host)"
[[ -n "${ENSAYO_PRUEBA_SOLO_GUARDAS:-}" ]] && { echo "Guardas superadas."; exit 0; }

# Credenciales por archivo temporal de permisos 600: no salen en `ps` ni en pantalla.
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
credenciales() {
    local archivo="$tmp/$1.cnf"
    (umask 077; { echo '[client]'; echo "host=$(cfg "$1" host)"; echo "port=$(cfg "$1" port)"
        echo "user=$(cfg "$1" username)"; printf 'password="%s"\n' "$(cfg "$1" password)"; } > "$archivo")
    echo "$archivo"
}
cnf_origen="$(credenciales mysql)"
cnf_destino="$(credenciales ensayo)"

tablas="$(mysql --defaults-extra-file="$cnf_destino" -N -e "select count(*) from information_schema.tables where table_schema='$destino'")"
existe="$(mysql --defaults-extra-file="$cnf_destino" -N -e "select count(*) from information_schema.schemata where schema_name='$destino'")"
[[ "$existe" == "1" ]] || morir "la base «$destino» no existe o el usuario no tiene permiso (ver docs/ensayo-bd-anonimizada.md)"
[[ "$tablas" == "0" ]] || morir "«$destino» ya tiene $tablas tablas; este script no borra: vacíala a mano"

if (( ! ejecutar )); then
    echo "DRY-RUN: no se copió nada. Repite con --ejecutar."
    exit 0
fi

echo "Copiando… ($(date +%H:%M))"
nice mysqldump --defaults-extra-file="$cnf_origen" --single-transaction --quick --no-tablespaces --routines=false "$origen" \
    | nice mysql --defaults-extra-file="$cnf_destino" "$destino"
echo "Copia terminada ($(date +%H:%M)). Contiene datos reales hasta correr: php artisan ensayo:anonimizar"
