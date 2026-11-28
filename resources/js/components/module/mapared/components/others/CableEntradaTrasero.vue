<template>
    <!-- #1688 (E2b de #1677): cable negro trasero de las entradas montado sobre el ODF del rack. Solo dibujo, solo lectura:
         lo alimenta el plan `data.entradas_odf` del equipo. Va FUERA y a la izquierda del equipo (franja TRASERA), debajo
         de él en el orden de capas, con borde fino claro; el corchete queda al costado derecho de las filas que alimenta.
         Las filas llegan medidas del DOM (px de layout), así que el zoom 100/75/50 % no lo desfasa. -->
    <svg v-if="dib.length" class="ceot" :width="franjaX + ancho + 170" :height="alto" :style="{ left: `-${franjaX}px` }" aria-hidden="true">
        <!-- franja TRASERA a lo alto de todo el ODF; el tramo que alimenta cada troncal se marca con su color -->
        <rect :x="franjaX - FRANJA" y="0" :width="FRANJA" :height="alto" class="ceot__trasera" />
        <text :x="franjaX - FRANJA / 2" :y="alto / 2" class="ceot__trasera-txt" :transform="`rotate(-90 ${franjaX - FRANJA / 2} ${alto / 2})`">TRASERA</text>
        <g
            v-for="t in dib"
            :key="t.id"
            class="ceot__cable"
            :class="{ 'ceot__cable--atenuado': atenuada(t.id), 'ceot__cable--activo': resaltada === t.id }"
            :data-troncal="t.id"
            @mouseenter="emit('hover', t.id)"
            @mouseleave="emit('hover', null)"
            @click.stop="emit('fijar', t.id)"
        >
            <rect :x="franjaX - FRANJA" :y="t.llave.y1" :width="FRANJA" :height="t.llave.y2 - t.llave.y1" class="ceot__tramo" :stroke="t.color" />
            <path :d="t.trazo.d" class="ceot__borde" />
            <path :d="t.trazo.d" class="ceot__negro" />
            <path :d="t.trazo.dPunteado" class="ceot__borde" />
            <path :d="t.trazo.dPunteado" class="ceot__negro ceot__punteado" />
            <path :d="`M${franjaX + ancho + 4},${t.llave.y1} q8,0 8,8 V${t.llave.y2 - 8} q0,8 -8,8`" fill="none" :stroke="t.color" stroke-width="2" class="ceot__corchete" />
            <text :x="franjaX + ancho + 18" :y="t.llave.yMedio + 4" :fill="t.color" class="ceot__etiqueta">{{ t.texto }}</text>
        </g>
    </svg>
</template>

<script setup>
import { computed, getCurrentInstance, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { etiquetaTroncal, geometriaLlave, trazoCable, troncalesConColor, troncalesDePlan } from "../../helper/entradasOdf.js";
import { cuadriculaDe } from "../../helper/placaRack.js";

// El equipo (ODF) se mide del DOM: la placa hermana `.mr-placa-equipo` dentro del mismo `.mr-equipo`.
// #1690 (E2c): `resaltada` (id de la troncal bajo el cursor o fijada) la decide el padre y la comparte con la placa y el detalle.
const props = defineProps({ device: { type: Object, required: true }, resaltada: { type: String, default: null } });
const emit = defineEmits(["hover", "fijar"]);
const atenuada = (id) => props.resaltada != null && props.resaltada !== id;
const yo = getCurrentInstance();
const filas = ref([]);
const ancho = ref(0);
const alto = ref(0);
const medida = ref(false);

const troncales = computed(() => (props.device.type === "organizer" ? troncalesConColor(troncalesDePlan(props.device.data)) : []));
const cuadricula = computed(() => cuadriculaDe(props.device.type, props.device.data));
const columnas = computed(() => cuadricula.value?.cols ?? 12);
const buffer = computed(() => !!cuadricula.value?.buffer);

let obs = null;
const placa = () => yo?.proxy?.$el?.parentElement?.querySelector?.(".mr-placa-equipo") ?? null;
const medir = () => {
    const r = placa();
    if (!r || !troncales.value.length || !buffer.value) return;
    const caja = r.getBoundingClientRect();
    const k = r.offsetWidth ? caja.width / r.offsetWidth : 1; // escala del zoom del lienzo
    ancho.value = r.offsetWidth;
    alto.value = r.offsetHeight;
    filas.value = [...r.querySelectorAll(".mr-bahia .mr-buffer")].map((b) => {
        const c = b.getBoundingClientRect();
        return { top: (c.top - caja.top) / k, bottom: (c.bottom - caja.top) / k };
    });
    medida.value = true;
};
onMounted(async () => {
    await nextTick();
    medir();
    const r = placa();
    if (r && typeof ResizeObserver !== "undefined") {
        obs = new ResizeObserver(() => medir());
        obs.observe(r);
    }
});
onBeforeUnmount(() => obs?.disconnect());
watch(() => [props.device.data, props.device.ports?.length], () => nextTick(medir), { deep: true });

const FRANJA = 12;
const franjaX = 110; // ancho que se asoma a la izquierda del equipo

const dib = computed(() =>
    (!medida.value || !buffer.value ? [] : troncales.value)
        .map((t, i) => {
            const llave = geometriaLlave(t, filas.value, columnas.value);
            if (!llave) return null;
            const entrada = { x: 4, y: Math.min(alto.value - 4, Math.max(4, llave.yMedio + (i % 2 ? 14 : -14))) };
            return {
                ...t,
                llave,
                texto: etiquetaTroncal(t, { columnas: columnas.value, buffer: buffer.value }),
                trazo: trazoCable({ id: t.id, entrada, trasera: { x: franjaX - FRANJA, y: llave.yMedio }, llave }),
            };
        })
        .filter(Boolean)
);
</script>

<style scoped>
.ceot { position: absolute; top: 0; z-index: -1; pointer-events: none; overflow: visible; }
.ceot__borde { fill: none; stroke: #d8d8d8; stroke-width: 6; stroke-linejoin: round; }
.ceot__negro { fill: none; stroke: #111; stroke-width: 4; stroke-linejoin: round; }
.ceot__punteado { stroke-dasharray: 4 3; }
.ceot__trasera { fill: #1c1c1c; stroke: #d8d8d8; stroke-width: 0.5; }
.ceot__trasera-txt { fill: #bbb; font-size: 9px; text-anchor: middle; letter-spacing: 2px; }
.ceot__tramo { fill: none; stroke-width: 2; }
.ceot__cable { pointer-events: visiblePainted; cursor: pointer; transition: opacity 0.12s; }
.ceot__cable--atenuado { opacity: 0.25; }
.ceot__cable--activo .ceot__corchete { stroke-width: 3.5; }
.ceot__cable--activo .ceot__tramo { fill: rgba(255, 255, 255, 0.12); }
.ceot__etiqueta { font-size: 11px; font-weight: 600; paint-order: stroke; stroke: #20242f; stroke-width: 3px; }
</style>
