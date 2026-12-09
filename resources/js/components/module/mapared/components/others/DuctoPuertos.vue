<template>
    <!-- #2067: tramo ducto → puerto trasero (solo dibujo) y punta «sin ligar» arrastrable. -->
    <svg ref="raiz" class="mr-dp" :width="ancho" :height="alto">
        <!-- #2590: un <path> por grupo (estilo + atenuación) en vez de un <g> con dos <polyline> por línea: Atrás pasaba
             de ~1,700 nodos SVG y el pan/zoom repintaba cada uno. Mismo trazo, mismos colores. -->
        <path v-for="f in trazos.fundas" :key="f.clave" :d="f.d" class="mr-dp__funda" :class="{ 'mr-dp--atenuada': f.atenuada, 'mr-dp__funda--aviso': f.aviso }" />
        <path v-for="t in trazos.lineas" :key="t.clave" :d="t.d" fill="none" :stroke="t.stroke" :stroke-width="t.ancho" :stroke-dasharray="t.dash" stroke-linejoin="miter" :class="{ 'mr-dp--atenuada': t.atenuada }" />
        <!-- #2218: ruta encendida, de la salida del ducto al puerto. Verde APC, azul UPC, con su texto. -->
        <g v-for="l in encendidas" :key="`on-${l.clave}`" class="mr-dp__encendida" :data-encendida="l.clave">
            <polyline :points="l.puntos" class="mr-dp__ruta" :style="{ stroke: l.tono }" />
            <polyline :points="l.puntos" fill="none" :stroke="l.color" stroke-width="2" />
            <polyline :points="l.puntos" class="mr-dp__hormigas" />
            <text v-if="l.texto" :x="l.fin.x" :y="l.fin.y - 4" class="mr-dp__conector" :style="{ fill: l.tono }">{{ l.texto }}</text>
        </g>
        <path v-for="r in trazos.rombos" :key="r.clave" :d="r.d" :fill="r.color" class="mr-dp__rombo" :class="{ 'mr-dp--atenuada': r.atenuada }" />
        <path v-for="p in trazos.puntos" :key="p.clave" :d="p.d" class="mr-dp__punto" :class="p.lleno ? 'mr-dp__punto--lleno' : 'mr-dp__punto--vacio'" :style="p.color ? { fill: p.color } : null" />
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

// #2590: agrupa los trazos por estilo para pintar un <path> por grupo. El orden se conserva dentro de cada grupo.
const agrupar = (lista, claveDe, armar, segmento) => {
    const grupos = new Map();
    for (const x of lista) {
        const clave = claveDe(x);
        if (!grupos.has(clave)) grupos.set(clave, { ...armar(x), clave, d: "" });
        grupos.get(clave).d += segmento(x);
    }
    return [...grupos.values()];
};
const trazos = computed(() => {
    const d = dibujo.value;
    const at = (c) => atenuado(c);
    const linea = (l) => `M${l.puntos}`;
    const fundas = agrupar(d.lineas, (l) => `f${at(l.cable_id)}|${!!l.aviso}`, (l) => ({ atenuada: at(l.cable_id), aviso: !!l.aviso }), linea);
    const ficha = (l) => ({ stroke: l.aviso ? ROJO_AVISO : l.color, ancho: l.agrupada ? 3 : 1.8, dash: l.aviso || l.sinPuerto ? "6 4" : null, atenuada: at(l.cable_id) });
    const lineas = agrupar(d.lineas, (l) => JSON.stringify(ficha(l)), ficha, linea);
    // Rombo de 6x6 girado 45°: media diagonal 3·√2.
    const h = 3 * Math.SQRT2;
    const rombo = (r) => `M${r.x},${r.y - h}L${r.x + h},${r.y}L${r.x},${r.y + h}L${r.x - h},${r.y}Z`;
    const rombos = agrupar(d.rombos, (r) => `${r.color}|${at(r.cable_id)}`, (r) => ({ color: r.color, atenuada: at(r.cable_id) }), rombo);
    const rp = RADIO_PUNTO - 1;
    const punto = (p) => `M${p.x - rp},${p.y}a${rp},${rp} 0 1,0 ${2 * rp},0a${rp},${rp} 0 1,0 ${-2 * rp},0Z`;
    const puntos = agrupar(d.llegadas, (p) => `${!!p.lleno}|${p.color ?? ""}`, (p) => ({ lleno: !!p.lleno, color: p.color ?? null }), punto);
    return { fundas, lineas, rombos, puntos };
});

/** Mide en el DOM los puertos, equipos y racks, en coordenadas del lienzo (sin el zoom). */
const medir = () => {
    const lienzo = raiz.value?.closest(".map-workspace-container");
    if (!lienzo || !lienzo.offsetWidth) return null;
    const base = raiz.value.getBoundingClientRect();
    const k = base.width && props.ancho ? base.width / props.ancho : 1;
    // #2590: redondeo a 0.1 px del lienzo: tras un zoom la medida trae ruido de punto flotante que cambiaba todos los
    // atributos del SVG (miles de mutaciones) sin mover nada a la vista.
    const r1 = (v) => Math.round(v * 10) / 10;
    const caja = (el) => {
        const r = el.getBoundingClientRect();
        return r.width ? { left: r1((r.left - base.left) / k), right: r1((r.right - base.left) / k), top: r1((r.top - base.top) / k), bottom: r1((r.bottom - base.top) / k) } : null;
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
// #2590: mientras se arrastra o se acerca la vista (clase mr-paneando del lienzo) no se vuelve a medir: las medidas
// están en coordenadas del lienzo (sin pan ni zoom), así que el dibujo no cambia; se redibuja una vez al soltar.
let pendiente = false;
const enGesto = () => !!raiz.value?.closest(".map-workspace-container")?.classList.contains("mr-paneando");
const pedirDibujo = () => {
    if (enGesto()) {
        pendiente = true;
        return;
    }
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
let reposo = 0;
let ultimoGesto = 0;
let tamano = null;
onMounted(() => {
    const lienzo = raiz.value?.closest(".map-workspace-container");
    if (!lienzo) return;
    mutaciones = new MutationObserver((lista) => {
        // #2590: al soltar el gesto (se quita mr-paneando del lienzo) se hace el redibujo que quedó pendiente.
        // #2590: se espera a que la vista quede quieta (la rueda quita y pone mr-paneando entre golpes); remedir a media
        // ráfaga de zoom costaba cientos de ms por golpe y no cambia nada a la vista.
        if (pendiente && !enGesto()) {
            clearTimeout(reposo);
            reposo = setTimeout(() => {
                if (!pendiente || enGesto()) return;
                pendiente = false;
                pedirDibujo();
            }, 400);
            return;
        }
        // #2590: a media pan/zoom las mutaciones del lienzo son de otras capas que siguen la vista (bandeja, rejillas,
        // conexiones), no equipos que se movieron; contarlas dejaba un redibujo completo (~1,400 medidas) tras cada gesto.
        if (enGesto()) { ultimoGesto = performance.now(); return; }
        // #2590: con la rueda mr-paneando se quita entre golpes y las capas que siguen la vista vuelven a medir justo
        // después (bandeja a 350 ms); esas mutaciones tampoco son equipos que cambiaron: no redibujar a media ráfaga.
        if (performance.now() - ultimoGesto < 800) return;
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
    clearTimeout(reposo);
    olvidarHilos();
});
</script>

<style scoped>
.mr-dp { position: absolute; left: 0; top: 0; pointer-events: none; z-index: 7; overflow: visible; }
.mr-dp__ruta { fill: none; stroke-width: 7; stroke-linejoin: miter; }
.mr-dp__hormigas { fill: none; stroke: #111; stroke-width: 2; stroke-dasharray: 6 10; animation: mr-hormigas 0.8s linear infinite; }
/* #2590: como las demás hormigas (#2501), se pausan mientras se mueve o se acerca la vista. */
:global(.mr-paneando) .mr-dp__hormigas { animation-play-state: paused; }
.mr-dp__conector { font: 700 11px Inter, sans-serif; paint-order: stroke; stroke: #fff; stroke-width: 3px; }
[data-layout-mode="dark"] .mr-dp__hormigas { stroke: #fff; }
[data-layout-mode="dark"] .mr-dp__conector { stroke: #111; }
@media (prefers-reduced-motion: reduce) { .mr-dp__hormigas { animation: none; } }
.mr-dp__funda { fill: none; stroke: rgba(55, 65, 81, 0.55); stroke-width: 3.2; }
.mr-dp__funda--aviso { stroke: rgba(255, 255, 255, 0.8); }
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
