# Contrato — Ducto dibujado en el lienzo (#1989, tramo A de #1988)

Lo consume el tramo B (#1992, cascada y arrastre) y el C (#1990, agregar/quitar). Todo genérico.

## Estado de selección (`SiteConfiguration.vue`)
- (Vive en `SiteRejillas.vue`, expuesto con `defineExpose` y `emit("seleccion", {ducto, cable, datos})`; `SiteConfiguration` lo recibe por ese evento.)
- `ductoSel` — `entrada_id` (number) del ducto seleccionado, o `null`.
- `cableSel` — `{ entrada_id, cable_id }` del cable seleccionado, o `null`. Seleccionar un cable fija también `ductoSel`.
- Tocar el tubo o su etiqueta: `ductoSel = id`, `cableSel = null`. Tocar el fondo: ambos `null`.
- Si hay más de un ducto y `ductoSel == null`: aviso `avisoSinDucto()` («Toca un ducto en el lienzo para elegirlo.»).

## Datos del cable para el título de la cascada
`{ nombre, tipo, usados, total }`: `nombre` = `cable.nombre`; `tipo` = `FO{hilos}` (FO12/FO48/FO96);
`usados` = `cable.conectados`; `total` = `cable.hilos` (de `GET /layers/{site}/entradas-cables`, ver `contrato-entradas-cables.md`).
Se expone con `cableSelDatos` (computed) en `SiteConfiguration.vue`.

## Geometría (`helper/rejillasSite.js` → `geometriaDucto(entrada, cuarto)`)
Coordenadas del lienzo (px del cuarto, vista frente; en vista trasera el SVG se refleja con `puntoEspejo`).
- `pared` = `puntoDeEntrada(entrada, cuarto)` (sin duplicar).
- `dentro` = `+1` (pared izquierda, el interior queda a la derecha) o `-1` (pared derecha, interior a la izquierda).
- `tubo` = `{ x, y, ancho: 40, alto }` pegado a la pared. `ancla` = `{ x, y }` extremo interior del tubo
  (de ahí sale la cascada y se abre hacia `dentro`).
- `lineas[]` = una por cable: `{ cable_id, color, x1, y1, x2, y2 }`; `x2 = x1 + dentro * 120`, una cada 10 px.
- Etiqueta: `etiquetaDucto(n, k)` → «Ducto N · K cables».

## Métodos de enganche (`SiteRejillas.vue`, expuestos)
- `abrirAgregarCable(ducto)` — lo implementa el tramo C (diálogo); aquí solo notifica.
- `quitarCable(cable)` — `cable = { entrada_id, cable_id, nombre }`.
- `quitarEntrada(ducto)` — `ducto = entrada` (objeto de `entradas`).
El tramo A los deja llamables desde la barra (botones «Agregar cable», «Quitar cable», «Quitar entrada»); si C ya
está en main, `git merge main` y conectar.
