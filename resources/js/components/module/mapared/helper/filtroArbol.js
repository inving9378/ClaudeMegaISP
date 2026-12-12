// #2096 — filtro del árbol lateral al escribir en el buscador (sin Vue ni Leaflet, para probarlo en Node):
// busca por nombre de carpeta, troncal, caja y site entre los nodos cargados, dice qué ramas abrir y recuerda
// cómo estaba el árbol para devolverlo al limpiar.
import { consultaValida } from "./buscadorArbol.js";

/** Filas nuevas que se permite mostrar al abrir ramas: con más, el árbol se traba al pintarlas. */
export const TOPE_FILAS = 1500;

export const TIPOS = [
    ["site", "site", "sites"],
    ["carpeta", "carpeta", "carpetas"],
    ["troncal", "troncal", "troncales"],
    ["caja", "caja", "cajas"],
];

export const normalizar = (texto) =>
    String(texto ?? "")
        .normalize("NFD")
        .replace(/[̀-ͯ]/g, "")
        .toLowerCase()
        .trim();

export const tipoDeNodo = (n) => {
    if (n.dialog === "site") return "site";
    if (n.dialog === "route") return "troncal";
    if (n.dialog === "service_box") return "caja";
    return n.dialog === "folder" && !n.is_layer ? "carpeta" : null;
};

/** Claves de los padres de un nodo, de la raíz hacia abajo. */
const camino = (nodo, porClave) => {
    const claves = [];
    let clave = nodo.parent_key;
    while (clave && porClave.has(clave) && !claves.includes(clave)) {
        claves.unshift(clave);
        clave = porClave.get(clave).parent_key;
    }
    return claves;
};

/**
 * null si lo escrito no alcanza para buscar. `ramas`: carpetas a abrir; `claves`: nodos que coinciden;
 * `porRama`: cuántas coincidencias cuelgan de cada carpeta; `sinAbrir`: las que no se abrieron por el tope.
 */
export const filtrarArbol = (nodos, texto, tope = TOPE_FILAS) => {
    if (!consultaValida(texto)) return null;
    const q = normalizar(texto);
    const porClave = new Map();
    const hijos = new Map();
    nodos.forEach((n) => {
        porClave.set(n.key, n);
        hijos.set(n.parent_key, (hijos.get(n.parent_key) ?? 0) + 1);
    });
    const porTipo = Object.fromEntries(TIPOS.map(([tipo]) => [tipo, 0]));
    const claves = new Set();
    const ramas = new Set();
    const porRama = {};
    let filas = 0;
    let sinAbrir = 0;
    nodos.forEach((n) => {
        const tipo = tipoDeNodo(n);
        if (!tipo || !normalizar(n.name ?? n.text_node ?? n.text).includes(q)) return;
        porTipo[tipo]++;
        claves.add(n.key);
        const padres = camino(n, porClave);
        padres.forEach((k) => (porRama[k] = (porRama[k] ?? 0) + 1));
        const nuevas = padres.filter((k) => !ramas.has(k));
        const suma = nuevas.reduce((total, k) => total + (hijos.get(k) ?? 0), 0);
        // La primera coincidencia siempre se abre, aunque su carpeta sola pase del tope.
        if (suma && ramas.size && filas + suma > tope) {
            sinAbrir++;
            return;
        }
        filas += suma;
        nuevas.forEach((k) => ramas.add(k));
    });
    return { total: claves.size, porTipo, claves, ramas: [...ramas], porRama, sinAbrir };
};

export const resumenCoincidencias = (r) => {
    if (!r) return "";
    if (!r.total) return "El árbol no tiene carpetas, troncales, cajas ni sites con ese nombre";
    const detalle = TIPOS.filter(([tipo]) => r.porTipo[tipo])
        .map(([tipo, uno, varios]) => `${r.porTipo[tipo]} ${r.porTipo[tipo] === 1 ? uno : varios}`)
        .join(", ");
    const cuantas = r.total === 1 ? "1 coincidencia" : `${r.total} coincidencias`;
    const resto = r.sinAbrir ? `. Sin abrir: ${r.sinAbrir}; escribe más para afinar` : "";
    return `${cuantas} en el árbol: ${detalle}${resto}`;
};

/** Recuerda las ramas abiertas de antes de buscar para devolverlas tal cual al limpiar. */
export const memoriaDeRamas = () => {
    let antes = null;
    const union = (a, b) => [...new Set([...a, ...b])];
    return {
        /** Ramas abiertas mientras se busca: las de antes más las que tienen coincidencias. */
        abrir(actuales, ramas) {
            antes ??= [...actuales];
            return union(antes, ramas);
        },
        /** Lo elegido en la lista se queda abierto aunque después se limpie la caja. */
        elegir(ramas) {
            if (antes) antes = union(antes, ramas);
        },
        limpiar(actuales) {
            const vuelta = antes ?? actuales;
            antes = null;
            return vuelta;
        },
        /** Lo que se guarda para la siguiente visita: nunca lo que abrió la búsqueda. */
        guardar: (actuales) => antes ?? actuales,
    };
};
