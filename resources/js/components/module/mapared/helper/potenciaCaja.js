// #2790 — potencia de la caja de servicio = MEJOR cliente (lectura más alta); el peor queda como dato secundario.
// Una sola definición para la vista Banderas y la vista vieja.

export const colorPotencia = (v) => {
    if (v == null) return "";
    return v <= -27 ? "text-negative" : v <= -24 ? "text-warning" : "";
};

export const valorChip = (p) => p?.cliente_mas_fuerte_dbm ?? p?.salida_splitter_dbm ?? null;

export const leyendaChip = (p, idCliente = null) => {
    if (p?.cliente_mas_fuerte_dbm == null) return "salida del splitter";
    return idCliente ? `Mejor cliente · ID ${idCliente}` : "Mejor cliente";
};

// Dato secundario: el peor cliente, con su color de aviso.
export const peorCliente = (p) => {
    const v = p?.cliente_mas_debil_dbm ?? null;
    return v == null ? null : { dbm: v, color: colorPotencia(v) };
};

// #2807 — barra de la Charola: solo «Esperada» (cálculo único de F1) y «Salida del splitter».
export const esperadaBarra = (c) => c?.esperada_dbm ?? null;
// #3380 — textos genéricos por código de motivo (los da potencia-calculo cuando la esperada no sale exacta).
const MOTIVOS_ESPERADA = {
    falta_splitter: "Falta el splitter",
    sin_camino_pon: "Sin camino a un PON",
    caja_fuera_de_ruta: "La caja no está en la ruta del PON",
    tramo_sin_longitud: "Tramo sin longitud",
    sin_catalogo: "Falta un dato del catálogo",
};
// Texto de la barra cuando no hay esperada exacta: «≤ -20.1 dBm (cota) · Falta el splitter» o solo el motivo.
export const esperadaBarraTexto = (c) => {
    if (c?.esperada_dbm != null) return `${Number(c.esperada_dbm).toFixed(1)} dBm`;
    const motivo = MOTIVOS_ESPERADA[c?.esperada_motivo] ?? "Sin datos suficientes";
    return c?.esperada_cota_dbm != null ? `≤ ${Number(c.esperada_cota_dbm).toFixed(1)} dBm (cota) · ${motivo}` : motivo;
};
// #2860 — «Salida del splitter» = real_dbm del mismo cálculo que la ficha (mejor cliente + pérdida de su acometida).
export const salidaSplitterBarra = (c) => c?.real_dbm ?? null;
