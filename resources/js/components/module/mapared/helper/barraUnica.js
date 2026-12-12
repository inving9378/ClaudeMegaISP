// #2510 — barra única del mapa: lógica pura (sin Vue) para poder probarla en Node.
import { TOPE_RUTAS_FIJAS } from "./rutasFijas";

// #2642: la barra se compacta por NIVELES según el ancho que realmente le queda (medido sobre la franja del mapa,
// no sobre la ventana: así reacciona al abrir, cerrar o arrastrar el árbol). Solo se quita texto: «Capas» y «Rutas» quedan siempre en el renglón.
//   0 = todo con texto · 1 = botones solo con icono · 2 = «Capas» también solo icono
//   3 = el buscador queda como lupa (el ícono suelto de mapa base ya no está: «Ver > Mapa base» lo cubre)
export const NIVEL_MAX = 3;
// Margen para no parpadear: para volver a un nivel con más texto debe sobrar al menos esto.
export const HISTERESIS = 30;

/**
 * Siguiente nivel de compactado.
 * - `disponible`: ancho de la franja donde va la barra; `necesario`: ancho natural de la barra con el nivel actual.
 * - `anchos[n]`: ancho natural que se midió con el nivel n justo antes de subir de él (para saber cuándo vuelve a caber).
 * Sube un nivel si no cabe; baja uno si el nivel anterior ya cabe con margen. Sin medida (oculto) no cambia nada.
 */
export function siguienteNivel({ nivel = 0, disponible, necesario, anchos = {} }) {
    const d = Number(disponible) || 0;
    const n = Number(necesario) || 0;
    if (d <= 0 || n <= 0) return nivel;
    if (n > d + 1) return Math.min(NIVEL_MAX, nivel + 1);
    const previo = anchos[nivel - 1];
    if (nivel > 0 && previo != null && previo + HISTERESIS <= d) return nivel - 1;
    return nivel;
}

// Icono de cada menú de la barra cuando queda solo con icono (los de Árbol, Ruta de un cliente, Zonas y Rutas ya lo traen).
export const ICONOS_MENU = { ver: "visibility", dibujar: "edit", alta: "add_circle_outline", trazar: "route", analizar: "bar_chart", ayuda: "more_horiz" };

/** Título de la lista desplegable de rutas encendidas. */
export const tituloRutasEncendidas = (n) => `Rutas encendidas · ${n} de ${TOPE_RUTAS_FIJAS}`;
/** Globito del icono: el número de rutas; con 0 el icono no se muestra. */
export const globitoRutas = (n) => (n > 0 ? String(Math.min(n, TOPE_RUTAS_FIJAS)) : null);
export const LEYENDA_LINEA = "Línea: buffer + hilo · punteada: sin dato";

/**
 * #2587: lado hacia el que se abre la lista de rutas encendidas, según el espacio dentro del mapa.
 * Por omisión hacia la derecha (borde izquierdo de la lista = borde izquierdo del botón); si a la derecha no cabe
 * y a la izquierda sí, hacia la izquierda. Si no cabe en ninguno, el lado con más espacio.
 */
export function ladoListaRutas(boton, mapa, ancho) {
    const der = (mapa?.right ?? 0) - (boton?.left ?? 0);
    const izq = (boton?.right ?? 0) - (mapa?.left ?? 0);
    if (der >= ancho || izq < ancho && der >= izq) return "der";
    return "izq";
}

/**
 * #2698: ancho de la lista de rutas encendidas para que no se salga del mapa (si se sale, el contenedor la recorta o
 * queda bajo el árbol de la izquierda). Es el ancho deseado, topado al espacio del lado elegido menos un margen; nunca
 * menos de `minimo`.
 */
export function anchoListaRutas(boton, mapa, ancho, margen = 10, minimo = 180) {
    const lado = ladoListaRutas(boton, mapa, ancho);
    const espacio = lado === "der" ? (mapa?.right ?? 0) - (boton?.left ?? 0) : (boton?.right ?? 0) - (mapa?.left ?? 0);
    return Math.max(minimo, Math.min(ancho, Math.floor(espacio - margen)));
}
