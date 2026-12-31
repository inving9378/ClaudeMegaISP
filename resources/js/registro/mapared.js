/**
 * Mapa de red: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/mapared.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    LeafletMapRed: diferido(() => import(/* webpackChunkName: "mapared" */ "../components/module/mapared/LeafletMapRed.vue")),
    MapaRedCatalogos: diferido(() => import(/* webpackChunkName: "mapared" */ "../components/module/mapared/MapaRedCatalogos.vue")),
    ZonasCoberturaVista: diferido(() => import(/* webpackChunkName: "mapared" */ "../components/module/mapared/ZonasCoberturaVista.vue")),
    FichaCajaMovil: diferido(() => import(/* webpackChunkName: "mapared" */ "../components/module/mapared/FichaCajaMovil.vue")),
    DropsSinCliente: diferido(() => import(/* webpackChunkName: "mapared" */ "../components/module/mapared/DropsSinCliente.vue")),
    MapaRedEquiposCatalogo: diferido(() => import(/* webpackChunkName: "mapared" */ "../components/module/mapared/MapaRedEquiposCatalogo.vue")),
};
