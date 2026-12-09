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
