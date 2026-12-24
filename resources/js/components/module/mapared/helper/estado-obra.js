// #3094 — estado de obra de un elemento del mapa (mismos valores que MapaRedLayer::ESTADOS_OBRA).
export const ESTADOS_OBRA = {
    planeado: "Planeado",
    en_ejecucion: "En ejecución",
    ejecutado: "Ejecutado",
    validado: "Validado",
};

export const textoEstadoObra = (estado) => ESTADOS_OBRA[estado] || "Sin definir";
