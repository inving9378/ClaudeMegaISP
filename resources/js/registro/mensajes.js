/**
 * Mensajes: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/mensajes.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    Inbox: diferido(() => import(/* webpackChunkName: "mensajes" */ "../components/module/message/inbox/Inbox.vue")),
};
