// #1400 (M-S4) — utilidades puras de la vista frente/atrás (sin imports: se prueba con Node).

/** Vista trasera: el lienzo se ve en espejo, así que la x de una caja se refleja dentro del cuarto. */
export const xEspejo = (x, ancho, anchoCuarto) => Math.max(0, anchoCuarto - x - ancho);

/** Punto reflejado (para dibujar sobre los racks en espejo). */
export const puntoEspejo = (p, anchoCuarto) => ({ x: anchoCuarto - p.x, y: p.y });
