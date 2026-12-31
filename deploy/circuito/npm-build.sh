#!/usr/bin/env bash
# Semáforo de builds del Circuito (#334 Fase 1). Limita a MAX `npm run dev` simultáneos
# (el box es de 4 cores → varios webpack a la vez lo ahogan). Cada ejecutor del paralelo
# compila LLAMANDO A ESTE SCRIPT (no `npm run dev` directo). Adquiere 1 de MAX ranuras por
# flock; si todas están tomadas, espera. Corre en el cwd del ejecutor (su worktree).
set -uo pipefail
RUNTIME="/home/meganet/circuito"
mkdir -p "$RUNTIME"

# #873: fuente única de verdad = config('circuito.max_builds') (vía `circuito:flags`, ya
# usado por vuelta.sh para pausado/modo — lectura barata). Antes este script leía la env
# CIRCUITO_MAX_BUILDS directo y config/circuito.php:136 quedaba como control fantasma (nadie
# lo leía). Si `artisan` falla (worktree roto, DB caída) cae a env/default — nunca bloquea el build.
MAX="$(php artisan circuito:flags 2>/dev/null | sed -n 's/^max_builds=//p')"
MAX="${MAX:-${CIRCUITO_MAX_BUILDS:-1}}"

# Espera hasta adquirir una ranura (bloqueante con backoff).
FD=""
while [ -z "$FD" ]; do
  for i in $(seq 1 "$MAX"); do
    exec {cand}>"$RUNTIME/build-$i.lock"
    if flock -n "$cand"; then FD="$cand"; break; fi
    eval "exec ${cand}>&-"   # cierra el fd si no se adquirió
  done
  [ -z "$FD" ] && sleep 2
done

# Con la ranura tomada, compila. El flock se libera al cerrar el fd (fin del script).
# #432 ADENDA A: modo configurable (dev por default; prod para el rebuild-on-merge de MergeRunner).
MODE="${CIRCUITO_BUILD_MODE:-dev}"

# #9990491: publicación atómica del bundle JS. Antes webpack escribía public/js/app.js (+
# chunks) y public/mix-manifest.json EN EL LUGAR → una carga de página a mitad de un `npm run
# prod` (dispara cada merge, ver MergeRunner::triggerRebuildAsync) podía recibir un app.js a
# medio escribir y romper el render ("no se puede pintar"). Ahora webpack compila el entry JS a
# un staging DENTRO de public/ (mismo filesystem → `mv` es atómico) vía MIX_JS_STAGE_DIR, leído
# por webpack.mix.js; sólo si el build terminó OK se hace el swap (+ se corrige el manifest para
# que apunte a la ruta final) en el mismo paso. Si el build falla, se borra el staging y el
# bundle vivo queda intacto — nadie sirve nunca un archivo a medio escribir.
# Alcance: sólo JS+manifest (lo que reportó el item); CSS/imágenes siguen su camino normal, no
# eran la causa del bug. El mismo patrón aplicaría al deploy de prod (RemoteDeployCommand
# npm_build) — queda anotado para un item aparte, no se toca aquí (decisión de Irving).
STAGE="build-staging-$$-$(date +%s%N)"
# #2059: caché persistente de webpack. Apagada por default hasta medir la ganancia (para encenderla:
# `MIX_CACHE=1 bash deploy/circuito/npm-build.sh`). Con caché el staging lleva nombre FIJO: la caché
# de la minificación se guarda por nombre de archivo de salida y con un nombre nuevo en cada build
# nunca acertaría. Un candado por checkout evita que dos builds compartan staging y caché.
export MIX_CACHE="${MIX_CACHE:-0}"
if [ "$MIX_CACHE" = "1" ]; then
  exec {CFD}>"$RUNTIME/cache-$(pwd -P | md5sum | cut -c1-8).lock"
  flock "$CFD"
  STAGE="build-staging-cache"
  rm -rf "public/$STAGE"
fi
export MIX_JS_STAGE_DIR="$STAGE"
# #3162: con el modo revisión activo (modo-revision.sh), compilaciones y pruebas van de una en una.
# Espera máximo 10 min y sigue igual. Va después del candado de caché para que quien tiene este
# turno no espere nada más.
TFD=""
if bash "$(dirname "$0")/modo-revision.sh" estado >/dev/null 2>&1 && exec {TFD}>>"$RUNTIME/pesado.lock"; then
  for _ in $(seq 1 300); do
    flock -n "$TFD" && break
    bash "$(dirname "$0")/modo-revision.sh" estado >/dev/null 2>&1 || break
    sleep 2
  done
fi
find public -maxdepth 1 -name 'build-staging-*' -mmin +60 -exec rm -rf {} + 2>/dev/null

# 2026-11-09 (Irving, lentitud de dev): el build corre con la prioridad MÍNIMA de CPU y de disco.
# Medido: webpack competía de tú a tú con PHP-FPM en un box de 4 núcleos con ~40% de CPU robada por
# el hipervisor → las pantallas (Mapas, Mapa de Red, Clientes) tardaban 1.4–2.4 s solo en generar el
# HTML. Con nice 19 / ionice idle, PHP le gana la CPU al build; el build solo tarda más.
nice -n 19 ionice -c 3 npm run "$MODE" "$@"
RC=$?

STAGE_DIR="public/$STAGE"
# #9990570: guard de completitud — exige el artefacto real (no solo el directorio) antes de
# aceptar el build como válido para publicar.
if [ "$RC" -eq 0 ] && [ -f "$STAGE_DIR/js/app.js" ]; then
  # El manifest ya se escribió (por webpack) con claves apuntando al staging; corregirlas a la
  # ruta final ANTES del swap, para que el instante en que public/js cambia, el manifest ya sea
  # consistente con él.
  [ -f public/mix-manifest.json ] && sed -i "s#/${STAGE}/js/#/js/#g" public/mix-manifest.json
  # #2215: lo mismo dentro del JS. Webpack resuelve los fragmentos asíncronos (los import() diferidos
  # de las dependencias, p. ej. canvg y dompurify de jsPDF) con la ruta del staging, que se borra al
  # terminar: sin esto esas cargas piden /build-staging-…/js/N.js y reciben 404.
  grep -lF "${STAGE}/js/" "$STAGE_DIR"/js/*.js "$STAGE_DIR"/js/modulos/*.js 2>/dev/null | xargs -r sed -i "s#${STAGE}/js/#js/#g"
  # #9990570: swap ARCHIVO POR ARCHIVO (no reemplazo del directorio completo). public/js/ también
  # contiene vendor estáticos trackeados en git y NO producidos por webpack (driver.min.js,
  # maps.js, qrcode.min.js — ver comentario de .gitignore), que master.blade.php y MegaFamilia
  # cargan en cada página. Verificado con un build real: el swap de directorio completo (`mv -T
  # public/js`) los borraba en cada rebuild (404 sitewide en el próximo request). Cada `mv` de
  # abajo sigue siendo atómico (mismo filesystem, rename() por archivo) — el punto que le importa
  # a una carga en curso es que CADA archivo individual nunca se sirva a medio escribir, no que el
  # directorio cambie en un solo syscall.
  mkdir -p public/js
  # Primero los archivos de cada módulo (llevan huella en el nombre: no pisan los que usa una página
  # abierta) y después app.js, que es el que los pide. Así un app.js nuevo nunca pide uno que aún no está.
  if [ -d "$STAGE_DIR/js/modulos" ]; then
    mkdir -p public/js/modulos
    find "$STAGE_DIR/js/modulos" -mindepth 1 -maxdepth 1 -exec mv -f -t public/js/modulos {} +
    rmdir "$STAGE_DIR/js/modulos"
  fi
  find "$STAGE_DIR/js" -mindepth 1 -maxdepth 1 -exec mv -f -t public/js {} +
elif [ "$RC" -eq 0 ]; then
  # RC=0 pero el artefacto no está — build incompleto (raro, pero es justo el caso que el guard
  # de completitud del item #9990570 pide cubrir). Tratar como fallo: no tocar public/js y
  # devolver un exit code distinto de 0 a quien llamó a este script.
  echo "[npm-build] build reportó éxito pero falta $STAGE_DIR/js/app.js — se trata como build fallido, bundle vivo intacto." >&2
  RC=1
else
  echo "[npm-build] build falló (rc=$RC) — bundle vivo intacto, no se toca public/js." >&2
fi
rm -rf "$STAGE_DIR" 2>/dev/null

eval "exec ${FD}>&-"
exit $RC
