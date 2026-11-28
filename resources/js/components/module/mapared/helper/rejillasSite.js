// #1398 (M-S2) — utilidades puras de las entradas (ductos) del site (sin imports: se prueba con Node).

/** Posición de la marca de una entrada sobre el borde del cuarto { ancho, alto }. */
export const marcaDeEntrada = (entrada, cuarto) => {
    const t = Math.max(0, Number(entrada.posicion) || 0);
    switch (entrada.lado) {
        case "derecha":
            return { x: cuarto.ancho, y: Math.min(t, cuarto.alto) };
        case "arriba":
            return { x: Math.min(t, cuarto.ancho), y: 0 };
        case "abajo":
            return { x: Math.min(t, cuarto.ancho), y: cuarto.alto };
        default:
            return { x: 0, y: Math.min(t, cuarto.alto) };
    }
};

/**
 * #1983 — punto de la pared donde está el tubo de una entrada (solo izquierda o derecha). Reutilizable: el cable
 * dibujado por pasillos (#1954) arrancará de aquí. `cuarto` = { ancho, alto } en px.
 */
export const puntoDeEntrada = (entrada, cuarto) => marcaDeEntrada({ ...entrada, lado: entrada?.lado === "derecha" ? "derecha" : "izquierda" }, cuarto);

/** Puntos de un trazo como atributo `points` de un SVG polyline. */
export const puntosSvg = (puntos) => (puntos ?? []).map((p) => `${p.x},${p.y}`).join(" ");

// #1989 — geometría del ducto dibujado en el lienzo (tubo pegado a la pared + una línea por cable).
export const DUCTO_TUBO_LARGO = 40;
export const DUCTO_LINEA_LARGO = 120;
export const DUCTO_SEPARACION = 10;

/** Colores de las líneas de cable (se repiten si el ducto lleva más). */
export const COLORES_CABLE = ["#1e88e5", "#43a047", "#fb8c00", "#8e24aa", "#00acc1", "#e53935"];

/**
 * Geometría de un ducto en coordenadas del lienzo. `entrada` = { lado, posicion, cables: [{ cable_id, nombre, ... }] },
 * `cuarto` = { ancho, alto }. `dentro` = +1 si el interior del cuarto queda a la derecha del ducto (pared izquierda),
 * -1 si queda a la izquierda (pared derecha). Reutiliza `puntoDeEntrada`; no recalcula la posición en la pared.
 */
export const geometriaDucto = (entrada, cuarto) => {
    const pared = puntoDeEntrada(entrada, cuarto);
    const dentro = pared.x <= 0 ? 1 : -1;
    const cables = entrada?.cables ?? [];
    const alto = Math.max(24, (cables.length + 1) * DUCTO_SEPARACION);
    const xFin = pared.x + dentro * DUCTO_TUBO_LARGO;
    const tubo = { x: Math.min(pared.x, xFin), y: pared.y - alto / 2, ancho: DUCTO_TUBO_LARGO, alto };
    const y0 = pared.y - alto / 2 + (alto - (cables.length - 1) * DUCTO_SEPARACION) / 2;
    const lineas = cables.map((c, i) => ({
        cable_id: c.cable_id,
        color: COLORES_CABLE[i % COLORES_CABLE.length],
        x1: xFin,
        y1: y0 + i * DUCTO_SEPARACION,
        x2: xFin + dentro * DUCTO_LINEA_LARGO,
        y2: y0 + i * DUCTO_SEPARACION,
    }));
    return { pared, dentro, lado: dentro === 1 ? "izquierda" : "derecha", tubo, lineas, ancla: { x: xFin, y: pared.y } };
};

/** Etiqueta «Ducto N · K cables». */
export const etiquetaDucto = (numero, k) => `Ducto ${numero} · ${k} ${k === 1 ? "cable" : "cables"}`;

/** Aviso cuando hay varios ductos y ninguno seleccionado (null si no aplica). */
export const avisoSinDucto = (totalDuctos, ductoSel) => (totalDuctos > 1 && ductoSel == null ? "Toca un ducto en el lienzo para elegirlo." : null);
