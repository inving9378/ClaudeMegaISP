/**
 * WhatsApp: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/whatsapp.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'whatsapp-panel': diferido(() => import(/* webpackChunkName: "whatsapp" */ "../components/module/whatsapp/WhatsAppPanel.vue")),
    'whatsapp-instance-manager': diferido(() => import(/* webpackChunkName: "whatsapp" */ "../components/module/whatsapp/WhatsAppInstanceManager.vue")),
    'whatsapp-function-manager': diferido(() => import(/* webpackChunkName: "whatsapp" */ "../components/module/whatsapp/WhatsAppFunctionManager.vue")),
};
