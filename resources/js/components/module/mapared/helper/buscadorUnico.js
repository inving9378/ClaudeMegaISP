// #2478 — reglas del buscador único del Mapa de Red (sin Vue ni Leaflet, para probarlas en Node).

export const ALCANCES = [
    { clave: "todo", nombre: "Todo" },
    { clave: "direccion", nombre: "Dirección" },
    { clave: "red", nombre: "Red" },
    { clave: "clientes", nombre: "Clientes" },
];

export const MIN_RED = 2;
export const MIN_CLIENTES = 3; // nunca se listan clientes con menos de tres caracteres
export const TOPE_CLIENTES = 10;
export const TOPE_DIRECCIONES = 5;

const largo = (q) => (q ?? "").trim().length;

export const pideRed = (alcance, q) => (alcance === "todo" || alcance === "red") && largo(q) >= MIN_RED;
export const pideClientes = (alcance, q) => (alcance === "todo" || alcance === "clientes") && largo(q) >= MIN_CLIENTES;
export const pideDireccion = (alcance, q) => (alcance === "todo" || alcance === "direccion") && largo(q) >= MIN_CLIENTES;

export const moverIndice = (actual, tecla, total) => {
    if (!total) return -1;
    if (tecla === "ArrowDown") return actual + 1 >= total ? 0 : actual + 1;
    if (tecla === "ArrowUp") return actual <= 0 ? total - 1 : actual - 1;
    return actual;
};

// #2700 — Enter elige la coincidencia exacta del texto vigente: mismo nombre sin distinguir
// mayúsculas ni espacios («z41 c6» == «Z41C6»). -1 si ninguna coincide.
export const normalizarNombre = (s) => String(s ?? "").replace(/\s+/g, "").toLowerCase();

export const elegirExacta = (filas, texto) => {
    const buscado = normalizarNombre(texto);
    if (!buscado) return -1;
    return (filas || []).findIndex((f) => normalizarNombre(f?.nombre) === buscado);
};

// Qué fila toma Enter: la que el usuario resaltó con flechas manda; si no movió nada, la
// coincidencia exacta; si no hay exacta, la resaltada (la primera por defecto).
export const indiceAlEnter = (filas, texto, resaltado, movidoConFlechas) => {
    const total = (filas || []).length;
    if (!total) return -1;
    if (movidoConFlechas && resaltado >= 0 && resaltado < total) return resaltado;
    const exacta = elegirExacta(filas, texto);
    if (exacta >= 0) return exacta;
    return resaltado >= 0 && resaltado < total ? resaltado : 0;
};
