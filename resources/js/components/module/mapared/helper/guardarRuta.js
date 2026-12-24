// #3090 — diálogo «Guardar ruta» al terminar de trazar: lógica pura (sin Vue ni Leaflet) para probarla en Node.
// Planeado = elemento de «Proyectos» (classification "project"); construido = «Red» ("network").
import { puntoEnZona } from "./capaZonaCobertura.js";

/** Tipos que pasan por el diálogo, según la geometría trazada. */
export const TIPOS_POR_TRAZO = Object.freeze({
    polyline: ["route"],
    marker: ["pole", "service_box", "junction_box"],
});

export const ETIQUETAS_TIPO = Object.freeze({
    route: "Ruta",
    pole: "Poste",
    service_box: "Caja de servicio",
    junction_box: "Caja de empalme",
});

export const pideGuardar = (dialog, layerType) => (TIPOS_POR_TRAZO[layerType] ?? []).includes(dialog);

export const tituloGuardar = (dialog) => `Guardar ${(ETIQUETAS_TIPO[dialog] ?? "elemento").toLowerCase()}`;

export const DASH_PLANEADO = "10 8";

/** Lo planeado va punteado; lo construido (o sin clasificación), sólido. El color no cambia. */
export const dashDeElemento = (obj) => (obj?.classification === "project" ? DASH_PLANEADO : null);

const par = (p) => {
    const lat = Number(Array.isArray(p) ? p[0] : p?.lat);
    const lng = Number(Array.isArray(p) ? p[1] : p?.lng);
    return Number.isFinite(lat) && Number.isFinite(lng) ? { lat, lng } : null;
};

/** Primer punto del trazo (acepta un punto, una línea o una línea anidada). */
export const puntoDelTrazo = (coords) => {
    let c = coords;
    while (Array.isArray(c) && (Array.isArray(c[0]) || typeof c[0] === "object")) c = c[0];
    return par(c);
};

/** Distancia aproximada en metros entre dos puntos cercanos. */
const metros = (a, b) => {
    const x = (b.lng - a.lng) * Math.cos((((a.lat + b.lat) / 2) * Math.PI) / 180);
    return Math.hypot(x, b.lat - a.lat) * 111320;
};

/** Todos los puntos de unas coordenadas: un punto, una línea o líneas anidadas. */
const puntosDe = (c) => {
    if (Array.isArray(c) && (Array.isArray(c[0]) || typeof c[0] === "object")) return c.flatMap(puntosDe);
    const p = par(c);
    return p ? [p] : [];
};

/** Valor de `data[campo]` del elemento más cercano al punto, dentro del radio; "" si no hay. */
const delVecino = (punto, vecinos, campo, radio) => {
    let mejor = "";
    let dist = radio;
    for (const v of vecinos ?? []) {
        const valor = String(v?.data?.[campo] ?? "").trim();
        if (!valor) continue;
        for (const p of puntosDe(v.coords)) {
            const d = metros(punto, p);
            if (d <= dist) {
                dist = d;
                mejor = valor;
            }
        }
    }
    return mejor;
};

/** Zona: la zona de cobertura que contiene el punto; si ninguna, la del elemento vecino (300 m). */
export const sugerirZona = (punto, zonas = [], vecinos = []) => {
    if (!punto) return "";
    const zona = (zonas ?? []).find((f) => puntoEnZona(f?.geometry, [punto.lng, punto.lat]));
    return String(zona?.properties?.nombre ?? "").trim() || delVecino(punto, vecinos, "zona", 300);
};

/** Tramo: no hay catálogo ni geometría; se toma del elemento vecino (100 m). */
export const sugerirTramo = (punto, vecinos = []) => (punto ? delVecino(punto, vecinos, "tramo", 100) : "");

/** Agrega zona y tramo a `data` en el alta (nunca al editar ni en otro tipo). */
export const conDatosDeAlta = (object, extras) => {
    if (!extras || object?.id || object?.dialog !== extras.dialog) return object;
    const nuevos = {};
    for (const campo of ["zona", "tramo"]) {
        const valor = String(extras[campo] ?? "").trim();
        if (valor) nuevos[campo] = valor;
    }
    return { ...object, data: { ...object.data, ...nuevos } };
};
