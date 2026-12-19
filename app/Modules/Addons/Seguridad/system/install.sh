#!/usr/bin/env bash
# Dependencias de sistema de addon-seguridad: el servicio de protección (agente root que aplica los
# bloqueos en nftables y lee SSH y fail2ban) y el recolector de logs que corre cada minuto.
# Todo el detalle en provision/instalar.sh. Idempotente.
# Se instala también en dev (decisión de Irving, 8-dic): ahí protege al servidor de dev.
set -euo pipefail
source "$MEGAISP_ROOT/deploy/system/lib.sh"

as_root env MEGAISP_ROOT="$MEGAISP_ROOT" MEGAISP_USER="${MEGAISP_USER:-www-data}" \
    bash "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/provision/instalar.sh"
