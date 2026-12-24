// #3163 — marcar una rama de troncales no movía el mapa: sin vista guardada abre en zoom 5 (todo el país) y las
// líneas, aunque dibujadas, no se distinguen. Aquí solo el cálculo del encuadre (sin Leaflet, para probarlo).
import { puntoDe } from "./geometriaNodo.js";

/** Niveles de zoom de más que debe poder acercarse el mapa para que valga la pena moverlo. */
export const MARGEN_ZOOM = 2;

/** Caja {sur, oeste, norte, este} de las troncales dadas; null si hay menos de dos con trazo. */
export const limitesDeTroncales = (nodos) => {
    let caja = null;
    let con = 0;
    for (const n of nodos) {
        if (n?.dialog !== "route" || !Array.isArray(n.coords)) continue;
        // Los tramos pueden venir anidados (varias líneas por nodo); un punto (0, 0) es un dato vacío.
        const puntos = [];
        const juntar = (c) => {
            const p = puntoDe(c);
            if (p) puntos.push(p);
            else if (Array.isArray(c)) c.forEach(juntar);
        };
        n.coords.forEach(juntar);
        const validos = puntos.filter(([lat, lng]) => lat !== 0 || lng !== 0);
        if (!validos.length) continue;
        con++;
        for (const [lat, lng] of validos) {
            caja ??= { sur: lat, norte: lat, oeste: lng, este: lng };
            caja.sur = Math.min(caja.sur, lat);
            caja.norte = Math.max(caja.norte, lat);
            caja.oeste = Math.min(caja.oeste, lng);
            caja.este = Math.max(caja.este, lng);
        }
    }
    return con >= 2 ? caja : null;
};

const seCruzan = (a, b) => a.sur <= b.norte && a.norte >= b.sur && a.oeste <= b.este && a.este >= b.oeste;

/** ¿Hay que mover el mapa? Solo si las líneas quedan fuera de la vista o el mapa está demasiado alejado de ellas. */
export const convieneEncuadrar = ({ caja, vista, zoom, zoomIdeal }) =>
    !!caja && !!vista && (!seCruzan(caja, vista) || zoomIdeal - zoom >= MARGEN_ZOOM);
