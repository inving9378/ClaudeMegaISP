// Cada request devuelve `{ datos, error }`: nunca lanza, para que el bloque
// pueda mostrar «No se pudo cargar» en vez de quedarse en blanco (#3675).
const pedir = async (url) => {
    try {
        const response = await axios["post"](url, {});
        return { datos: response.data, error: false };
    } catch (e) {
        return { datos: null, error: true };
    }
};

// Estado visible de un bloque: cargando | error | vacio | listo.
export const estadoBloque = (cargando, error, datos) => {
    if (cargando) return "cargando";
    if (error) return "error";
    const vacio =
        datos == null ||
        (Array.isArray(datos) ? datos.length === 0 : typeof datos === "object" && Object.keys(datos).length === 0);
    return vacio ? "vacio" : "listo";
};

export const requestHomeStatisticsForTarjetsByStatus = () => pedir(`/get-home-statistics-for-tarjets-by-status-c`);
export const requestStatisticsForTextCardInDashBoard = () => pedir(`/get-home-statistics-for-text-card-in-dashboard-c`);
export const requestStatsClientCardInDashBoard = () => pedir(`/get-stats-client-card-in-dashboard-c`);
export const requestStatsTicketCardInDashBoard = () => pedir(`/get-stats-ticket-card-in-dashboard-c`);
export const requestStatsFinanceCardInDashBoard = () => pedir(`/get-stats-finance-card-in-dashboard-c`);
// FAC-11 (#519): indicadores de facturación (mismo permiso que el bloque de Finanzas).
export const requestStatsFacturacionCardInDashBoard = () => pedir(`/get-stats-facturacion-card-in-dashboard-c`);
export const requestStatsServerCardInDashBoard = () => pedir(`/get-stats-server-card-in-dashboard-c`);
