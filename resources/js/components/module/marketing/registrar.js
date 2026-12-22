/**
 * Marketing IA — registro global del kit y de las pantallas nuevas (Fase 0+).
 *
 * app.js lo llama UNA vez:  require("./components/module/marketing/registrar").default(app);
 * Las fases siguientes agregan aquí sus pantallas, sin volver a tocar app.js.
 *
 * Todo se descarga bajo demanda en js/marketing.<huella>.js, solo en las páginas de Marketing
 * (resources/js/registro/diferido.js). Por eso el kit se lista aquí archivo por archivo y no se toma
 * de COMPONENTES_KIT: importar ./kit desde aquí lo metería otra vez en app.js. Un componente nuevo
 * del kit va en los dos lugares.
 */
import { diferido } from "../../../registro/diferido";

const KIT = {
    "mkt-raiz": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktRaiz.vue")),
    "mkt-encabezado-pantalla": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktEncabezadoPantalla.vue")),
    "mkt-selector-empresa": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktSelectorEmpresa.vue")),
    "mkt-tarjeta-kpi": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktTarjetaKpi.vue")),
    "mkt-tarjeta-panel": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktTarjetaPanel.vue")),
    "mkt-tabla-ejecutiva": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktTablaEjecutiva.vue")),
    "mkt-estado-vacio": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktEstadoVacio.vue")),
    "mkt-insignia-estado": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktInsigniaEstado.vue")),
    // Fase 1
    "mkt-navegacion-modulo": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktNavegacionModulo.vue")),
    "mkt-dialogo": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktDialogo.vue")),
    // Fase 2 · diseño unificado con Clientes (§2.13)
    "mkt-pestanas": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktPestanas.vue")),
    "mkt-ficha-encabezado": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktFichaEncabezado.vue")),
    "mkt-boton": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktBoton.vue")),
    "mkt-menu-tabla": diferido(() => import(/* webpackChunkName: "marketing" */ "./kit/MktMenuTabla.vue")),
};

const PANTALLAS = {
    // Fase 0 — Empresas y equipo (/marketing/empresas)
    "marketing-empresas-equipo": diferido(() => import(/* webpackChunkName: "marketing" */ "./empresas/MarketingEmpresasEquipo.vue")),
    // Fase 2 — Campañas 360 (/marketing/campanas-360, /nueva, /{id}, /{id}/editar)
    "marketing-campanas-360-lista": diferido(() => import(/* webpackChunkName: "marketing" */ "./campanas360/MarketingCampanas360Lista.vue")),
    "marketing-campana-360-asistente": diferido(() => import(/* webpackChunkName: "marketing" */ "./campanas360/MarketingCampana360Asistente.vue")),
    "marketing-campana-360-ficha": diferido(() => import(/* webpackChunkName: "marketing" */ "./campanas360/MarketingCampana360Ficha.vue")),
};

export default function registrarMarketing(app) {
    Object.entries({ ...KIT, ...PANTALLAS }).forEach(([tag, componente]) => {
        app.component(tag, componente);
    });
}
