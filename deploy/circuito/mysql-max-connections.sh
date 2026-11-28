#!/usr/bin/env bash
# =====================================================================================================
# #2107 — cambia max_connections EN CALIENTE (SET PERSIST, sin reiniciar MySQL). SOLO DEV.
#
# Se corre como root en 192.168.105.11, desde la raíz del repo:
#   sudo bash deploy/circuito/mysql-max-connections.sh              # dry-run: muestra estado
#   sudo bash deploy/circuito/mysql-max-connections.sh --apply      # respalda y sube a 200
#   sudo bash deploy/circuito/mysql-max-connections.sh --revertir   # regresa a 151 y quita lo persistido
#
# Respaldos: <archivo>.bak-AAAAMMDD-HHMM de mysqld-auto.cnf y del destino de my.cnf.
# Si root no entra por socket: MYSQL_CMD="mysql -uroot -p" sudo -E bash ...
# =====================================================================================================
set -euo pipefail

MODO="${1:---dry-run}"
NUEVO=200
ANTERIOR=151
MYSQL_CMD="${MYSQL_CMD:-mysql}"

sql() { $MYSQL_CMD -N -B -e "$1"; }

[ "$(id -u)" -eq 0 ] || { echo "Correr con sudo."; exit 1; }
hostname -I | grep -qw 192.168.105.11 || { echo "Este script es solo para DEV (192.168.105.11)."; exit 1; }

disponible_mb=$(awk '/^MemAvailable:/ {print int($2/1024)}' /proc/meminfo)
echo "max_connections actual: $(sql 'SELECT @@GLOBAL.max_connections') · memoria disponible: ${disponible_mb} MB"
sql "SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Max_used_connections','Max_used_connections_time','Connection_errors_max_connections')"

case "$MODO" in
  --dry-run)
    echo "Dry-run: no se cambió nada."; exit 0 ;;
  --apply)
    # Orden de Irving: no tocar con menos de 4 GB libres.
    [ "$disponible_mb" -ge 4096 ] || { echo "ALTO: menos de 4 GB disponibles."; exit 1; } ;;
  --revertir)
    ;;
  *)
    echo "Uso: $0 [--dry-run|--apply|--revertir]"; exit 1 ;;
esac

sello=$(date +%Y%m%d-%H%M)
for f in /var/lib/mysql/mysqld-auto.cnf "$(readlink -f /etc/mysql/my.cnf)"; do
  if [ -f "$f" ]; then
    cp -a -- "$f" "$f.bak-$sello"
    echo "respaldo: $f.bak-$sello"
  fi
done

if [ "$MODO" = "--apply" ]; then
  sql "SET PERSIST max_connections = $NUEVO"
else
  # 151 es el valor de fábrica: se aplica en caliente y se borra de mysqld-auto.cnf.
  sql "SET GLOBAL max_connections = $ANTERIOR; RESET PERSIST IF EXISTS max_connections"
fi
echo "max_connections nuevo: $(sql 'SELECT @@GLOBAL.max_connections')"
