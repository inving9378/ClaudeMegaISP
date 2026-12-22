/**
 * Portal del cliente: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/portal-cliente.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'portal-cliente-apariencia': diferido(() => import(/* webpackChunkName: "portal-cliente" */ "../components/module/portal-cliente/PortalClienteApariencia.vue")),
    'portal-cliente-promociones': diferido(() => import(/* webpackChunkName: "portal-cliente" */ "../components/module/portal-cliente/PortalClientePromociones.vue")),
};
