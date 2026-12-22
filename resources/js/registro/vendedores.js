/**
 * Vendedores: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/vendedores.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    DashboardSellers: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/Dashboard.vue")),
    VendedorListar: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/VendedorListar.vue")),
    MenuSeller: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/Menu.vue")),
    AddPayment: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/billing/AddPayment.vue")),
    Panel: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/Panel.vue")),
    CredentialConfig: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/information/CredentialConfig.vue")),
    MediumSale: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/medium/MediumSale.vue")),
    Commission: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/commissions/Index.vue")),
    AddRule: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/commissions/AddRule.vue")),
    EditRule: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/commissions/EditRule.vue")),
    ListSellers: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/commissions/ListSellers.vue")),
    TypeSeller: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/type-seller/Index.vue")),
    StatusSeller: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/status-sellers/Index.vue")),
    RangeSaleConfig: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/ranges/RangeSaleConfig.vue")),
    RegisterExternal: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/vendors/RegisterExternal.vue")),
    SellerListar: diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/sellers/seller/SellerListar.vue")),
    'evaluador-empresarial': diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/sellers/EvaluadorEmpresarial.vue")),
    'evaluaciones-dashboard': diferido(() => import(/* webpackChunkName: "vendedores" */ "../components/module/sellers/EvaluacionesDashboard.vue")),
};
