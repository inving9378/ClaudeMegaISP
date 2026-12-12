// #2834 (F3b de #2808) — textos de la ficha «Potencia de la caja». Solo formatea lo que entrega
// PotenciaCajaCalculoService (GET /mapa-red/api/service-box/{id}/potencia-calculo); no calcula ninguna pérdida.
const NOMBRES = { olt: "OLT y latiguillo", fibra: "Fibra", empalmes: "Empalmes", conectores: "Conectores", splitters: "Splitters", acometida: "Acometida" };
const ESTADOS = {
    verde: { texto: "En rango", color: "positive" },
    ambar: { texto: "Atención", color: "warning" },
    rojo: { texto: "Fuera de rango", color: "negative" },
};
const ORIGEN_OLT = { olt: "leída de la OLT", captura: "capturada en Presupuesto", catalogo: "del catálogo" };

export const dbm = (v) => (v === null || v === undefined || Number.isNaN(Number(v)) ? "Sin dato" : `${Number(v).toFixed(1)} dBm`);
const db = (v) => `${Number(v).toFixed(2)} dB`;

export const urlPotenciaCalculo = (layerId) => `/mapa-red/api/service-box/${layerId}/potencia-calculo`;

export const resumenFicha = (d) => {
    if (!d) return null;
    const estado = ESTADOS[d.semaforo] ?? { texto: "Sin datos suficientes", color: "grey" };
    const filas = Object.entries(d.desglose?.filas ?? {}).map(([k, v]) => ({ clave: k, nombre: NOMBRES[k] ?? k, db: db(v) }));
    const peor = d.peor_cliente;
    return {
        estado,
        esperada: dbm(d.esperada_dbm),
        real: dbm(d.real_dbm),
        diferencia: d.diferencia_db === null || d.diferencia_db === undefined ? null : `${d.diferencia_db > 0 ? "+" : ""}${Number(d.diferencia_db).toFixed(1)} dB`,
        olt: `${dbm(d.origen_olt?.dbm)} · ${ORIGEN_OLT[d.origen_olt?.origen] ?? d.origen_olt?.origen ?? ""}`,
        inicial: d.desglose?.potencia_inicial_dbm == null ? null : dbm(d.desglose.potencia_inicial_dbm),
        filas,
        total: filas.length ? db(d.desglose.total_db) : null,
        mejor: d.mejor_cliente
            ? `Cliente ${d.mejor_cliente.client_id}: Rx ${dbm(d.mejor_cliente.rx_dbm)} + acometida ${db(d.mejor_cliente.acometida_db)} (${d.mejor_cliente.acometida_origen})`
            : null,
        peor: peor ? `Cliente ${peor.client_id}: Rx ${dbm(peor.rx_dbm)}` : null,
        leyenda: leyenda(d.tolerancias_db),
        conLectura: d.clientes_con_lectura ?? 0,
        faltantes: (d.faltantes ?? []).map((f) => f.motivo),
        sinDatos: d.esperada_dbm == null && d.real_dbm == null,
    };
};

// #2835 (F3c) — leyenda del semáforo con las tolerancias del catálogo (desviacion_verde_db / desviacion_ambar_db).
export const leyenda = (t) => {
    if (!t || t.verde == null || t.ambar == null) return null;
    const n = (v) => Number(v).toFixed(1).replace(/\.0$/, "");
    return `En rango: hasta ${n(t.verde)} dB de diferencia · Atención: hasta ${n(t.ambar)} dB · Fuera de rango: más de ${n(t.ambar)} dB`;
};
