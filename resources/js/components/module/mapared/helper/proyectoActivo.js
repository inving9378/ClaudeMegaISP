// #2535 (A2 de #2531) — proyecto activo en la pantalla del mapa: lógica pura (sin Vue) para probarla en Node.
// El servidor (A1, #2534) guarda el activo por usuario en GET|PUT /mapa-red/api/proyecto-activo.

// Con más de estas opciones la lista muestra buscador.
export const TOPE_SIN_BUSCADOR = 8;

export const TEXTO_SIN_PROYECTO = "Elige un proyecto";
export const MENSAJE_SIN_PROYECTO = "Elige en qué proyecto dibujar";
export const BOTON_ELEGIR = "Elegir proyecto";

/** Texto del chip de la barra. */
export const textoChip = (proyecto) => (proyecto?.name ? `Dibujando en: ${proyecto.name}` : TEXTO_SIN_PROYECTO);

// #3083: la copia de una carpeta que sale bajo «Red» es la MISMA fila que su carpeta de «Proyectos»; lo que se
// dibuja con ella elegida nace planeado en esa carpeta de Proyectos.
export const avisoDibujoEnGemela = (nombre) => `Se dibuja en Proyectos › ${nombre} (planeado)`;

/** Aviso de éxito tras guardar un elemento. */
export const mensajeGuardado = (proyecto) =>
    proyecto?.name ? (proyecto.desdeRed ? `Guardado en Proyectos › ${proyecto.name} (planeado)` : `Guardado en ${proyecto.name}`) : null;

// #2725: acción del aviso de alta que lleva al elemento recién creado dentro del árbol.
export const BOTON_VER_EN_ARBOL = "Ver en el árbol";

/** La acción solo se ofrece con proyecto activo y un elemento con clave de árbol. */
export const ofrecerVerEnArbol = (proyecto, obj) => !!(proyecto?.name && obj?.key);

/**
 * Claves de las ramas que hay que abrir para ver `key`: sus ancestros por `parent_key`, de la raíz hacia
 * abajo. `buscar(clave)` devuelve el nodo cargado o null; un ciclo o un padre sin cargar cortan el camino.
 */
export function ramasDelNodo(key, buscar) {
    const ramas = [];
    const vistos = new Set([key]);
    let padre = buscar(key)?.parent_key ?? null;
    while (padre != null && !vistos.has(padre)) {
        vistos.add(padre);
        ramas.unshift(padre);
        padre = buscar(padre)?.parent_key ?? null;
    }
    return ramas;
}

/**
 * Opciones del selector a partir de las filas de `/arbol/hijos?parent_key=project-root`: solo carpetas de
 * «Proyectos» (la red principal nunca es destino de dibujo). El activo va marcado y, si no está entre ellas
 * (es una subcarpeta), se pone primero.
 */
export function opcionesProyectos(filas, activo = null) {
    const opciones = (filas ?? [])
        .filter((f) => f && f.tipo === "carpeta" && /^project-\d+$/.test(String(f.key ?? `project-${f.id}`)))
        .map((f) => ({ id: Number(f.id), name: f.name, activo: false }));
    if (activo?.id != null) {
        const ya = opciones.find((o) => o.id === Number(activo.id));
        if (ya) ya.activo = true;
        else opciones.unshift({ id: Number(activo.id), name: activo.name, activo: true });
    }
    return opciones;
}

const norm = (t) => (t ?? "").toString().toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, "");

export const conBuscador = (opciones) => (opciones?.length ?? 0) > TOPE_SIN_BUSCADOR;

export function filtrarProyectos(opciones, q) {
    const t = norm(q).trim();
    return t ? opciones.filter((o) => norm(o.name).includes(t)) : opciones;
}

/** Nodo de carpeta (mismo formato que el árbol) para el proyecto activo. */
export const nodoDeProyecto = (proyecto) =>
    proyecto?.id != null
        ? { id: Number(proyecto.id), key: `project-${proyecto.id}`, name: proyecto.name, text_node: proyecto.name,
            classification: "project", parent_id: proyecto.parent_id ?? null, is_layer: false, dialog: "folder", desdeActivo: true }
        : null;

const esCarpetaProyecto = (n) => !!n && n.classification === "project" && n.id != null;

/** #3083: carpeta (no elemento, no la raíz) de la copia «Red» del árbol. */
export const esCarpetaDeRed = (n) =>
    !!n && n.classification === "network" && n.id != null && !n.is_layer && !(n.coords || n.has_coords)
    && (n.key == null || /^network-\d+$/.test(String(n.key)));

/** #3083: su carpeta gemela de «Proyectos» (misma fila de mapared_proyects), como nodo de destino. */
export const gemelaDeProyectos = (n) => {
    if (!esCarpetaDeRed(n)) return null;
    const nombre = n.name ?? n.text_node ?? "";
    return { id: Number(n.id), key: `project-${n.id}`, name: nombre, text_node: nombre, classification: "project",
        parent_id: n.parent_id ?? null, is_layer: false, dialog: "folder", desdeRed: true };
};

/**
 * Destino de un alta. La carpeta elegida en el árbol (Proyectos) manda para esa alta; si no hay, con la barra
 * nueva se usa el proyecto activo. Sin ninguno → `{ proyecto: null, mensaje }`.
 * #3083: una carpeta elegida bajo «Red» manda igual, pero el alta va a su gemela de Proyectos (nace planeada)
 * y trae `aviso` para decirlo.
 */
export function destinoDibujo({ seleccion = null, activo = null, barraNueva = false } = {}) {
    if (esCarpetaDeRed(seleccion)) {
        const gemela = gemelaDeProyectos(seleccion);
        return { proyecto: gemela, origen: "red", aviso: avisoDibujoEnGemela(gemela.name) };
    }
    if (esCarpetaProyecto(seleccion) && seleccion.desdeRed) return { proyecto: seleccion, origen: "red", aviso: avisoDibujoEnGemela(seleccion.name) };
    if (esCarpetaProyecto(seleccion) && !seleccion.desdeActivo) return { proyecto: seleccion, origen: "arbol" };
    if (barraNueva) {
        const nodo = nodoDeProyecto(activo);
        if (nodo) return { proyecto: nodo, origen: "activo" };
        return { proyecto: null, mensaje: MENSAJE_SIN_PROYECTO };
    }
    return esCarpetaProyecto(seleccion) ? { proyecto: seleccion, origen: "arbol" } : { proyecto: null, mensaje: null };
}
