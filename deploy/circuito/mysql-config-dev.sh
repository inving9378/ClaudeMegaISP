#!/usr/bin/env bash
# #2113 — configuración de MySQL de DEV, un cambio a la vez, con respaldo y reversa.
# Lo corre una persona con sudo en 192.168.105.11, sin pruebas ni compilaciones corriendo. NUNCA en producción.
#
#   sudo bash deploy/circuito/mysql-config-dev.sh <paso> [--revertir]
#
#   estado      solo lectura: valores reales, persistidos y quién escucha
#   redo        innodb_redo_log_capacity a 2 GB, en caliente        (REDO_BYTES=... para otro valor)
#   lock-wait   lock_wait_timeout de 1 año a 120 s, en caliente
#   slow-log    log de consultas de más de 2 s, con rotación        (SLOW_SEGUNDOS=...)
#   archivo     comenta en mysqld.cnf los ajustes que nadie lee
#   bind        MySQL solo en 127.0.0.1. REINICIA MySQL.
#
# Medir antes y después de cada paso, con la cuenta normal:  php deploy/circuito/medicion/mysql-config.php
# Ensayo sin tocar nada:  SIMULAR=1 RAIZ=/ruta/de/copia bash deploy/circuito/mysql-config-dev.sh <paso>
set -euo pipefail

PASO="${1:-}"
ACCION="${2:-aplicar}"
SIMULAR="${SIMULAR:-0}"
RAIZ="${RAIZ:-}"

REDO_BYTES="${REDO_BYTES:-2147483648}"
REDO_ANTES=104857600
SLOW_SEGUNDOS="${SLOW_SEGUNDOS:-2}"
SLOW_ANTES=/var/lib/mysql/meganet-slow.log
SLOW_LOG=/var/log/mysql/mysql-slow.log

CNF="$RAIZ/etc/mysql/mysql.conf.d/mysqld.cnf"
BIND_CNF="$RAIZ/etc/mysql/conf.d/zz-bind-local.cnf"
ROTA="$RAIZ/etc/logrotate.d/megaisp-mysql-slow"
RESPALDOS="$RAIZ/var/backups"
SELLO=$(date +%Y%m%d-%H%M%S)

morir() { echo "$*" >&2; exit 1; }
case "$PASO" in estado|redo|lock-wait|slow-log|archivo|bind) ;; *) sed -n '2,17p' "$0"; exit 1 ;; esac
case "$ACCION" in aplicar|--revertir) ;; *) morir "Segundo argumento no reconocido: $ACCION" ;; esac

if [ "$SIMULAR" = 1 ]; then
    [ -n "$RAIZ" ] || morir "El ensayo necesita RAIZ=<carpeta con una copia de etc/mysql>."
else
    [ -z "$RAIZ" ] || morir "RAIZ solo se usa con SIMULAR=1."
    hostname -I | tr ' ' '\n' | grep -qx '192.168.105.11' || morir "Este script es solo para dev (192.168.105.11)."
    [ "$(id -u)" -eq 0 ] || morir "Córrelo con sudo."
fi

sql()       { if [ "$SIMULAR" = 1 ]; then echo "[simulado] mysql: $1"; else mysql -t -e "$1"; fi; }
sistema()   { if [ "$SIMULAR" = 1 ]; then echo "[simulado] $*"; else "$@"; fi; }
ver()       { sql "SHOW GLOBAL VARIABLES WHERE Variable_name IN ($1)"; }

# Copia de /etc/mysql y de las variables persistidas antes de cualquier cambio.
respaldar() {
    mkdir -p "$RESPALDOS"
    local destino="$RESPALDOS/mysql-config-2113-$PASO-$SELLO.tar.gz" extra=()
    [ -f "$RAIZ/var/lib/mysql/mysqld-auto.cnf" ] && extra=(var/lib/mysql/mysqld-auto.cnf)
    ( umask 077; tar -czf "$destino" -C "${RAIZ:-/}" etc/mysql "${extra[@]}" )
    echo "Respaldo: $destino"
}

paso_estado() {
    ver "'innodb_redo_log_capacity','innodb_lock_wait_timeout','lock_wait_timeout','innodb_stats_auto_recalc','innodb_buffer_pool_size','bind_address','mysqlx_bind_address','slow_query_log','slow_query_log_file','long_query_time'"
    sql "SELECT * FROM performance_schema.persisted_variables"
    sistema sh -c "ss -ltn | grep -E ':(3306|33060)\b'"
}

paso_redo() {
    if [ "$ACCION" = --revertir ]; then
        sql "RESET PERSIST IF EXISTS innodb_redo_log_capacity; SET GLOBAL innodb_redo_log_capacity = $REDO_ANTES"
    else
        if [ "$SIMULAR" != 1 ]; then
            local libre; libre=$(df -B1 --output=avail /var/lib/mysql | tail -1)
            [ "$libre" -gt $(( REDO_BYTES + 5368709120 )) ] || morir "Poco disco: deben quedar 5 GB libres además del redo."
        fi
        respaldar
        sql "SET PERSIST innodb_redo_log_capacity = $REDO_BYTES"
    fi
    sistema sleep 10
    ver "'innodb_redo_log_capacity'"
    sql "SHOW GLOBAL STATUS WHERE Variable_name IN ('Innodb_redo_log_resize_status','Innodb_redo_log_capacity_resized','Innodb_log_waits')"
}

paso_lock_wait() {
    if [ "$ACCION" = --revertir ]; then
        sql "RESET PERSIST IF EXISTS lock_wait_timeout; SET GLOBAL lock_wait_timeout = 31536000"
    else
        respaldar
        sql "SET PERSIST lock_wait_timeout = 120"
    fi
    ver "'lock_wait_timeout'"
    echo "Vale para las conexiones nuevas; los workers lo toman con: php artisan queue:restart"
}

paso_slow_log() {
    if [ "$ACCION" = --revertir ]; then
        sql "RESET PERSIST IF EXISTS slow_query_log; RESET PERSIST IF EXISTS long_query_time; RESET PERSIST IF EXISTS slow_query_log_file; SET GLOBAL slow_query_log = OFF; SET GLOBAL long_query_time = 10; SET GLOBAL slow_query_log_file = '$SLOW_ANTES'"
        rm -f "$ROTA"
        echo "El archivo $SLOW_LOG se conserva."
    else
        respaldar
        # La rotación va primero: el log nunca queda encendido sin tope.
        mkdir -p "$(dirname "$ROTA")"
        cat > "$ROTA" <<EOF
# #2113 — log de consultas lentas de MySQL (trae SQL con datos: no abrir permisos).
$SLOW_LOG {
    daily
    maxsize 200M
    rotate 7
    compress
    missingok
    notifempty
    create 640 mysql adm
    postrotate
        /usr/bin/mysql -e 'FLUSH SLOW LOGS'
    endscript
}
EOF
        chmod 644 "$ROTA"
        sistema /usr/sbin/logrotate -d "$ROTA"
        sql "SET PERSIST slow_query_log_file = '$SLOW_LOG'; SET PERSIST long_query_time = $SLOW_SEGUNDOS; SET PERSIST slow_query_log = ON"
        sql "SELECT SLEEP($SLOW_SEGUNDOS + 1) AS prueba_log_lento_2113"
        sistema ls -l "$SLOW_LOG"
        sistema grep -c prueba_log_lento_2113 "$SLOW_LOG"
    fi
    ver "'slow_query_log','slow_query_log_file','long_query_time'"
}

paso_archivo() {
    [ -f "$CNF" ] || morir "No existe $CNF."
    if [ "$ACCION" = --revertir ]; then
        local ultimo; ultimo=$(ls -1 "$CNF".bak-* 2>/dev/null | tail -1 || true)
        [ -n "$ultimo" ] || morir "No hay copia .bak de $CNF."
        cp -p "$ultimo" "$CNF"
        echo "Restaurado desde $ultimo"
        return
    fi
    if grep -q '^# #2113:' "$CNF"; then echo "Ya estaba comentado; no se cambia nada."; return; fi
    respaldar
    cp -p "$CNF" "$CNF.bak-$SELLO"
    sed -i -E 's/^[[:space:]]*(innodb_redo_log_capacity|innodb_lock_wait_timeout|lock_wait_timeout|innodb_stats_auto_recalc|histogram_generation_max_mem_size)[[:space:]]*=.*/#2113 sin efecto: &/' "$CNF"
    sed -i '1i # #2113: este archivo NO se lee (/etc/mysql/my.cnf apunta a mariadb.cnf, que solo incluye conf.d y\n# mariadb.conf.d). Ajustes vigentes: SELECT * FROM performance_schema.persisted_variables y conf.d/.' "$CNF"
    diff -u "$CNF.bak-$SELLO" "$CNF" || true
}

paso_bind() {
    if [ "$SIMULAR" != 1 ] && pgrep -f 'vendor/bin/phpunit|artisan test|npm-build\.sh' >/dev/null; then
        morir "Hay pruebas o una compilación corriendo: este paso reinicia MySQL. Repetir en un momento libre."
    fi
    if [ "$ACCION" = --revertir ]; then
        rm -f "$BIND_CNF"
        sistema systemctl restart mysql
        sistema sh -c "ss -ltn | grep -E ':(3306|33060)\b'"
        return
    fi
    [ -e "$BIND_CNF" ] && morir "Ya existe $BIND_CNF; no se sigue."
    respaldar

    # El reinicio borra performance_schema: primero se guarda quién ha entrado por red y se exige que no haya nadie.
    local fuera="WHERE HOST IS NOT NULL AND HOST NOT IN ('localhost','127.0.0.1','::1')"
    local evidencia="$RESPALDOS/mysql-conexiones-antes-bind-$SELLO.txt"
    ( umask 077; {
        sql "SELECT USER, HOST, CURRENT_CONNECTIONS, TOTAL_CONNECTIONS FROM performance_schema.accounts $fuera"
        sql "SELECT IP, HOST, COUNT_AUTHENTICATION_ERRORS, COUNT_HANDSHAKE_ERRORS, FIRST_SEEN, LAST_SEEN FROM performance_schema.host_cache"
        sql "SELECT user, host, account_locked FROM mysql.user WHERE host NOT IN ('localhost','127.0.0.1','::1')"
    } > "$evidencia" )
    echo "Conexiones por red desde el arranque: $evidencia"
    if [ "$SIMULAR" != 1 ]; then
        local remotas; remotas=$(mysql -N -e "SELECT COUNT(*) FROM performance_schema.accounts $fuera")
        if [ "$remotas" != 0 ] && [ "${CONFIRMO_SIN_REMOTOS:-0}" != 1 ]; then
            cat "$evidencia"
            morir "Hubo $remotas cuenta(s) conectadas desde otra máquina: no se corta nada. Revisarlas; si ya no se usan, repetir con CONFIRMO_SIN_REMOTOS=1."
        fi
    fi

    mkdir -p "$(dirname "$BIND_CNF")"
    printf '%s\n' '# #2113 — MySQL de dev solo escucha en el propio servidor. Revertir: borrar y reiniciar MySQL.' \
        '[mysqld]' 'bind-address = 127.0.0.1' 'mysqlx-bind-address = 127.0.0.1' > "$BIND_CNF"
    chmod 644 "$BIND_CNF"
    if ! sistema /usr/sbin/runuser -u mysql -- /usr/sbin/mysqld --validate-config; then
        rm -f "$BIND_CNF"
        morir "La configuración no valida: se quitó el archivo nuevo y MySQL no se tocó."
    fi
    if ! sistema systemctl restart mysql; then
        rm -f "$BIND_CNF"
        systemctl restart mysql
        morir "MySQL no arrancó con el cambio: se quitó y se reinició como estaba."
    fi
    sistema sh -c "ss -ltn | grep -E ':(3306|33060)\b'"
    if sistema /usr/sbin/runuser -u meganet -- php /var/www/megaisp/artisan migrate:status >/dev/null; then
        echo "La aplicación se conecta a la base."
        sistema /usr/sbin/runuser -u meganet -- php /var/www/megaisp/artisan queue:restart
    else
        echo "AVISO: la aplicación no se conecta. Revertir con: sudo bash $0 bind --revertir"
    fi
}

"paso_${PASO//-/_}"
