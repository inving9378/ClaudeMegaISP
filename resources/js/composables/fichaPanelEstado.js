// Lógica pura de la ficha lateral del Mapa de red (#1995): límites del ancho al arrastrar y
// lectura/escritura segura de las preferencias guardadas por usuario (vista «mapared_ficha»).
export const ANCHO_MIN = 280;
export const ANCHO_MAX = 640;
export const ANCHO_INICIAL = 340;
// El mapa conserva al menos esto de ancho: con una ventana chica la ficha no puede comérselo.
export const MAPA_MIN = 420;
export const ANCHO_PESTANA = 28;

// Ancho permitido para `ancho` dentro de una ventana de `ventana` px.
export const limitarAncho = (ancho, ventana = 1366) => {
    const n = ancho === null || ancho === "" ? NaN : Number(ancho);
    const base = Number.isFinite(n) ? n : ANCHO_INICIAL;
    const tope = Math.max(ANCHO_MIN, Math.min(ANCHO_MAX, Number(ventana) - MAPA_MIN));
    return Math.round(Math.min(tope, Math.max(ANCHO_MIN, base)));
};

// Arrastre del borde izquierdo: la ficha va pegada a la derecha, así que mover el ratón a la
// izquierda (clientX menor) la ensancha.
export const anchoPorArrastre = (anchoInicial, xInicial, xActual, ventana) =>
    limitarAncho(Number(anchoInicial) + (Number(xInicial) - Number(xActual)), ventana);

// Preferencias crudas del servidor → estado válido (cualquier basura vuelve al valor inicial).
export const estadoDesdePreferencias = (prefs, ventana) => ({
    ancho: limitarAncho(prefs?.ancho, ventana),
    colapsado: prefs?.colapsado === true,
});

// Ancho que ocupa la ficha en pantalla (0 si está cerrada; solo la pestaña si está colapsada).
export const anchoOcupado = ({ abierta, colapsada, ancho }, ventana) =>
    !abierta ? 0 : colapsada ? ANCHO_PESTANA : limitarAncho(ancho, ventana);
