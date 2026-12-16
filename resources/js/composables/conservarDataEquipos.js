// #2887 — al reemplazar los equipos con la respuesta del servidor, un equipo que llega sin
// `data.cuadricula` (u otras claves de disposición) no debe perderlas si el equipo previo las tenía.
const CLAVES = ["cuadricula", "columns", "rows", "buffer12", "colores_hilo", "fibras_abajo", "disposicion"];

export function conservarDataEquipos(previos, nuevos) {
    if (!Array.isArray(nuevos)) return [];
    if (!Array.isArray(previos) || !previos.length) return nuevos;
    const porId = new Map(previos.map((d) => [d?.id, d]));
    return nuevos.map((nuevo) => {
        const viejo = porId.get(nuevo?.id);
        if (!viejo?.data || typeof viejo.data !== "object") return nuevo;
        const faltantes = CLAVES.filter((k) => viejo.data[k] !== undefined && nuevo?.data?.[k] === undefined);
        if (!faltantes.length) return nuevo;
        const data = { ...(nuevo.data ?? {}) };
        faltantes.forEach((k) => (data[k] = viejo.data[k]));
        return { ...nuevo, data };
    });
}
