/**
 * Planes: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/planes.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    InternetCrud: diferido(() => import(/* webpackChunkName: "planes" */ "../components/module/planes/InternetCrud")),
    VozCrud: diferido(() => import(/* webpackChunkName: "planes" */ "../components/module/planes/VozCrud")),
    CustomCrud: diferido(() => import(/* webpackChunkName: "planes" */ "../components/module/planes/CustomCrud")),
    BundleCrud: diferido(() => import(/* webpackChunkName: "planes" */ "../components/module/planes/BundleCrud")),
    'contratable-catalog-list': diferido(() => import(/* webpackChunkName: "planes" */ "../components/module/planes/ContratableCatalogList.vue")),
    'contratable-catalog-form': diferido(() => import(/* webpackChunkName: "planes" */ "../components/module/planes/ContratableCatalogForm.vue")),
};

// Globales: los usa otro componente por dentro (p. ej. las pestañas de la ficha), no la página.
export const globales = {
    ContratablesClientTab: diferido(() => import(/* webpackChunkName: "planes-pestana" */ "../components/module/planes/ContratablesClientTab.vue")),
};
