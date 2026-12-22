/**
 * Clientes: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/clientes.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    ClientCrud: diferido(() => import(/* webpackChunkName: "clientes" */ "../components/module/client/ClientCrud")),
    AddClientCrud: diferido(() => import(/* webpackChunkName: "clientes" */ "../components/module/client/AddClientCrud")),
    DatatableClient: diferido(() => import(/* webpackChunkName: "clientes" */ "../components/module/client/DatatableClient.vue")),
    DashboardClient: diferido(() => import(/* webpackChunkName: "clientes" */ "../components/module/client/DashboardClient.vue")),
    NomenclaturaOnuReview: diferido(() => import(/* webpackChunkName: "clientes" */ "../components/module/client/NomenclaturaOnuReview.vue")),
    TicketCaja: diferido(() => import(/* webpackChunkName: "clientes" */ "../components/module/client/billing/payment/TicketCaja.vue")),
    PromotionsComponent: diferido(() => import(/* webpackChunkName: "clientes" */ "../components/module/client/PromotionsComponent.vue")),
    ClientsToPromotionComponent: diferido(() => import(/* webpackChunkName: "clientes" */ "../components/module/client/ClientsToPromotionComponent.vue")),
    'client-clabe-card': diferido(() => import(/* webpackChunkName: "clientes" */ "../components/module/client/ClientClabeCard.vue")),
};
