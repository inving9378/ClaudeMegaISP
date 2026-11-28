// #2218 — trazo encendido dentro del site y color por tipo de conector. Lógica PURA (sin Vue ni DOM):
// tests/Unit/MapaRedTrazoSiteJsTest.php. Solo dibujo: no consulta ni escribe.

/** Verde APC, azul UPC, neutro cuando el puerto no es de fibra. Siempre se acompaña del texto. */
export const COLOR_RUTA = { apc: "#2e9e44", upc: "#1e88e5", neutro: "#8a8f98" };
export const colorRuta = (conector) => COLOR_RUTA[conector] ?? COLOR_RUTA.neutro;
export const textoConector = (conector) => (conector ? String(conector).toUpperCase() : "");

const ORGANIZADORES = ["odf", "organizer"];

/** Puerto de un extremo de conexión del lienzo; los hilos de cable (`polyline-…`) no son puertos. */
export const puertoDeElemento = (elemento) => {
    const s = String(elemento ?? "");
    const m = s.startsWith("polyline") ? null : /(\d+)$/.exec(s);
    return m ? Number(m[1]) : null;
};

/**
 * Vecinos de cada puerto dentro del site: latiguillos entre puertos y, en un organizador, las dos caras de la misma
 * posición (mismo nombre). Un equipo activo o un splitter no se atraviesa por dentro.
 */
export const grafoDeSite = (equipos = [], conexiones = []) => {
    const grafo = new Map();
    const unir = (a, b) => {
        if (!a || !b || a === b) return;
        if (!grafo.has(a)) grafo.set(a, new Set());
        if (!grafo.has(b)) grafo.set(b, new Set());
        grafo.get(a).add(b);
        grafo.get(b).add(a);
    };
    for (const e of equipos ?? []) {
        if (!ORGANIZADORES.includes(e.type)) continue;
        const porNombre = new Map();
        for (const p of e.ports ?? []) {
            if (p.name === null || p.name === undefined) continue;
            const otro = porNombre.get(String(p.name));
            if (otro) unir(otro, p.id);
            else porNombre.set(String(p.name), p.id);
        }
    }
    for (const c of conexiones ?? []) {
        if (c?.visible === false) continue;
        unir(puertoDeElemento(c?.from_element), puertoDeElemento(c?.to_element));
    }
    return grafo;
};

/** Los puertos pedidos y todo lo que cuelga de ellos en el grafo. */
export const expandir = (puertos, grafo) => {
    const vistos = new Set();
    const pila = [...(puertos ?? [])].map(Number);
    while (pila.length) {
        const p = pila.pop();
        if (!p || vistos.has(p)) continue;
        vistos.add(p);
        for (const v of grafo?.get(p) ?? []) pila.push(v);
    }
    return vistos;
};
