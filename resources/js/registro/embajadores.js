/**
 * Embajadores: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/embajadores.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'embajadores-dashboard': diferido(() => import(/* webpackChunkName: "embajadores" */ "../components/module/embajadores/EmbajadoresDashboard.vue")),
    'embajadores-configuracion': diferido(() => import(/* webpackChunkName: "embajadores" */ "../components/module/embajadores/EmbajadoresConfiguracion.vue")),
    'embajadores-tiers': diferido(() => import(/* webpackChunkName: "embajadores" */ "../components/module/embajadores/EmbajadoresTiers.vue")),
    'embajadores-clientes': diferido(() => import(/* webpackChunkName: "embajadores" */ "../components/module/embajadores/EmbajadoresClientes.vue")),
    'embajadores-comisiones': diferido(() => import(/* webpackChunkName: "embajadores" */ "../components/module/embajadores/EmbajadoresComisiones.vue")),
    'embajadores-arbol': diferido(() => import(/* webpackChunkName: "embajadores" */ "../components/module/embajadores/EmbajadoresArbol.vue")),
};

// Globales: los usa otro componente por dentro (p. ej. las pestañas de la ficha), no la página.
export const globales = {
    EmbajadoresClientTab: diferido(() => import(/* webpackChunkName: "embajadores-pestana" */ "../components/module/embajadores/EmbajadoresClientTab.vue")),
};
