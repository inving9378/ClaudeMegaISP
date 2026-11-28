// #2048 — etiquetas del mapa: ninguna queda fija por zoom y las de las cajas de la ruta no se cortan.
// Lógica pura (sin importar Leaflet) para poder probarla en Node.

/** Caja de una ruta encendida: Leaflet la abre al pasar el cursor o al seleccionar la caja, y la cierra al salir. */
export const OPCIONES_ETIQUETA_CAJA = Object.freeze({ permanent: false, direction: "auto", className: "mapared-ultima-caja__tip" });

/** «Mostrar descripción»: el nombre de un cliente nunca queda fijo (solo al cursor); lo demás, como siempre. */
export const nombreFijo = (dialog) => dialog !== "client";

/** Desplazamiento {dx, dy} para que un rectángulo quede dentro del límite. */
export const ajusteDentro = (r, limite) => ({
    dx: r.left < limite.left ? limite.left - r.left : r.right > limite.right ? limite.right - r.right : 0,
    dy: r.top < limite.top ? limite.top - r.top : r.bottom > limite.bottom ? limite.bottom - r.bottom : 0,
});
