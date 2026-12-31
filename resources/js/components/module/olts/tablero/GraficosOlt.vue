<template>
    <div class="olt-ui olt-graficos" :class="{ 'olt-oscuro': darkMode }">
        <aviso-datos-viejos :origen="datos.origen" :sincronizado-en="datos.sincronizado_en" />

        <header class="olt-graficos__encabezado">
            <div>
                <h2 class="olt-graficos__titulo">Gráficos</h2>
                <actualizado-hace :origen="datos.origen" :sincronizado-en="datos.sincronizado_en" />
            </div>
            <q-btn no-caps outline color="primary" icon="refresh" label="Recargar" :loading="cargando" @click="cargar" />
        </header>

        <q-banner v-if="error" rounded class="olt-graficos__error">
            {{ error }}
            <template v-slot:action>
                <q-btn flat no-caps label="Reintentar" @click="cargar" />
            </template>
        </q-banner>

        <div v-else-if="!cargando && !datos.onus.total" class="olt-graficos__vacio">
            Aún no hay ONUs en la copia local para graficar.
        </div>

        <div v-else class="olt-graficos__rejilla">
            <section class="olt-graficos__bloque">
                <h3>ONUs por estado</h3>
                <apexchart :key="`e${clave}`" type="donut" height="280" :options="opcionesEstados" :series="serieEstados" />
            </section>
            <section class="olt-graficos__bloque">
                <h3>ONUs por señal</h3>
                <apexchart :key="`s${clave}`" type="bar" height="280" :options="opcionesSenales" :series="serieSenales" />
            </section>
            <section class="olt-graficos__bloque olt-graficos__bloque--ancho">
                <h3>ONUs por OLT</h3>
                <apexchart :key="`o${clave}`" type="bar" height="320" :options="opcionesOlts" :series="serieOlts" />
            </section>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import axios from "axios";
import ActualizadoHace from "../ui/ActualizadoHace.vue";
import AvisoDatosViejos from "../ui/AvisoDatosViejos.vue";
import { ESTADOS_ONU, SENALES } from "../ui/formato";
import { Apexchart as apexchart } from "../../../../helpers/graficas";
import { darkMode } from "../../../../hook/appConfig";

defineOptions({ name: "GraficosOlt" });

// Datos de la copia local (mismo servicio que el Dashboard); nada va directo a SmartOLT.
const datos = ref({ onus: { total: 0, estados: {} }, senales: {}, olts: [], origen: null, sincronizado_en: null });
const cargando = ref(false);
const error = ref("");

// Paletas por tono, claro y oscuro (sin morado).
const PALETA = {
    claro: { primario: "#1e88e5", verde: "#1b7f3b", rojo: "#c62828", ambar: "#b26a00", gris: "#78828f", texto: "#1f2933" },
    oscuro: { primario: "#64b5f6", verde: "#6fd08c", rojo: "#ff8a80", ambar: "#ffc766", gris: "#a3afbf", texto: "#e6ebf2" },
};
const p = computed(() => (darkMode.value ? PALETA.oscuro : PALETA.claro));
const clave = computed(() => (darkMode.value ? "o" : "c"));

const base = computed(() => ({
    chart: { toolbar: { show: false }, background: "transparent", fontFamily: "inherit" },
    theme: { mode: darkMode.value ? "dark" : "light" },
    legend: { labels: { colors: p.value.texto } },
    noData: { text: "Sin datos" },
}));

const estados = computed(() => Object.keys(ESTADOS_ONU).filter((k) => (datos.value.onus.estados[k] || 0) > 0));
const serieEstados = computed(() => estados.value.map((k) => datos.value.onus.estados[k]));
const opcionesEstados = computed(() => ({
    ...base.value,
    labels: estados.value.map((k) => ESTADOS_ONU[k].texto),
    colors: estados.value.map((k) => p.value[ESTADOS_ONU[k].tono]),
    stroke: { colors: [darkMode.value ? "#1f2630" : "#ffffff"] },
    dataLabels: { enabled: false },
}));

const senales = computed(() => Object.keys(SENALES));
const serieSenales = computed(() => [{ name: "ONUs", data: senales.value.map((k) => datos.value.senales[k] || 0) }]);
const opcionesSenales = computed(() => ({
    ...base.value,
    xaxis: { categories: senales.value.map((k) => SENALES[k].texto), labels: { style: { colors: p.value.texto } } },
    yaxis: { labels: { style: { colors: p.value.texto }, formatter: (v) => Math.round(v) } },
    colors: senales.value.map((k) => p.value[SENALES[k].tono]),
    plotOptions: { bar: { distributed: true, borderRadius: 4 } },
    legend: { show: false },
    dataLabels: { enabled: false },
}));

const serieOlts = computed(() => [
    { name: "En línea", data: datos.value.olts.map((o) => o.onus_en_linea) },
    { name: "Otras", data: datos.value.olts.map((o) => Math.max(0, o.onus - o.onus_en_linea)) },
]);
const opcionesOlts = computed(() => ({
    ...base.value,
    chart: { ...base.value.chart, stacked: true },
    xaxis: { categories: datos.value.olts.map((o) => o.nombre), labels: { style: { colors: p.value.texto }, trim: true } },
    yaxis: { labels: { style: { colors: p.value.texto }, formatter: (v) => Math.round(v) } },
    colors: [p.value.verde, p.value.gris],
    dataLabels: { enabled: false },
}));

let turno = 0;
const cargar = async () => {
    const mio = ++turno;
    cargando.value = true;
    try {
        const { data } = await axios.post("/olts/servicio/tablero", {});
        if (mio !== turno) return;
        datos.value = data;
        error.value = "";
    } catch (e) {
        if (mio !== turno) return;
        error.value =
            e.response?.status === 403
                ? "No tienes permiso para ver esta información."
                : "No se pudieron cargar los gráficos.";
    } finally {
        if (mio === turno) cargando.value = false;
    }
};

let reloj;
onMounted(() => {
    cargar();
    reloj = setInterval(cargar, 60000);
});
onUnmounted(() => clearInterval(reloj));
</script>

<style scoped>
.olt-graficos { display: flex; flex-direction: column; gap: 14px; }
.olt-graficos__encabezado { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
.olt-graficos__titulo { margin: 0; font-size: 20px; font-weight: 700; line-height: 1.3; color: var(--olt-texto); }
.olt-graficos__error { background: var(--olt-rojo-fondo); color: var(--olt-rojo); }
.olt-graficos__vacio { padding: 24px; text-align: center; color: var(--olt-texto-tenue); }
.olt-graficos__rejilla { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.olt-graficos__bloque {
    min-width: 0;
    padding: 12px;
    border: 1px solid var(--olt-borde);
    border-radius: 10px;
    background: var(--olt-superficie);
}
.olt-graficos__bloque h3 { margin: 0 0 8px; font-size: 15px; font-weight: 700; color: var(--olt-texto); }
.olt-graficos__bloque--ancho { grid-column: 1 / -1; }
@media (max-width: 900px) { .olt-graficos__rejilla { grid-template-columns: minmax(0, 1fr); } }
</style>
