// #2177 — colocación de las entradas de una caja: en qué columna y en qué orden va cada una (puro, sin Vue ni DOM).
// El número de la entrada (`current_input`) no cambia nunca: aquí solo se mueve su lugar.
import { enOrden, ladoDeCable } from "./fusionesCaja.js";

export const OTRO_LADO = { izq: "der", der: "izq" };

/** Las entradas de cada columna, de arriba abajo: { izq: [route_id], der: [route_id] }. */
export const columnas = (routes) => {
    const salida = { izq: [], der: [] };
    for (const r of [...(routes ?? [])].sort(enOrden)) salida[ladoDeCable(r)].push(r.route_id);
    return salida;
};

/** Pone la entrada en `lado` y en la posición `indice` (sin él, al final). Devuelve null si no cambia nada. */
export const mover = (cols, routeId, lado, indice = null) => {
    const nuevas = { izq: cols.izq.filter((x) => x !== routeId), der: cols.der.filter((x) => x !== routeId) };
    const destino = nuevas[lado];
    destino.splice(indice === null ? destino.length : Math.max(0, Math.min(indice, destino.length)), 0, routeId);
    return JSON.stringify(nuevas) === JSON.stringify(cols) ? null : nuevas;
};

/** Sube (-1) o baja (+1) un lugar dentro de su columna; null si ya está en la orilla. */
export const paso = (cols, routeId, delta) => {
    const lado = cols.izq.includes(routeId) ? "izq" : "der";
    const i = cols[lado].indexOf(routeId);
    return i < 0 ? null : mover(cols, routeId, lado, i + delta);
};

/** Número para un cable nuevo: el primer hueco de la caja y, si está llena, el que sigue. */
export const siguienteEntrada = (routes, inputs = 0) => {
    const usados = new Set((routes ?? []).map((r) => Number(r.current_input)));
    for (let n = 1; n <= inputs; n++) if (!usados.has(n)) return n;
    return Math.max(Number(inputs) || 0, 0, ...usados) + 1;
};
