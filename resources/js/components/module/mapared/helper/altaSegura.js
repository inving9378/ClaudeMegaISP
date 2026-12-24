// #3211 — guardado de un alta con tiempo límite, «Reintentar» y sin duplicados (lógica pura, probada en Node).

/** El guardado normal tarda menos de un segundo; pasado este tiempo se avisa y se ofrece reintentar. */
export const ESPERA_MAXIMA_GUARDADO_MS = 30000;

/** Identifica un alta: reintentar manda la misma clave y el servidor no la crea dos veces. */
export const nuevaClaveAlta = () => `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;

/** Texto para quien guarda, según cómo falló la petición. */
export const mensajeFallaGuardado = (error) => {
    const respuesta = error?.response;
    const errores = respuesta?.data?.errors ? Object.values(respuesta.data.errors).flat() : [];
    if (errores[0]) return errores[0];
    if (respuesta?.status && respuesta.status < 500 && respuesta.data?.message) return respuesta.data.message;
    if (error?.code === "ECONNABORTED") return "El servidor tardó demasiado en responder. Reintenta: no se va a duplicar.";
    if (!respuesta) return "No hubo respuesta del servidor. Revisa la conexión y reintenta.";
    return "El servidor no pudo guardar. Reintenta en unos segundos.";
};

/** Mientras hay un guardado en curso, otro clic no hace nada (devuelve undefined). */
export const unaALaVez = (tarea) => {
    let enCurso = false;
    return async (...args) => {
        if (enCurso) return undefined;
        enCurso = true;
        try {
            return await tarea(...args);
        } finally {
            enCurso = false;
        }
    };
};
