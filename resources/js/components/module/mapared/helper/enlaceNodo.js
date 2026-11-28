// #1558 · #2147: enlace directo a un elemento, en el formato que lee LeafletMapRed (?nodo=<tipo>:<id>).
// Las cajas van como `caja:N`; el resto usa su `classification`. Sin importaciones: se prueba con node.
const DIALOGOS_CAJA = ["service_box", "junction_box"];

export const enlaceNodo = (origen, nodo) => {
    if (!nodo || !nodo.is_layer || nodo.id == null) return null;
    const tipo = DIALOGOS_CAJA.includes(nodo.dialog) ? "caja" : nodo.classification;
    return tipo ? `${origen}/mapa-red?nodo=${tipo}:${nodo.id}` : null;
};
