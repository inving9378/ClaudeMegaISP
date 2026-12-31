/**
 * Portal de pago: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/pagos.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'pagos-dashboard': diferido(() => import(/* webpackChunkName: "pagos" */ "../components/module/portalpago/PagosDashboard.vue")),
    'pagos-conciliacion': diferido(() => import(/* webpackChunkName: "pagos" */ "../components/module/portalpago/PagosConciliacion.vue")),
    'pagos-cuentas': diferido(() => import(/* webpackChunkName: "pagos" */ "../components/module/portalpago/PagosCuentas.vue")),
    'pagos-links': diferido(() => import(/* webpackChunkName: "pagos" */ "../components/module/portalpago/PagosLinks.vue")),
    'pagos-recurrencias': diferido(() => import(/* webpackChunkName: "pagos" */ "../components/module/portalpago/PagosRecurrencias.vue")),
};
