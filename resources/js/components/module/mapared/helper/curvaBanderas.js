// #2231 — geometría de las salidas de splitter en «Banderas» y topes del lienzo. Puro, sin DOM.

/** Cola que se ve entre la orilla del splitter y el rombo de su salida. */
export const COLA_SALIDA = 30;

export const trazo = ([p0, p1, p2, p3]) => `M${p0.join(" ")}C${p1.join(" ")} ${p2.join(" ")} ${p3.join(" ")}`;

/**
 * Salida de splitter: cola recta de la orilla del splitter al rombo y, del rombo, la curva al hilo del cable. El rombo
 * va pegado al splitter, así que se mueve siempre con él. `s` (splitter) y `h` (hilo) son {fuera, y, dir}: la orilla de
 * donde sale cada extremo y hacia dónde mira (1 = derecha). Devuelve el rombo y las dos mitades, de splitter a hilo.
 */
export const salidaDeSplitter = (s, h, cola = COLA_SALIDA) => {
    const rombo = [s.fuera + s.dir * cola, s.y];
    const alcance = s.dir === h.dir ? Math.min(40 + Math.abs(h.y - s.y) / 6, 120) : Math.max(Math.abs(h.fuera - rombo[0]) / 2, 30);
    return {
        rombo,
        cola: [[s.fuera, s.y], [s.fuera + (s.dir * cola) / 3, s.y], [rombo[0] - (s.dir * cola) / 3, s.y], rombo],
        hilo: [rombo, [rombo[0] + s.dir * alcance, s.y], [h.fuera + h.dir * alcance, h.y], [h.fuera, h.y]],
    };
};

/** Hasta dónde baja lo dibujado (líneas, rombos, rótulos y splitters) más el margen: el lienzo crece hasta ahí. */
export const fondoDibujo = (ys, margen = 0) => (ys.length ? Math.ceil(Math.max(...ys) + margen) : 0);

/**
 * Tope vertical del splitter dentro de la caja: no sube más allá del borde de arriba (`arriba` = cuánto le falta para
 * llegar) y no baja más de `abajo` (lo que ocupan las entradas o su propio alto, lo que sea mayor).
 */
export const topeVertical = (dy, arriba, abajo) => Math.round(Math.min(Math.max(dy, -Math.max(arriba, 0)), Math.max(abajo, 0)));
