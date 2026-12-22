/**
 * Cobranza: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/cobranza.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'cobranza-voip-config': diferido(() => import(/* webpackChunkName: "cobranza" */ "../components/module/cobranza/CobranzaVoipConfig.vue")),
    'cobranza-campanas': diferido(() => import(/* webpackChunkName: "cobranza" */ "../components/module/cobranza/CobranzaCampanas.vue")),
    'cobranza-dashboard': diferido(() => import(/* webpackChunkName: "cobranza" */ "../components/module/cobranza/CobranzaDashboard.vue")),
    'cobranza-sandbox': diferido(() => import(/* webpackChunkName: "cobranza" */ "../components/module/cobranza/CobranzaSandbox.vue")),
};
