/**
 * Agenda y proyectos: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/agenda.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    ProjectListar: diferido(() => import(/* webpackChunkName: "agenda" */ "../components/module/scheduling/project/ProjectListar.vue")),
    TaskListar: diferido(() => import(/* webpackChunkName: "agenda" */ "../components/module/scheduling/task/TaskListar.vue")),
    TaskEdit: diferido(() => import(/* webpackChunkName: "agenda" */ "../components/module/scheduling/task/TaskEdit.vue")),
    CalendarIndex: diferido(() => import(/* webpackChunkName: "agenda" */ "../components/module/scheduling/calendar/CalendarIndex.vue")),
};
