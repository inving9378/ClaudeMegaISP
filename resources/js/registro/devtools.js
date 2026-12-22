/**
 * DevTools: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/devtools.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'devtools-panel': diferido(() => import(/* webpackChunkName: "devtools" */ "../components/module/devtools/DevtoolsPanel.vue")),
};
