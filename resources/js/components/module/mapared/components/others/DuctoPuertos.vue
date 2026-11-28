<template>
    <!-- #2067: tramo ducto → puerto trasero (solo dibujo) y punta «sin ligar» arrastrable. -->
    <svg ref="raiz" class="mr-dp" :width="ancho" :height="alto">
        <g v-for="l in dibujo.lineas" :key="l.clave" class="mr-dp__linea" :class="{ 'mr-dp--atenuada': atenuado(l.cable_id), 'mr-dp__linea--aviso': l.aviso }" :data-linea="l.clave" :data-cable="l.cable_id">
            <polyline :points="l.puntos" class="mr-dp__funda" />
            <polyline :points="l.puntos" fill="none" :stroke="l.aviso ? ROJO_AVISO : l.color" :stroke-width="l.agrupada ? 3 : 1.8" :stroke-dasharray="l.aviso || l.sinPuerto ? '6 4' : null" stroke-linejoin="miter" />
        </g>
        <!-- #2218: ruta encendida, de la salida del ducto al puerto. Verde APC, azul UPC, con su texto. -->
        <g v-for="l in encendidas" :key="`on-${l.clave}`" class="mr-dp__encendida" :data-encendida="l.clave">
            <polyline :points="l.puntos" class="mr-dp__ruta" :style="{ stroke: l.tono }" />
            <polyline :points="l.puntos" fill="none" :stroke="l.color" stroke-width="2" />
            <polyline :points="l.puntos" class="mr-dp__hormigas" />
            <text v-if="l.texto" :x="l.fin.x" :y="l.fin.y - 4" class="mr-dp__conector" :style="{ fill: l.tono }">{{ l.texto }}</text>
        </g>
        <rect v-for="(r, i) in dibujo.rombos" :key="`r${i}`" :x="r.x - 3" :y="r.y - 3" width="6" height="6" :transform="`rotate(45 ${r.x} ${r.y})`" :fill="r.color" class="mr-dp__rombo" :class="{ 'mr-dp--atenuada': atenuado(r.cable_id) }" />
        <circle v-for="p in dibujo.llegadas" :key="`p${p.puerto_id}`" :cx="p.x" :cy="p.y" :r="RADIO_PUNTO - 1" class="mr-dp__punto" :class="p.lleno ? 'mr-dp__punto--lleno' : 'mr-dp__punto--vacio'" :style="p.color ? { fill: p.color } : null" :data-puerto="p.puerto_id" />
        <text v-for="e in dibujo.etiquetas" :key="`e${e.clave}`" :x="e.x" :y="e.y" text-anchor="middle" class="mr-dp__etiqueta" :class="{ 'mr-dp__etiqueta--aviso': e.aviso, 'mr-dp--atenuada': atenuado(e.cable_id) }">{{ e.texto }}</text>
        <g v-for="s in dibujo.sueltas" :key="`s${s.cable_id}`" class="mr-dp__suelta" :class="{ 'mr-dp__suelta--jalable': editable }" :data-suelta="s.cable_id" @pointerdown.stop.prevent="(ev) => editable && emit('jalar', ev, s)">
            <circle :cx="s.x" :cy="s.y" r="7">
                <title>{{ editable ? `${s.nombre}: arrastra la punta a un puerto trasero` : `${s.nombre}: sin ligar` }}</title>
            </circle>
            <text :x="s.x + s.dentro * 12" :y="s.y + 4" :text-anchor="s.dentro === 1 ? 'start' : 'end'">sin ligar</text>
        </g>
    </svg>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue";
import { conectorDePuerto, puertoEncendido } from "../../../../../composables/useRutasFijas";
import { colorRuta, textoConector } from "../../helper/trazoSite";
import { getLineasDucto, marcaDeEscritura } from "../../helper/layers-request";
import { armarLineas, ROJO_AVISO } from "../../helper/lineasDucto";
import { RADIO_PUNTO } from "../../helper/numeroPuerto";
import { idPuertoDeDom } from "../../helper/cascadaEntradas";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";
import { cableDelDucto, cableDelPuerto, olvidarHilos, publicarHilos } from "../../../../../composables/useHilosPuerto";

const props = defineProps({
    siteId: { type: Number, required: true },
    ancho: { type: Number, default: 2000 },
    alto: { type: Number, default: 1200 },
    cara: { type: String, default: "frente" },
    // Ductos ya dibujados ({ e, g }): de aquí sale el extremo de cada cable.
    ductos: { type: Array, default: () => [] },
    metrosPorPx: { type: Number, default: null },
    // Sube cuando se releen los cables de las entradas: hay que releer los tramos.
    version: { type: Number, default: 0 },
    cableSel: { type: Number, default: null },
    editable: { type: Boolean, default: false },
});
const emit = defineEmits(["jalar"]);

const raiz = ref(null);
const datos = shallowRef(null);
const dibujo = shallowRef({ lineas: [], rombos: [], etiquetas: [], llegadas: [], sueltas: [] });
// #2158: se atenúa lo que no sea el cable elegido en el ducto o el del puerto que se tocó.
const atenuado = (cable) => (props.cableSel ?? cableDelPuerto.value) != null && (props.cableSel ?? cableDelPuerto.value) !== cable;
watch(() => props.cableSel, (c) => (cableDelDucto.value = c), { immediate: true });

const encendidas = computed(() =>
    dibujo.value.lineas.flatMap((l) => {
        const id = (l.puertos ?? []).find(puertoEncendido);
        if (!id) return [];
        const conector = conectorDePuerto(id);
        return [{ ...l, tono: colorRuta(conector), texto: textoConector(conector), fin: l.pts[l.pts.length - 1] }];
    })
);

/** Mide en el DOM los puertos, equipos y racks, en coordenadas del lienzo (sin el zoom). */
const medir = () => {
    const lienzo = raiz.value?.closest(".map-workspace-container");
    if (!lienzo || !lienzo.offsetWidth) return null;
    const base = raiz.value.getBoundingClientRect();
    const k = base.width && props.ancho ? base.width / props.ancho : 1;
    const caja = (el) => {
        const r = el.getBoundingClientRect();
        return r.width ? { left: (r.left - base.left) / k, right: (r.right - base.left) / k, top: (r.top - base.top) / k, bottom: (r.bottom - base.top) / k } : null;
    };
    const puertos = {};
    for (const el of lienzo.querySelectorAll(".mr-puerto[id]")) {
        const id = idPuertoDeDom(el.id);
        const c = id && caja(el);
        if (c) puertos[id] = { x: (c.left + c.right) / 2, y: (c.top + c.bottom) / 2, medioAncho: (c.right - c.left) / 2, medioAlto: (c.bottom - c.top) / 2 };
    }
    const equipos = {};
    for (const el of lienzo.querySelectorAll("[data-mr-equipo]")) {
        const c = caja(el);
        if (c) equipos[el.dataset.mrEquipo] = c;
    }
    const racks = [...lienzo.querySelectorAll('[data-mr-caja^="rack-"]')].map(caja).filter(Boolean).sort((a, b) => a.left - b.left);
    return { puertos, equipos, racks };
};

const redibujar = () => {
    const m = datos.value && medir();
    if (!m) return;
    const inicios = {};
    for (const d of props.ductos) {
        for (const l of d.g.lineas) inicios[l.cable_id] = { x: l.x1, y: l.y1, dentro: d.g.dentro, punta: { x: l.x2, y: l.y2 }, color: l.color };
    }
    dibujo.value = armarLineas({ ...datos.value, ...m, inicios, metrosPorPx: props.metrosPorPx, color: (n) => colorPorNumero(n).hex });
};
let cuadro = 0;
const pedirDibujo = () => {
    if (!cuadro) cuadro = requestAnimationFrame(() => ((cuadro = 0), redibujar()));
};
const cargar = async () => {
    const marca = marcaDeEscritura();
    const r = await getLineasDucto(props.siteId);
    if (!r) return;
    datos.value = r;
    // #2179: una lectura pedida antes de la última escritura no regresa los puertos al color anterior.
    if (marca === marcaDeEscritura()) publicarHilos(r.cables, r.calidad_empalme_db);
    await nextTick();
    pedirDibujo();
};
watch(() => [props.siteId, props.version], cargar);
watch(() => [props.ductos, props.metrosPorPx, props.cara, props.ancho], () => nextTick(pedirDibujo));

// Los equipos se mueven, cambian de alto o de cara sin avisar: se vuelve a medir. El pan (estilo del lienzo) no cuenta.
let mutaciones = null;
let tamano = null;
onMounted(() => {
    const lienzo = raiz.value?.closest(".map-workspace-container");
    if (!lienzo) return;
    mutaciones = new MutationObserver((lista) => {
        if (lista.some((m) => m.target !== lienzo && !(raiz.value && raiz.value.contains(m.target)))) pedirDibujo();
    });
    mutaciones.observe(lienzo, { subtree: true, childList: true, attributes: true, attributeFilter: ["style", "class", "id"] });
    tamano = new ResizeObserver(pedirDibujo);
    tamano.observe(lienzo);
    cargar();
});
onBeforeUnmount(() => {
    mutaciones?.disconnect();
    tamano?.disconnect();
    cancelAnimationFrame(cuadro);
    olvidarHilos();
});
</script>

<style scoped>
.mr-dp { position: absolute; left: 0; top: 0; pointer-events: none; z-index: 7; overflow: visible; }
.mr-dp__ruta { fill: none; stroke-width: 7; stroke-linejoin: miter; }
.mr-dp__hormigas { fill: none; stroke: #111; stroke-width: 2; stroke-dasharray: 6 10; animation: mr-hormigas 0.8s linear infinite; }
.mr-dp__conector { font: 700 11px Inter, sans-serif; paint-order: stroke; stroke: #fff; stroke-width: 3px; }
[data-layout-mode="dark"] .mr-dp__hormigas { stroke: #fff; }
[data-layout-mode="dark"] .mr-dp__conector { stroke: #111; }
@media (prefers-reduced-motion: reduce) { .mr-dp__hormigas { animation: none; } }
.mr-dp__funda { fill: none; stroke: rgba(55, 65, 81, 0.55); stroke-width: 3.2; }
.mr-dp__linea--aviso .mr-dp__funda { stroke: rgba(255, 255, 255, 0.8); }
.mr-dp__rombo { stroke: #374151; stroke-width: 1; }
.mr-dp__punto { stroke: #1f2937; stroke-width: 1.4; }
.mr-dp__punto--lleno { fill: #374151; }
.mr-dp__punto--vacio { fill: #fff; }
.mr-dp__etiqueta { font: 600 11px Inter, sans-serif; fill: #1f2937; paint-order: stroke; stroke: rgba(255, 255, 255, 0.9); stroke-width: 3px; }
.mr-dp__etiqueta--aviso { fill: #c62828; }
.mr-dp__suelta circle { fill: #fff; stroke: #c62828; stroke-width: 3; }
.mr-dp__suelta text { font: 700 11px Inter, sans-serif; fill: #c62828; paint-order: stroke; stroke: #fff; stroke-width: 3px; }
.mr-dp__suelta--jalable { pointer-events: auto; cursor: grab; touch-action: none; }
.mr-dp--atenuada { opacity: 0.15; }
[data-layout-mode="dark"] .mr-dp__funda { stroke: rgba(229, 231, 235, 0.45); }
[data-layout-mode="dark"] .mr-dp__rombo { stroke: #e5e7eb; }
[data-layout-mode="dark"] .mr-dp__punto { stroke: #e5e7eb; }
[data-layout-mode="dark"] .mr-dp__punto--lleno { fill: #d1d5db; }
[data-layout-mode="dark"] .mr-dp__punto--vacio { fill: #111827; }
[data-layout-mode="dark"] .mr-dp__etiqueta { fill: #f3f4f6; stroke: rgba(0, 0, 0, 0.8); }
[data-layout-mode="dark"] .mr-dp__etiqueta--aviso { fill: #ef9a9a; }
[data-layout-mode="dark"] .mr-dp__suelta circle { fill: #111827; stroke: #ef9a9a; }
[data-layout-mode="dark"] .mr-dp__suelta text { fill: #ef9a9a; stroke: #111827; }
</style>
