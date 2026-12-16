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
// #2860 — «Salida del splitter» = real_dbm del mismo cálculo que la ficha (mejor cliente + pérdida de su acometida).
export const salidaSplitterBarra = (c) => c?.real_dbm ?? null;
