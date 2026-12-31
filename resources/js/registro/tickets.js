/**
 * Tickets: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/tickets.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    BandejaTickets: diferido(() => import(/* webpackChunkName: "tickets" */ "../components/module/tickets/component/BandejaTickets")),
    BotonExportarBandeja: diferido(() => import(/* webpackChunkName: "tickets" */ "../components/module/tickets/component/BotonExportarBandeja")),
    DashboardTicket: diferido(() => import(/* webpackChunkName: "tickets" */ "../components/module/tickets/DashboardTicket")),
    TicketCrud: diferido(() => import(/* webpackChunkName: "tickets" */ "../components/module/tickets/TicketCrud")),
    VerTicket: diferido(() => import(/* webpackChunkName: "tickets" */ "../components/module/tickets/VerTicket")),
};
