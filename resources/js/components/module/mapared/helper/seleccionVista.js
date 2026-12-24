// #3183 (fase 1 de #3099): lógica del selector «Vista» (sin Vue ni Leaflet, para probarla).
// Las zonas son las regiones-zona del mapa (mapared_layers, dialog=region): zona y municipio siempre por id.
import { puntoDe } from "./geometriaNodo.js";

export const MODOS_VISTA = Object.freeze([
    Object.freeze({ value: "zona", label: "Por zona" }),
    Object.freeze({ value: "todo", label: "Toda la red" }),
    Object.freeze({ value: "tarea", label: "Mi tarea", disable: true, caption: "Próximamente" }),
]);

const idsDe = (lista) => new Set((lista ?? []).map(Number));

/**
 * Ids de región de lo elegido: las zonas marcadas más las que tienen asignado un municipio marcado,
 * sin repetidos y en orden. `catalogo` es la lista `zonas` de GET regiones-zona; lo que no esté en ella no sale.
 */
export const zonasElegidas = ({ municipios, zonas, catalogo }) => {
    const deMunicipio = idsDe(municipios);
    const sueltas = idsDe(zonas);
    const ids = new Set();
    for (const z of catalogo ?? []) {
        const municipio = z.municipality_id == null ? null : Number(z.municipality_id);
        if (sueltas.has(Number(z.id)) || deMunicipio.has(municipio)) ids.add(Number(z.id));
    }
    return [...ids].sort((a, b) => a - b);
};

/** null = sin filtro (se ve toda la red); [] = «Por zona» sin nada elegido. «Mi tarea» aún no filtra. */
export const regionesDeVista = ({ modo, ...seleccion }) => (modo === "zona" ? zonasElegidas(seleccion) : null);

/** Caja {sur, oeste, norte, este} de las regiones `ids` entre los nodos del árbol; null si ninguna trae trazo. */
export const limitesDeRegiones = (nodos, ids) => {
    const elegidas = idsDe(ids);
    let caja = null;
    // El polígono puede venir anidado (anillos); un punto (0, 0) es un dato vacío.
    const juntar = (c) => {
        const p = puntoDe(c);
        if (!p) {
            if (Array.isArray(c)) c.forEach(juntar);
            return;
        }
        const [lat, lng] = p;
        if (lat === 0 && lng === 0) return;
        caja ??= { sur: lat, norte: lat, oeste: lng, este: lng };
        caja.sur = Math.min(caja.sur, lat);
        caja.norte = Math.max(caja.norte, lat);
        caja.oeste = Math.min(caja.oeste, lng);
        caja.este = Math.max(caja.este, lng);
    };
    for (const n of nodos ?? []) {
        if (n?.dialog === "region" && elegidas.has(Number(n.id))) juntar(n.coords);
    }
    return caja;
};

/**
 * #3184: marcas del árbol al cambiar de vista. Enciende las `claves` pedidas y apaga solo las que el propio
 * selector había encendido y ya no se piden; lo que la persona marcó a mano no se toca.
 */
export const marcasDeVista = ({ marcados = [], delSelector = [], claves = [] }) => {
    const pedidas = new Set(claves);
    const sobran = new Set(delSelector.filter((k) => !pedidas.has(k)));
    const quedan = marcados.filter((k) => !sobran.has(k));
    const yaEstaban = new Set(quedan);
    const nuevas = [...pedidas].filter((k) => !yaEstaban.has(k));
    const propias = delSelector.filter((k) => pedidas.has(k) && yaEstaban.has(k));
    return { marcados: [...quedan, ...nuevas], delSelector: [...propias, ...nuevas] };
};
