<template>
    <mkt-tarjeta-panel titulo="Leads por origen" subtitulo="De dónde llegan los leads del mes y cuántos se vuelven clientes" :cargando="cargando">
        <mkt-estado-vacio v-if="error" icono="cloud_off" titulo="No se pudo cargar el reporte" :texto="error" />
        <mkt-tabla-ejecutiva
            v-else
            :columnas="columnas"
            :filas="filas"
            :cargando="cargando"
            vacio-icono="travel_explore"
            vacio-titulo="Aún no hay leads este mes"
            vacio-texto="Cuando entren leads verás aquí de qué origen vienen y cuántos llegan a cliente."
        />
        <template v-if="filas.length && datos?.total" #pie>
            {{ formatoNumero(datos.total.leads) }} leads · {{ formatoNumero(datos.total.calificados) }} calificados · {{ formatoNumero(datos.total.convertidos) }} convertidos a cliente
        </template>
    </mkt-tarjeta-panel>
</template>

<script>
import MktTarjetaPanel from "../kit/MktTarjetaPanel.vue";
import MktTablaEjecutiva from "../kit/MktTablaEjecutiva.vue";
import MktEstadoVacio from "../kit/MktEstadoVacio.vue";
import { formatoNumero, formatoPorcentaje } from "../kit/formato";

/** Leads del mes por origen: leads, calificados, convertidos y sus tasas (solo conteos, sin dinero). */
export default {
    name: "PanelLeadsPorOrigen",
    components: { MktTarjetaPanel, MktTablaEjecutiva, MktEstadoVacio },
    props: {
        datos: { type: Object, default: null },
        cargando: { type: Boolean, default: false },
        error: { type: String, default: "" },
    },
    data() {
        const pct = (v) => (v === null || v === undefined ? "—" : formatoPorcentaje(v));
        return {
            columnas: [
                { name: "origen", label: "Origen", field: "origen", align: "left" },
                { name: "leads", label: "Leads", field: "leads", align: "right", format: (v) => formatoNumero(v) },
                { name: "calificados", label: "Calificados", field: "calificados", align: "right", format: (v) => formatoNumero(v), ocultarEnMovil: true },
                { name: "tasa_calificados", label: "% calificados", field: "tasa_calificados", align: "right", format: pct, ocultarEnMovil: true },
                { name: "convertidos", label: "Clientes", field: "convertidos", align: "right", format: (v) => formatoNumero(v) },
                { name: "tasa_conversion", label: "% conversión", field: "tasa_conversion", align: "right", format: pct },
            ],
        };
    },
    computed: {
        filas() {
            return Array.isArray(this.datos?.data) ? this.datos.data : [];
        },
    },
    methods: { formatoNumero },
};
</script>
