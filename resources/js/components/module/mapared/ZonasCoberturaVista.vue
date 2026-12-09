<template>
    <!-- #2530 (Z2): vista de SOLO zonas de cobertura publicadas (rol Vendedor). Sin datos de la red:
         el servidor (/zonas-cobertura/api/*) ya filtra; aquí solo se dibuja lo que llega. -->
    <div class="zc-vista">
        <div class="zc-barra">
            <form class="zc-buscador" @submit.prevent="buscar">
                <input
                    v-model="texto"
                    type="text"
                    class="form-control"
                    placeholder="Escribe una dirección para saber si hay cobertura…"
                />
                <button type="submit" class="btn zc-btn" :disabled="buscando || !texto.trim()">
                    {{ buscando ? "Buscando…" : "Buscar" }}
                </button>
            </form>
            <ul v-if="resultados.length" class="zc-resultados">
                <li v-for="(r, i) in resultados" :key="i" @click="elegir(r)">{{ r.name }}</li>
            </ul>
            <div v-if="mensaje" class="zc-mensaje">{{ mensaje }}</div>
            <div v-if="respuesta" class="zc-respuesta" :class="respuesta.cobertura ? 'si' : 'no'">
                <strong>{{ respuesta.cobertura ? "Sí hay cobertura" : "Sin cobertura" }}</strong>
                en {{ respuesta.lugar }}<span v-if="respuesta.zona">, zona «{{ respuesta.zona }}» ({{ etiquetaEstado(respuesta.estado) }})</span>.
            </div>
            <div class="zc-leyenda">
                <span><i style="background:#1E88E5"></i>Con servicio</span>
                <span><i style="background:#FB8C00"></i>En construcción</span>
                <span><i style="background:#9E9E9E"></i>Sin servicio</span>
                <span class="zc-ayuda">También puedes hacer clic en el mapa para consultar un punto.</span>
            </div>
        </div>
        <div ref="mapaEl" class="zc-mapa"></div>
    </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from "vue";
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import "leaflet-control-geocoder";
import * as turf from "@turf/turf";
import { colorZona } from "./helper/capaZonaCobertura";

const ETIQUETAS = { con_servicio: "con servicio", en_construccion: "en construcción", sin_servicio: "sin servicio" };

const mapaEl = ref(null);
const texto = ref("");
const buscando = ref(false);
const resultados = ref([]);
const mensaje = ref("");
const respuesta = ref(null);

let mapa = null;
let capaZonas = null;
let marcador = null;
let zonas = [];
const geocoder = L.Control.Geocoder.nominatim({
    geocodingQueryParams: { countrycodes: "mx", "accept-language": "es", bounded: 1, viewbox: "-118.453,14.388,-86.493,32.718" },
});

const etiquetaEstado = (e) => ETIQUETAS[e] || ETIQUETAS.con_servicio;

const zonaEn = (lat, lng) => {
    const p = turf.point([lng, lat]);
    return zonas.find((f) => {
        try {
            return turf.booleanPointInPolygon(p, f);
        } catch (e) {
            return false;
        }
    });
};

const consultar = async (lat, lng, lugar) => {
    mensaje.value = "";
    respuesta.value = null;
    if (marcador) marcador.remove();
    marcador = L.marker([lat, lng]).addTo(mapa);
    try {
        const { data } = await axios.get("/zonas-cobertura/api/consultar", { params: { lat, lng } });
        const z = zonaEn(lat, lng);
        respuesta.value = {
            cobertura: !!data.cobertura,
            lugar: lugar || `${lat.toFixed(5)}, ${lng.toFixed(5)}`,
            zona: z?.properties?.nombre || null,
            estado: z?.properties?.estado || null,
        };
    } catch (e) {
        mensaje.value = "No se pudo consultar la cobertura. Intenta de nuevo.";
    }
};

const buscar = () => {
    const q = texto.value.trim();
    if (!q) return;
    buscando.value = true;
    resultados.value = [];
    mensaje.value = "";
    geocoder.geocode(q, (r) => {
        buscando.value = false;
        resultados.value = (r || []).slice(0, 6);
        if (!resultados.value.length) mensaje.value = "Dirección no encontrada.";
        else if (resultados.value.length === 1) elegir(resultados.value[0]);
    });
};

const elegir = (r) => {
    resultados.value = [];
    const { lat, lng } = r.center;
    mapa.setView([lat, lng], 17);
    consultar(lat, lng, r.name);
};

const cargarZonas = async () => {
    try {
        const { data } = await axios.get("/zonas-cobertura/api/zonas");
        zonas = data?.features || [];
    } catch (e) {
        zonas = [];
        mensaje.value = "No se pudieron cargar las zonas de cobertura.";
    }
    capaZonas = L.geoJSON({ type: "FeatureCollection", features: zonas }, {
        style: (f) => {
            const c = colorZona(f.properties || {});
            return { color: c, weight: 2, fillColor: c, fillOpacity: 0.2 };
        },
        onEachFeature: (f, layer) => {
            layer.bindTooltip(`${f.properties?.nombre || "Zona"} · ${etiquetaEstado(f.properties?.estado)}`, { sticky: true });
            layer.on("click", (ev) => consultar(ev.latlng.lat, ev.latlng.lng));
        },
    }).addTo(mapa);
    if (zonas.length) {
        const b = capaZonas.getBounds();
        if (b.isValid()) mapa.fitBounds(b, { padding: [20, 20] });
    }
};

onMounted(() => {
    mapa = L.map(mapaEl.value).setView([19.72, -99.09], 12);
    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(mapa);
    mapa.on("click", (ev) => consultar(ev.latlng.lat, ev.latlng.lng));
    cargarZonas();
});

onBeforeUnmount(() => {
    if (mapa) mapa.remove();
    mapa = null;
});
</script>

<style scoped>
.zc-vista { display: flex; flex-direction: column; height: calc(100vh - 110px); gap: 8px; padding: 8px; }
.zc-barra { position: relative; }
.zc-buscador { display: flex; gap: 8px; }
.zc-btn { background: #1E88E5; color: #fff; white-space: nowrap; }
.zc-btn:disabled { opacity: 0.6; }
.zc-resultados { position: absolute; z-index: 1000; background: var(--bs-body-bg, #fff); border: 1px solid #ccc; list-style: none; margin: 2px 0 0; padding: 0; width: 100%; max-width: 700px; }
.zc-resultados li { padding: 6px 10px; cursor: pointer; }
.zc-resultados li:hover { background: rgba(30, 136, 229, 0.12); }
.zc-mensaje { margin-top: 6px; color: #c62828; }
.zc-respuesta { margin-top: 6px; padding: 6px 10px; border-radius: 4px; border-left: 4px solid; }
.zc-respuesta.si { border-color: #1E88E5; background: rgba(30, 136, 229, 0.1); }
.zc-respuesta.no { border-color: #9E9E9E; background: rgba(158, 158, 158, 0.12); }
.zc-leyenda { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 6px; font-size: 0.85rem; align-items: center; }
.zc-leyenda i { display: inline-block; width: 12px; height: 12px; border-radius: 2px; margin-right: 4px; vertical-align: middle; }
.zc-ayuda { opacity: 0.75; }
.zc-mapa { flex: 1; min-height: 400px; border-radius: 4px; }
</style>
