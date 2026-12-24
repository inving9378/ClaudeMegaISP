<template>
    <!-- #2305 — «Vista previa del mapa» de un punto. Va dentro de un contenedor .si-pagina. -->
    <div ref="mapaEl" class="si-mapa"></div>
</template>

<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import L from "leaflet";
import { colorTema } from "../../../../../helpers/colorTema";

defineOptions({ name: "MapaPunto" });

const props = defineProps({
    lat: [Number, String],
    lng: [Number, String],
    activa: { type: Boolean, default: true },
});
const emits = defineEmits(["punto"]);

const mapaEl = ref(null);
let mapa = null;
let marcador = null;
let observador = null;

const valido = (lat, lng) =>
    typeof lat === "number" && typeof lng === "number" && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180;

const ponerMarcador = () => {
    if (!mapa) return;
    const { lat, lng } = props;
    if (!valido(lat, lng)) {
        if (marcador) {
            marcador.remove();
            marcador = null;
        }
        return;
    }
    if (marcador) marcador.setLatLng([lat, lng]);
    else marcador = L.circleMarker([lat, lng], { radius: 9, color: colorTema(), fillColor: colorTema("--mn-principal-claro", "#64B5F6"), fillOpacity: 0.9 }).addTo(mapa);
    mapa.setView([lat, lng], Math.max(mapa.getZoom(), 15));
};

onMounted(() => {
    const hay = valido(props.lat, props.lng);
    mapa = L.map(mapaEl.value, { zoomControl: true }).setView(hay ? [props.lat, props.lng] : [23.6, -102.5], hay ? 15 : 4);
    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: "&copy; OpenStreetMap",
    }).addTo(mapa);
    mapa.on("click", (e) => emits("punto", { lat: Number(e.latlng.lat.toFixed(7)), lng: Number(e.latlng.lng.toFixed(7)) }));
    ponerMarcador();
    // Montado en una pestaña oculta o en un diálogo que aún se anima: Leaflet necesita volver a medirse.
    if (window.ResizeObserver) {
        observador = new ResizeObserver(() => mapa && mapa.invalidateSize());
        observador.observe(mapaEl.value);
    }
    setTimeout(() => mapa && mapa.invalidateSize(), 50);
});

watch(() => [props.lat, props.lng], ponerMarcador);
watch(() => props.activa, async (v) => {
    if (v) {
        await nextTick();
        mapa && mapa.invalidateSize();
    }
});

onBeforeUnmount(() => {
    observador?.disconnect();
    if (mapa) mapa.remove();
    mapa = null;
});
</script>

<style src="./formulario.css"></style>

<style>
/* #3332 — en oscuro los botones de zoom quedaban en blanco con el signo claro (regla global de span). */
[data-layout-mode="dark"] .si-mapa .leaflet-bar a { background: var(--bg-surface); border-color: var(--border-default); color: var(--text-primary); }
[data-layout-mode="dark"] .si-mapa .leaflet-bar a span { color: var(--text-primary) !important; }
[data-layout-mode="dark"] .si-mapa .leaflet-bar a:hover { background: var(--bg-hover); }
[data-layout-mode="dark"] .si-mapa .leaflet-bar a.leaflet-disabled span { opacity: 0.45; }
</style>
