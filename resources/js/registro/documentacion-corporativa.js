/**
 * Documentación corporativa: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/documentacion-corporativa.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'dc-expediente': diferido(() => import(/* webpackChunkName: "documentacion-corporativa" */ "../components/module/documentacion-corporativa/DcExpediente.vue")),
    'dc-concesiones': diferido(() => import(/* webpackChunkName: "documentacion-corporativa" */ "../components/module/documentacion-corporativa/DcConcesiones.vue")),
    'dc-pendientes-bandeja': diferido(() => import(/* webpackChunkName: "documentacion-corporativa" */ "../components/module/documentacion-corporativa/DcPendientesBandeja.vue")),
    'dc-registros': diferido(() => import(/* webpackChunkName: "documentacion-corporativa" */ "../components/module/documentacion-corporativa/DcRegistros.vue")),
    'dc-activos-mapa': diferido(() => import(/* webpackChunkName: "documentacion-corporativa" */ "../components/module/documentacion-corporativa/DcActivosMapa.vue")),
    'dc-solicitudes': diferido(() => import(/* webpackChunkName: "documentacion-corporativa" */ "../components/module/documentacion-corporativa/DcSolicitudes.vue")),
    'dc-bitacora': diferido(() => import(/* webpackChunkName: "documentacion-corporativa" */ "../components/module/documentacion-corporativa/DcBitacora.vue")),
    'dc-offboarding': diferido(() => import(/* webpackChunkName: "documentacion-corporativa" */ "../components/module/documentacion-corporativa/DcOffboarding.vue")),
};
