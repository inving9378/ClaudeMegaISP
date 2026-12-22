/**
 * VoIP: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/voip.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'voip-troncales': diferido(() => import(/* webpackChunkName: "voip" */ "../components/module/voip/VoipTroncales.vue")),
    'voip-extensiones': diferido(() => import(/* webpackChunkName: "voip" */ "../components/module/voip/VoipExtensiones.vue")),
    'voip-grupos-timbrado': diferido(() => import(/* webpackChunkName: "voip" */ "../components/module/voip/VoipGruposTimbrado.vue")),
    'voip-ia-bot-manager': diferido(() => import(/* webpackChunkName: "voip" */ "../components/module/voip/VoipIaBotManager.vue")),
    'voip-kpis': diferido(() => import(/* webpackChunkName: "voip" */ "../components/module/voip/VoipKpis.vue")),
    'voip-dashboard': diferido(() => import(/* webpackChunkName: "voip" */ "../components/module/voip/VoipDashboard.vue")),
};
