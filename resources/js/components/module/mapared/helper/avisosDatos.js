// #2667 — Avisos de las herramientas del menú Datos que actúan sobre el mapa sin abrir nada
// («Filtrar cajas de servicio con puertos libres», «Ocupación / salud», «Árbol derivado del nodo»).
// Antes cambiaban el mapa en silencio (o no cambiaban nada si no había datos) y parecía que no
// respondían. Cada uso ahora dice qué pasó y cómo apagarlo. Funciones puras: reciben conteos y
// devuelven { type, message, caption } para $q.notify.

const APAGAR = "Vuelve a usarlo desde el menú Datos para apagarlo.";

/** Cuenta cajas de servicio cargadas en el mapa: total, con puertos libres y con dato de ocupación/salud. */
export const contarCajas = (capas) => {
    const c = { total: 0, libres: 0, conOcupacion: 0, conSalud: 0 };
    capas?.eachLayer?.((l) => {
        const p = l?.properties;
        if (p?.dialog !== "service_box" || p.type !== "marker") return;
        c.total++;
        const o = p.ocupacion;
        if (o) {
            c.conOcupacion++;
            if (o.puertos_usados < o.puertos_totales) c.libres++;
        }
        if (p.salud) c.conSalud++;
    });
    return c;
};

export const avisoFiltroLibres = (activo, c) => {
    if (!activo) return { type: "info", message: "Filtro apagado: se muestran todas las cajas de servicio." };
    if (!c.total) {
        return { type: "warning", message: "No hay cajas de servicio en el mapa",
            caption: "Enciende las cajas de servicio en Capas para poder filtrarlas. El filtro queda activo. " + APAGAR };
    }
    if (!c.libres) {
        return { type: "warning", message: "No hay cajas con puertos libres",
            caption: `Ninguna de las ${c.total} cajas de servicio del mapa tiene puertos libres. ` + APAGAR };
    }
    return { type: "positive", message: `Filtro activo: ${c.libres} de ${c.total} cajas de servicio con puertos libres`, caption: APAGAR };
};

export const avisoVistaCajas = (vista, c, modoColor) => {
    const nombre = vista === "salud" ? "salud (señal)" : "ocupación de puertos";
    if (modoColor !== "semaforo") {
        return { type: "warning", message: `Vista de cajas: ${nombre}`,
            caption: "El color de las cajas está en otro modo. Elige «Ocupación / salud» en Capas → Color de cajas para verlo." };
    }
    if (!c.total) {
        return { type: "warning", message: "No hay cajas de servicio en el mapa",
            caption: "Enciende las cajas de servicio en Capas para ver su " + nombre + "." };
    }
    const conDato = vista === "salud" ? c.conSalud : c.conOcupacion;
    if (!conDato) {
        return { type: "warning", message: `No hay datos de ${nombre} para las cajas del mapa`,
            caption: "Las cajas conservan su color anterior." };
    }
    const otra = vista === "salud" ? "ocupación" : "salud";
    return { type: "positive", message: `Cajas de servicio coloreadas por ${nombre}`,
        caption: `${conDato} de ${c.total} cajas con dato. Vuelve a usarlo para ver ${otra}.` };
};

export const avisoArbolDerivado = (visible, hayNodo) => {
    if (!visible) return { type: "info", message: "Árbol derivado oculto." };
    if (!hayNodo) {
        return { type: "info", message: "Árbol derivado activo",
            caption: "Selecciona un nodo en el mapa: su red aparece al final del panel del árbol. " + APAGAR };
    }
    return { type: "positive", message: "Árbol derivado activo",
        caption: "La red del nodo seleccionado está al final del panel del árbol. " + APAGAR };
};
