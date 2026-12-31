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

// #4141: el desplegable (filtros + resultados) de la barra se cierra al elegir, con Escape o con clic fuera;
// el texto queda en la caja y un clic/foco en ella lo reabre.
// Escape: con el desplegable abierto solo lo cierra (el texto queda); con él ya cerrado, limpia (#3210).
export const accionEscape = (listaAbierta) => (listaAbierta ? "cerrar" : "limpiar");
// Clic fuera: el objetivo no está dentro de la raíz del buscador.
export const esClicFuera = (raiz, objetivo) => !!raiz && !!objetivo && !raiz.contains(objetivo);

// #4142 — orden estable de los resultados: por nombre y luego por ruta (localeCompare, sin
// distinguir acentos ni números como texto), y sufijo (1), (2)… SOLO a duplicados exactos de
// nombre+ruta, calculado al renderizar. El nombre original no se toca (Enter compara contra él).
const comparar = (a, b) => String(a ?? "").localeCompare(String(b ?? ""), "es", { numeric: true, sensitivity: "base" });

export const ordenarPorNombreYRuta = (filas) =>
    [...(filas || [])].sort((a, b) => comparar(a.nombre, b.nombre) || comparar(a.detalle, b.detalle));

export const etiquetarDuplicados = (filas) => {
    const clave = (f) => `${f.nombre}\u0000${f.detalle ?? ""}`;
    const total = new Map();
    (filas || []).forEach((f) => total.set(clave(f), (total.get(clave(f)) || 0) + 1));
    const vistos = new Map();
    return (filas || []).map((f) => {
        if (total.get(clave(f)) < 2) return { ...f, etiqueta: f.nombre };
        const n = (vistos.get(clave(f)) || 0) + 1;
        vistos.set(clave(f), n);
        return { ...f, etiqueta: `${f.nombre} (${n})` };
    });
};
