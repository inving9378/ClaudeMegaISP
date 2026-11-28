// #2057 — GET /mapa-red/api/buscar?q=texto[&grupo=&page=] -> {resultados:[...], mas:[grupos con otra página]}
// #1517: cada búsqueda cancela la anterior; la cancelada devuelve {ok:false, cancelado:true}.
let controladorActual = null;

export const cancelarBusquedaEnMapa = () => {
    if (controladorActual) {
        controladorActual.abort();
        controladorActual = null;
    }
};

export const buscarEnMapa = async (q, extra = {}) => {
    cancelarBusquedaEnMapa();
    const controlador = new AbortController();
    controladorActual = controlador;
    try {
        const response = await axios.get(`/mapa-red/api/buscar`, {
            params: { q, ...extra },
            signal: controlador.signal,
        });
        return { ok: true, data: response.data };
    } catch (e) {
        if (axios.isCancel(e) || e?.code === "ERR_CANCELED") {
            return { ok: false, cancelado: true };
        }
        return {
            ok: false,
            message: e.response?.data?.message || "No se pudo completar la búsqueda.",
        };
    } finally {
        if (controladorActual === controlador) controladorActual = null;
    }
};
