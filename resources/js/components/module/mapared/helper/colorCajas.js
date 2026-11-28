// #1809 — colores de las cajas (NAP) por zona PON o por puerto de salida. UN solo lugar para la paleta.
// Los nombres son los de leaflet.awesome-markers (su fondo fijo se lee igual en modo claro y oscuro);
// `hex` es el mismo color para las muestras de la leyenda. «sinDato» = color neutro de cajas sin trazabilidad.
export const PALETA_CAJAS = [
    { marker: "red", hex: "#d63e2a" },
    { marker: "blue", hex: "#38a9dc" },
    { marker: "green", hex: "#72b026" },
    { marker: "purple", hex: "#d252b9" },
    { marker: "orange", hex: "#f69730" },
    { marker: "darkblue", hex: "#0067a3" },
    { marker: "darkgreen", hex: "#728224" },
    { marker: "darkpurple", hex: "#5b396b" },
    { marker: "cadetblue", hex: "#436978" },
    { marker: "pink", hex: "#ff8ed4" },
    { marker: "darkred", hex: "#a23336" },
    { marker: "lightgreen", hex: "#bbf970" },
];
export const COLOR_SIN_DATO = { marker: "gray", hex: "#575757" };

// Clave de color de una caja según el modo ("zona" | "puerto"); null = sin dato.
export const claveCaja = (traza, modo) => {
    if (!traza) return null;
    if (modo === "zona") return traza.zona || null;
    if (modo === "puerto" && traza.pon) {
        return `${traza.pon.olt ?? "OLT"} · tarjeta ${traza.pon.tarjeta ?? "?"} · PON ${traza.pon.puerto ?? "?"}`;
    }
    return null;
};

// Asignación estable: claves ordenadas (con orden natural) → posición en la paleta (módulo su largo).
export const asignarColores = (claves) => {
    const orden = [...new Set(claves)].sort((a, b) => a.localeCompare(b, "es", { numeric: true }));
    const mapa = {};
    orden.forEach((c, i) => (mapa[c] = PALETA_CAJAS[i % PALETA_CAJAS.length]));
    return mapa;
};

export const textoRuta = (traza) => {
    if (!traza?.pon) return "";
    const p = traza.pon;
    const ruta = p.ruta?.length ? ` · ruta: ${p.ruta.join(" → ")}` : "";
    return `sale de ${p.olt ?? "OLT"}, tarjeta ${p.tarjeta ?? "?"}, PON ${p.puerto ?? "?"}${ruta}`;
};

export const getTrazabilidadLote = async (ids, reintentos = 20) => {
    for (let i = 0; i < reintentos; i++) {
        try {
            const r = await axios.get("/mapa-red/api/cajas/trazabilidad-lote", { params: { ids } });
            if (!r.data?.pendiente) return r.data;
        } catch (e) {
            return null;
        }
        await new Promise((ok) => setTimeout(ok, 5000));
    }
    return null;
};
