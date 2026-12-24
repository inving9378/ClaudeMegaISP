## 2026-12-09 10:38 — V1.124 publicada, circuito reanudado y lote 50 en el 80

- **V1.124-08.12.2026 publicada** por Irving con `publicar.sh`. Se verificó:
  - GitHub la muestra como la más reciente (Release 475434879, «Mapa de red»);
  - la etiqueta y la rama release apuntan a `b27eea0fe`;
  - la fila #228 está `publicada` (log 154 en verde).
  - Detalle del armado en `docs/bitacora/2026-12-08-release-v1124.md`.
- **Etiqueta juntada con main** con `-s ours` (`c9064f590`, sin cambios de contenido) y la bitácora de la versión
  integrada (`c49503d60`).
- **Circuito reanudado** con `circuito:reanudar`, que retiró el centinela del freno del 8-dic 21:09. Al cerrar esta
  entrada había 5 items en curso y 23 despachables.
- **Lote 50, mezclado:** 8 de 9 entraron, uno por uno, con sus pruebas en verde:
  - #2670 (`9433deb61`), #2671 (`092c43819`), #2726 (`ba49ae99f`) y #2751 (`c11e9764f`);
  - #2748 (`2c2e0576e`), #2664 (`77baeacc5`), #2684 (`0e9f72a14`) y #2667 (`9000aa7d4`).
- **#2717 no entró.** `MapaRedCajaFormularioJsTest` («site y cajas usan los mismos componentes») quedó en rojo y la
  mezcla se deshizo. Vuelve al pool con el motivo anexado al prompt; ya lo retomó una terminal.
- **Hallazgo #2762:** `colorPrincipal.test.mjs` falla en main por morados en
  `app/Modules/Addons/Seguridad/Services/Servicios.php`, que entró con el panel de Seguridad (`28792efbf`). Es de otro
  módulo: solo se registró.
- **Se queda fuera, a la espera del OK de Irving:** #2746 (Inventario · Proveedores, ficha completa).
  - Su migración crea el permiso `inventory_supplier_baja_catalogo` y lo reparte a los roles base.
  - También rellena el periodo de precios de `supplier_product_prices` e inserta filas en
    `supplier_product_price_records`.
- #2485 y #2493 ya tienen en main su contenido equivalente: no hay nada que mezclar.
- **80 compilado, lote 50 (10:14–10:37, rc 0):**
  - lleva lo de arriba más #2698, #2719, #2735 y #2744;
  - cachés limpias y `queue:restart`, sin `config:cache`;
  - respaldo del paquete en `/home/meganet/respaldos/80-lote50-20261209-1014`, reversa con su `revertir-lote50.sh`.
