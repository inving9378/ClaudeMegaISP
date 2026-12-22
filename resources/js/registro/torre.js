/**
 * Torre de control y versiones: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/torre.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    ReleasesIndex: diferido(() => import(/* webpackChunkName: "torre" */ "../components/module/releases/ReleasesIndex.vue")),
    ReleasesDescription: diferido(() => import(/* webpackChunkName: "torre" */ "../components/module/releases/ReleasesDescription.vue")),
    RoadmapTab: diferido(() => import(/* webpackChunkName: "torre" */ "../components/module/releases/torre-control/RoadmapTab.vue")),
    TorreConfigPanel: diferido(() => import(/* webpackChunkName: "torre" */ "../components/module/releases/torre-control/TorreConfigPanel.vue")),
    TorreConfiguracion: diferido(() => import(/* webpackChunkName: "torre" */ "../components/module/releases/torre-control/TorreConfiguracion.vue")),
    JarvisChatDrawer: diferido(() => import(/* webpackChunkName: "torre" */ "../components/module/releases/torre-control/JarvisChatDrawer.vue")),
    DeployProgressModal: diferido(() => import(/* webpackChunkName: "torre" */ "../components/module/releases/DeployProgressModal.vue")),
    UpdateBanner: diferido(() => import(/* webpackChunkName: "torre" */ "../components/module/releases/UpdateBanner.vue")),
    RoadmapItemDetalle: diferido(() => import(/* webpackChunkName: "torre" */ "../components/module/roadmap/RoadmapItemDetalle.vue")),
};
