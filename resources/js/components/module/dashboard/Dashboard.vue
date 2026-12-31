<template>
    <div class="tc-wrap" :class="{ 'tc-dark': darkMode }">
        <div v-if="sinPermisos" class="alert alert-info text-center my-4">
            No tienes tarjetas asignadas; pide acceso a un administrador.
        </div>
        <div v-else class="d-flex justify-content-end align-items-center mb-2">
            <small v-if="ultimaActualizacion" class="text-muted me-2">Actualizado a las {{ ultimaActualizacion }}</small>
            <button type="button" class="btn btn-sm btn-outline-primary" :disabled="actualizando" @click="actualizar">
                <i class="fa fa-sync-alt" :class="{ 'fa-spin': actualizando }"></i> Actualizar
            </button>
        </div>
        <div class="row">
            <p v-if="estadoTarjetas !== 'listo'" class="tc-estado col-12">
                <template v-if="estadoTarjetas === 'cargando'">Cargando…</template>
                <template v-else-if="estadoTarjetas === 'error'">
                    No se pudo cargar.
                    <a href="#" @click.prevent="getStatisticsForTarjetsByStatus">Reintentar</a>
                </template>
                <template v-else>Sin datos</template>
            </p>
            <template v-for="val in stats">
                <tarjet-ticket
                    :key="val.permission"
                    v-if="hasPermission.data.canView(`${val.permission}`)"
                    :icon="val.icon"
                    :label="val.estado"
                    :value="val.total"
                    :link="val.link"
                    :porcent="val.porcent"
                    :labelPorcent="val.time_human"
                    :color="val.color"
                ></tarjet-ticket>
            </template>
        </div>

        <div class="row mb-3">
            <card-text-dashboard
                v-if="
                    hasPermission.data.canView(
                        `dashboard_view_info_invoice_transaction`
                    )
                "
            ></card-text-dashboard>
        </div>

        <div class="row">
            <card-stats
                v-if="hasPermission.data.canView(`dashboard_view_block_client`)"
                tableName="Clientes"
                :dataStat="dataStatClient"
                :estado="estado.Client"
                @reintentar="getStatsClientCardInDashBoard"
            ></card-stats>
            <card-stats
                v-if="hasPermission.data.canView(`dashboard_view_block_ticket`)"
                tableName="Tickets"
                :dataStat="dataStatTicket"
                :estado="estado.Ticket"
                @reintentar="getStatsTicketCardInDashBoard"
            ></card-stats>
            <card-stats
                v-if="hasPermission.data.canView(`dashboard_view_block_finance`)"
                tableName="Finanzas"
                :dataStat="dataStatFinance"
                :estado="estado.Finance"
                @reintentar="getStatsFinanceCardInDashBoard"
            ></card-stats>
            <card-stats
                v-if="hasPermission.data.canView(`dashboard_view_block_finance`)"
                tableName="Facturación (mes en curso)"
                :dataStat="dataStatFacturacion"
                :estado="estado.Facturacion"
                @reintentar="getStatsFacturacionCardInDashBoard"
            ></card-stats>
            <card-stats
                v-if="hasPermission.data.canView(`dashboard_view_block_server_status`)"
                tableName="Servidores"
                :dataStat="dataStatServer"
                :estado="estado.Server"
                @reintentar="getStatsServerCardInDashBoard"
            ></card-stats>
        </div>
    </div>
</template>

<script>
import { onMounted, ref, reactive, watch, computed } from "vue";
import TarjetTicket from "../tickets/component/TarjetTicket";
import CardTextDashboard from "./CardTextDashboard.vue";
import CardStats from "./CardStats";
import { debounce } from "lodash";
import {
    estadoBloque,
    requestHomeStatisticsForTarjetsByStatus,
    requestStatsClientCardInDashBoard,
    requestStatsFinanceCardInDashBoard,
    requestStatsFacturacionCardInDashBoard,
    requestStatsServerCardInDashBoard,
    requestStatsTicketCardInDashBoard,
} from "./helper/request";
import { crearRefrescoServidor } from "./helper/refresco";
import Permission from "../../../helpers/Permission";
import { allViewHasPermission } from "../../../helpers/Request";
import { haySinPermisosDashboard } from "./haySinPermisos.js";
import { darkMode } from "../../../hook/appConfig.js";
import { cargarTodo as cargarTodoHelper } from "./helper/cargarTodo";

export default {
    name: "Dashboard",
    components: {
        TarjetTicket,
        CardTextDashboard,
        CardStats,
    },
    props: {},
    setup() {
        const stats = ref(null);
        const dataStatClient = ref(null);
        const dataStatTicket = ref(null);
        const dataStatFinance = ref(null);
        const dataStatFacturacion = ref(null);
        const dataStatServer = ref(null);
        const hasPermission = reactive({
            data: new Permission({}),
        });

        const count = ref(0);
        const sinPermisos = ref(false);
        const cargandoDe = reactive({ Tarjetas: true, Client: true, Ticket: true, Finance: true, Facturacion: true, Server: true });
        const errorDe = reactive({ Tarjetas: false, Client: false, Ticket: false, Finance: false, Facturacion: false, Server: false });
        const estadoTarjetas = computed(() => estadoBloque(cargandoDe.Tarjetas, errorDe.Tarjetas, stats.value));
        const estado = computed(() => ({
            Client: estadoBloque(cargandoDe.Client, errorDe.Client, dataStatClient.value),
            Ticket: estadoBloque(cargandoDe.Ticket, errorDe.Ticket, dataStatTicket.value),
            Finance: estadoBloque(cargandoDe.Finance, errorDe.Finance, dataStatFinance.value),
            Facturacion: estadoBloque(cargandoDe.Facturacion, errorDe.Facturacion, dataStatFacturacion.value),
            Server: estadoBloque(cargandoDe.Server, errorDe.Server, dataStatServer.value),
        }));
        // Carga un bloque: guarda datos, marca error y quita «Cargando…».
        const cargar = async (clave, destino, pedir, vacio) => {
            // En el refresco periódico del servidor no se vuelve a mostrar «Cargando…».
            if (destino.value === vacio || errorDe[clave]) cargandoDe[clave] = true;
            const r = await pedir();
            errorDe[clave] = r.error;
            if (!r.error) destino.value = r.datos;
            cargandoDe[clave] = false;
        };

        const ultimaActualizacion = ref("");
        const actualizando = ref(false);

        const cargarTodo = () =>
            cargarTodoHelper({
                permiso: (p) => hasPermission.data.canView(p),
                cargarTarjetas: getStatisticsForTarjetsByStatus,
                cargarClientes: getStatsClientCardInDashBoard,
                cargarTickets: getStatsTicketCardInDashBoard,
                cargarServidores: getStatsServerCardInDashBoard,
                cargarFinanzas: getStatsFinanceCardInDashBoard,
                cargarFacturacion: getStatsFacturacionCardInDashBoard,
            });

        const actualizar = async () => {
            if (actualizando.value) return;
            actualizando.value = true;
            try {
                ultimaActualizacion.value = await cargarTodo();
            } finally {
                actualizando.value = false;
            }
        };

        onMounted(async () => {
            const permisos = await allViewHasPermission();
            hasPermission.data = new Permission(permisos);
            sinPermisos.value = haySinPermisosDashboard(permisos);
            ultimaActualizacion.value = await cargarTodo();
        });

        const getStatisticsForTarjetsByStatus = async () => {
            await cargar("Tarjetas", stats, requestHomeStatisticsForTarjetsByStatus, null);
        };

        const getStatsClientCardInDashBoard = async () => {
            await cargar("Client", dataStatClient, requestStatsClientCardInDashBoard, null);
        };

        const getStatsTicketCardInDashBoard = async () => {
            await cargar("Ticket", dataStatTicket, requestStatsTicketCardInDashBoard, null);
        };

        const getStatsFinanceCardInDashBoard = async () => {
            await cargar("Finance", dataStatFinance, requestStatsFinanceCardInDashBoard, null);
        };

        const getStatsFacturacionCardInDashBoard = async () => {
            await cargar("Facturacion", dataStatFacturacion, requestStatsFacturacionCardInDashBoard, null);
        };

        // El refresco de main reintenta si `pedir` lanza; el request nuevo no lanza, así que se convierte su error en excepción.
        const refrescarServidor = crearRefrescoServidor({
            pedir: async () => {
                const r = await requestStatsServerCardInDashBoard();
                if (r.error) throw new Error("servidor");
                return r.datos;
            },
            aplicar: (datos) => {
                dataStatServer.value = datos;
            },
            leerContador: () => count.value,
            fijarContador: (n) => {
                count.value = n;
            },
        });
        const getStatsServerCardInDashBoard = async () => {
            // En el refresco periódico no se vuelve a mostrar «Cargando…».
            if (dataStatServer.value === null || errorDe.Server) cargandoDe.Server = true;
            const ok = await refrescarServidor();
            errorDe.Server = !ok && dataStatServer.value === null;
            cargandoDe.Server = false;
        };

        watch(
            count,
            debounce(() => {
                getStatsServerCardInDashBoard();
            }, 3000)
        );

        return {
            estado,
            estadoTarjetas,
            getStatisticsForTarjetsByStatus,
            getStatsClientCardInDashBoard,
            getStatsTicketCardInDashBoard,
            getStatsFinanceCardInDashBoard,
            getStatsFacturacionCardInDashBoard,
            getStatsServerCardInDashBoard,
            stats,
            dataStatClient,
            dataStatTicket,
            dataStatFinance,
            dataStatFacturacion,
            hasPermission,
            dataStatServer,
            darkMode,
            sinPermisos,
            ultimaActualizacion,
            actualizando,
            actualizar,
        };
    },
};
</script>

<style scoped>
.tc-estado {
    color: var(--tc-muted, #6b7280);
}
</style>
