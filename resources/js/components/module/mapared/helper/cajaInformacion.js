// #1698 (S3) — lógica pura de la pestaña Información de la «Caja de servicio». Sin Vue ni red,
// para probarla en Node con la fixture ficticia. El contrato de vista está en docs/mapared/caja-servicio.md.

// Una URL por acción (contrato de API de S1; la guardia ajusta al integrar si cambia).
export const urlTroncalesCercanas = (layerId) => `/mapa-red/api/cajas/${layerId}/troncales-cercanas`;
export const urlAgregarEntrada = (layerId) => `/mapa-red/api/cajas/${layerId}/entradas`;

export const LADOS_ENTRADA = [
    { valor: "izquierda", etiqueta: "Izquierda" },
    { valor: "derecha", etiqueta: "Derecha" },
    { valor: "arriba", etiqueta: "Arriba" },
    { valor: "abajo", etiqueta: "Abajo" },
];

const textoOVacio = (v) => (v === null || v === undefined || String(v).trim() === "" ? "—" : String(v));

// Filas de la ficha; lo que el contrato aún no trae se muestra «—», sin inventar.
export const filasFicha = (vista, tipo) => {
    const c = vista?.caja ?? {};
    const f = vista?.ficha ?? {};
    const sinDistrito = c.distrito === undefined || c.zona === undefined;
    return [
        { clave: "tipo", etiqueta: "Tipo", valor: textoOVacio(tipo?.etiqueta) },
        { clave: "nomenclatura", etiqueta: "Nomenclatura", valor: textoOVacio(c.codigo) },
        { clave: "distrito_zona", etiqueta: "Distrito · zona", valor: sinDistrito ? "—" : `D${c.distrito} · Z${c.zona}` },
        { clave: "caja", etiqueta: "Caja", valor: textoOVacio(c.caja) },
        { clave: "modelo", etiqueta: "Modelo", valor: textoOVacio(f.modelo) },
        { clave: "ubicacion", etiqueta: "Ubicación", valor: textoOVacio(f.ubicacion) },
        { clave: "estado", etiqueta: "Estado", valor: textoOVacio(f.estado) },
        { clave: "splitters", etiqueta: "Splitters", valor: String((vista?.splitters ?? []).length) },
    ];
};

export const textoDistancia = (m) => {
    if (m === null || m === undefined || Number.isNaN(Number(m))) return "—";
    const n = Number(m);
    return n >= 1000 ? `${(n / 1000).toFixed(2)} km` : `${Math.round(n)} m`;
};

export const filasEntradas = (vista) =>
    (vista?.entradas ?? []).map((e) => ({
        id: e.id,
        ruta: textoOVacio(e.ruta),
        lado: LADOS_ENTRADA.find((l) => l.valor === e.lado)?.etiqueta ?? "—",
        troncal: textoOVacio(e.troncal_cercana?.nombre ?? e.ruta),
        distancia: textoDistancia(e.troncal_cercana?.distancia_m ?? e.distancia_m),
        buffers: (e.buffers ?? []).length,
    }));

// Barras por troncal: de línea / fusionados / a splitter / cortes. Un hilo con `splitter_id`
// cuenta como «a splitter» (aunque su estado sea fusionado); el corte manda sobre todo.
export const barrasHilosPorEntrada = (vista) => {
    const buffers = new Map((vista?.buffers ?? []).map((b) => [b.id, b]));
    return (vista?.entradas ?? []).map((e) => {
        const r = { entrada_id: e.id, ruta: textoOVacio(e.ruta), de_linea: 0, fusionados: 0, a_splitter: 0, cortes: 0, total: 0 };
        (vista?.hilos ?? []).forEach((h) => {
            if (buffers.get(h.buffer_id)?.entrada_id !== e.id) return;
            r.total++;
            if (h.estado === "corte") r.cortes++;
            else if (h.splitter_id) r.a_splitter++;
            else if (h.estado === "fusionado") r.fusionados++;
            else r.de_linea++;
        });
        const pct = (n) => (r.total ? Math.round((n / r.total) * 1000) / 10 : 0);
        return { ...r, pct: { de_linea: pct(r.de_linea), fusionados: pct(r.fusionados), a_splitter: pct(r.a_splitter), cortes: pct(r.cortes) } };
    });
};

// Resumen por charola + aviso de fusiones sin charola (hilo fusionado/a splitter cuyo buffer no está en ninguna).
export const resumenCharolas = (vista) => {
    const buffers = new Map((vista?.buffers ?? []).map((b) => [b.id, b]));
    const usadas = new Map();
    const sinCharola = [];
    (vista?.hilos ?? []).forEach((h) => {
        if (h.estado !== "fusionado" && !h.splitter_id) return;
        const cs = buffers.get(h.buffer_id)?.charolas ?? [];
        if (!cs.length) sinCharola.push(h.id);
        cs.forEach((c) => usadas.set(c, (usadas.get(c) ?? 0) + 1));
    });
    const filas = (vista?.charolas ?? []).map((c) => ({
        id: c.id,
        numero: c.numero,
        capacidad: c.capacidad,
        usadas: usadas.get(c.id) ?? 0,
        splitters: (vista?.splitters ?? []).filter((s) => s.charola_id === c.id).length,
    }));
    return {
        filas,
        sin_charola: sinCharola.length,
        aviso: sinCharola.length ? `${sinCharola.length} fusión(es) sin charola asignada` : null,
    };
};
