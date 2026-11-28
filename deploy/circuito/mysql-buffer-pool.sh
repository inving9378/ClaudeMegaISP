#!/usr/bin/env bash
# =====================================================================================================
# #2105 — cambia innodb_buffer_pool_size EN CALIENTE (SET PERSIST, sin reiniciar MySQL). SOLO DEV.
#
# Se corre como root en 192.168.105.11, desde la raíz del repo, en una ventana sin pruebas ni compilaciones:
#   sudo bash deploy/circuito/mysql-buffer-pool.sh                 # dry-run: muestra estado y condiciones
#   sudo bash deploy/circuito/mysql-buffer-pool.sh --apply 3       # respalda la configuración y sube a 3 GB
#   sudo bash deploy/circuito/mysql-buffer-pool.sh --revertir      # regresa a 2 GB (el valor del 14-nov)
#
# Respaldos: <archivo>.bak-AAAAMMDD-HHMM junto a mysqld-auto.cnf y mysqld.cnf, y del destino de my.cnf.
# Si root no entra por socket: MYSQL_CMD="mysql -uroot -p" sudo -E bash ...
# =====================================================================================================
set -euo pipefail

MODO="${1:---dry-run}"
GB_ANTERIOR=2
MYSQL_CMD="${MYSQL_CMD:-mysql}"

sql() { $MYSQL_CMD -N -B -e "$1"; }

[ "$(id -u)" -eq 0 ] || { echo "Correr con sudo."; exit 1; }
hostname -I | grep -qw 192.168.105.11 || { echo "Este script es solo para DEV (192.168.105.11)."; exit 1; }

disponible_mb=$(awk '/^MemAvailable:/ {print int($2/1024)}' /proc/meminfo)
carga=$(cut -d' ' -f1 /proc/loadavg)
pruebas=$(pgrep -fc 'vendor/(bin|phpunit/phpunit)/phpunit' || true)
actual=$(sql "SELECT @@GLOBAL.innodb_buffer_pool_size")
echo "buffer pool actual: $((actual / 1073741824)) GB ($actual bytes)"
echo "memoria disponible: ${disponible_mb} MB · carga: ${carga} · procesos phpunit: ${pruebas}"

case "$MODO" in
  --dry-run)
    echo "Dry-run: no se cambió nada."; exit 0 ;;
  --apply)
    gb="${2:-3}"
    [[ "$gb" =~ ^[34]$ ]] || { echo "Tamaño permitido: 3 o 4 (GB)."; exit 1; }
    # Lo que se agrega al pool más 4 GB de colchón para terminales y compilaciones (orden de Irving).
    necesario=$(( 4096 + (gb - GB_ANTERIOR) * 1024 ))
    [ "$disponible_mb" -ge "$necesario" ] || { echo "ALTO: hacen falta ${necesario} MB disponibles."; exit 1; }
    awk -v c="$carga" 'BEGIN { exit !(c <= 6) }' || { echo "ALTO: carga mayor que 6."; exit 1; }
    [ "$pruebas" -eq 0 ] || { echo "ALTO: hay pruebas corriendo."; exit 1; }
    ;;
  --revertir)
    gb=$GB_ANTERIOR ;;
  *)
    echo "Uso: $0 [--dry-run|--apply 3|4|--revertir]"; exit 1 ;;
esac

sello=$(date +%Y%m%d-%H%M)
for f in /var/lib/mysql/mysqld-auto.cnf /etc/mysql/mysql.conf.d/mysqld.cnf "$(readlink -f /etc/mysql/my.cnf)"; do
  if [ -f "$f" ]; then
    cp -a -- "$f" "$f.bak-$sello"
    echo "respaldo: $f.bak-$sello"
  fi
done

sql "SET PERSIST innodb_buffer_pool_size = $((gb * 1073741824))"
for _ in $(seq 1 60); do
  estado=$(sql "SHOW GLOBAL STATUS LIKE 'Innodb_buffer_pool_resize_status'" | cut -f2)
  case "$estado" in *Completed*) break ;; esac
  sleep 2
done
echo "estado: $estado"
echo "buffer pool nuevo: $(sql "SELECT @@GLOBAL.innodb_buffer_pool_size") bytes"
