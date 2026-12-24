<template>
    <div v-if="!(callarVacio && datos && !datos.meses.length)" class="q-mt-md">
        <div class="text-subtitle1">Lectura mensual</div>
        <div class="text-caption text-grey-7 q-mb-sm">Potencia recibida por las ONU según las capturas guardadas, en dBm</div>

        <q-banner v-if="error" class="bg-grey-3 text-grey-9" rounded>No se pudo cargar la lectura mensual.</q-banner>
        <q-banner v-else-if="datos && !datos.meses.length" class="bg-grey-3 text-grey-9" rounded>Aún no hay capturas con lectura en esta caja.</q-banner>
        <template v-else-if="datos">
            <q-select v-model="cliente" :options="opcionesCliente(datos)" emit-value map-options outlined dense class="q-mb-sm" />
            <apexchart type="line" height="260" :options="opciones" :series="series" />
        </template>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import { TODOS, opcionesCliente, seriesMensuales, urlHistorialMensual } from "../../helper/potenciaMensual";

const props = defineProps({ layerId: { type: [Number, String], required: true }, callarVacio: { type: Boolean, default: false } });

const datos = ref(null);
const error = ref(false);
const cliente = ref(TODOS);
const series = computed(() => seriesMensuales(datos.value, cliente.value));

const opciones = {
    chart: { toolbar: { show: false }, animations: { enabled: false }, zoom: { enabled: false } },
    // Promedio en azul cielo; mínima y máxima en tonos vecinos y punteadas.
    colors: ["#7dd3fc", "#0369a1", "#38bdf8"],
    stroke: { width: 3, curve: "straight", dashArray: [0, 5, 5] },
    markers: { size: 5 },
    xaxis: { type: "datetime", labels: { datetimeUTC: false, format: "MMM yyyy" } },
    yaxis: { title: { text: "dBm" }, labels: { formatter: (v) => Number(v).toFixed(1) } },
    tooltip: { x: { format: "MMM yyyy" }, y: { formatter: (v) => `${Number(v).toFixed(1)} dBm` } },
    legend: { position: "bottom" },
};

onMounted(async () => {
    try {
        datos.value = (await axios.get(urlHistorialMensual(props.layerId))).data;
    } catch (e) {
        error.value = true;
    }
});
</script>
