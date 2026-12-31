#!/usr/bin/env bash
# #3328 — Disco dev, fase 2. SOLO LECTURA: no borra, mueve ni modifica nada.
# Lee la tabla de tamaños de la fase 1 (bitácora de #3289) y, por cada carpeta git,
# marca cambios sin guardar, commits fuera de main y uso por sesión/proceso.
# Uso: bash deploy/disco/propuesta-liberar.sh [bitacora.md]
set -u
BIT="${1:-docs/bitacora/2026-12-22-item-3289.md}"
PRINC=/var/www/megaisp
CANDADO="$PRINC/deploy/circuito/candado-worktree.sh"
LOCKS="$(bash "$CANDADO" estado 2>/dev/null || true)"
echo "| carpeta | MB | tipo | sin guardar | commits fuera de main | en uso | último cambio | candidato | motivo |"
echo "|---|---:|---|---|---|---|---|---|---|"
# Solo la tabla de la fase 1 (primera sección «## »): las secciones posteriores traen otras tablas.
awk '/^## /{n++} n<=1' "$BIT" | grep -E '^\| `/' | while IFS='|' read -r _ c mb _ _ _ tipo _; do
  dir=$(echo "$c" | tr -d ' `'); mb=$(echo "$mb" | tr -d ' '); tipo=$(echo "$tipo" | sed 's/^ *//;s/ *$//')
  [ -d "$dir" ] || { echo "| \`$dir\` | $mb | $tipo | ? | ? | ? | — | no | ya no existe |"; continue; }
  ult=$(date -r "$dir" +%F 2>/dev/null)
  uso=no
  echo "$LOCKS" | grep -qF "$dir" && uso=sesión
  [ "$(timeout 20 fuser -s "$dir" 2>/dev/null; echo $?)" = 0 ] && uso="proceso"
  case "$tipo" in
    "otro (sin git)")
      cand=no; mot="sin git; capturas/logs: revisar a mano (logs rotados sí son regenerables)"
      echo "$dir" | grep -q '/logs$' && { cand=parcial; mot="solo logs ya rotados (*.gz/*.1) tras revisar; nada activo"; }
      echo "| \`$dir\` | $mb | $tipo | — | — | $uso | $ult | $cand | $mot |"; continue;;
    "checkout principal") echo "| \`$dir\` | $mb | $tipo | — | — | $uso | $ult | no | checkout principal |"; continue;;
  esac
  if [ ! -e "$dir/.git" ]; then echo "| \`$dir\` | $mb | $tipo | ? | ? | $uso | $ult | no | sin .git |"; continue; fi
  sg=$(git -C "$dir" --no-optional-locks status --short 2>/dev/null | wc -l)
  if [ "$tipo" = "clon propio" ]; then
    fuera=$(git -C "$dir" --no-optional-locks log --format=%H HEAD 2>/dev/null | head -300 | while read h; do git -C "$PRINC" cat-file -e "$h^{commit}" 2>/dev/null || echo x; done | wc -l)
    fuera="$fuera (no están en $PRINC)"
  else
    fuera=$(git -C "$dir" --no-optional-locks log main..HEAD --oneline 2>/dev/null | wc -l)
  fi
  case "$tipo:$dir" in
    "clon propio:"*) cand=no; mot="clon: borrarlo puede perder historia";;
    "slot del circuito:"*) cand=no; mot="slot del circuito (solo cachés regenerables)";;
    *merge-runner*) cand=no; mot="usado por el merge-runner del circuito";;
    *)
      if [ "$uso" != no ]; then cand=no; mot="en uso ($uso)"
      elif [ "$sg" != 0 ]; then cand=no; mot="$sg archivo(s) sin guardar"
      elif [ "${fuera%% *}" != 0 ]; then cand=no; mot="commits fuera de main (rama aparte)"
      else cand=sí; mot="worktree mezclado en main y limpio; la rama se conserva"; fi;;
  esac
  echo "| \`$dir\` | $mb | $tipo | $([ "$sg" = 0 ] && echo no || echo "sí ($sg)") | $fuera | $uso | $ult | $cand | $mot |"
done
