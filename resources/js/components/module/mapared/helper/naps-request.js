// #3079 — con toda la red encendida (más de mil cajas) una sola URL con todos los ids daba 414 y ninguna caja tomaba
// su color; se piden por lotes que caben en la URL y se juntan (objeto por id). Si fallan todos, null como antes.
export const IDS_NAP_POR_PETICION = 300;
const porLotes = async (url, puertableType, ids) => {
    const lista = Array.isArray(ids) ? ids : [];
    const lotes = [];
    for (let i = 0; i < lista.length; i += IDS_NAP_POR_PETICION) lotes.push(lista.slice(i, i + IDS_NAP_POR_PETICION));
    const partes = await Promise.all(lotes.map((lote) =>
        axios.get(url, { params: { puertable_type: puertableType, ids: lote } }).then((r) => r.data ?? {}, () => null)));
    const buenas = partes.filter((d) => d !== null);
    return buenas.length ? Object.assign({}, ...buenas) : null;
};

// MR-20 (item roadmap #956) — ocupación de puertos por NAP en lote (D16).
export const getOcupacionLote = (puertableType, ids) => porLotes(`/mapa-red/api/naps/ocupacion-lote`, puertableType, ids);

// MR-21 (item roadmap #957/#9990489) — semáforo de salud por NAP (D17), alimentado por MultiOLT.
export const getSaludLote = (puertableType, ids) => porLotes(`/mapa-red/api/naps/salud-lote`, puertableType, ids);

// MR-21 (item roadmap #957, UI seguimiento #9990490) — dashboard de salud de una NAP (D17):
// semáforo, potencia promedio y tabla de ONUs.
export const getSalud = async (puertableType, puertableId) => {
    let data = null;
    await axios
        .get(`/mapa-red/api/naps/salud`, {
            params: { puertable_type: puertableType, puertable_id: puertableId },
        })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

// MR-21 (sesión 2026-10-09) — corrige a mano la potencia de instalación de un NAP (se
// autocaptura sola con la primera lectura real; esto es solo para corregirla).
export const actualizarPotenciaInstalacion = async (layerId, potenciaDbm) => {
    try {
        const response = await axios.put(`/mapa-red/api/naps/${layerId}/potencia-instalacion`, {
            potencia_instalacion_dbm: potenciaDbm,
        });
        return { ok: true, data: response.data };
    } catch (e) {
        return {
            ok: false,
            message: e?.response?.data?.message || "No se pudo guardar la potencia de instalación.",
        };
    }
};
