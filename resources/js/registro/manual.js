/**
 * Manual: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/manual.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'manual-index': diferido(() => import(/* webpackChunkName: "manual" */ "../components/module/manual/ManualIndex.vue")),
};
