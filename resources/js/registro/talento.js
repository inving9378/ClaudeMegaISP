/**
 * Talento: componentes que las páginas Blade usan como etiqueta.
 * Se descargan juntos (js/talento.<huella>.js) y solo en las páginas que los usan, no en app.js.
 * Agregar uno: una línea en `raiz`, o en `globales` si lo usa otro componente por dentro.
 */
import { diferido } from "./diferido";

export const raiz = {
    'talento-colaboradores': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoColaboradores.vue")),
    'talento-colaborador-ficha': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoColaboradorFicha.vue")),
    'talento-custodia': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoCustodia.vue")),
    'talento-dispositivos': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoDispositivos.vue")),
    'talento-ordenes': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoOrdenes.vue")),
    'talento-compensacion': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoCompensacion.vue")),
    'talento-liquidaciones': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoLiquidaciones.vue")),
    'talento-asistencia': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoAsistencia.vue")),
    'talento-mapa-vivo': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoMapaVivo.vue")),
    'talento-sitios': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoSitios.vue")),
    'talento-campo': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoCampo.vue")),
    'talento-cajas': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoCajas.vue")),
    'talento-rutas': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoRutas.vue")),
    'talento-recorridos': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoRecorridos.vue")),
    'talento-encuestas-atencion': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoEncuestasAtencion.vue")),
    'talento-mostrador': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoMostrador.vue")),
    'talento-proyectos': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoProyectos.vue")),
    'talento-calidad': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoCalidad.vue")),
    'talento-penalizaciones': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoPenalizaciones.vue")),
    'talento-reglas-desempeno': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoReglasDesempeno.vue")),
    'talento-credenciales': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoCredenciales.vue")),
    'talento-finiquito': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoFiniquito.vue")),
    'talento-academia': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoAcademia.vue")),
    'talento-dashboard': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoDashboard.vue")),
    'talento-escalafon': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoEscalafon.vue")),
    'talento-embajadores': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoEmbajadores.vue")),
    'talento-ventas': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoVentas.vue")),
    'talento-ventas-ranking': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoVentasRanking.vue")),
    'talento-evidencia-config': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoEvidenciaConfig.vue")),
    'talento-plantillas-orden': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/plantillas/TalentoPlantillasOrden.vue")),
    'talento-equipos': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/equipos/TalentoEquipos.vue")),
    'talento-paquete-documentos': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoPaqueteDocumentos.vue")),
    'talento-articulos-vendedor': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoArticulosVendedor.vue")),
    'talento-caja-vendedor': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoCajaVendedor.vue")),
    'talento-comisiones': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoComisiones.vue")),
    'talento-documentos-pendientes': diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoDocumentosPendientes.vue")),
};

// Globales: los usa otro componente por dentro (p. ej. las pestañas de la ficha), no la página.
export const globales = {
    "talento-expediente-documentos": diferido(() => import(/* webpackChunkName: "talento" */ "../components/module/talento/TalentoExpedienteDocumentos.vue")),
};
