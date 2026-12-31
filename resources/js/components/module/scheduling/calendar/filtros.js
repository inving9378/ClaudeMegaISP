// Scheduling › Calendario: funciones puras del componente CalendarIndex.vue (#4072).

// Cuántos filtros están aplicando (el número junto a «Filtros»): arreglos con elementos
// o valores que no sean null, undefined, "" ni false.
export function contarFiltros(filtros) {
    return Object.values(filtros || {}).filter((v) =>
        Array.isArray(v) ? v.length > 0 : v !== null && v !== undefined && v !== "" && v !== false
    ).length;
}
