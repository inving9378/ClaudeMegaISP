#!/usr/bin/env bash
# =====================================================================================================
# Bases de pruebas POR TERMINAL del circuito (pedido de Irving, 18-nov 16:41) — SOLO DEV.
#
# Problema: todas las terminales del pool (wt-1..wt-6) comparten UNA base de pruebas (megaisp_test) y
# un candado (/tmp/megaisp-pruebas.lock), así que las pruebas corren de una en una y las vueltas se
# cortan por tiempo esperando turno.
#
# Qué hace: crea 12 bases vacías, dos por terminal, y le da al usuario de la app permiso SOLO sobre ellas:
#   megaisp_wt1_test … megaisp_wt6_test               (las que reconstruye Tests\TestCase)
#   megaisp_wt1_fresh_test … megaisp_wt6_fresh_test   (las de las pruebas de migraciones en limpio)
# Nunca toca la base real de dev (megaisp), ni megaisp_test, ni ninguna otra. Producción está en otra
# máquina y este script no se conecta a ella.
#
# Se corre UNA vez como root en el servidor de dev (192.168.105.11):
#   sudo bash /var/www/megaisp/deploy/circuito/bases-prueba-por-terminal.sh            # dry-run: solo muestra
#   sudo bash /var/www/megaisp/deploy/circuito/bases-prueba-por-terminal.sh --apply    # crea y da permisos
#   sudo bash /var/www/megaisp/deploy/circuito/bases-prueba-por-terminal.sh --revertir # quita permisos y borra esas 12
#
# Antes de cambiar nada, --apply y --revertir guardan los permisos actuales del usuario en
# /var/backups/mysql/grants-<usuario>-<fecha>.sql.
#
# Lo que NO hace (lo hace la guardia del circuito después, sin root):
#   - ajustar el guard de pruebas para que cada wt-N use SU base y rechace cualquier otra;
#   - correr una prueba por nombre en cada base;
#   - subir CIRCUITO_PARALELO_MISMO_MODULO de 3 a 5 en el .env (solo cuando las bases estén verificadas).
# =====================================================================================================
set -euo pipefail

MODO="${1:---dry-run}"
case "$MODO" in --dry-run|--apply|--revertir) ;; *) echo "Uso: $0 [--dry-run|--apply|--revertir]"; exit 2;; esac

ENV_FILE="/var/www/megaisp/.env"
# Solo se lee el NOMBRE del usuario de la app (nunca su contraseña).
DB_USER="$(grep -E '^DB_USERNAME=' "$ENV_FILE" | head -1 | cut -d= -f2- | tr -d '"'"'"' ')"
DB_HOST_GRANT="localhost"
[ -n "$DB_USER" ] || { echo "No se encontró DB_USERNAME en $ENV_FILE"; exit 1; }

BASES=()
for n in 1 2 3 4 5 6; do BASES+=("megaisp_wt${n}_test" "megaisp_wt${n}_fresh_test"); done

# Candado de nombres: solo se aceptan exactamente estas formas; jamás megaisp, megaisp_test u otra.
for b in "${BASES[@]}"; do
  [[ "$b" =~ ^megaisp_wt[1-6]_(fresh_)?test$ ]] || { echo "Nombre no permitido: $b"; exit 1; }
done

SQL=""
if [ "$MODO" = "--revertir" ]; then
  for b in "${BASES[@]}"; do
    SQL+="REVOKE ALL PRIVILEGES ON \`$b\`.* FROM '$DB_USER'@'$DB_HOST_GRANT';"$'\n'
    SQL+="DROP DATABASE IF EXISTS \`$b\`;"$'\n'
  done
else
  for b in "${BASES[@]}"; do
    SQL+="CREATE DATABASE IF NOT EXISTS \`$b\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"$'\n'
    SQL+="GRANT ALL PRIVILEGES ON \`$b\`.* TO '$DB_USER'@'$DB_HOST_GRANT';"$'\n'
  done
fi
SQL+="FLUSH PRIVILEGES;"

echo "Usuario de la app: '$DB_USER'@'$DB_HOST_GRANT'   Modo: $MODO"
echo "----- SQL -----"; echo "$SQL"; echo "---------------"

if [ "$MODO" = "--dry-run" ]; then
  echo "Dry-run: no se ejecutó nada. Para aplicar: sudo bash $0 --apply"
  exit 0
fi

[ "$(id -u)" -eq 0 ] || { echo "Hay que correrlo como root (sudo)."; exit 1; }

RESPALDO="/var/backups/mysql/grants-${DB_USER}-$(date +%Y%m%d-%H%M%S).sql"
mkdir -p /var/backups/mysql
mysql -N -e "SHOW GRANTS FOR '$DB_USER'@'$DB_HOST_GRANT'" > "$RESPALDO"
echo "Respaldo de permisos actuales: $RESPALDO"

mysql -e "$SQL"

echo "----- Permisos después -----"
mysql -N -e "SHOW GRANTS FOR '$DB_USER'@'$DB_HOST_GRANT'" | sed -E 's/IDENTIFIED BY PASSWORD .*/IDENTIFIED BY PASSWORD <oculto>/'
# Verificación: el usuario NO debe tener permisos globales ni sobre la base real.
if mysql -N -e "SHOW GRANTS FOR '$DB_USER'@'$DB_HOST_GRANT'" | grep -Eq 'ON `megaisp`\.\*|ON \*\.\* .*ALL'; then
  echo "AVISO: el usuario tiene permisos sobre la base real o globales (ya los tenía antes; este script no los da). Revisa $RESPALDO."
fi
echo "Listo ($MODO). Avísale a la guardia del circuito para que ajuste el guard y verifique una prueba por base."
