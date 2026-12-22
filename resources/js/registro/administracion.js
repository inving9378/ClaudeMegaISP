/**
 * Administración: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/administracion.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'auditoria-permisos-matriz': diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/auditoria/AuditoriaPermisosMatriz.vue")),
    ListarRol: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/rol/ListarRol.vue")),
    PartnerListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/partner/PartnerListar")),
    LocationListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/location/LocationListar")),
    SucursalListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/sucursal/SucursalListar.vue")),
    StateListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/state/StateListar")),
    MunicipalityListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/municipality/MunicipalityListar")),
    ColonyListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/colony/ColonyListar")),
    MethodOfPaymentListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/methodofpayment/MethodOfPaymentListar")),
    PackageList: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/package/PackageList")),
    IftListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/ift/IftListar")),
    TypeTemplateListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/document_type_template/TypeTemplateListar.vue")),
    DocumentTemplateListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/document_template/DocumentTemplateListar.vue")),
    'module-manager': diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/admin/modules/ModuleManager.vue")),
    'module-visibility-config': diferido(() => import(/* webpackChunkName: "administracion" */ "../components/admin/ModuleVisibilityConfig.vue")),
    'admin-panel': diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/admin/AdminPanel.vue")),
    IndexAdministration: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/IndexAdministration.vue")),
    UserListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/user/UserListar.vue")),
    UserAdd: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/user/UserAdd.vue")),
    UserEdit: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/user/UserEdit.vue")),
    ShowActivity: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/activity_log/ShowActivity.vue")),
    ShowScripts: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/show_scripts/ShowScripts.vue")),
    DocumentationMenuListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/documentation/documentation_menu/DocumentationMenuListar.vue")),
    DocumentationSubmenuListar: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/documentation/documentation_submenu/DocumentationSubmenuListar.vue")),
    DocumentationContent: diferido(() => import(/* webpackChunkName: "administracion" */ "../components/module/adminstration/documentation/documentation_content/DocumentationContent.vue")),
};
