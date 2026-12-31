/**
 * Librerías que Mapa de red y Mapas usan solo al exportar (#3436): jsPDF para el PDF y JSZip para el KMZ.
 * Antes venían fijas en el archivo de cada módulo (≈150 KB comprimidos en cada uno); ahora bajan en
 * js/modulos/exportar-pdf y exportar-zip la primera vez que alguien exporta, y los dos módulos comparten
 * el mismo archivo. No importar `jspdf` ni `jszip` directo: volverían al archivo del módulo.
 */
export const cargarPdf = () =>
    import(/* webpackChunkName: "exportar-pdf", webpackExports: ["jsPDF"] */ "jspdf").then((m) => m.jsPDF);

export const cargarZip = () => import(/* webpackChunkName: "exportar-zip" */ "jszip").then((m) => m.default);
