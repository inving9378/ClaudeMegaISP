/**
 * CRM: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/crm.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    CrmCrud: diferido(() => import(/* webpackChunkName: "crm" */ "../components/module/crm/CrmCrud")),
    AddCrmCrud: diferido(() => import(/* webpackChunkName: "crm" */ "../components/module/crm/AddCrmCrud")),
    ConvertToClient: diferido(() => import(/* webpackChunkName: "crm" */ "../components/module/crm/components/ConvertToClient")),
    CrmDatatable: diferido(() => import(/* webpackChunkName: "crm" */ "../components/module/crm/CrmDatatable")),
    "crm-orphan-documents": diferido(() => import(/* webpackChunkName: "crm" */ "../components/module/crm/CrmOrphanDocuments.vue")),
    'crme-servicios': diferido(() => import(/* webpackChunkName: "crm" */ "../components/module/crm-empresarial/CrmeServicios.vue")),
};

// Globales: los usa otro componente por dentro (p. ej. las pestañas de la ficha), no la página.
export const globales = {
    CrmExpedienteTab: diferido(() => import(/* webpackChunkName: "crm-pestana" */ "../components/module/crm/expediente/CrmExpedienteTab.vue")),
};
