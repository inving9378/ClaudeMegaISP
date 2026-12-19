#!/usr/bin/env bash
# Prueba de provision/instalar.sh y provision/desinstalar.sh sin root: todo va a una carpeta
# temporal (SEG_RAIZ) y systemctl, nft, apt-get, chown, setfacl y runuser son de mentira (anotan
# lo que se les pidió).
#
#   bash app/Modules/Addons/Seguridad/system/tests/instalar.sh
set -uo pipefail

AQUI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MODULO="$(cd "$AQUI/../.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

FALLOS=0
bien() { printf '  ok   %s\n' "$*"; }
mal()  { printf '  MAL  %s\n' "$*"; FALLOS=$((FALLOS + 1)); }
espera() { if eval "$2"; then bien "$1"; else mal "$1"; fi; }

RAIZ="$TMP/raiz"
FAKE="$TMP/fake"
mkdir -p "$RAIZ/var/log/apache2" "$RAIZ/var/log/nginx" "$FAKE/bin" "$TMP/megaisp"
touch "$RAIZ/var/log/apache2/access.log"
printf '%s\n' "$RAIZ/var/log/apache2" > "$FAKE/no-lee"
printf '<?php echo "recolectado: 0 eventos\\n";\n' > "$TMP/megaisp/artisan"

cat > "$FAKE/bin/systemctl" <<EOF
#!/usr/bin/env bash
F="$FAKE"; R="$RAIZ"
EOF
cat >> "$FAKE/bin/systemctl" <<'EOF'
echo "systemctl $*" >> "$F/log"
case "$1" in
    is-active) shift; [[ "$1" == --quiet ]] && shift; grep -qxF "$1" "$F/activos" 2>/dev/null ;;
    restart|start)
        grep -qxF "$2" "$F/activos" 2>/dev/null || echo "$2" >> "$F/activos"
        if [[ "$2" == megaisp-seguridad.service && -z "${FAKE_NO_ARRANCA:-}" ]]; then
            touch "$F/tabla"
            mkdir -p "$R/var/lib/megaisp-seguridad/estado"
            printf '{"latido":%s,"nft":{"ok":true,"error":null}}' "$(date +%s)" > "$R/var/lib/megaisp-seguridad/estado/estado.json"
        fi ;;
    disable) for u in "${@:3}"; do sed -i "\|^$u\$|d" "$F/activos" 2>/dev/null; done ;;
    stop) sed -i "\|^$2\$|d" "$F/activos" 2>/dev/null ;;
    status) echo "● $2 - (de mentira) failed" ;;
esac
exit $?
EOF
cat > "$FAKE/bin/nft" <<EOF
#!/usr/bin/env bash
echo "nft \$*" >> "$FAKE/log"
case "\$1 \$2" in
    "--version ") echo "nftables v1.0.6 (de mentira)" ;;
    "list table") [[ -f "$FAKE/tabla" ]] ;;
    "delete table") rm -f "$FAKE/tabla" ;;
esac
EOF
cat > "$FAKE/bin/setfacl" <<EOF
#!/usr/bin/env bash
echo "setfacl \$*" >> "$FAKE/log"
[[ "\$1" == -m ]] && echo "\${@: -1}" >> "$FAKE/acl-hecha"
exit 0
EOF
cat > "$FAKE/bin/runuser" <<EOF
#!/usr/bin/env bash
# runuser -u USUARIO -- CMD...   (test -r RUTA -a -x RUTA: la ruta es \$3)
shift 3
if [[ "\$1" == test ]] && grep -qxF "\$3" "$FAKE/no-lee" && ! grep -qxF "\$3" "$FAKE/acl-hecha" 2>/dev/null; then exit 1; fi
exec "\$@"
EOF
for p in chown apt-get; do printf '#!/usr/bin/env bash\necho "%s $*" >> "%s/log"\n' "$p" "$FAKE" > "$FAKE/bin/$p"; done
chmod +x "$FAKE/bin/"*

export PATH="$FAKE/bin:/usr/sbin:$PATH" SEG_RAIZ="$RAIZ" SEG_PRUEBA=1 MEGAISP_ROOT="$TMP/megaisp" MEGAISP_USER="$(id -un)"
GRUPO="$(id -gn)"
instalar() { bash "$MODULO/system/provision/instalar.sh" > "$TMP/salida" 2>&1; }
DATOS="$RAIZ/var/lib/megaisp-seguridad"
UNI="$RAIZ/etc/systemd/system"

echo "1. Primera instalación"
: > "$FAKE/log"
instalar; rc=$?
espera "termina bien" "[[ $rc == 0 ]]"
espera "dice «Nada pendiente»" "grep -q 'Nada pendiente' '$TMP/salida'"
espera "agente copiado igual al del módulo" "cmp -s '$MODULO/system/agente/agente.php' '$RAIZ/usr/local/lib/megaisp-seguridad/agente.php'"
espera "agente.json con el usuario web" "grep -q '\"usuario_web\": \"$MEGAISP_USER\"' '$RAIZ/etc/megaisp-seguridad/agente.json'"
espera "pedido/ 770 del grupo web" "[[ \$(stat -c %a '$DATOS/pedido') == 770 ]] && grep -q 'chown root:$GRUPO $DATOS/pedido' '$FAKE/log'"
espera "interno/ 700" "[[ \$(stat -c %a '$DATOS/interno') == 700 ]]"
espera "estado/ 755" "[[ \$(stat -c %a '$DATOS/estado') == 755 ]]"
espera "servicio del agente sin MegaISP en la ruta" "grep -q 'ExecStart=.* /usr/local/lib/megaisp-seguridad/agente.php' '$UNI/megaisp-seguridad.service' && ! grep -q '$TMP/megaisp' '$UNI/megaisp-seguridad.service'"
espera "recolector como el usuario web" "grep -q 'User=$MEGAISP_USER' '$UNI/megaisp-seguridad-recolector.service' && grep -q 'artisan seguridad:recolectar' '$UNI/megaisp-seguridad-recolector.service'"
espera "temporizador cada minuto" "grep -q 'OnCalendar=minutely' '$UNI/megaisp-seguridad-recolector.timer'"
espera "daemon-reload, enable y restart" "grep -q 'systemctl daemon-reload' '$FAKE/log' && grep -q 'systemctl enable megaisp-seguridad.service megaisp-seguridad-recolector.timer' '$FAKE/log' && grep -q 'systemctl restart megaisp-seguridad.service' '$FAKE/log'"
espera "no habilita nftables.service" "! grep -q 'nftables.service' '$FAKE/log'"
espera "permiso de lectura en apache2 (no lo podía leer)" "grep -q 'setfacl -m u:$MEGAISP_USER:rx $RAIZ/var/log/apache2' '$FAKE/log' && grep -qxF '$RAIZ/var/log/apache2' '$RAIZ/etc/megaisp-seguridad/acl-logs.txt'"
espera "nginx sin tocar (ya lo podía leer)" "! grep -q 'setfacl.*nginx' '$FAKE/log'"
espera "corre el recolector una vez" "grep -q 'recolectado' '$TMP/salida'"

echo "2. Segunda vez: nada cambia"
: > "$FAKE/log"
instalar; rc=$?
espera "termina bien" "[[ $rc == 0 ]]"
espera "sin daemon-reload ni restart" "! grep -q 'daemon-reload\|restart' '$FAKE/log'"
espera "dice que el agente ya es la versión actual" "grep -q 'ya es la versión actual' '$TMP/salida'"

echo "3. Versión nueva del agente: se reinicia"
echo "// vieja" >> "$RAIZ/usr/local/lib/megaisp-seguridad/agente.php"
: > "$FAKE/log"
instalar; rc=$?
espera "termina bien y reinicia" "[[ $rc == 0 ]] && grep -q 'systemctl restart megaisp-seguridad.service' '$FAKE/log'"

echo "4. El agente no arranca: lo dice y sale con error"
rm -f "$DATOS/estado/estado.json"
sed -i '/megaisp-seguridad.service/d' "$FAKE/activos"
FAKE_NO_ARRANCA=1 instalar; rc=$?
espera "sale con error" "[[ $rc != 0 ]]"
espera "dice qué quedó pendiente" "grep -q 'Quedó pendiente' '$TMP/salida' && grep -q 'no arrancó' '$TMP/salida'"
espera "no dice «Nada pendiente»" "! grep -q 'Nada pendiente' '$TMP/salida'"

echo "5. Sin MEGAISP_ROOT válido no hace nada"
MEGAISP_ROOT="$TMP/no-existe" bash "$MODULO/system/provision/instalar.sh" > "$TMP/salida" 2>&1; rc=$?
espera "falla" "[[ $rc != 0 ]] && grep -q 'MEGAISP_ROOT' '$TMP/salida'"

echo "6. Desinstalar"
instalar >/dev/null
: > "$FAKE/log"
bash "$MODULO/system/provision/desinstalar.sh" > "$TMP/salida" 2>&1; rc=$?
espera "termina bien" "[[ $rc == 0 ]]"
espera "quita los tres servicios" "[[ ! -e '$UNI/megaisp-seguridad.service' && ! -e '$UNI/megaisp-seguridad-recolector.service' && ! -e '$UNI/megaisp-seguridad-recolector.timer' ]]"
espera "borra la tabla de nftables" "grep -q 'nft delete table inet megaisp_seguridad' '$FAKE/log'"
espera "quita el permiso de lectura que puso" "grep -q 'setfacl -x u:$MEGAISP_USER $RAIZ/var/log/apache2' '$FAKE/log'"
espera "borra sus carpetas" "[[ ! -e '$DATOS' && ! -e '$RAIZ/etc/megaisp-seguridad' && ! -e '$RAIZ/usr/local/lib/megaisp-seguridad' ]]"
espera "no toca fail2ban" "! grep -q 'fail2ban' '$FAKE/log'"
bash "$MODULO/system/provision/desinstalar.sh" > "$TMP/salida" 2>&1; rc=$?
espera "repetirlo no falla y dice que no hay nada" "[[ $rc == 0 ]] && grep -q 'Nada que quitar' '$TMP/salida'"

echo
if [[ "$FALLOS" -eq 0 ]]; then echo "TODO BIEN"; else echo "FALLARON $FALLOS"; echo "--- última salida"; cat "$TMP/salida"; exit 1; fi
