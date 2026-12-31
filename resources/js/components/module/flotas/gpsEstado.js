// Etiquetas y colores del estado GPS de una unidad. Los usan el mapa (FleetMap) y el tablero (FleetDashboard).
export const GPS_COLORES = { moving: '#22c55e', stopped: '#f59e0b', idle: '#9ca3af', offline: '#ef4444' };
export const GPS_ETIQUETAS = { moving: 'En movimiento', stopped: 'Detenido', idle: 'Inactivo', offline: 'Sin señal' };
export const GPS_ESTADOS = Object.keys(GPS_ETIQUETAS);
