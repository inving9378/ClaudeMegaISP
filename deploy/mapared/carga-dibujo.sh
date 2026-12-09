#!/bin/bash
# Carga del DIBUJO del Mapa de red (tablas mapared_* de dibujo) de una base origen a una base destino.
# Item #2467 (plan de subida #2457, §3.2 vía C sobre B). Estrategia de choque de ids: REEMPLAZAR las
# tablas del dibujo del destino (ids originales conservados, relaciones internas intactas), siempre
# con respaldo previo y dentro de transacción por grupo.
#
# Uso:  carga-dibujo.sh <subcomando> [opciones]     (variables: ORIGEN, DESTINO, MYSQL_CNF, DIR)
#   exportar            volcado de datos del dibujo del ORIGEN (--single-transaction) + mapa de usuarios
#   respaldar           respaldo de las tablas del dibujo del DESTINO (para la reversa)
#   choques             informa filas/ids que ya existen en el DESTINO (por tabla)
#   cargar              carga por grupo (transacción por grupo), resuelve created_by/updated_by por login_user
#   validar             conteos, relaciones y que clients/pagos no cambian
#   revertir            restaura el respaldo del DESTINO
#   linea-base          guarda conteos de clients/payments/users del DESTINO (correr ANTES de cargar)
#   checksum <archivo>  CHECKSUM TABLE de las tablas del dibujo del DESTINO
#
# Candados: el DESTINO debe terminar en _dryrun salvo CARGA_DIBUJO_PERMITE_REAL=1 (prod: solo Irving).
# NO entran: *_respaldo_*, ligado_registro, ligados_automaticos, enlaces_servicio, historial, nomenclatures.
set -euo pipefail

ORIGEN="${ORIGEN:-megaisp}"
DESTINO="${DESTINO:-megaisp_dryrun}"
DIR="${DIR:-/tmp/carga-dibujo}"
MYSQL_CNF="${MYSQL_CNF:?definir MYSQL_CNF (archivo de credenciales de mysql, modo 600)}"

M() { mysql --defaults-extra-file="$MYSQL_CNF" "$@"; }
D() { mysqldump --defaults-extra-file="$MYSQL_CNF" "$@"; }
hora() { date +%s.%N; }

if [[ "$DESTINO" != *_dryrun && "${CARGA_DIBUJO_PERMITE_REAL:-0}" != "1" ]]; then
  echo "ABORTA: el destino '$DESTINO' no termina en _dryrun (CARGA_DIBUJO_PERMITE_REAL=1 solo con bitácora previa)." >&2
  exit 2
fi
mkdir -p "$DIR"; chmod 700 "$DIR"

# Grupos (orden de carga). Cada grupo = una transacción.
G1="mapared_proyects mapared_layers mapared_layers_routes"
G2="mapared_devices mapared_devices_ports mapared_devices_ports_connections"
G3="mapared_fibers mapared_fibers_cut mapared_cables mapared_hilos mapared_puertos"
G4="mapared_caja_empalmes mapared_caja_hilos mapared_caja_salidas mapared_caja_entradas mapared_caja_empalme_extremos mapared_asignaciones_hilo mapared_asignaciones_hilo_historial mapared_site_info mapared_site_entradas mapared_site_entrada_cables mapared_rejillas"
TODAS="$G1 $G2 $G3 $G4"

cmd_exportar() {
  local t0; t0=$(hora)
  for g in G1 G2 G3 G4; do
    # shellcheck disable=SC2086
    D --single-transaction --no-create-info --complete-insert --skip-triggers --skip-add-locks \
      --skip-disable-keys --no-tablespaces --order-by-primary "$ORIGEN" ${!g} > "$DIR/$g.sql"
  done
  # mapa de usuarios del origen (id -> login_user); solo para resolver autoría, nunca se carga como dato
  M -N "$ORIGEN" -e "SELECT id, login_user FROM users" > "$DIR/usuarios-origen.tsv"
  printf 'exportar: %.1f s\n' "$(echo "$(hora) - $t0" | bc)"
  ls -l "$DIR"/*.sql | awk '{print $5, $9}'
}

cmd_respaldar() {
  local t0; t0=$(hora)
  # shellcheck disable=SC2086
  D --single-transaction --routines=false --no-tablespaces "$DESTINO" $TODAS | gzip > "$DIR/respaldo-destino.sql.gz"
  gzip -t "$DIR/respaldo-destino.sql.gz"
  printf 'respaldar: %.1f s\n' "$(echo "$(hora) - $t0" | bc)"
  ls -l "$DIR/respaldo-destino.sql.gz" | awk '{print $5, $9}'
}

cmd_choques() {
  for t in $TODAS; do
    local n; n=$(M -N "$DESTINO" -e "SELECT COUNT(*) FROM $t")
    echo "$t destino_filas=$n"
  done
}

cmd_checksum() {
  local out="${1:?archivo de salida}"
  # shellcheck disable=SC2086
  M -N "$DESTINO" -e "CHECKSUM TABLE $(echo $TODAS | sed 's/ /, /g')" | sort > "$out"
  for t in $TODAS; do echo "$t $(M -N "$DESTINO" -e "SELECT COUNT(*) FROM $t")"; done >> "$out"
}

# created_by/updated_by/usuario_id/marcada_por: reasigna por login_user; sin equivalente -> NULL.
reasignar_autoria() {
  local ins; ins=$(awk -F'\t' 'NF>=2 { gsub(/\\/,"\\\\",$2); gsub(/\047/,"\\\047",$2); printf "%s(%d,\047%s\047)", (n++?",":""), $1, $2 }' "$DIR/usuarios-origen.tsv")
  M "$DESTINO" <<SQL
DROP TEMPORARY TABLE IF EXISTS _usr_origen;
CREATE TEMPORARY TABLE _usr_origen (id BIGINT UNSIGNED PRIMARY KEY, login_user VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci);
INSERT INTO _usr_origen (id, login_user) VALUES $ins;
SELECT 'proyects.created_by_sin_equivalente' k, COUNT(*) FROM mapared_proyects p
  LEFT JOIN _usr_origen o ON o.id=p.created_by LEFT JOIN users u ON u.login_user=o.login_user
  WHERE p.created_by IS NOT NULL AND u.id IS NULL;
UPDATE mapared_proyects p LEFT JOIN _usr_origen o ON o.id=p.created_by LEFT JOIN users u ON u.login_user=o.login_user
  SET p.created_by = u.id WHERE p.created_by IS NOT NULL;
UPDATE mapared_proyects p LEFT JOIN _usr_origen o ON o.id=p.updated_by LEFT JOIN users u ON u.login_user=o.login_user
  SET p.updated_by = u.id WHERE p.updated_by IS NOT NULL;
UPDATE mapared_asignaciones_hilo_historial h LEFT JOIN _usr_origen o ON o.id=h.usuario_id LEFT JOIN users u ON u.login_user=o.login_user
  SET h.usuario_id = u.id WHERE h.usuario_id IS NOT NULL;
UPDATE mapared_asignaciones_hilo a LEFT JOIN _usr_origen o ON o.id=a.marcada_por LEFT JOIN users u ON u.login_user=o.login_user
  SET a.marcada_por = u.id WHERE a.marcada_por IS NOT NULL;
SQL
}

cmd_cargar() {
  local t0 g tg; t0=$(hora)
  for g in G1 G2 G3 G4; do
    tg=$(hora)
    {
      echo "SET autocommit=0; SET FOREIGN_KEY_CHECKS=0; SET UNIQUE_CHECKS=0;"
      for t in ${!g}; do echo "DELETE FROM $t;"; done
      cat "$DIR/$g.sql"
      # el dibujo del origen trae client_id de dev: el ligado de clientes se rehace con comandos (plan C)
      if [[ "$g" == "G2" ]]; then echo "UPDATE mapared_devices_ports SET client_id = NULL;"; fi
      echo "COMMIT;"
    } | M "$DESTINO"
    printf 'cargar %s: %.1f s\n' "$g" "$(echo "$(hora) - $tg" | bc)"
  done
    # autoría
  reasignar_autoria
  printf 'cargar TOTAL: %.1f s\n' "$(echo "$(hora) - $t0" | bc)"
}

cmd_linea_base() {
  M -N "$DESTINO" -e "SELECT 'clients', COUNT(*), COALESCE(SUM(id),0) FROM clients UNION ALL SELECT 'payments', COUNT(*), COALESCE(SUM(id),0) FROM payments UNION ALL SELECT 'users', COUNT(*), COALESCE(SUM(id),0) FROM users" > "$DIR/linea-base-clientes-pagos.txt"
  cat "$DIR/linea-base-clientes-pagos.txt"
}

cmd_validar() {
  local fallos=0
  [[ -f "$DIR/linea-base-clientes-pagos.txt" ]] || { echo "ERR falta la línea base: correr 'linea-base' ANTES de cargar"; return 1; }
  echo "== conteos origen vs destino =="
  for t in $TODAS; do
    local a b
    a=$(M -N "$ORIGEN" -e "SELECT COUNT(*) FROM $t"); b=$(M -N "$DESTINO" -e "SELECT COUNT(*) FROM $t")
    [[ "$a" == "$b" ]] && echo "OK  $t $a" || { echo "ERR $t origen=$a destino=$b"; fallos=1; }
  done
  echo "== relaciones (huérfanos; deben ser 0, o iguales al origen) =="
  rel() { # nombre, SQL de conteo de huérfanos
    local a b; a=$(M -N "$ORIGEN" -e "$2"); b=$(M -N "$DESTINO" -e "$2")
    [[ "$a" == "$b" ]] && echo "OK  $1 huerfanos origen=$a destino=$b" || { echo "ERR $1 origen=$a destino=$b"; fallos=1; }
  }
  rel "puertos->equipos" "SELECT COUNT(*) FROM mapared_devices_ports p LEFT JOIN mapared_devices d ON d.id=p.device_id WHERE d.id IS NULL"
  rel "conexiones(from puerto)->puertos" "SELECT COUNT(*) FROM mapared_devices_ports_connections c LEFT JOIN mapared_devices_ports p ON p.id=c.from_id WHERE c.from_type LIKE '%DevicePort' AND p.id IS NULL"
  rel "conexiones(to puerto)->puertos" "SELECT COUNT(*) FROM mapared_devices_ports_connections c LEFT JOIN mapared_devices_ports p ON p.id=c.to_id WHERE c.to_type LIKE '%DevicePort' AND p.id IS NULL"
  rel "conexiones(from fibra)->fibras" "SELECT COUNT(*) FROM mapared_devices_ports_connections c LEFT JOIN mapared_fibers f ON f.id=c.from_id WHERE c.from_type LIKE '%Fiber' AND f.id IS NULL"
  rel "conexiones(to fibra)->fibras" "SELECT COUNT(*) FROM mapared_devices_ports_connections c LEFT JOIN mapared_fibers f ON f.id=c.to_id WHERE c.to_type LIKE '%Fiber' AND f.id IS NULL"
  rel "equipos->capas" "SELECT COUNT(*) FROM mapared_devices d LEFT JOIN mapared_layers l ON l.id=d.layer_id WHERE d.layer_id IS NOT NULL AND l.id IS NULL"
  rel "capas->proyectos" "SELECT COUNT(*) FROM mapared_layers l LEFT JOIN mapared_proyects p ON p.id=l.project_id WHERE l.project_id IS NOT NULL AND p.id IS NULL"
  rel "rutas->capas" "SELECT COUNT(*) FROM mapared_layers_routes r LEFT JOIN mapared_layers l ON l.id=r.layer_id WHERE l.id IS NULL"
  rel "hilos->cables" "SELECT COUNT(*) FROM mapared_hilos h LEFT JOIN mapared_cables c ON c.id=h.cable_id WHERE c.id IS NULL"
  echo "== clients y pagos no cambian (contra el archivo de línea base) =="
  local ahora; ahora="$(M -N "$DESTINO" -e "SELECT 'clients', COUNT(*), COALESCE(SUM(id),0) FROM clients UNION ALL SELECT 'payments', COUNT(*), COALESCE(SUM(id),0) FROM payments UNION ALL SELECT 'users', COUNT(*), COALESCE(SUM(id),0) FROM users")"
  if [[ "$ahora" == "$(cat "$DIR/linea-base-clientes-pagos.txt")" ]]; then echo "OK  clients/payments/users idénticos a la línea base"; else echo "ERR clients/payments/users cambiaron"; echo "$ahora"; fallos=1; fi
  echo "== autoría =="
  M -N "$DESTINO" -e "SELECT 'proyects con created_by', SUM(created_by IS NOT NULL), 'sin', SUM(created_by IS NULL) FROM mapared_proyects"
  [[ $fallos -eq 0 ]] && echo "VALIDACION OK" || { echo "VALIDACION CON ERRORES"; return 1; }
}

cmd_revertir() {
  local t0; t0=$(hora)
  {
    echo "SET FOREIGN_KEY_CHECKS=0; SET UNIQUE_CHECKS=0;"
    zcat "$DIR/respaldo-destino.sql.gz"
  } | M "$DESTINO"
  printf 'revertir: %.1f s\n' "$(echo "$(hora) - $t0" | bc)"
}

sub="${1:-}"; shift || true
case "$sub" in
  exportar) cmd_exportar ;; respaldar) cmd_respaldar ;; choques) cmd_choques ;;
  cargar) cmd_cargar ;; validar) cmd_validar ;; revertir) cmd_revertir ;; checksum) cmd_checksum "$@" ;; linea-base) cmd_linea_base ;;
  *) sed -n '2,17p' "$0"; exit 1 ;;
esac
