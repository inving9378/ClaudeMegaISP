#!/usr/bin/env bash
# #2086 — corre las tres mediciones seguidas: base, cache-fria y cache-caliente.
# Tarda varias compilaciones completas (más que una vuelta del circuito): correrlo desde un
# worktree propio, NUNCA el principal ni un slot wt-N (la compilación publica en su public/js).
# Uso (raíz del checkout):  nice -n 19 bash deploy/circuito/medicion/medir-cache.sh
set -euo pipefail
VUE="resources/js/components/module/dashboard/Dashboard.vue"
DIR="${MEDIR_DIR:-storage/logs/medicion-build}"
git diff --quiet -- "$VUE" || { echo "$VUE tiene cambios sin commitear: no se toca." >&2; exit 1; }
trap 'git checkout -q -- "$VUE"' EXIT

MIX_CACHE=0 bash deploy/circuito/medicion/medir-build.sh base
rm -rf .webpack-cache
MIX_CACHE=1 bash deploy/circuito/medicion/medir-build.sh cache-fria
# Una línea que sobrevive a la minificación, para que cambie el paquete de verdad.
sed -i '0,/^<script[^>]*>$/s//&\nwindow.__medicionBuild = 1;/' "$VUE"
git diff --quiet -- "$VUE" && { echo "No se pudo cambiar $VUE." >&2; exit 1; }
MIX_CACHE=1 bash deploy/circuito/medicion/medir-build.sh cache-caliente

echo '=== comparación ==='
for e in base cache-fria cache-caliente; do
  grep -E '^(etiqueta|rc|segundos|memoria_pico_total_mb|carga_pico|cache_mb)=' "$DIR/$e.resumen.txt" | tr '\n' ' '
  echo
done
