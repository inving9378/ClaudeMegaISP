/**
 * Flotas: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/flotas.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'fleet-dashboard': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetDashboard.vue")),
    'fleet-vehicle-form': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetVehicleForm.vue")),
    'fleet-vehicle-show': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetVehicleShow.vue")),
    'fleet-map': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetMap.vue")),
    'fleet-geofence-list': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetGeofenceList.vue")),
    'fleet-geofence-form': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetGeofenceForm.vue")),
    'fleet-geofence-show': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetGeofenceShow.vue")),
    'fleet-notification-log': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetNotificationLog.vue")),
    'fleet-rule-list': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetRuleList.vue")),
    'fleet-expense-comparison': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetExpenseComparison.vue")),
    'fleet-documents-dashboard': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetDocumentsDashboard.vue")),
    'fleet-subscription-dashboard': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetSubscriptionDashboard.vue")),
    'fleet-clients-admin': diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetClientsAdmin.vue")),
};

// Globales: los usa otro componente por dentro (p. ej. las pestañas de la ficha), no la página.
export const globales = {
    FleetClientPlanTab: diferido(() => import(/* webpackChunkName: "flotas-pestana" */ "../components/module/flotas/FleetClientPlanTab.vue")),
    "fleet-tab-info": diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetTabInfo.vue")),
    "fleet-tab-asignacion": diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetTabAsignacion.vue")),
    "fleet-tab-mantenimientos": diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetTabMantenimientos.vue")),
    "fleet-tab-documentos": diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetTabDocumentos.vue")),
    "fleet-tab-combustible": diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetTabCombustible.vue")),
    "fleet-tab-gps": diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetTabGps.vue")),
    "fleet-tab-historial": diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetTabHistorial.vue")),
    "fleet-tab-fotos": diferido(() => import(/* webpackChunkName: "flotas" */ "../components/module/flotas/FleetTabFotos.vue")),
};
