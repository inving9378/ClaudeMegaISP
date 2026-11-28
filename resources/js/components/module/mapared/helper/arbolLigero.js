// #2226 (opción B de #2196) — árbol ligero: el árbol llega como esqueleto (sin coordenadas ni datos) y lo
// pesado se pide a pedido. Apagado, nada de esto cambia el comportamiento.

const CLAVE = "mapared-arbol-ligero";
/** Elementos por petición de /projects/detalle (el tope del servidor es 500; menos para no alargar la URL). */
export const LOTE_DETALLE = 400;

let porDefecto = false;
/** Valor de config('mapared.arbol.esqueleto'): lo que ve quien no ha elegido nada en su navegador. */
export const fijarArbolPorDefecto = (valor) => {
    porDefecto = valor === true;
};

/**
 * `?arbol=ligero` o `?arbol=completo` deja la elección guardada en ese navegador; sin parámetro manda lo
 * guardado y, si no hay, la configuración. La carga por zona (#1546) tiene prioridad: no se combinan.
 */
export const arbolLigeroActivo = (win = window) => {
    try {
        const pedido = new URLSearchParams(win.location.search).get("arbol");
        if (pedido === "ligero" || pedido === "completo") {
            win.localStorage.setItem(CLAVE, pedido === "ligero" ? "1" : "0");
        }
        if (win.localStorage.getItem("mapared-zona") === "1") return false;
        const guardado = win.localStorage.getItem(CLAVE);
        return guardado === null ? porDefecto : guardado === "1";
    } catch (e) {
        return false;
    }
};

/** ¿Es un elemento con posición (no una carpeta)? En el esqueleto lo dice `has_coords`. */
export const tienePosicion = (n) => !!(n?.coords || n?.has_coords);

export const enLotes = (lista, tam = LOTE_DETALLE) => {
    const lotes = [];
    for (let i = 0; i < lista.length; i += tam) lotes.push(lista.slice(i, i + tam));
    return lotes;
};

/**
 * Pone sobre un nodo ligero el nodo completo del servidor y le quita las marcas del esqueleto: el nodo queda con
 * los mismos campos que en el árbol completo, porque se guarda entero (#2241: `level` viejo pisaba el orden).
 * Conserva lo que solo tiene el árbol (hijos).
 */
export const completarSobre = (destino, completo) => {
    Object.assign(destino, completo);
    delete destino.ligero;
    delete destino.has_coords;
    delete destino.level;
    return destino;
};
