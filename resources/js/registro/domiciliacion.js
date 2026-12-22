/**
 * Domiciliación: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/domiciliacion.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

// Globales: los usa otro componente por dentro (p. ej. las pestañas de la ficha), no la página.
export const globales = {
    DomiciliacionClientTab: diferido(() => import(/* webpackChunkName: "domiciliacion-pestana" */ "../components/module/domiciliacion/DomiciliacionClientTab.vue")),
};
