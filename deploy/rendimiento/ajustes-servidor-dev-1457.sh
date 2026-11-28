#!/usr/bin/env bash
# M-P0 F3·A (#1457, camino C elegido por Irving el 14-nov) — ajustes del servidor de DEV.
# Lo corre Irving como root en 192.168.105.11. NUNCA en producción.
#   Aplicar:     sudo bash deploy/rendimiento/ajustes-servidor-dev-1457.sh
#   Deshacer:    sudo bash deploy/rendimiento/ajustes-servidor-dev-1457.sh --deshacer
# Valores medidos antes (13-nov): innodb_buffer_pool_size 128 MB con una BD de 1.3 GB; PHP-FPM
# pm.max_children 5 (~61 MB por proceso); vm.swappiness 60 con 1.7 GB en swap y 6 GB disponibles.
set -euo pipefail

if ! hostname -I | tr ' ' '\n' | grep -qx '192.168.105.11'; then
    echo "Este script es solo para el servidor de dev (192.168.105.11). No hago nada." >&2
    exit 1
fi
[ "$(id -u)" -eq 0 ] || { echo "Córrelo con sudo." >&2; exit 1; }

FPM=/etc/php/8.2/fpm/pool.d/www.conf
SYSCTL=/etc/sysctl.d/99-megaisp-1457.conf

if [ "${1:-}" = "--deshacer" ]; then
    mysql -e "RESET PERSIST IF EXISTS innodb_buffer_pool_size; SET GLOBAL innodb_buffer_pool_size = 134217728;"
    if [ -f "$FPM.antes-1457" ]; then cp -a "$FPM.antes-1457" "$FPM"; php-fpm8.2 -t && systemctl reload php8.2-fpm; fi
    rm -f "$SYSCTL"; sysctl -w vm.swappiness=60 >/dev/null
    echo "Deshecho: MySQL 128 MB, PHP-FPM como estaba, swappiness 60."
    exit 0
fi

# 1. MySQL: memoria de trabajo de 128 MB a 2 GB, en caliente (sin reiniciar) y persistente.
mysql -e "SET PERSIST innodb_buffer_pool_size = 2147483648;"
echo "MySQL innodb_buffer_pool_size: $(mysql -N -e 'SELECT @@innodb_buffer_pool_size/1024/1024') MB (el ajuste en caliente puede tardar unos segundos)"

# 2. PHP-FPM: de 5 a 12 procesos (~750 MB en el peor caso).
[ -f "$FPM.antes-1457" ] || cp -a "$FPM" "$FPM.antes-1457"
sed -i -E 's/^pm\.max_children = .*/pm.max_children = 12/; s/^pm\.start_servers = .*/pm.start_servers = 4/; s/^pm\.min_spare_servers = .*/pm.min_spare_servers = 2/; s/^pm\.max_spare_servers = .*/pm.max_spare_servers = 6/' "$FPM"
php-fpm8.2 -t && systemctl reload php8.2-fpm
echo "PHP-FPM: $(grep -E '^pm\.max_children' "$FPM")"

# 3. Swap: swappiness de 60 a 10 (usar swap solo cuando de verdad falte RAM).
echo 'vm.swappiness = 10' > "$SYSCTL"
sysctl -w vm.swappiness=10 >/dev/null
echo "vm.swappiness: $(cat /proc/sys/vm/swappiness)"

echo "Listo. Lo que no se arregla desde aquí: el robo de CPU del hipervisor (st de 29 a 56 %); hay que pedirle al proveedor que lo revise."
