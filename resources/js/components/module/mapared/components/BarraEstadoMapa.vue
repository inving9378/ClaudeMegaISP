<template>
    <!-- #3101: barra de estado inferior y registro de la vista (quién y cuándo). -->
    <div class="mbe" :class="{ 'mbe--oscuro': dark }" aria-label="Estado del mapa">
        <span title="Versión del sistema">{{ version || "Sin versión" }}</span>
        <span title="Coordenadas del cursor (o del centro)">{{ textoCoordenadas(punto) }}</span>
        <span title="Escala">{{ escala }}</span>
        <span class="mbe-largo" :title="'Filtros activos: ' + filtrosTexto">{{ filtrosTexto }}</span>
        <span class="mbe-largo mbe-vista" role="status" :title="lineaVista">{{ lineaVista }}</span>
    </div>
</template>

<script setup>
import { ref, computed, watch, onBeforeUnmount } from "vue";
import { textoCoordenadas, textoEscala, textoFiltros, textoRegistro, textoVista } from "../helper/estadoMapa";

const props = defineProps({
    version: { type: String, default: "" },
    zonas: { type: Array, default: () => [] },
    filtros: { type: Object, required: true },
    proyectos: { type: Array, default: () => [] },
    dark: { type: Boolean, default: false },
});

const punto = ref(null);
const escala = ref("—");
const registro = ref(null);
const filtrosTexto = computed(() => textoFiltros(props.filtros, props.proyectos));
const lineaVista = computed(() => `Vista: ${textoVista(props.zonas.length)} · ${textoRegistro(registro.value)}`);

// Registro en la bitácora: al abrir el mapa y al cambiar de vista o de filtros (con pausa para no repetir).
let turno = 0;
let espera = null;
const registrar = async () => {
    const mio = ++turno;
    try {
        const { data } = await axios.post("/mapa-red/api/vista-registro", {
            modo: props.zonas.length ? "zona" : "todo",
            zonas: props.zonas,
            filtros: props.filtros,
        });
        if (mio === turno) registro.value = data;
    } catch (e) {
        if (mio === turno) registro.value = null;
    }
};
watch(
    () => JSON.stringify([props.zonas, props.filtros]),
    () => {
        registro.value = null;
        clearTimeout(espera);
        espera = setTimeout(registrar, 1500);
    },
    { immediate: true }
);

let mapa = null;
const verEscala = () => {
    escala.value = textoEscala(mapa.getCenter().lat, mapa.getZoom());
};
const alMover = () => {
    punto.value = mapa.getCenter();
    verEscala();
};
const alCursor = (e) => { punto.value = e.latlng; };
/** El mapa lo crea el padre después de montar la barra. */
const conectar = (m) => {
    mapa = m;
    mapa.on("moveend zoomend", alMover);
    mapa.on("mousemove", alCursor);
    if (mapa._loaded) alMover();
};
onBeforeUnmount(() => {
    clearTimeout(espera);
    mapa?.off("moveend zoomend", alMover);
    mapa?.off("mousemove", alCursor);
});
defineExpose({ conectar });
</script>

<style>
.mbe { position: absolute; left: 0; right: 0; bottom: 0; z-index: 1001; display: flex; align-items: center; gap: 14px; height: 26px; padding: 0 48px; overflow: hidden; white-space: nowrap; font-size: 12px; background: #fff; color: #27313b; border-top: 1px solid #c7d0d9; font-variant-numeric: tabular-nums; }
.mbe-largo { overflow: hidden; text-overflow: ellipsis; min-width: 0; }
.mbe-vista { color: #1565c0; }
.mbe--oscuro { background: #26303a; color: #e6edf3; border-color: #4a5663; }
.mbe--oscuro .mbe-vista { color: #90caf9; }
/* La barra ocupa el borde inferior: lo que vivía ahí sube. */
.mapared-map-container .leaflet-bottom,
.mapared-map-container .gm-style-cc { margin-bottom: 26px; }
.mapared-map-container .mfz,
.mapared-map-container .mapared-ruta-luz-leyenda { bottom: 50px; }
</style>
