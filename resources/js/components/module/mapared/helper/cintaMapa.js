// #3088 — cinta de herramientas del Mapa de Red: lógica pura (sin Vue) de pestañas, grupos, acomodo y preferencia.
// Los botones salen del catálogo de `guiaHerramientas.js`; aquí solo se dice en qué grupo va cada uno.

export const PESTANAS = [
    { id: "inicio", nombre: "Inicio" },
    { id: "dibujar", nombre: "Dibujar" },
    { id: "filtros", nombre: "Filtros" },
    { id: "capas", nombre: "Capas" },
    { id: "proyecto", nombre: "Proyecto" },
];

export const BORDES = [
    { id: "arriba", nombre: "Arriba", icono: "keyboard_arrow_up" },
    { id: "izquierda", nombre: "Izquierda", icono: "keyboard_arrow_left" },
    { id: "derecha", nombre: "Derecha", icono: "keyboard_arrow_right" },
    { id: "abajo", nombre: "Abajo", icono: "keyboard_arrow_down" },
];

// `items`: ids de HERRAMIENTAS. Piezas especiales que pinta la cinta: "arbol", "guia", "base", "@ruta-cliente", "@proyecto", "@zonas".
export const GRUPOS_CINTA = [
    { id: "vista", nombre: "Ver", pestana: "inicio", borde: "arriba", items: ["arbol", "descripciones", "pantalla", "historial"] },
    { id: "mostrador", nombre: "Mostrador", pestana: "inicio", borde: "izquierda", items: ["@ruta-cliente", "limpiar"] },
    { id: "zona", nombre: "Zona de trabajo", pestana: "proyecto", borde: "arriba", items: ["@proyecto", "@zonas", "cobertura"] },
    { id: "ayuda", nombre: "Exportar y ayuda", pestana: "inicio", borde: "arriba", items: ["exportar", "flujo", "atajos", "guia"] },
    { id: "dibujar", nombre: "Dibujar", pestana: "dibujar", borde: "arriba", items: ["poligono", "rectangulo", "circulo", "linea", "marcar", "borrar"] },
    { id: "trazar", nombre: "Trazar red", pestana: "dibujar", borde: "arriba", items: ["nap", "tipocable", "cable", "ducto", "trazar"] },
    { id: "alta", nombre: "Agregar elemento", pestana: "dibujar", borde: "arriba", items: Array.from({ length: 14 }, (_, i) => "alta" + i) },
    { id: "analizar", nombre: "Analizar", pestana: "filtros", borde: "arriba", items: ["filtrar", "salud", "jerarquia", "cadena", "pendientes", "revision"] },
    { id: "capas", nombre: "Capas", pestana: "capas", borde: "arriba", items: ["base"] },
];

// #3021/#3488: las secciones (pestañas) que se pueden jalar y dejar fijas bajo la barra, varias a la vez.
// Cada sección fija agrupa los grupos de su pestaña; los grupos de una sección no se encaman con los de otra.
export const SECCIONES_FIJABLES = { dibujar: ["dibujar", "trazar", "alta"], filtros: ["analizar"] };
export const FIJABLES = SECCIONES_FIJABLES.dibujar; // compat: grupos de la sección «dibujar»

export const acomodoFabrica = () => ({
    modo: "nombre", // "nombre" (icono y nombre) | "iconos"
    pestana: "inicio",
    fijadas: [], // ids de SECCIONES_FIJABLES fijas bajo la barra
    fijada: false, // derivado: «dibujar» está fija (compat con la barra actual)
    grupos: Object.fromEntries(GRUPOS_CINTA.map((g) => [g.id, { borde: g.borde, filas: false }])),
});

const conFijadas = (estado, fijadas) => ({ ...estado, fijadas, fijada: fijadas.includes("dibujar") });
const validas = (ids) => Object.keys(SECCIONES_FIJABLES).filter((id) => ids.includes(id));

/** Preferencia guardada (cualquier cosa, incluso dañada) → estado completo y válido. */
export function normalizar(crudo) {
    const base = acomodoFabrica();
    if (!crudo || typeof crudo !== "object") return base;
    if (crudo.modo === "iconos") base.modo = "iconos";
    if (PESTANAS.some((p) => p.id === crudo.pestana)) base.pestana = crudo.pestana;
    for (const [id, g] of Object.entries(base.grupos)) {
        const guardado = crudo.grupos?.[id];
        if (BORDES.some((b) => b.id === guardado?.borde)) g.borde = guardado.borde;
        if (guardado?.filas === true) g.filas = true;
    }
    // preferencia antigua `fijada: true` = ['dibujar']
    const ids = Array.isArray(crudo.fijadas) ? crudo.fijadas : crudo.fijada === true ? ["dibujar"] : [];
    return validas(ids).reduce((e, id) => fijar(e, id), base);
}

/** Deja una sección fija bajo la barra; su pestaña ya no tiene nada propio que mostrar. */
export function fijar(estado, id = "dibujar") {
    if (!SECCIONES_FIJABLES[id]) return estado;
    const fijadas = validas([...(estado.fijadas ?? []), id]);
    return { ...conFijadas(estado, fijadas), pestana: estado.pestana === id ? "inicio" : estado.pestana };
}

/** «Regresar a la barra»: la sección vuelve a su pestaña, abierta. */
export const regresar = (estado, id = "dibujar") => ({ ...conFijadas(estado, (estado.fijadas ?? []).filter((x) => x !== id)), pestana: id });

/** «Cerrar»: se recoge sin cambiar de pestaña. */
export const cerrarFijada = (estado, id = "dibujar") => conFijadas(estado, (estado.fijadas ?? []).filter((x) => x !== id));

/** Sección fija a la que pertenece un grupo (o null). */
const seccionDeGrupo = (g, vista) => (vista.fijadas ?? []).find((id) => SECCIONES_FIJABLES[id].includes(g.id)) ?? null;

/** Dónde se pinta un grupo: "fijada" («dibujar»), "fijada-<sección>" (otras) o su borde. */
export function zonaDeGrupo(g, vista) {
    const sec = seccionDeGrupo(g, vista);
    if (!sec) return vista.grupos[g.id].borde;
    return sec === "dibujar" ? "fijada" : "fijada-" + sec;
}

/** Arriba solo se ven los grupos de la pestaña activa; los fijados, de los lados y de abajo, siempre. */
export const grupoVisible = (g, vista) => zonaDeGrupo(g, vista) !== "arriba" || g.pestana === vista.pestana;

/** Acomodo que se pinta: en pantalla angosta la cinta es fija (todo arriba, solo iconos, sin filas). */
export function efectivo(estado, angosto) {
    if (!angosto) return estado;
    return {
        modo: "iconos",
        pestana: estado.pestana,
        fijadas: [],
        fijada: false, // en celular la sección fija taparía casi todo el mapa
        grupos: Object.fromEntries(Object.keys(estado.grupos).map((id) => [id, { borde: "arriba", filas: false }])),
    };
}

export const ANCHO_ANGOSTO = 700;
export const esAngosto = (ancho) => ancho > 0 && ancho < ANCHO_ANGOSTO;

// #4146: la barra pasa a modo compacto (solo iconos con globo, sin etiquetas de grupo) según SU ancho, no el de la ventana.
export const ANCHO_COMPACTO = 800;
export const esCompacta = (ancho, umbral = ANCHO_COMPACTO) => ancho > 0 && ancho < umbral;

const clave = (usuario) => `mapared.cinta.${usuario || "anonimo"}`;

export function leerCinta(usuario, almacen = globalThis.localStorage) {
    try {
        return normalizar(JSON.parse(almacen.getItem(clave(usuario))));
    } catch {
        return acomodoFabrica();
    }
}

export function guardarCinta(usuario, estado, almacen = globalThis.localStorage) {
    try {
        almacen.setItem(clave(usuario), JSON.stringify(estado));
    } catch {
        // sin almacenamiento (modo privado o lleno): la cinta sigue funcionando, solo no se recuerda
    }
}

// #4266: cabecera de la cinta en un solo renglón. Si lo que necesita no cabe, el buscador pasa a lupa;
// si aun así no cabe (restando lo que ahorra la lupa), «Rutas» queda solo con su icono.
export function compactoCabecera(anchoDisponible, anchoNecesario, ahorroLupa = 0) {
    const apretada = anchoNecesario > anchoDisponible + 1;
    return {
        buscador: apretada ? 'lupa' : 'normal',
        rutasSoloIcono: apretada && anchoNecesario - ahorroLupa > anchoDisponible + 1,
    };
}
