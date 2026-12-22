/**
 * OLTs: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/olts.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    OltsPanel: diferido(() => import(/* webpackChunkName: "olts" */ "../components/module/olts/OltsPanel.vue")),
    OltRedMap: diferido(() => import(/* webpackChunkName: "olts" */ "../components/module/olts/OltRedMap.vue")),
    OltProvisionPreview: diferido(() => import(/* webpackChunkName: "olts" */ "../components/module/olts/components/OltProvisionPreview.vue")),
};
