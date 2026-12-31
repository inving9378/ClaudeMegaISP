// #3271 — árbol lateral como lista plana (sin Vue ni DOM, para probarlo en Node): qué filas se ven y cómo
// quedan las casillas. Las casillas y las ramas perezosas se comportan igual que en el q-tree de Quasar con
// tick-strategy="leaf", al que reemplaza.

const hijosDe = (n) => n.children ?? [];

/** Rama que todavía no se pide al servidor. */
const sinPedir = (n, cargadas) => n.lazy === true && !cargadas.has(n.key);

/** Filas que se ven, en orden: solo se baja por las ramas abiertas. `ancestros` va de la raíz hacia abajo. */
export const filasVisibles = (raices, abiertas, cargadas = new Set()) => {
    const filas = [];
    const bajar = (node, ancestros) => {
        const hijos = hijosDe(node);
        const abierta = hijos.length > 0 && abiertas.has(node.key);
        filas.push({
            key: node.key,
            node,
            ancestros,
            abierta,
            conFlecha: hijos.length > 0 || sinPedir(node, cargadas),
        });
        if (abierta) {
            const camino = [...ancestros, node.key];
            hijos.forEach((h) => bajar(h, camino));
        }
    };
    raices.forEach((r) => bajar(r, []));
    return filas;
};

/**
 * Casilla de cada nodo: `marcado` (true/false), `parcial`, `sinCasilla`, `marcable` y `hijos`. Una carpeta
 * queda marcada si todos sus hijos lo están y parcial si solo algunos.
 */
export const casillas = (raices, marcadas, cargadas = new Set()) => {
    const mapa = new Map();
    // #3461: un solo recorrido, sin reduce/some/every/map por nodo (los tres recorrían los hijos otra vez).
    const bajar = (node, padreMarcable) => {
        const hijos = node.children;
        const n = hijos ? hijos.length : 0;
        const sinCasilla = node.noTick === true || (node.lazy === true && !cargadas.has(node.key));
        const marcableBase = !node.disabled && node.tickable !== false && padreMarcable;
        if (n === 0) {
            const c = { key: node.key, esRama: false, sinCasilla, marcable: marcableBase, marcado: marcadas.has(node.key), parcial: false, hijos: [] };
            mapa.set(node.key, c);
            return c;
        }
        const c = { key: node.key, esRama: true, sinCasilla, marcable: marcableBase, marcado: false, parcial: false, hijos: new Array(n) };
        mapa.set(node.key, c);
        let todosSin = true;
        let algunMarcable = false;
        let algunParcial = false;
        let marcados = 0;
        for (let i = 0; i < n; i++) {
            const h = bajar(hijos[i], marcableBase);
            c.hijos[i] = h;
            if (!h.sinCasilla) todosSin = false;
            if (h.marcable) algunMarcable = true;
            if (h.parcial) algunParcial = true;
            if (h.marcado) marcados++;
        }
        if (!c.sinCasilla && todosSin) c.sinCasilla = true;
        c.marcable = marcableBase && algunMarcable;
        if (algunParcial) c.parcial = true;
        else if (marcados === n) c.marcado = true;
        else if (marcados > 0) c.parcial = true;
        return c;
    };
    for (const r of raices) bajar(r, true);
    return mapa;
};

/** Lo que pide un clic en una casilla parcial: marcar todo, salvo que ya haya un hijo marcado completo. */
export const siguienteDeParcial = (c) => c.hijos.every((h) => !h.marcable || !h.marcado);

/** Claves marcadas después de marcar o desmarcar un nodo (con todo lo que cuelga de él). */
export const marcarNodo = (marcadas, c, estado) => {
    const claves = [];
    const bajar = (x) => {
        const sirve = !x.sinCasilla && x.marcable;
        if (x.esRama) {
            if (estado !== true && sirve) claves.push(x.key);
            x.hijos.forEach(bajar);
        } else if (sirve) claves.push(x.key);
    };
    bajar(c);
    return aplicarMarcas(marcadas, claves, estado);
};

/** Suma o quita claves conservando el orden y sin repetir. */
export const aplicarMarcas = (marcadas, claves, estado) => {
    if (estado) return [...new Set([...marcadas, ...claves])];
    const fuera = new Set(claves);
    return marcadas.filter((k) => !fuera.has(k));
};

/** «Expandir todo»: las ya abiertas más todas las que tienen hijos. */
export const todasAbiertas = (raices, abiertas) => {
    const claves = new Set(abiertas);
    const bajar = (node) => {
        if (!hijosDe(node).length || node.expandable === false || node.disabled === true) return;
        claves.add(node.key);
        node.children.forEach(bajar);
    };
    raices.forEach(bajar);
    return [...claves];
};
