// #3346: llegada desde la ficha (?nodo=cliente:<id>). El id es client_main_information.id (no el número de cliente).
import { puntoDe } from "./geometriaNodo.js";

/** Posición utilizable de un cliente; null si no tiene (incluye el 0,0 de un geodata vacío). */
export const posicionValida = (coords) => {
    const p = puntoDe(coords);
    return p && (p[0] !== 0 || p[1] !== 0) ? p : null;
};

/** Puntos que deben caber en pantalla: toda la ruta y, si se conoce, el cliente. */
export const puntosDeEncuadre = (tramos, cliente) => [
    ...(tramos ?? []).flatMap((t) => t.coords),
    ...(cliente ? [cliente] : []),
];

/** Aviso corto cuando no hay ruta que pintar: qué falta y en dónde quedó el mapa. */
export const avisoSinRuta = (motivo, { cliente, caja }) => {
    const base = motivo || "No hay ruta que pintar para este cliente.";
    if (cliente) return `${base} Se centra en la ubicación del cliente.`;
    if (caja) return `${base} El cliente no tiene ubicación: se centra en su caja de servicio.`;
    return `${base} Tampoco hay ubicación del cliente ni caja de servicio.`;
};

/** #3352: tramos caja → cliente de la respuesta (`puertos[].tramo_final`), sin repetir el de una misma caja. */
export const tramosFinales = (puertos) => {
    const porTrazo = new Map();
    (puertos ?? []).forEach(({ tramo_final: t }) => {
        if (t?.coords?.length >= 2) porTrazo.set(JSON.stringify(t.coords), { coords: t.coords, aproximado: !!t.aproximado });
    });
    return [...porTrazo.values()];
};

/** Qué falta para el tramo final (o que es aproximado); "" si no hay nada que avisar. */
export const avisoTramoFinal = (puertos) => [...new Set((puertos ?? []).map((p) => p.tramo_final?.aviso).filter(Boolean))].join(" ");

export const rotuloTramoFinal = (t) =>
    t.aproximado ? "Tramo al cliente aproximado (línea recta, sin traza)" : "Tramo al cliente estimado por postes";
