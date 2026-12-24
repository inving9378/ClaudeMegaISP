// #3206 — estado de una charola de la caja de servicio mientras se leen sus datos.

/** Con la máquina cargada la lectura puede tardar; pasado este tiempo se ofrece reintentar. */
export const ESPERA_MAXIMA_CAJA_MS = 45000;

/** Sin permiso o sin caja: la vista nueva no aplica y queda la del modelo existente. Lo demás es una falla. */
export const sinVistaNueva = (error) => [403, 404].includes(error?.response?.status);

/** 'lista' | 'cargando' | 'error'. Fuera de una charola no hay nada que esperar. */
export const estadoCharola = ({ esCharola, completaLista, configCargada, error }) => {
    if (!esCharola) return "lista";
    if (error) return "error";
    return completaLista && configCargada ? "lista" : "cargando";
};

/** #3227 — sin la lectura completa y la configuración no se monta ninguna tira de drops (ni vieja ni nueva). */
export const datosCajaListos = ({ completaLista, configCargada, error }) => !!completaLista && !!configCargada && !error;
