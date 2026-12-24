// #2521 — centro de la vista «Banderas» de una caja de empalme: una sola etiqueta legible por hilo y nada encimado.
// Cálculo puro (sin DOM) para que se pruebe en node; LineasBanderas.vue mide y dibuja.
import { TIPOS } from "./fusionesCaja.js";

const conDato = (v) => v !== null && v !== undefined && v !== "" && !Number.isNaN(Number(v));

/**
 * Etiqueta corta junto al rombo: la pérdida en dB si hay medición; si no, el tipo («Fusión») y aparte la marca
 * «sin dato», que se pinta pequeña y gris dentro del mismo renglón. Con varios hilos agrupados, «Nh» delante.
 */
export const etiquetaEmpalme = (l) => {
    const uniones = l?.uniones ?? [];
    const perdidas = uniones.map((u) => u.data?.loss_insertion_db).filter(conDato).map(Number);
    const tipos = [...new Set(uniones.map((u) => TIPOS[u.data?.type]).filter(Boolean))];
    const min = Math.min(...perdidas);
    const max = Math.max(...perdidas);
    // #3064 — si alguna pérdida es estimada (data.estimado), se marca «~… est.» para no confundirla con una medición.
    const est = uniones.some((u) => u.data?.estimado === true && conDato(u.data?.loss_insertion_db));
    const principal = perdidas.length
        ? `${est ? "~" : ""}${min === max ? `${min} dB` : `${min}–${max} dB`}${est ? " est." : ""}`
        : tipos.length === 1 ? tipos[0] : tipos.length > 1 ? "Varios tipos" : "";
    return {
        texto: [uniones.length > 1 ? `${uniones.length}h` : null, principal || null].filter(Boolean).join(" · "),
        sinDato: !perdidas.length,
    };
};

/** Ancho aproximado en px de la etiqueta (11px de letra; «sin dato» a 9px). */
export const anchoEtiqueta = (e) => (e.texto.length * 6.2) + (e.sinDato ? 40 : 0) + 12;

const seEnciman = (a, b) => a.x0 < b.x1 && b.x0 < a.x1 && a.y0 < b.y1 && b.y0 < a.y1;

/**
 * Coloca las etiquetas en orden sin que ninguna pise a otra, a un rombo ni a una zona ocupada (tarjetas de
 * splitter). Cada etiqueta prueba a la derecha de su rombo y luego a la izquierda; si no cabe, no se pinta (queda en
 * el title del rombo). Devuelve, por etiqueta, `null` o el lado elegido (1 derecha, -1 izquierda).
 */
export const colocarEtiquetas = (etiquetas, ocupados = [], { alto = 15, hueco = 10 } = {}) => {
    const tomados = [...ocupados];
    return etiquetas.map((e) => {
        for (const lado of [1, -1]) {
            const x0 = lado > 0 ? e.x + hueco : e.x - hueco - e.ancho;
            const caja = { x0, x1: x0 + e.ancho, y0: e.y - alto / 2, y1: e.y + alto / 2 };
            if (!tomados.some((t) => seEnciman(caja, t))) {
                tomados.push(caja);
                return lado;
            }
        }
        return null;
    });
};

/** Caja que ocupa un rombo de `lado` px girado 45° (su diagonal), con centro en (x, y). */
export const cajaRombo = (x, y, lado = 11) => {
    const r = (lado * Math.SQRT2) / 2 + 1;
    return { x0: x - r, x1: x + r, y0: y - r, y1: y + r };
};
