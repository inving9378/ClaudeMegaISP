// #2057 — lógica del buscador único del árbol (sin Vue ni Leaflet, para probarla en Node).

export const MIN_CHARS = 2;
export const ESPERA_MS = 300;
export const ANCHO_SIDEBAR_PLEGADO = 200;

export const TITULOS_GRUPO = [
    ["site", "Site"],
    ["olt", "OLT"],
    ["caja", "Caja"],
    ["mufa", "Caja de empalme"],
    ["troncal", "Troncal"],
    ["equipo", "Equipo"],
    ["otros", "Otros"],
    ["cliente", "Clientes"],
];

/** Con el árbol más angosto que esto (oculto o plegado) la búsqueda se abre desde la lupa del mapa. */
export const sidebarPlegado = (ancho) => ancho < ANCHO_SIDEBAR_PLEGADO;

export const consultaValida = (texto) => (texto ?? "").trim().length >= MIN_CHARS;

/**
 * Resultados en el orden fijo de los grupos. Cada uno lleva `indice`, su posición en la lista completa,
 * que es la que recorren las flechas.
 */
export const agrupar = (resultados = [], mas = []) => {
    let indice = 0;
    return TITULOS_GRUPO.map(([grupo, titulo]) => ({
        grupo,
        titulo,
        hayMas: mas.includes(grupo),
        items: resultados.filter((r) => r.grupo === grupo).map((r) => ({ ...r, indice: indice++ })),
    })).filter((g) => g.items.length);
};

export const enOrden = (grupos) => grupos.flatMap((g) => g.items);

/** Flechas: da la vuelta en los extremos. Sin resultados no hay nada resaltado. */
export const moverResaltado = (actual, tecla, total) => {
    if (!total) return -1;
    const paso = tecla === "ArrowDown" ? 1 : tecla === "ArrowUp" ? -1 : 0;
    return (Math.max(actual, 0) + paso + total) % total;
};

/** Suma la página siguiente de un grupo sin repetir. */
export const sumarPagina = (resultados, mas, grupo, respuesta) => {
    const ya = new Set(resultados.map((r) => `${r.grupo}:${r.tipo}:${r.id}`));
    return {
        resultados: [...resultados, ...(respuesta.resultados ?? []).filter((r) => !ya.has(`${r.grupo}:${r.tipo}:${r.id}`))],
        mas: [...mas.filter((g) => g !== grupo), ...(respuesta.mas ?? [])],
    };
};

export const caminoTexto = (camino = []) => camino.join(" › ");

export const avisoSinUbicacion = (nombre) => `«${nombre}» no tiene ubicación en el mapa`;

/**
 * Lleva un resultado al árbol y al mapa: carga solo las ramas del camino (en orden), las abre, marca el
 * nodo y lo centra. Una carpeta se resalta sin marcar todo lo que cuelga de ella.
 * deps: cargarRama, mezclar, buscarNodo, abrir(claves), resaltar(clave), marcar(nodo), centrar(nodo), avisar(texto).
 */
export const irAResultado = async (r, deps) => {
    for (const rama of r.ramas ?? []) {
        await deps.cargarRama(rama);
    }
    if (r.nodo) deps.mezclar([r.nodo]);
    const nodo = r.clave ? await deps.buscarNodo(r.clave) : null;
    if (nodo) {
        deps.abrir(r.ramas ?? []);
        if (r.tipo !== "folder") deps.marcar(nodo);
        deps.resaltar(nodo.key);
    }
    if (!nodo || !(nodo.coords || nodo.has_coords) || r.ubicado === false) {
        deps.avisar(r.clave && !nodo ? `«${r.nombre}» no se encontró en el árbol; actualízalo` : avisoSinUbicacion(r.nombre));
        return false;
    }
    deps.centrar(nodo);
    return true;
};
