#!/usr/bin/env bash
# Quita lo que puso install.sh de addon-seguridad: el servicio de protección, su tabla de nftables
# (los bloqueos del panel dejan de aplicarse) y el recolector. No toca fail2ban ni nftables.
set -euo pipefail
source "$MEGAISP_ROOT/deploy/system/lib.sh"

rm -rf "$MEGAISP_ROOT/storage/app/seguridad"
ms_info "Sin root: storage/app/seguridad quitado"

as_root env MEGAISP_USER="${MEGAISP_USER:-www-data}" \
    bash "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/provision/desinstalar.sh"
