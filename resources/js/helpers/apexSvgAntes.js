// Se ejecuta justo antes que ApexCharts 7 (#3431). La v7 solo publica su window.SVG si está vacío; si la 3.26
// global (cargarLibreria("apexcharts"), totales de pagos y transacciones) cargó antes, window.SVG es el suyo y
// la v7 llamaría a esa versión ("t.put is not a function"). Se guarda y se vacía; protegerSvg lo devuelve envuelto.
export const svgPrevio = window.SVG;
window.SVG = undefined;
