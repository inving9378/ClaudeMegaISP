/**
 * Finanzas: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/finanzas.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    CorreccionesFacturacion: diferido(() => import(/* webpackChunkName: "finanzas" */ "../components/module/finance/correcciones/CorreccionesFacturacion.vue")),
    MethodPayment: diferido(() => import(/* webpackChunkName: "finanzas" */ "../components/module/finance/config/MethodPayment.vue")),
    PaymentListar: diferido(() => import(/* webpackChunkName: "finanzas" */ "../components/module/finance/payment/PaymentListar.vue")),
    InvoiceListar: diferido(() => import(/* webpackChunkName: "finanzas" */ "../components/module/finance/invoice/InvoiceListar.vue")),
    GeneralAccountingIndex: diferido(() => import(/* webpackChunkName: "finanzas" */ "../components/module/finance/general_accounting/GeneralAccountingIndex.vue")),
    'payment-methods': diferido(() => import(/* webpackChunkName: "finanzas" */ "../components/module/finance/PaymentMethods.vue")),
    'reconciliation-queue': diferido(() => import(/* webpackChunkName: "finanzas" */ "../components/module/finance/ReconciliationQueue.vue")),
    'manual-payment-capture': diferido(() => import(/* webpackChunkName: "finanzas" */ "../components/module/finance/ManualPaymentCapture.vue")),
};
