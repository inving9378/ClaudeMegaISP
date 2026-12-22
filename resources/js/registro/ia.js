/**
 * IA: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/ia.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'ia-chat-index': diferido(() => import(/* webpackChunkName: "ia" */ "../components/module/ia/IAChatIndex.vue")),
    'ia-historial': diferido(() => import(/* webpackChunkName: "ia" */ "../components/module/ia/IAHistorial.vue")),
    'ia-base-conocimiento': diferido(() => import(/* webpackChunkName: "ia" */ "../components/module/ia/conocimiento/IABaseConocimiento.vue")),
    'ia-chats-ias': diferido(() => import(/* webpackChunkName: "ia" */ "../components/module/ia/conocimiento/IAChatsIAs.vue")),
    'ia-prompts': diferido(() => import(/* webpackChunkName: "ia" */ "../components/module/ia/IAPrompts.vue")),
    'ia-configuracion': diferido(() => import(/* webpackChunkName: "ia" */ "../components/module/ia/IAConfiguracion.vue")),
};
