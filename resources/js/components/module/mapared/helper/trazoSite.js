// #2218 — trazo encendido dentro del site y color por tipo de conector. Lógica PURA (sin Vue ni DOM):
// tests/Unit/MapaRedTrazoSiteJsTest.php. Solo dibujo: no consulta ni escribe.

/** Verde APC, azul UPC, neutro cuando el puerto no es de fibra. Siempre se acompaña del texto. */
export const COLOR_RUTA = { apc: "#2e9e44", upc: "#1e88e5", neutro: "#8a8f98" };
export const colorRuta = (conector) => COLOR_RUTA[conector] ?? COLOR_RUTA.neutro;
export const textoConector = (conector) => (conector ? String(conector).toUpperCase() : "");

/** #2263 — texto de la marca sobre el trazo donde se juntan los dos pulidos. */
export const TEXTO_MEZCLA = "APC ≠ UPC";

/**
 * #2263 — ¿en esta conexión se juntan APC y UPC? Cuenta el pulido de cada puerto (`conectorDe(id)`) y el del
 * latiguillo en cada extremo (`conector_a/b`, «SC/UPC»), si lo tiene.
 */
export const hayMezcla = (conexion, conectorDe) => {
    const pulidos = [conexion?.from_element, conexion?.to_element].map((el) => {
        const id = puertoDeElemento(el);
        return id ? conectorDe(id) : null;
    });
    for (const c of [conexion?.conector_a, conexion?.conector_b]) pulidos.push(/(apc|upc)$/i.exec(c ?? "")?.[1].toLowerCase() ?? null);
    return new Set(pulidos.filter(Boolean)).size > 1;
};

/** Punto a la mitad del largo de una polilínea [[x, y, saltoSinTrazo]]: ahí va la marca de mezcla. */
export const puntoMedio = (puntos) => {
    const tramos = [];
    for (let i = 1; i < (puntos?.length ?? 0); i++) {
        const [a, b] = [puntos[i - 1], puntos[i]];
        if (!b[2]) tramos.push({ a, b, largo: Math.hypot(b[0] - a[0], b[1] - a[1]) });
    }
    let resta = tramos.reduce((t, s) => t + s.largo, 0) / 2;
    for (const { a, b, largo } of tramos) {
        if (largo && resta <= largo) return { x: a[0] + ((b[0] - a[0]) * resta) / largo, y: a[1] + ((b[1] - a[1]) * resta) / largo };
        resta -= largo;
    }
    return null;
};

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
