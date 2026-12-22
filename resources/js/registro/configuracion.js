/**
 * Configuración: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/configuracion.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    CatalogoApiPanel: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/configuracion/CatalogoApiPanel.vue")),
    MonitoreoDedicadosConfig: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/MonitoreoDedicadosConfig.vue")),
    EnviosAutomaticos: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/finance/envios/EnviosAutomaticos.vue")),
    EnviosColaDetalle: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/finance/envios/EnviosColaDetalle.vue")),
    DebtPaymentClient: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/DebtPaymentClient")),
    WorkFlowListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/workflow/WorkFlowListar.vue")),
    ListTemplateVerificationListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/list_template_verification/ListTemplateVerificationListar.vue")),
    DebitCustomListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/DebitCustomListar")),
    CommandConfig: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/CommandConfig")),
    FieldModuleListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/FieldModuleListar")),
    'module-config-panel': diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/ModuleConfigPanel.vue")),
    'api-movil-config': diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/api-movil/ApiMovilConfig.vue")),
    'api-movil-tokens': diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/api-movil/ApiMovilTokens.vue")),
    'api-movil-docs': diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/api-movil/ApiMovilDocs.vue")),
    'api-movil-logs': diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/api-movil/ApiMovilLogs.vue")),
    ImportListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/ImportListar.vue")),
    ImportCrud: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/components/tools/ImportCrud.vue")),
    ServiceInAddressListListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/service_in_address_list/ServiceInAddressListListar.vue")),
    CompanyInformationIndex: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/companyinformation/CompanyInformationIndex.vue")),
    CompanyInformationEdit: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/companyinformation/CompanyInformationEdit.vue")),
    BillingReminderEdit: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/billing_reminder/BillingReminderEdit.vue")),
    EmailSettingEdit: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/email_setting/EmailSettingEdit.vue")),
    IndexSetting: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/IndexSetting.vue")),
    TemplateTaskListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/template_task/TemplateTaskListar.vue")),
    NomenclatureListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/nomenclature/NomenclatureListar.vue")),
    TeamListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/team/TeamListar.vue")),
    ConfigFinanceNotificationIndex: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/finance/notifications/ConfigFinanceNotificationIndex.vue")),
    DataPlanPromotionTable: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/data_plan_promotion/DataPlanPromotionTable.vue")),
    RulesListar: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/rules/RulesListar.vue")),
    FormRule: diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/rules/FormRule.vue")),
    'smart-import': diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/SmartImport.vue")),
    'smart-export': diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/SmartExport.vue")),
    'import-export-history': diferido(() => import(/* webpackChunkName: "configuracion" */ "../components/module/setting/ImportExportHistory.vue")),
};
