// #2305 — lógica pura del formulario de «Información» de caja (empalme y servicio). Sin Vue ni red,
// para probarla en Node (tests/Unit/js/cajaFormulario.harness.mjs).

const CAMPOS = ["name", "description", "color", "icon_color", "estado", "direccion"];

export const fichaDeCaja = (objeto) => {
    const d = objeto?.data ?? {};
    return {
        name: d.name ?? objeto?.name ?? "",
        description: d.description ?? "",
        estado: d.estado ?? "activo",
        direccion: d.direccion ?? "",
        color: objeto?.color ?? null,
        icon_color: objeto?.icon_color ?? null,
    };
};

// Foto NORMALIZADA para saber si hay cambios: «» y null son lo mismo; los colores no distinguen mayúsculas.
export const fotoDeCaja = (ficha) =>
    JSON.stringify(
        CAMPOS.map((c) => {
            const v = ficha?.[c];
            if (v === undefined || v === null || v === "") return null;
            return c === "color" || c === "icon_color" ? String(v).toLowerCase() : String(v);
        })
    );

// Lo que cambia en el objeto que se manda al PUT de siempre. `data` conserva todo lo demás (tipo, nivel, zonas…)
// y un color sin elegir no pisa el guardado.
export const cambiosDeCaja = (objeto, ficha) => ({
    data: { ...(objeto?.data ?? {}), name: ficha.name, description: ficha.description || null, estado: ficha.estado || "activo", direccion: ficha.direccion || null },
    color: ficha.color ?? objeto?.color ?? null,
    icon_color: ficha.icon_color ?? objeto?.icon_color ?? null,
});

// Tras guardar: el nodo del mapa (y su árbol) queda con lo nuevo sin recargar.
export const cambiosLocales = (objeto, cambios) => ({
    ...cambios,
    name: cambios.data.name,
    text_node: cambios.data.name,
    ...(objeto?.properties
        ? { properties: { ...objeto.properties, name: cambios.data.name, description: cambios.data.description } }
        : {}),
});

export const puntoDeCaja = (objeto) => {
    const num = (v) => (v === null || v === undefined || v === "" || Number.isNaN(Number(v)) ? null : Number(v));
    return { lat: num(objeto?.coords?.lat), lng: num(objeto?.coords?.lng) };
};

// Respuesta de GET /mapa-red/api/layers/{id}/resumen → filas de «Lo conectado» (null = no mostrar).
export const resumenConectado = (r) => {
    if (!r?.puertos || !r?.empalmes || !r?.clientes) return null;
    return [
        { etiqueta: "Puertos ocupados", valor: `${r.puertos.ocupados} de ${r.puertos.total}` },
        { etiqueta: "Empalmes", valor: String(r.empalmes.total) },
        { etiqueta: "Clientes", valor: `${r.clientes.total} (${r.clientes.activos} activos)` },
    ];
};
