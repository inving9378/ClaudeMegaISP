import { ESPERA_MAXIMA_BUSQUEDA_MS, TARDO_DEMASIADO } from "./estadoBusqueda.js";

// #2057 — GET /mapa-red/api/buscar?q=texto[&grupo=&page=] -> {resultados:[...], mas:[grupos con otra página]}
// #1517: cada búsqueda cancela la anterior; la cancelada devuelve {ok:false, cancelado:true}.
// #2654: la cancelación es por canal (extra.canal, default "general") para que un campo no le cancele
// la búsqueda a otro (p. ej. «Ruta de un cliente» vs. el buscador general) y le deje la ruedita girando.
const controladores = new Map();

export const cancelarBusquedaEnMapa = (canal = "general") => {
    const controlador = controladores.get(canal);
    if (controlador) {
        controlador.abort();
        controladores.delete(canal);
    }
};

export const buscarEnMapa = async (q, extra = {}) => {
    const { canal = "general", ...params } = extra;
    cancelarBusquedaEnMapa(canal);
    const controlador = new AbortController();
    controladores.set(canal, controlador);
    try {
        const response = await axios.get(`/mapa-red/api/buscar`, {
            params: { q, ...params },
            signal: controlador.signal,
            timeout: ESPERA_MAXIMA_BUSQUEDA_MS, // #3210: nunca «Buscando…» para siempre
        });
        return { ok: true, data: response.data };
    } catch (e) {
        if (axios.isCancel(e) || e?.code === "ERR_CANCELED") {
            return { ok: false, cancelado: true };
        }
        return {
            ok: false,
            message: ["ECONNABORTED", "ETIMEDOUT"].includes(e?.code)
                ? TARDO_DEMASIADO
                : e.response?.data?.message || "No se pudo completar la búsqueda.",
        };
    } finally {
        if (controladores.get(canal) === controlador) controladores.delete(canal);
    }
};
