#!/usr/bin/env bash
# Prueba del agente con nftables DE VERDAD, sin root y sin tocar el firewall del servidor:
# corre dentro de un espacio de red propio (unshare -rn), con dos «máquinas» unidas por un
# cable virtual (veth): A es el servidor y B el atacante.
#
#   bash app/Modules/Addons/Seguridad/system/tests/agente-nft.sh
#
# Comprueba: la tabla y sus conjuntos, permanentes/temporales/IPv6, lo que se rechaza
# (reservadas, IP del servidor, confiables, rangos enormes), que el tráfico de una IP
# bloqueada se tira, que se cuenta el tráfico por IP y puerto, que un cambio de lista se aplica
# sin recrear la tabla y que el agente vuelve a crear la tabla si alguien la borra.
set -euo pipefail

AQUI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
AGENTE="$AQUI/../agente/agente.php"

if [[ "${1:-}" != "--dentro" ]]; then
    export PATH="/usr/sbin:/sbin:$PATH"
    exec unshare -rn bash "${BASH_SOURCE[0]}" --dentro
fi

FALLOS=0
bien() { printf '  ok   %s\n' "$*"; }
mal()  { printf '  MAL  %s\n' "$*"; FALLOS=$((FALLOS + 1)); }
# Se lee completo antes de buscar: con «nft … | grep -q» y pipefail, grep cerraba antes y la
# comprobación fallaba a veces aunque el dato estuviera.
conjunto() { nft list set inet megaisp_seguridad "$1"; }
espera() { if eval "$2"; then bien "$1"; else mal "$1"; fi; }

TMP="$(mktemp -d)"
B_PID=""
limpiar() { [[ -n "$B_PID" ]] && kill "$B_PID" 2>/dev/null; [[ -n "${ESCUCHA:-}" ]] && kill "$ESCUCHA" 2>/dev/null; rm -rf "$TMP"; }
trap limpiar EXIT

# --- red: A (este espacio) 192.0.2.1 ⇄ B (hijo) 198.51.100.9, punto a punto -----------------
ip link set lo up
unshare -n sleep 600 &
B_PID=$!
sleep 0.2
ip link add va type veth peer name vb
ip link set vb netns "$B_PID"
ip addr add 192.0.2.1 peer 198.51.100.9 dev va
ip link set va up
nsenter -t "$B_PID" -n ip link set lo up
nsenter -t "$B_PID" -n ip addr add 198.51.100.9 peer 192.0.2.1 dev vb
nsenter -t "$B_PID" -n ip link set vb up
nsenter -t "$B_PID" -n ip addr add 198.51.100.10/32 dev vb   # segunda IP del atacante, sin bloquear
ip route add 198.51.100.10/32 dev va

# Un «servicio» en A: UDP 5060 (como SIP).
python3 -c '
import socket
s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM); s.bind(("0.0.0.0", 5060))
while True: s.recvfrom(2048)
' &
ESCUCHA=$!
sleep 0.3

manda() {   # manda IP_ORIGEN N — N paquetes UDP de 100 bytes a 192.0.2.1:5060
    nsenter -t "$B_PID" -n python3 -c '
import socket, sys
s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM); s.bind((sys.argv[1], 0))
for _ in range(int(sys.argv[2])): s.sendto(b"x" * 100, ("192.0.2.1", 5060))
' "$1" "$2"
}
alcanza() { nsenter -t "$B_PID" -n ping -c1 -W1 -I "$1" 192.0.2.1 >/dev/null 2>&1; }

mkdir -p "$TMP/datos/pedido"
cat > "$TMP/agente.json" <<EOF
{"dir": "$TMP/datos", "usuario_web": "root", "intervalo": 1,
 "cada_puertos": 0, "cada_trafico": 0, "cada_fail2ban": 0, "cada_ssh": 0, "cada_red": 0,
 "fail2ban_client": null, "journalctl": null, "auth_log": "$TMP/no-existe.log"}
EOF

pedir() {   # pedir JSON — escribe deseado.json
    printf '%s' "$1" > "$TMP/datos/pedido/deseado.json.tmp"
    mv "$TMP/datos/pedido/deseado.json.tmp" "$TMP/datos/pedido/deseado.json"
}
AHORA=$(date +%s)
pedir "{\"version\":1,\"generado\":\"prueba\",\"bloqueos\":[
  {\"ip\":\"198.51.100.9\",\"hasta\":null},
  {\"ip\":\"203.0.113.0/24\",\"hasta\":$((AHORA + 3600))},
  {\"ip\":\"203.0.113.7\",\"hasta\":$((AHORA + 600))},
  {\"ip\":\"2001:db8:1::/48\",\"hasta\":null},
  {\"ip\":\"10.0.0.0/8\",\"hasta\":null},
  {\"ip\":\"127.0.0.1\",\"hasta\":null},
  {\"ip\":\"192.0.2.1\",\"hasta\":null},
  {\"ip\":\"100.64.5.5\",\"hasta\":null},
  {\"ip\":\"198.18.0.1\",\"hasta\":$((AHORA - 10))},
  {\"ip\":\"no-es-ip\",\"hasta\":null}],
  \"confiables\":[\"100.64.0.0/16\"], \"f2b_desbloquear\":[]}"

# Un solo proceso para toda la prueba (como el servicio): los pasos se ejecutan desde PHP.
cat > "$TMP/correr.php" <<'PHP'
<?php
require $argv[1];
$cfg = json_decode(file_get_contents($argv[2]), true);
$a = new AgenteSeguridad($cfg);
$a->correr(true);                       // 1ª vuelta: crea la tabla
foreach (array_slice($argv, 3) as $paso) {
    passthru($paso, $rc);
    $a->vuelta();
}
PHP

estado() { php -r '$e = json_decode(file_get_contents($argv[1]), true); echo json_encode(eval("return " . $argv[2] . ";"), JSON_UNESCAPED_SLASHES);' "$TMP/datos/estado/estado.json" "$1"; }

echo "1. Primera vuelta"
php "$TMP/correr.php" "$AGENTE" "$TMP/agente.json" 2> "$TMP/log1"
espera "la tabla existe" "nft list table inet megaisp_seguridad >/dev/null"
espera "estado dice nft ok" "[[ \$(estado '\$e[\"nft\"][\"ok\"]') == true ]]"
espera "2 permanentes (198.51.100.9 y 2001:db8:1::/48)" "[[ \$(estado '\$e[\"nft\"][\"permanentes\"]') == 2 ]]"
espera "1 temporal (203.0.113.7 queda dentro de 203.0.113.0/24)" "[[ \$(estado '\$e[\"nft\"][\"temporales\"]') == 1 ]]"
espera "el vencido no se aplica" "! grep -q 198.18.0.1 <<< \"\$(conjunto temporal4)\""
espera "temporal con tiempo de vida" "grep -q 'expires' <<< \"\$(conjunto temporal4)\""
espera "IPv6 en permanente6" "grep -q '2001:db8:1::/48' <<< \"\$(conjunto permanente6)\""
RECH="$(estado 'array_column($e["nft"]["rechazadas"], "ip")')"
for ip in 10.0.0.0/8 127.0.0.1 192.0.2.1 100.64.5.5 no-es-ip; do
    espera "rechaza $ip" "[[ '$RECH' == *'\"$ip\"'* ]]"
done
espera "puerto 5060/udp visto como expuesto" "grep -q 5060 <<< \"\$(conjunto puertos_udp)\""
espera "red_local trae la IP del servidor" "[[ \$(estado 'in_array(\"192.0.2.1\", array_column(\$e[\"red_local\"], \"red\"))') == true ]]"

echo "2. Tráfico y bloqueo real"
php "$TMP/correr.php" "$AGENTE" "$TMP/agente.json" \
    "$(declare -f manda); B_PID=$B_PID; manda 198.51.100.9 7; manda 198.51.100.10 5" \
    "true" 2> "$TMP/log2"
espera "ping desde la IP bloqueada no llega" "! alcanza 198.51.100.9"
espera "ping desde la otra IP sí llega" "alcanza 198.51.100.10"
TRAF="$(php -r 'foreach (json_decode(file_get_contents($argv[1]), true)["elementos"] as $e) echo implode(" ", $e), "\n";' "$TMP/datos/estado/trafico.json")"
espera "cuenta 7 paquetes de la bloqueada a udp/5060" "grep -q '^198.51.100.9 udp 5060 7 ' <<< \"\$TRAF\""
espera "cuenta 5 paquetes de la otra a udp/5060" "grep -q '^198.51.100.10 udp 5060 5 ' <<< \"\$TRAF\""
espera "contador de tirados por permanente > 0" "[[ \$(estado '\$e[\"nft\"][\"bloqueado\"][\"permanente\"][\"paquetes\"]') -gt 0 ]]"

echo "3. Cambios de lista sin recrear la tabla, y la tabla borrada se recrea"
cat > "$TMP/correr2.php" <<'PHP'
<?php
require $argv[1];
$a = new AgenteSeguridad(json_decode(file_get_contents($argv[2]), true));
$a->correr(true);
$creada = json_decode(file_get_contents($argv[3]), true)['nft']['tabla_creada'];
passthru($argv[4]);                     // manda tráfico y cambia la lista
sleep(1);
$a->vuelta();
$e = json_decode(file_get_contents($argv[3]), true);
echo $e['nft']['tabla_creada'] === $creada ? "MISMA_TABLA\n" : "TABLA_NUEVA\n";
passthru('nft delete table inet megaisp_seguridad');
sleep(1);
$a->vuelta();
$e = json_decode(file_get_contents($argv[3]), true);
echo $e['nft']['tabla_creada'] > $creada ? "RECREADA\n" : "NO_RECREADA\n";
PHP
SAL="$(php "$TMP/correr2.php" "$AGENTE" "$TMP/agente.json" "$TMP/datos/estado/estado.json" \
    "$(declare -f manda pedir); B_PID=$B_PID; TMP=$TMP; manda 198.51.100.10 3; pedir '{\"version\":1,\"bloqueos\":[{\"ip\":\"198.51.100.10\",\"hasta\":null}],\"confiables\":[]}'" 2> "$TMP/log3")"
espera "cambio de lista aplicado sin recrear la tabla" "grep -q MISMA_TABLA <<< \"\$SAL\""
espera "ahora la .10 no llega y la .9 sí" "! alcanza 198.51.100.10 && alcanza 198.51.100.9"
espera "tabla borrada a mano → el agente la recrea" "grep -q RECREADA <<< \"\$SAL\" && nft list table inet megaisp_seguridad >/dev/null"

echo "4. deseado.json que es un enlace se ignora"
ln -sf /etc/passwd "$TMP/datos/pedido/deseado.json"
php "$TMP/correr.php" "$AGENTE" "$TMP/agente.json" 2> "$TMP/log4"
espera "error de deseado reportado" "[[ \$(estado '\$e[\"deseado\"][\"error\"] !== null') == true ]]"
espera "no se filtra nada de /etc/passwd al estado" "! grep -q 'root:' '$TMP/datos/estado/estado.json'"

echo
if [[ "$FALLOS" -eq 0 ]]; then echo "TODO BIEN"; else echo "FALLARON $FALLOS"; for f in "$TMP"/log*; do echo "--- $f"; cat "$f"; done; exit 1; fi
