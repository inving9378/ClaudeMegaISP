<template>
    <div class="mr-ph q-pa-md">
        <q-inner-loading :showing="cargando" />
        <q-banner v-if="error" class="bg-grey-3 text-grey-9" rounded>No se pudo cargar el historial.</q-banner>

        <template v-else-if="r">
            <div class="text-caption text-grey-7 q-mb-sm">Mejor cliente de la caja, en dBm</div>
            <template v-if="!r.vacio">
                <q-banner v-if="r.alerta" rounded :class="r.alerta.nivel === 'rojo' ? 'bg-red-1 text-red-9' : 'bg-amber-1 text-amber-10'" class="q-mb-md">
                    {{ r.alerta.texto }}
                </q-banner>

                <div class="row q-col-gutter-md q-mb-md">
                    <div class="col-12 col-sm-4">
                        <q-card flat bordered><q-card-section>
                            <div class="text-caption text-grey-7">Primera medición</div>
                            <div class="text-h6">{{ r.tarjetas.primera.valor }}</div>
                            <div class="text-caption">{{ r.tarjetas.primera.fecha }}</div>
                        </q-card-section></q-card>
                    </div>
                    <div class="col-12 col-sm-4">
                        <q-card flat bordered><q-card-section>
                            <div class="text-caption text-grey-7">Última medición</div>
                            <div class="text-h6">{{ r.tarjetas.ultima.valor }}</div>
                            <div class="text-caption">{{ r.tarjetas.ultima.fecha }}</div>
                        </q-card-section></q-card>
                    </div>
                    <div class="col-12 col-sm-4">
                        <q-card flat bordered><q-card-section>
                            <div class="text-caption text-grey-7">Cambio contra la primera</div>
                            <div class="text-h6" :style="{ color: colores[r.tarjetas.cambio.semaforo] }">{{ r.tarjetas.cambio.valor }}</div>
                        </q-card-section></q-card>
                    </div>
                </div>

                <apexchart type="line" height="280" :options="opciones" :series="series" />
            </template>

            <q-markup-table flat bordered dense class="q-mt-md">
                <thead>
                    <tr><th class="text-left">Fecha</th><th class="text-left">Tipo</th><th class="text-right">Potencia</th><th class="text-right">Contra la primera</th></tr>
                </thead>
                <tbody>
                    <tr v-if="r.vacio"><td colspan="4" class="text-center text-grey-6">Sin mediciones trimestrales todavía</td></tr>
                    <tr v-for="f in r.filas" :key="f.fecha + f.tipo">
                        <td>{{ f.fecha }}</td>
                        <td>{{ f.tipo }}</td>
                        <td class="text-right">{{ f.potencia }}</td>
                        <td class="text-right" :style="{ color: colores[f.semaforo] }">{{ f.contraPrimera }}</td>
                    </tr>
                </tbody>
            </q-markup-table>
            <div v-if="r.vacio" class="text-caption text-grey-7 q-mt-sm">{{ AYUDA_MEDICIONES }}</div>
        </template>

        <potencia-mensual :layer-id="layerId" :callar-vacio="!!r?.vacio" />
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import { AYUDA_MEDICIONES, resumenHistorial, urlHistorialTrimestral } from "../../helper/potenciaHistorialTab";
import PotenciaMensual from "./PotenciaMensual.vue";

const props = defineProps({ layerId: { type: [Number, String], required: true } });

const colores = { verde: "#2E7D32", ambar: "#EF6C00", rojo: "#C62828" };
const crudo = ref(null);
const cargando = ref(false);
const error = ref(false);
const r = computed(() => (crudo.value ? resumenHistorial(crudo.value) : null));

onMounted(async () => {
    cargando.value = true;
    try {
        crudo.value = (await axios.get(urlHistorialTrimestral(props.layerId))).data;
    } catch (e) {
        error.value = true;
    } finally {
        cargando.value = false;
    }
});

const puntos = computed(() => (crudo.value?.puntos ?? []).filter((p) => p.rx_mejor_dbm !== null));
const series = computed(() => [{ name: "Mejor cliente (dBm)", data: puntos.value.map((p) => ({ x: new Date(p.fecha + "T00:00:00").getTime(), y: p.rx_mejor_dbm })) }]);

const opciones = computed(() => {
    const base = puntos.value[0]?.rx_mejor_dbm ?? 0;
    const bandas = (r.value?.bandas ?? []).map((b) => ({ y: b.desde, y2: b.hasta, fillColor: b.color, opacity: 0.12, borderColor: "transparent" }));
    const valores = puntos.value.map((p) => p.rx_mejor_dbm).concat(r.value?.bandas?.[1] ? [r.value.bandas[1].desde - 1] : []);
    return {
        chart: { toolbar: { show: false }, animations: { enabled: false }, zoom: { enabled: false } },
        colors: ["#1E88E5"],
        stroke: { width: 3, curve: "straight" },
        markers: { size: 5, colors: ["#1E88E5"], strokeColors: "#fff" },
        xaxis: { type: "datetime", labels: { datetimeUTC: false, format: "MMM yyyy" } },
        yaxis: { min: Math.floor(Math.min(...valores) - 1), max: Math.ceil(Math.max(...valores) + 1), title: { text: "dBm" }, labels: { formatter: (v) => Number(v).toFixed(1) } },
        annotations: {
            yaxis: [
                ...bandas,
                { y: base, borderColor: "#1E88E5", strokeDashArray: 5, label: { text: "Instalación", style: { color: "#fff", background: "#1E88E5" } } },
            ],
        },
        tooltip: { x: { format: "dd MMM yyyy" }, y: { formatter: (v) => `${Number(v).toFixed(1)} dBm` } },
        legend: { show: false },
    };
});
</script>
