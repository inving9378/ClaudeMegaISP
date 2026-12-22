/**
 * Supervisión: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/supervision.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    SupervisionEquipos: diferido(() => import(/* webpackChunkName: "supervision" */ "../components/module/supervision/SupervisionEquipos.vue")),
};
