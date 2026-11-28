// #2236: un nodo con coords = [] (verdadero en JS) hacía lanzar a L.marker y cortaba la tanda de dibujo.
// Number(null) y Number("") son 0: solo cuentan números o texto numérico.
const esNumero = (v) =>
    (typeof v === "number" || (typeof v === "string" && v.trim() !== "")) && Number.isFinite(Number(v));

/** [lat, lng] numérico de un punto ([lat, lng] u {lat, lng}); null si no es un punto válido. */
export const puntoDe = (coords) => {
    if (!coords || (Array.isArray(coords) && coords.length < 2)) return null;
    const [lat, lng] = Array.isArray(coords) ? coords : [coords.lat, coords.lng];
    return esNumero(lat) && esNumero(lng) ? [Number(lat), Number(lng)] : null;
};

/** ¿Leaflet puede dibujar y centrar este nodo? */
export const geometriaValida = (nodo) => {
    if (nodo?.type === "marker") return !!puntoDe(nodo.coords);
    if (nodo?.type === "polyline" || nodo?.type === "polygon") {
        return Array.isArray(nodo.coords) && nodo.coords.length > 0;
    }
    return false;
};

/** Como geometriaValida, avisando en consola del nodo con coords inservibles que se omite. */
export const dibujable = (nodo) => {
    if (!nodo?.coords) return false;
    if (geometriaValida(nodo)) return true;
    console.warn(`Mapa de red: se omite el nodo ${nodo.id} sin una ubicación válida`);
    return false;
};
