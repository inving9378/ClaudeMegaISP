/**
 * War room: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/warroom.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'warroom-dashboard': diferido(() => import(/* webpackChunkName: "warroom" */ "../components/module/warroom/WarroomDashboard.vue")),
    'warroom-line-series': diferido(() => import(/* webpackChunkName: "warroom" */ "../components/module/warroom/views/WarroomLineSeries.vue")),
};
