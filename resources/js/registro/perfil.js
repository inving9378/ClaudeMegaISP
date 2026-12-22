/**
 * Perfil del usuario: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/perfil.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    Perfil: diferido(() => import(/* webpackChunkName: "perfil" */ "../components/perfil/Perfil")),
    PerfilEdit: diferido(() => import(/* webpackChunkName: "perfil" */ "../components/perfil/PerfilEdit")),
    'change-password-form': diferido(() => import(/* webpackChunkName: "perfil" */ "../components/profile/ChangePasswordForm.vue")),
};
