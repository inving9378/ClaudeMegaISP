// #2535 (A2 de #2531) — proyecto activo en la pantalla del mapa: lógica pura (sin Vue) para probarla en Node.
// El servidor (A1, #2534) guarda el activo por usuario en GET|PUT /mapa-red/api/proyecto-activo.

// Con más de estas opciones la lista muestra buscador.
export const TOPE_SIN_BUSCADOR = 8;

export const TEXTO_SIN_PROYECTO = "Elige un proyecto";
export const MENSAJE_SIN_PROYECTO = "Elige en qué proyecto dibujar";
export const BOTON_ELEGIR = "Elegir proyecto";

/** Texto del chip de la barra. */
export const textoChip = (proyecto) => (proyecto?.name ? `Dibujando en: ${proyecto.name}` : TEXTO_SIN_PROYECTO);

/** Aviso de éxito tras guardar un elemento. */
export const mensajeGuardado = (proyecto) => (proyecto?.name ? `Guardado en ${proyecto.name}` : null);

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

/**
 * Destino de un alta. La carpeta elegida en el árbol (Proyectos) manda para esa alta; si no hay, con la barra
 * nueva se usa el proyecto activo. Sin ninguno → `{ proyecto: null, mensaje }`.
 */
export function destinoDibujo({ seleccion = null, activo = null, barraNueva = false } = {}) {
    if (esCarpetaProyecto(seleccion) && !seleccion.desdeActivo) return { proyecto: seleccion, origen: "arbol" };
    if (barraNueva) {
        const nodo = nodoDeProyecto(activo);
        if (nodo) return { proyecto: nodo, origen: "activo" };
        return { proyecto: null, mensaje: MENSAJE_SIN_PROYECTO };
    }
    return esCarpetaProyecto(seleccion) ? { proyecto: seleccion, origen: "arbol" } : { proyecto: null, mensaje: null };
}
