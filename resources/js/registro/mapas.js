/**
 * Mapas: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/mapas.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    GoogleMap: diferido(() => import(/* webpackChunkName: "mapas" */ "../components/base/googlemap/GoogleMap")),
    LeafletMap: diferido(() => import(/* webpackChunkName: "mapas" */ "../components/module/maps/LeafletMap.vue")),
    ApiKeyConfig: diferido(() => import(/* webpackChunkName: "mapas" */ "../components/module/maps/ApiKey.vue")),
};
