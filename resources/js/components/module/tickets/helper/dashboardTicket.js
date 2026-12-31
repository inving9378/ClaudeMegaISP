// Funciones puras de DashboardTicket.vue (sin Vue ni red), para poder probarlas con node --test.

// Fecha como AAAA-MM-DD (misma conversión que usaba el componente: ISO en UTC).
export const fechaIso = (d) => d.toISOString().slice(0, 10);

// Rango por defecto del dashboard: desde hace `dias` días hasta hoy.
export const rangoUltimosDias = (dias = 30, ahora = new Date()) => {
    const inicio = new Date(ahora.getTime());
    inicio.setDate(inicio.getDate() - dias);
    return [inicio, new Date(ahora.getTime())];
};

// Respuesta del servidor [{asignado, cantidad}] → etiquetas y serie de la gráfica.
// Devuelve null si no hay filas (el componente entonces no toca la gráfica).
export const etiquetasYSerie = (respuesta) => {
    if (!respuesta || respuesta.length === 0) return null;
    return {
        labels: respuesta.map((i) => i.asignado),
        series: respuesta.map((i) => i.cantidad),
    };
};
