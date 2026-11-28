<template>
    <!-- #1417: todos los puertos de un equipo en UN solo SVG (sin un componente por puerto),
         para que un ODF de 96 puertos sea fluido. Cada puerto conserva su element_id como id. -->
    <svg
        class="mr-puertos-svg"
        :width="ancho"
        :height="alto"
        :viewBox="`0 0 ${ancho} ${alto}`"
        role="group"
    >
        <g
            v-for="(p, i) in puertos"
            :key="p.id"
            :class="{ 'mr-puerto--bloqueado': bloqueado(p) }"
            @click.stop="!bloqueado(p) && emit('toggle', p)"
        >
            <rect
                :id="p.element_id"
                :x="xDe(i)"
                :y="yDe(i)"
                :width="celda"
                :height="celda"
                :data-mr-bajada="BAJADA"
                rx="3"
                :class="[...claseColor(p), { 'map-port-active': p.selected }]"
                fill="currentColor"
                :stroke="borde(p)"
                :stroke-width="borde(p) ? 3 : 1"
                :stroke-opacity="borde(p) ? 1 : 0.35"
                :style="{ stroke: borde(p) || '#9e9e9e' }"
            />
        </g>
        <!-- #2054: número grande y centrado en el puerto (regla única); se dibuja después de todo. -->
        <text
            v-for="(p, i) in puertos"
            :key="'n-' + p.id"
            class="mr-puerto__num"
            :x="xDe(i) + numero(p).cx"
            :y="yDe(i) + numero(p).cy + numero(p).caja.h / 2"
            text-anchor="middle"
            :font-size="numero(p).fuente"
            pointer-events="none"
        >
            {{ p.name }}
        </text>
    </svg>
</template>

<script setup>
import { computed } from "vue";
import { getConnectionByPort, getColorFromPort } from "../../../../../composables/useMapConnections";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";
import { numeroEnPuerto } from "../../helper/numeroPuerto";

const props = defineProps({
    puertos: { type: Array, default: () => [] },
    columnas: { type: Number, default: 12 },
});
const emit = defineEmits(["toggle"]);

const celda = 22;
const sep = 4;
// #1580: cada fila = puerto + canal libre para cables (solo suma altura dibujada).
const CANAL = 14;
const BAJADA = 8; // los cables bajan este tramo desde el puerto antes de ir en horizontal
const cols = computed(() => Math.max(1, props.columnas));
const filas = computed(() => Math.ceil(props.puertos.length / cols.value));
const ancho = computed(() => cols.value * (celda + sep) + sep);
const paso = celda + CANAL;
const alto = computed(() => filas.value * paso + sep);
const xDe = (i) => sep + (i % cols.value) * (celda + sep);
const yDe = (i) => sep + Math.floor(i / cols.value) * paso;
const numero = (p) => numeroEnPuerto({ ancho: celda, alto: celda, texto: p.name, lampara: false });

const bloqueado = (p) => getConnectionByPort(p) !== null;
const claseColor = (p) => [`text-${getColorFromPort(p).color}`];
const borde = (p) => {
    const c = getConnectionByPort(p);
    if (!c || c.connection_type !== "fiber-to-port") return null;
    const fibra = c.from?.buffer !== undefined ? c.from : c.to;
    return fibra?.buffer !== undefined ? colorPorNumero(fibra.buffer).hex : null;
};
</script>

<style scoped>
.mr-puertos-svg {
    display: block;
    max-width: 100%;
}
.mr-puertos-svg g {
    cursor: pointer;
}
.mr-puerto--bloqueado {
    cursor: not-allowed !important;
}
.mr-puerto__num {
    font-weight: 800;
    fill: #263238;
    paint-order: stroke;
    stroke: #fff;
    stroke-width: 2px;
    stroke-linejoin: round;
}
</style>
