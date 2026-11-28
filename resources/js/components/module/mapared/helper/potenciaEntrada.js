// #2087 — textos de la potencia de entrada de una caja (la calcula PresupuestoCajaService::entrada). Sin Vue.
const NOMBRES = { fibra: "Fibra", empalmes: "Empalmes", conectores: "Conectores y acometida", splitters: "Splitters" };

export const textoDbm = (v) => (v === null || v === undefined || Number.isNaN(Number(v)) ? null : `${Number(v).toFixed(2)} dBm`);

export const resumenEntrada = (p) => {
    if (!p) return null;
    const hay = textoDbm(p.entrada_dbm) !== null;
    const o = p.origen ?? null;
    return {
        valor: hay ? textoDbm(p.entrada_dbm) : "Sin dato",
        etiqueta: p.estado === "medida" ? "medida en la instalación" : hay ? "calculada desde la OLT" : "",
        motivo: p.motivo ?? null,
        calculada: p.estado === "medida" ? textoDbm(p.calculada_dbm) : null,
        origen: o
            ? [o.olt ? `OLT ${o.olt}` : "OLT sin nombre", o.tarjeta ? `tarjeta ${o.tarjeta}` : null, o.puerto ? `puerto ${o.puerto}` : null].filter(Boolean).join(" · ")
            : null,
        pon:
            o && textoDbm(o.potencia_dbm)
                ? `${textoDbm(o.potencia_dbm)} (${o.potencia_origen === "olt" ? "leída de la OLT" : "capturada en Presupuesto"})`
                : null,
        metros: p.metros === null || p.metros === undefined ? null : `${Math.round(p.metros).toLocaleString("es-MX")} m`,
        perdidas: (p.perdidas ?? []).map((x) => ({
            clave: x.tipo,
            nombre: NOMBRES[x.tipo] ?? x.tipo,
            detalle: x.tipo === "fibra" ? "" : x.relaciones?.length ? x.relaciones.join(" + ") : String(x.cantidad),
            db: `${Number(x.db).toFixed(2)} dB`,
        })),
        total: p.perdida_total_db === null || p.perdida_total_db === undefined ? null : `${Number(p.perdida_total_db).toFixed(2)} dB`,
    };
};
