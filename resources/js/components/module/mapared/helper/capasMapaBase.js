// #2436 — Menú «Capas» de la barra nueva: mapa base (Calles/Satélite) e interruptores.
// Lógica pura y sin Leaflet para poder probarla. El proveedor del satélite es el mismo de siempre (Google, vía
// googleMutant): el tipo «satellite» es imagen limpia (sin nombres ni lugares) y «hybrid» trae ambos pegados,
// por eso en satélite los nombres de calles y los lugares de interés viajan juntos (límite de Google).
export const PREDETERMINADO = Object.freeze({ base: "calles", lugares: false, nombres: false, red: true });

export const claveCapas = (usuarioId) => `mapared:capas:${usuarioId ?? ""}`;

export const leerCapas = (usuarioId, storage = globalThis.localStorage) => {
    try {
        const crudo = JSON.parse(storage.getItem(claveCapas(usuarioId)) ?? "null");
        if (!crudo || typeof crudo !== "object") return { ...PREDETERMINADO };
        return {
            base: crudo.base === "satelite" ? "satelite" : "calles",
            lugares: crudo.lugares === true,
            nombres: crudo.nombres === true,
            red: crudo.red !== false,
        };
    } catch (e) {
        return { ...PREDETERMINADO };
    }
};

export const guardarCapas = (usuarioId, capas, storage = globalThis.localStorage) => {
    try { storage.setItem(claveCapas(usuarioId), JSON.stringify(capas)); } catch (e) { /* sin persistencia */ }
};

/** Tipo de capa de Google para el satélite: limpio salvo que se pidan lugares o nombres. */
export const tipoSatelite = (capas) => (capas.lugares || capas.nombres ? "hybrid" : "satellite");

// #2436: persistencia del árbol lateral (abierto/minimizado) por usuario.
export const claveArbolMin = (usuarioId) => `mapared:arbol-min:${usuarioId ?? ""}`;
export const leerArbolMin = (usuarioId, storage = globalThis.localStorage) => {
    try { return storage.getItem(claveArbolMin(usuarioId)) === "1"; } catch (e) { return false; }
};
export const guardarArbolMin = (usuarioId, min, storage = globalThis.localStorage) => {
    try { storage.setItem(claveArbolMin(usuarioId), min ? "1" : "0"); } catch (e) { /* sin persistencia */ }
};

// #3112: en pantalla angosta (celular) el árbol abierto ocupa todo el ancho y deja el mapa en 0.
export const ANCHO_PANTALLA_ANGOSTA = 600;
export const arbolArrancaCerrado = (anchoVentana, minimizado) => minimizado || anchoVentana < ANCHO_PANTALLA_ANGOSTA;
