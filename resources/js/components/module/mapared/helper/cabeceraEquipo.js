// #1671 — regla única de la cabecera de acciones de un equipo del mapa (ODF, router, switch, OLT, panel).
// Pura: sin imports de la app. Devuelve la lista ORDENADA de acciones visibles:
//   «ver» primero · «editar» · el resto (aviso de U, intercambiar vista, ligar OLT, acercar) · «eliminar» al final.
// Sin permiso de edición no hay «editar», «intercambiar» ni «eliminar».

export const ACCION = Object.freeze({
    VER: "ver",
    EDITAR: "editar",
    AVISO_U: "aviso-u",
    INTERCAMBIAR: "intercambiar",
    LIGAR_OLT: "ligar-olt",
    ACERCAR: "acercar",
    MOVER: "mover",
    AGREGAR_PUERTOS: "agregar-puertos",
    ELIMINAR: "eliminar",
});

/** Tipos con formulario de edición propio (el formulario trae su botón). */
export const TIPOS_CON_FORMULARIO = ["router", "switch", "organizer", "olt", "splitter"];

/**
 * variante «placa» (por defecto): cabecera de la placa del rack.
 * variante «lista» (#1676): cabecera de las listas de equipos (rack y cajas). Misma regla de orden, sin las acciones
 * que solo existen en la placa (aviso de U, ligar OLT, acercar) y con la propia de la lista (agregar puertos de la OLT);
 * «intercambiar» sirve también al splitter («Invertir»).
 */
export function accionesCabecera({ tipo, hasEdit = false, avisoU = false, variante = "placa", movible = false } = {}) {
    if (variante === "lista") {
        const l = [ACCION.VER];
        if (hasEdit && TIPOS_CON_FORMULARIO.includes(tipo)) l.push(ACCION.EDITAR);
        if (hasEdit && tipo === "olt") l.push(ACCION.AGREGAR_PUERTOS);
        if (hasEdit && (tipo === "organizer" || tipo === "splitter")) l.push(ACCION.INTERCAMBIAR);
        if (hasEdit) l.push(ACCION.ELIMINAR);
        return l;
    }
    const a = [ACCION.VER];
    if (hasEdit && TIPOS_CON_FORMULARIO.includes(tipo)) a.push(ACCION.EDITAR);
    if (avisoU) a.push(ACCION.AVISO_U);
    if (hasEdit && tipo === "organizer") a.push(ACCION.INTERCAMBIAR);
    if (tipo === "olt") a.push(ACCION.LIGAR_OLT);
    if (hasEdit && movible) a.push(ACCION.MOVER); // #2182: solo la placa del rack del site
    a.push(ACCION.ACERCAR);
    if (hasEdit) a.push(ACCION.ELIMINAR);
    return a;
}
