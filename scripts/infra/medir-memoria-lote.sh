#!/bin/bash
# Una operación a la vez; espera si carga > 6 o memoria disponible < 4 GB. Tope duro de 4 GB por proceso.
cd "$(dirname "$0")/../.."; mkdir -p storage/app/item2106
for caso in "$@"; do
  read -r lim op arg <<<"$caso"
  esperas=0
  while awk '{exit !($1>6)}' /proc/loadavg || [ "$(awk '/MemAvailable/{print int($2/1048576)}' /proc/meminfo)" -lt 4 ]; do
    esperas=$((esperas+1)); [ $esperas -gt 90 ] && { echo "$op $arg: OMITIDA por carga ($(cut -d' ' -f1 /proc/loadavg))"; continue 2; }
    sleep 10
  done
  salida=$(nice -n 10 prlimit --rss=4294967296 --data=4294967296 timeout 150 php -d memory_limit=$lim scripts/infra/medir-memoria.php $op $arg 2>/dev/null); rc=$?
  line=$(grep -E "^$op " <<<"$salida" | tail -1)
  [ -n "$line" ] && echo "$line" || echo "$op $arg limite=$lim SIN RESULTADO rc=$rc (124 = más de 150 s) $(tail -c 200 <<<"$salida" | tr '\n' ' ')"
done | tee -a storage/app/item2106/mediciones.txt
