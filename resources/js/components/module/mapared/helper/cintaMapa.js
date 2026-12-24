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
    { id: "vista", nombre: "Vista", pestana: "inicio", borde: "arriba", items: ["arbol", "descripciones", "pantalla", "historial"] },
    { id: "mostrador", nombre: "Mostrador", pestana: "inicio", borde: "izquierda", items: ["@ruta-cliente", "limpiar"] },
    { id: "zona", nombre: "Zona de trabajo", pestana: "proyecto", borde: "derecha", items: ["@proyecto", "@zonas", "cobertura"] },
    { id: "ayuda", nombre: "Exportar y ayuda", pestana: "inicio", borde: "arriba", items: ["exportar", "flujo", "atajos", "guia"] },
    { id: "dibujar", nombre: "Dibujar", pestana: "dibujar", borde: "arriba", items: ["poligono", "rectangulo", "circulo", "linea", "marcar", "borrar"] },
    { id: "trazar", nombre: "Trazar red", pestana: "dibujar", borde: "arriba", items: ["nap", "tipocable", "cable", "ducto", "trazar"] },
    { id: "alta", nombre: "Agregar elemento", pestana: "dibujar", borde: "arriba", items: Array.from({ length: 14 }, (_, i) => "alta" + i) },
    { id: "analizar", nombre: "Analizar", pestana: "filtros", borde: "arriba", items: ["filtrar", "salud", "jerarquia", "cadena", "pendientes", "revision"] },
    { id: "capas", nombre: "Capas", pestana: "capas", borde: "arriba", items: ["base"] },
];

export const acomodoFabrica = () => ({
    modo: "nombre", // "nombre" (icono y nombre) | "iconos"
    pestana: "inicio",
    grupos: Object.fromEntries(GRUPOS_CINTA.map((g) => [g.id, { borde: g.borde, filas: false }])),
});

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
    return base;
}

/** Acomodo que se pinta: en pantalla angosta la cinta es fija (todo arriba, solo iconos, sin filas). */
export function efectivo(estado, angosto) {
    if (!angosto) return estado;
    return {
        modo: "iconos",
        pestana: estado.pestana,
        grupos: Object.fromEntries(Object.keys(estado.grupos).map((id) => [id, { borde: "arriba", filas: false }])),
    };
}

export const ANCHO_ANGOSTO = 700;
export const esAngosto = (ancho) => ancho > 0 && ancho < ANCHO_ANGOSTO;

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
