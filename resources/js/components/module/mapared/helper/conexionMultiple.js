// #2367 — «Conectar varios hilos» de Banderas: modelo puro (sin Vue ni DOM) del plan de fusión por buffer completo
// o por rango con desfase, dentro de UN buffer. Solo arma pares; guardar sigue siendo del servicio de fusión existente.
import { indiceCables } from "./fusionesCaja.js";

export const MODOS_VARIOS = [
    { label: "Buffer completo", value: "completo" },
    { label: "Hilos por rango", value: "rango" },
];

const entero = (v) => (v === "" || v === null || v === undefined || !Number.isInteger(Number(v)) ? null : Number(v));

/**
 * `p` = { origen, destino (route_id), buffer (número de buffer del origen), modo, desde, hasta, destinoDesde }.
 * `libre(fibra)` dice si un hilo se puede usar. Devuelve { pares: [{a, b, n, m}], omitidos: [{n, m, motivo}],
 * error|null, faltan, mensaje }. `n` = hilo de origen, `m` = hilo de destino.
 */
export const planRango = (routes, p, libre) => {
    const vacio = { pares: [], omitidos: [], error: null, faltan: 0 };
    const indice = indiceCables(routes);
    const A = indice.cables.find((c) => c.route_id === p.origen);
    const B = indice.cables.find((c) => c.route_id === p.destino);
    if (!A || !B) return { ...vacio, error: "Elige el cable de origen y el de destino." };
    if (A.route_id === B.route_id) return { ...vacio, error: "Elige dos cables distintos." };
    const ba = A.buffers.find((b) => b.numero === Number(p.buffer));
    if (!ba) return { ...vacio, error: "Elige el buffer." };
    const bb = B.buffers.find((b) => b.numero === ba.numero);
    if (!bb) return { ...vacio, error: `El cable de destino no tiene el buffer ${ba.numero}.` };

    const total = ba.fibras.length;
    let desde = 1,
        hasta = total,
        inicio = 1;
    if (p.modo === "rango") {
        desde = entero(p.desde);
        hasta = entero(p.hasta);
        inicio = entero(p.destinoDesde);
        if (desde === null || hasta === null || inicio === null) return { ...vacio, error: "Escribe el hilo inicial y final del origen y dónde empieza el destino." };
        if (desde < 1 || hasta > total) return { ...vacio, error: `El origen tiene hilos del 1 al ${total}.` };
        if (hasta < desde) return { ...vacio, error: "El hilo final no puede ser menor que el inicial." };
        if (inicio < 1) return { ...vacio, error: "El destino empieza en el hilo 1 o después." };
    }
    const cuantos = hasta - desde + 1;
    const ultimo = inicio + cuantos - 1;
    if (ultimo > bb.fibras.length) {
        const falta = ultimo - bb.fibras.length;
        return { ...vacio, faltan: falta, error: `No cabe en el destino: pasa del hilo ${bb.fibras.length} (faltan ${falta} hilo${falta === 1 ? "" : "s"}).` };
    }
    const pares = [];
    const omitidos = [];
    for (let n = desde; n <= hasta; n++) {
        const m = inicio + (n - desde);
        const a = ba.fibras.find((f) => Number(f?.number) === n);
        const b = bb.fibras.find((f) => Number(f?.number) === m);
        if (!a || !b) omitidos.push({ n, m, motivo: "no existe" });
        else if (!libre(a) || !libre(b)) omitidos.push({ n, m, motivo: "ya está fusionado" });
        else pares.push({ a, b, n, m });
    }
    if (!pares.length) return { ...vacio, omitidos, error: "Todos esos hilos ya están fusionados." };
    return { ...vacio, pares, omitidos, desfase: inicio - desde, origenBuffer: ba.nombre, destinoBuffer: bb.nombre };
};

/** Texto del botón principal. */
export const textoBoton = (plan) => (plan.error ? "Revisa el rango" : `Conectar ${plan.pares.length} hilo${plan.pares.length === 1 ? "" : "s"}`);
