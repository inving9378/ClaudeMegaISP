/**
 * SheetJS (xlsx) bajo demanda (#3433).
 *
 * Antes iba en app.js (lo traía Datatable por ExportTablaExcel) y lo bajaba cada página: 273 KB (90 KB
 * comprimidos), aunque solo se usa al exportar. Ahora sale a `js/modulos/excel.<huella>.js` y se baja al pulsar
 * «Exportar». Quien genere un .xlsx usa `const XLSX = await cargarExcel()`, nunca `import ... from "xlsx"`:
 * eso lo metería otra vez en app.js o en el archivo de su módulo.
 */
// webpackExports: solo lo que se usa (utils y writeFile). Sin él, import() trae la librería completa:
// 409 KB contra 273 KB. Si alguien necesita otra función de SheetJS, agregarla a la lista.
export const cargarExcel = () => import(/* webpackChunkName: "excel", webpackExports: ["utils", "writeFile"] */ "xlsx");
