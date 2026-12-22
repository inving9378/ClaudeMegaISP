/**
 * MegaFamilia: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/megafamilia.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'mega-familia-dashboard': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaDashboard.vue")),
    'mega-familia-clientes': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaClientes.vue")),
    'mega-familia-licencias': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaLicencias.vue")),
    'mega-familia-planes': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaPlanes.vue")),
    'mega-familia-ingresos': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaIngresos.vue")),
    'mega-familia-alertas': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaAlertas.vue")),
    'mega-familia-solicitudes': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaSolicitudes.vue")),
    'mega-familia-perfiles': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaPerfiles.vue")),
    'mega-familia-dispositivos': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaDispositivos.vue")),
    'mega-familia-tareas': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaTareas.vue")),
    'mega-familia-ubicaciones': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaUbicaciones.vue")),
    'mega-familia-geofences': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaGeofences.vue")),
    'mega-familia-reportes': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaReportes.vue")),
    'mega-familia-auditoria': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaAuditoria.vue")),
    'mega-familia-mikrotik': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaMikrotik.vue")),
    'mega-familia-notificaciones': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaNotificaciones.vue")),
    'mega-familia-soporte': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaSoporte.vue")),
    'mega-familia-terminos': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaTerminos.vue")),
    'mega-familia-configuracion': diferido(() => import(/* webpackChunkName: "megafamilia" */ "../components/module/megafamilia/MegaFamiliaConfiguracion.vue")),
};

// Globales: los usa otro componente por dentro (p. ej. las pestañas de la ficha), no la página.
export const globales = {
    MegaFamiliaClientTab: diferido(() => import(/* webpackChunkName: "megafamilia-pestana" */ "../components/module/megafamilia/MegaFamiliaClientTab.vue")),
};
