// #3061 — Halo de potencia de las cajas de servicio: estados en lote desde
// GET /mapa-red/api/service-box/potencia-halo?ids=1,2,3 (máx 300, #3059).
// Un fallo del endpoint nunca rompe el mapa: la caja queda sin halo de estado (gris).

const CLAVE_SOLO_ALERTAS = "mapared.halo_solo_alertas";
const MAX_IDS = 300;
const estados = new Map(); // id -> estado
const pedidos = new Set(); // ids ya pedidos (o en vuelo)

/** Ajuste HALO_SOLO_ALERTAS (por navegador). Default true: solo se dibuja el halo en atención/fuera de rango. */
export const getHaloSoloAlertas = () => {
    try {
        const v = window.localStorage.getItem(CLAVE_SOLO_ALERTAS);
        return v === null ? true : v === "1";
    } catch (e) {
        return true;
    }
};

export const setHaloSoloAlertas = (valor) => {
    try {
        window.localStorage.setItem(CLAVE_SOLO_ALERTAS, valor ? "1" : "0");
    } catch (e) { /* sin persistencia */ }
};

export const estadoHaloCaja = (id) => estados.get(Number(id)) ?? null;

/** Pide (en lotes de 300) los estados de las cajas aún no pedidas. Devuelve los ids que recibieron estado. */
export const cargarHalos = async (axios, ids) => {
    const nuevos = [...new Set(ids.map(Number).filter((n) => n > 0))].filter((n) => !pedidos.has(n));
    nuevos.forEach((n) => pedidos.add(n));
    const recibidos = [];
    for (let i = 0; i < nuevos.length; i += MAX_IDS) {
        const lote = nuevos.slice(i, i + MAX_IDS);
        try {
            const r = await axios.get("/mapa-red/api/service-box/potencia-halo", { params: { ids: lote.join(",") } });
            Object.entries(r.data?.estados ?? {}).forEach(([id, e]) => {
                estados.set(Number(id), e);
                recibidos.push(Number(id));
            });
        } catch (e) {
            lote.forEach((n) => pedidos.delete(n)); // se reintenta en el próximo encuadre
        }
    }
    return recibidos;
};
