// #2054 — regla ÚNICA del puerto: dónde va el número y dónde termina el hilo, para que el hilo, su punto de
// llegada y la lámpara nunca tapen el número. Sin imports ni DOM: se prueba con Node
// (tests/Unit/js/numeroPuerto.harness.mjs). Coordenadas en px de la celda, con (0,0) en su esquina superior izquierda.

/** Letra del número respecto al alto del puerto (pedido: 55 a 60 %). */
export const FRACCION_NUMERO = 0.58;
/** #3147: letra mínima (px) del número de puerto en la placa del rack; en un puerto chico gana sobre la fracción. */
export const LETRA_MINIMA = 12;
/** Alto de la «tinta» de un número respecto a su letra. */
export const ALTO_TINTA = 0.74;
/** Borde del puerto: el número no lo toca. */
export const BORDE = 2;
/** Lámpara de encendido: esquina superior derecha. Son 9 px a 2 px por dentro del borde del puerto (de 2 px). */
export const LAMPARA = { lado: 9, desdeDerecha: 13, desdeArriba: 4 };
/** Pestaña de llegada en el puerto grande; en uno chico se reduce en proporción. */
export const PESTANA = { ancho: 12, alto: 16, altoReferencia: 44 };
/** Radio del punto de llegada (trazo de 9 px con su contorno). */
export const RADIO_PUNTO = 4.5;

const abajo1 = (v) => Math.floor(v * 10) / 10;
const entre = (v, min, max) => Math.min(Math.max(v, min), Math.max(min, max));

/** Ancho del texto en «letras»: dígito en negritas 0.7, la diagonal 0.42, lo demás 0.72. */
export const anchoEnLetras = (texto) => [...String(texto ?? "")].reduce((t, c) => t + (/\d/.test(c) ? 0.7 : c === "/" ? 0.42 : 0.72), 0) || 0.7;

export const rectLampara = (ancho) => ({ x: ancho - LAMPARA.desdeDerecha, y: LAMPARA.desdeArriba, w: LAMPARA.lado, h: LAMPARA.lado });

export const seCruzan = (a, b) => a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;

/**
 * Tamaño y centro del número dentro de un puerto de `ancho` × `alto`. `zona` = letra de la zona PON que va al pie
 * (0 si no hay). `piso` = letra mínima: se respeta usando el margen del puerto, sin salirse de su ancho. Centrado; si chocaría con la lámpara se recorre abajo o a la izquierda (lo que deje la letra más
 * grande). La letra sale del alto y, con etiquetas largas, del ancho: nunca se recorta.
 * @returns {{fuente:number, cx:number, cy:number, dx:number, dy:number, caja:{x:number,y:number,w:number,h:number}}}
 */
export const numeroEnPuerto = ({ ancho, alto, texto, lampara = true, zona = 0, piso = 0 }) => {
    const letras = anchoEnLetras(texto);
    const area = { x1: BORDE + 1, x2: ancho - BORDE - 1, y1: BORDE, y2: alto - BORDE - zona * 0.8 };
    const tope = alto * FRACCION_NUMERO;
    const probar = (a) => {
        const minima = Math.min(piso, (ancho - BORDE) / letras, (alto - BORDE) / ALTO_TINTA);
        const fuente = abajo1(Math.max(1, minima, Math.min(tope, (a.x2 - a.x1) / letras, (a.y2 - a.y1) / ALTO_TINTA)));
        const w = fuente * letras;
        const h = fuente * ALTO_TINTA;
        // Centrado en el puerto, sin salirse de su área.
        const cx = entre(ancho / 2, a.x1 + w / 2, a.x2 - w / 2);
        const cy = entre((area.y1 + area.y2) / 2, a.y1 + h / 2, a.y2 - h / 2);
        return { fuente, cx, cy, caja: { x: cx - w / 2, y: cy - h / 2, w, h } };
    };
    let r = probar(area);
    const l = rectLampara(ancho);
    if (lampara && seCruzan(r.caja, l)) {
        const debajo = probar({ ...area, y1: l.y + l.h + 0.5 });
        const izquierda = probar({ ...area, x2: l.x - 0.5 });
        r = izquierda.fuente > debajo.fuente ? izquierda : debajo;
    }
    return { ...r, dx: r.cx - ancho / 2, dy: r.cy - alto / 2 };
};

/** Punto del BORDE de un puerto: "abajo" (por defecto), "arriba", "izq" o "der". Nunca el centro. */
export const puntoDeBorde = ({ x, y, medioAncho, medioAlto }, lado = "abajo") => {
    if (lado === "arriba") return { x, y: y - medioAlto };
    if (lado === "izq") return { x: x - medioAncho, y };
    if (lado === "der") return { x: x + medioAncho, y };
    return { x, y: y + medioAlto };
};

/** Lado del puerto por el que llega un hilo que viene de `desde`. */
export const ladoHacia = (puerto, desde) => {
    const dx = (desde.x - puerto.x) / (puerto.medioAncho || 1);
    const dy = (desde.y - puerto.y) / (puerto.medioAlto || 1);
    if (Math.abs(dy) >= Math.abs(dx)) return dy < 0 ? "arriba" : "abajo";
    return dx < 0 ? "izq" : "der";
};

/** Dónde termina un hilo que viene de `desde`: el centro del borde que le queda enfrente. */
export const bordeHacia = (puerto, desde) => puntoDeBorde(puerto, ladoHacia(puerto, desde));

/**
 * Pestaña bajo el borde inferior de un puerto. `hueco` = separación con la fila de abajo: la pestaña nunca baja
 * tanto como para tocar el número del puerto de abajo (que empieza, al menos, a 0.27 de su alto).
 * @returns {{ancho:number, alto:number}}
 */
export const medidaPestana = (altoPuerto, hueco = 2) => {
    const alto = abajo1(Math.min(PESTANA.alto, (altoPuerto * PESTANA.alto) / PESTANA.altoReferencia, hueco + altoPuerto * 0.27));
    return { ancho: abajo1((alto * PESTANA.ancho) / PESTANA.alto), alto };
};

/** Centro del punto de llegada: debajo del borde (x, y), nunca sobre el puerto. */
export const puntoDeLlegada = ({ x, y, alto }) => ({ x, y: y + Math.max(RADIO_PUNTO, alto - RADIO_PUNTO) });

/** Trazo cerrado de la pestaña que cuelga del borde (x, y). */
export const trazoPestana = ({ x, y, ancho, alto }) => {
    const [a, b, c] = [x - ancho / 2, x + ancho / 2, y + alto];
    return `M${a},${y} L${b},${y} L${b},${c} L${a},${c} Z`;
};
