// #3100 — conteos por capa y filtros de lo que hay dentro de las zonas elegidas (sin Vue ni Leaflet).

/** `sinDato`: la capa no tiene identificador fijo en los datos; se muestra apagada (nunca por nombre). */
export const CAPAS_CONTEO = Object.freeze([
    { capa: "olt", dialog: "site", nombre: "Sites" },
    { capa: "troncales", dialog: "route", nombre: "Rutas (troncales)" },
    { capa: "mufas", dialog: "junction_box", nombre: "Cajas de empalme" },
    { capa: "naps", dialog: "service_box", nombre: "Cajas de servicio" },
    { capa: "postes", dialog: "pole", nombre: "Postes" },
    { capa: "ductos", dialog: "ducto_tunel", nombre: "Ductos" },
    { capa: "fibra_oscura", nombre: "Fibra oscura", sinDato: true },
    { capa: "registros", nombre: "Registros", sinDato: true },
]);

/** Chips que aún no pueden filtrar, con el aviso que se le da a la persona. */
export const CHIPS_SIN_DATO = Object.freeze([
    { key: "tramo", label: "Tramo", aviso: "Los elementos todavía no tienen tramo asignado" },
    { key: "dueno", label: "De quién", aviso: "Los elementos todavía no tienen dueño registrado" },
    { key: "potencia", label: "Potencia en rango", aviso: "Los elementos todavía no tienen potencia capturada" },
]);

export const SIN_ESTADO = "sin_estado";

export const FILTROS_VACIOS = Object.freeze({ tipos: [], proyecto: null, estado: null, desde: null, hasta: null, hilos: null, puertosLibres: false });

export const hayFiltros = (f = {}) => !!(f.tipos?.length || f.proyecto != null || f.estado || f.desde || f.hasta || f.hilos != null || f.puertosLibres);

/** Filtros combinados (todos deben cumplirse). `fecha` es AAAA-MM-DD, así que se compara como texto. */
export const filtrarElementos = (elementos = [], f = FILTROS_VACIOS) => {
    const tipos = new Set(f.tipos ?? []);
    return elementos.filter(
        (e) =>
            (!tipos.size || tipos.has(e.dialog)) &&
            (f.proyecto == null || Number(e.project_id) === Number(f.proyecto)) &&
            (!f.estado || (e.estado_obra ?? SIN_ESTADO) === f.estado) &&
            (!f.desde || (!!e.fecha && e.fecha >= f.desde)) &&
            (!f.hasta || (!!e.fecha && e.fecha <= f.hasta)) &&
            (f.hilos == null || e.hilos === Number(f.hilos)) &&
            (!f.puertosLibres || e.puertos_libres > 0)
    );
};

/** Tamaños de fibra que hay entre los elementos, de menor a mayor. */
export const tamanosDeFibra = (elementos = []) =>
    [...new Set(elementos.map((e) => e.hilos).filter(Boolean))].sort((a, b) => a - b);

/** {capa: cuántos}; las capas sin dato quedan en null. */
export const contarPorCapa = (elementos = []) => {
    const porDialog = {};
    for (const e of elementos) porDialog[e.dialog] = (porDialog[e.dialog] ?? 0) + 1;
    return Object.fromEntries(CAPAS_CONTEO.map((c) => [c.capa, c.sinDato ? null : porDialog[c.dialog] ?? 0]));
};

export const claveDeElemento = (e) => `layer-${e.id}`;
