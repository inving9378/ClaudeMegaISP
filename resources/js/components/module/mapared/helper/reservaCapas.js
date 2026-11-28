// #2048 — lo oculto (Capas, árbol, filtros) sale del grupo agrupador: quitarlo solo del mapa no basta, porque
// el agrupador lo sigue contando en sus círculos con número. Mientras tanto espera aquí, fuera del mapa.
// Lógica pura (recibe el grupo y el mapa) para poder probarla en Node.

export const crearReserva = (grupo) => {
    const ocultas = new Set();
    const soltar = (capa, mapa) => {
        if (mapa?.hasLayer(capa)) mapa.removeLayer(capa);
    };
    return {
        /** Todo lo dibujado, a la vista o en reserva. */
        todas: () => [...grupo.getLayers(), ...ocultas],
        /** Saca del grupo lo oculto y regresa lo visible. Lo que no es del grupo ni de la reserva no se toca. */
        aplicar: (capa, visible, mapa) => {
            if (visible) {
                if (ocultas.delete(capa)) grupo.addLayer(capa);
                return;
            }
            if (!grupo.hasLayer(capa)) return;
            grupo.removeLayer(capa);
            soltar(capa, mapa);
            ocultas.add(capa);
        },
        /** #2082: una capa que entra al grupo mientras el mapa vuela puede quedarse sin dibujar: se vuelve a meter. */
        repintar: (capa) => {
            if (!grupo.hasLayer(capa) || capa._map) return;
            grupo.removeLayer(capa);
            grupo.addLayer(capa);
        },
        /** La capa deja de estar dibujada. */
        quitar: (capa, mapa) => {
            ocultas.delete(capa);
            grupo.removeLayer(capa);
            soltar(capa, mapa);
        },
    };
};
