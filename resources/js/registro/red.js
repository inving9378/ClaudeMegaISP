/**
 * Red, routers e IPv6: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/red.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    AddRouterCrud: diferido(() => import(/* webpackChunkName: "red" */ "../components/module/router/AddRouterCrud")),
    RouterCrud: diferido(() => import(/* webpackChunkName: "red" */ "../components/module/router/RouterCrud")),
    AddNetworkCrud: diferido(() => import(/* webpackChunkName: "red" */ "../components/module/network/AddNetworkCrud")),
    NetworkListar: diferido(() => import(/* webpackChunkName: "red" */ "../components/module/network/NetworkListar")),
    NetworkVer: diferido(() => import(/* webpackChunkName: "red" */ "../components/module/network/NetworkVer")),
    'mikrotik-sync-dashboard': diferido(() => import(/* webpackChunkName: "red" */ "../components/module/router/MikrotikSyncDashboard.vue")),
    'discrepancias-sn-report': diferido(() => import(/* webpackChunkName: "red" */ "../components/module/gestion-red/DiscrepanciasSnReport.vue")),
    'ipv6-config': diferido(() => import(/* webpackChunkName: "red" */ "../components/module/network/Ipv6Config.vue")),
    'ipv6-renumbering-simulator': diferido(() => import(/* webpackChunkName: "red" */ "../components/module/network/Ipv6RenumberingSimulator.vue")),
};
