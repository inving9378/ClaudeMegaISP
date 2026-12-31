/**
 * Centro de Proyecto: componentes que su página Blade usa como etiqueta.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    CentroProyecto: diferido(() => import(/* webpackChunkName: "centro-proyecto" */ "../components/module/centroproyecto/CentroProyecto")),
};
