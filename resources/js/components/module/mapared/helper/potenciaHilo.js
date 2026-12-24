// #3299 — potencia de llegada por hilo en la caja de empalme: textos y validación de la captura.
// #3337 — y el estimado en el otro extremo de una fusión (dato manual, solo informativo).
import { indiceCables, unionesDe } from "./fusionesCaja.js";

export const DBM_MIN = -40;
export const DBM_MAX = 20;
export const MENSAJE_RANGO = `La potencia debe estar entre ${DBM_MIN} y +${DBM_MAX} dBm, con máximo 2 decimales.`;

export const formatoDbm = (v) => `${Number(v) > 0 ? "+" : ""}${Number(v).toFixed(2)} dBm`;

/** «21/12» a partir de «2026-12-21 …», sin pasar por zonas horarias. */
export const fechaCorta = (t) => {
    const m = /^\d{4}-(\d{2})-(\d{2})/.exec(t ?? "");
    return m ? `${m[2]}/${m[1]}` : "";
};

export const textoLectura = (l) => (l ? `${formatoDbm(l.dbm)} · ${fechaCorta(l.medido_at)}` : "sin medir");

export const detallePotencia = (l) =>
    l ? [l.medido_por_nombre && `Midió ${l.medido_por_nombre}`, l.nota].filter(Boolean).join(" · ") : "";

const claveExtremo = (entradaId, fiberId) => `${entradaId}:${fiberId}`;

/** Pérdida declarada de una unión; null = sin dato (una pérdida `estimado` no es declarada). Sin corte no pierde. */
const perdidaDe = (u) => {
    if (u.paso) return 0;
    const v = u.data?.loss_insertion_db;
    return v === null || v === undefined || v === "" || u.data?.estimado === true || !Number.isFinite(Number(v)) ? null : Number(v);
};

/**
 * Qué se sabe de la potencia en cada extremo (entrada, hilo) de la caja: `propia` = lectura declarada ahí y
 * `estimado` = desde el extremo medido más cercano por fusiones, menos sus pérdidas (`dbm` null si falta alguna).
 * Una lectura sin entrada se toma como de la entrada de número más bajo que tenga ese hilo (`supuesta`).
 * Devuelve Map «entradaId:fiberId» → { propia, estimado }.
 */
export const potenciaPorExtremo = (routes, connections, lecturas) => {
    const indice = indiceCables(routes);
    const extremos = [...indice.hilos.entries()]; // en orden de columna
    const porEntrada = [...extremos].sort((a, b) => Number(a[1].cable.current_input) - Number(b[1].cable.current_input));
    const propias = new Map();
    for (const l of lecturas ?? []) {
        let clave = claveExtremo(l.entrada_id, l.fiber_id);
        const supuesta = !indice.hilos.has(clave);
        if (supuesta) clave = porEntrada.find(([, e]) => e.fibra.id === l.fiber_id)?.[0];
        if (!clave) continue;
        const antes = propias.get(clave);
        // La de entrada conocida manda sobre la supuesta; entre iguales, la más nueva.
        const gana = !antes || (antes.supuesta && !supuesta) || (antes.supuesta === supuesta && String(l.medido_at) > String(antes.medido_at));
        if (gana) propias.set(clave, { ...l, supuesta });
    }

    const vecinos = new Map();
    const unir = (de, a, perdida) => {
        if (!vecinos.has(de)) vecinos.set(de, new Map());
        const antes = vecinos.get(de).get(a);
        if (antes === undefined || antes === null) vecinos.get(de).set(a, perdida);
    };
    for (const u of unionesDe(indice, connections)) {
        const a = claveExtremo(u.a.cable.route_id, u.a.fibra.id);
        const b = claveExtremo(u.b.cable.route_id, u.b.fibra.id);
        unir(a, b, perdidaDe(u));
        unir(b, a, perdidaDe(u));
    }

    const nombre = (clave) => {
        const e = indice.hilos.get(clave);
        return `E${e.cable.current_input} · buffer ${e.buffer.nombre} · hilo ${e.fibra.number}`;
    };
    // Por niveles: el primer extremo medido que se alcanza es el más cercano; a igual distancia gana el que sí
    // tiene todas las pérdidas y, después, el medido más reciente.
    const estimar = (inicio) => {
        const visto = new Set([inicio]);
        let nivel = [{ clave: inicio, perdida: 0 }];
        while (nivel.length) {
            const siguiente = [];
            for (const n of nivel) {
                for (const [clave, p] of vecinos.get(n.clave) ?? []) {
                    if (visto.has(clave)) continue;
                    visto.add(clave);
                    siguiente.push({ clave, perdida: n.perdida === null || p === null ? null : n.perdida + p });
                }
            }
            const medidos = siguiente
                .filter((n) => propias.has(n.clave))
                .sort((x, y) => (x.perdida === null) - (y.perdida === null) || String(propias.get(y.clave).medido_at).localeCompare(String(propias.get(x.clave).medido_at)));
            if (medidos.length) {
                const { clave, perdida } = medidos[0];
                const origen = propias.get(clave);
                return {
                    origen,
                    extremo: nombre(clave),
                    perdida: perdida === null ? null : Math.round(perdida * 100) / 100,
                    dbm: perdida === null ? null : Math.round((Number(origen.dbm) - perdida) * 100) / 100,
                };
            }
            nivel = siguiente;
        }
        return null;
    };

    const salida = new Map();
    for (const [clave] of extremos) {
        const propia = propias.get(clave) ?? null;
        const estimado = estimar(clave);
        if (propia || estimado) salida.set(clave, { propia, estimado });
    }
    return salida;
};

export const SIN_ESTIMAR = "sin estimar · falta dato de fusión";

const notaSupuesta = (l) => (l.supuesta ? "La lectura no registró la entrada: se toma la de número más bajo." : "");

export const tooltipEstimado = (e) =>
    [
        `Potencia estimada. Declarado en ${e.extremo}: ${formatoDbm(e.origen.dbm)} (${fechaLectura(e.origen.medido_at)}). Menos fusión: ${e.perdida.toFixed(2)} dB. Estimado en este extremo: ${formatoDbm(e.dbm)}. Dato manual de técnicos, solo informativo. Lo real es lo que recibe la ONT.`,
        notaSupuesta(e.origen),
    ].filter(Boolean).join(" ");

/** Tooltip de una lectura propia: quién midió y, si hay estimado, la diferencia contra él. */
export const tooltipPropia = (l, estimado) => {
    let diferencia = "";
    if (estimado && estimado.dbm !== null) {
        const d = Math.round((Number(l.dbm) - estimado.dbm) * 100) / 100;
        diferencia = `Diferencia contra el estimado (${formatoDbm(estimado.dbm)}): ${d > 0 ? "+" : ""}${d.toFixed(2)} dB`;
    }
    return [detallePotencia(l), diferencia, notaSupuesta(l), "Ver historial"].filter(Boolean).join(" · ");
};

/** Acepta coma decimal y signo. Devuelve { valor } o { error }. */
export const leerDbm = (texto) => {
    const t = String(texto ?? "").trim().replace(",", ".");
    if (!/^[+-]?\d+(\.\d{1,2})?$/.test(t)) return { error: MENSAJE_RANGO };
    const valor = Number(t);
    return valor >= DBM_MIN && valor <= DBM_MAX ? { valor } : { error: MENSAJE_RANGO };
};

/** Fecha local «AAAA-MM-DD». */
export const hoy = (d = new Date()) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;

/** Lo que se manda como `medido_at`: hoy lo sella el servidor; una fecha anterior va al mediodía. */
export const medidoAt = (fecha, actual = hoy()) => (fecha === actual ? null : `${fecha} 12:00:00`);

/** #3300 — «AAAA-MM-DD hh:mm:ss» a «dd/mm/aaaa hh:mm»; las 12:00:00 son de una fecha capturada sin hora. */
export const fechaLectura = (t) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}):(\d{2}))?/.exec(t ?? "");
    if (!m) return "";
    const [, a, mes, d, hora, seg] = m;
    return `${d}/${mes}/${a}${hora && !(hora === "12:00" && seg === "00") ? ` ${hora}` : ""}`;
};

/** Cambia el signo de lo escrito (el teclado decimal del celular no trae «-»). */
export const alternarSigno = (texto) => {
    const t = String(texto ?? "").trim();
    return t.startsWith("-") ? t.slice(1) : `-${t.replace(/^\+/, "")}`;
};

/** Captura del buffer: los hilos vacíos se omiten. Devuelve { hilos, errores: { fiber_id: mensaje } }. */
export const armarLote = (filas) => {
    const hilos = [];
    const errores = {};
    for (const f of filas ?? []) {
        if (String(f.texto ?? "").trim() === "") continue;
        const { valor, error } = leerDbm(f.texto);
        if (error) errores[f.fiber_id] = error;
        else hilos.push({ fiber_id: f.fiber_id, dbm: valor });
    }
    return { hilos, errores };
};
