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

/** #3249: Escape con algo escrito limpia el campo; vacío, cierra. */
export const accionEscape = (texto) => (texto ? "limpiar" : "cerrar");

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

// #4143: la segunda línea muestra el FINAL de la ruta (lo que distingue a filas con el mismo nombre);
// la ruta completa va en el tooltip.
export const caminoFinal = (camino = [], tramos = 2) =>
    camino.length > tramos ? `… › ${camino.slice(-tramos).join(" › ")}` : caminoTexto(camino);

export const avisoSinUbicacion = (nombre) => `«${nombre}» no tiene ubicación en el mapa`;

export const LENTO_MS = 4000;

/**
 * Lleva un resultado al árbol y al mapa: carga las ramas del camino (en paralelo: no dependen entre sí),
 * las abre, marca el nodo, lo centra y abre su globo. Una carpeta se resalta sin marcar todo lo que cuelga.
 * #2862: nunca se queda callado: `ocupado(texto|null)` muestra el indicador (con «Sigue cargando…» pasado
 * LENTO_MS) y cualquier fallo se avisa con su motivo.
 * deps: cargarRama, mezclar, buscarNodo, abrir(claves), resaltar(clave), marcar(nodo), centrar(nodo)
 *       (puede devolver promesa), abrirGlobo(nodo), avisar(texto), ocupado(texto|null), tiempo(paso, ms).
 */
export const irAResultado = async (r, deps) => {
    const t0 = Date.now();
    const paso = (nombre) => deps.tiempo?.(nombre, Date.now() - t0);
    deps.ocupado?.("Abriendo «" + r.nombre + "»…");
    const lento = setTimeout(() => deps.ocupado?.("Sigue cargando «" + r.nombre + "»…"), deps.lentoMs ?? LENTO_MS);
    let etapa = "las ramas del árbol";
    try {
        await Promise.all((r.ramas ?? []).map((rama) => deps.cargarRama(rama)));
        paso("ramas");
        etapa = "el elemento";
        if (r.nodo) deps.mezclar([r.nodo]);
        const nodo = r.clave ? await deps.buscarNodo(r.clave) : null;
        paso("nodo");
        if (nodo) {
            deps.abrir(r.ramas ?? []);
            if (r.tipo !== "folder") deps.marcar(nodo);
            deps.resaltar(nodo.key);
        }
        if (!nodo || !(nodo.coords || nodo.has_coords) || r.ubicado === false) {
            deps.avisar(r.clave && !nodo ? `«${r.nombre}» no se encontró en el árbol; actualízalo` : avisoSinUbicacion(r.nombre));
            return false;
        }
        etapa = "el mapa";
        await deps.centrar(nodo);
        paso("centrar");
        if (r.tipo !== "folder") await deps.abrirGlobo?.(nodo);
        paso("globo");
        return true;
    } catch (e) {
        deps.avisar(`No se pudo abrir «${r.nombre}»: falló ${etapa}${e?.message ? " (" + e.message + ")" : ""}`);
        return false;
    } finally {
        clearTimeout(lento);
        deps.ocupado?.(null);
    }
};
