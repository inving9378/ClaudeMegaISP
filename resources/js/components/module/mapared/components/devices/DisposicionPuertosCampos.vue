<template>
    <!-- #1663: disposición de puertos de router/switch con el motor único (disposicionRack.js y su gemelo PHP).
         Sin activarla el equipo se dibuja como siempre; el número de cada puerto nunca cambia, solo dónde se dibuja. -->
    <div class="mr-disp">
        <!-- #1673: grupos de puertos con su rango de números (continúan la numeración del cobre) -->
        <div v-if="grupos.length" class="text-caption q-mb-xs">
            Grupos de puertos:
            <span v-for="(g, i) in grupos" :key="g.clave"><template v-if="i">, </template><b>{{ g.rango }}</b> {{ g.texto }}</span>.
            <template v-if="equipo">Para agregar puertos a un equipo existente hace falta una función aparte: aquí solo se dibujan.</template>
        </div>
        <q-toggle v-model="usar" dense label="Disposición de puertos (filas, origen y orden)" @update:model-value="alternar" />
        <template v-if="usar && datos.disposicion">
            <div class="mr-disp__fila">
                <span class="mr-disp__etq">Filas</span>
                <q-btn-toggle v-model="datos.disposicion.filas" dense unelevated no-caps toggle-color="primary" :options="[{ label: '1 fila', value: 1 }, { label: '2 filas', value: 2 }]" />
            </div>
            <div class="mr-disp__fila">
                <span class="mr-disp__etq">Puerto 1</span>
                <q-btn-toggle v-model="datos.disposicion.origen" dense unelevated no-caps toggle-color="primary" :options="[{ label: 'a la izquierda', value: 'izq' }, { label: 'a la derecha', value: 'der' }]" />
            </div>
            <div v-if="datos.disposicion.filas === 2" class="mr-disp__fila">
                <span class="mr-disp__etq">Orden</span>
                <q-select v-model="datos.disposicion.orden" :options="ORDENES" emit-value map-options dense outlined style="min-width: 230px" />
            </div>
            <div class="text-caption q-mt-xs">
                Regla: <b>{{ regla }}</b>. Los SFP/SFP+ siguen la numeración del cobre y quedan al final del camino.
            </div>
            <div class="text-caption" :class="{ 'mr-disp__aviso': avisoU }">
                Necesita {{ uMin }} U.
                <template v-if="avisoU">
                    Este equipo mide {{ equipo.alto_u }} U: con 2 filas no caben al tamaño mínimo. Súbelo a {{ uMin }} U con el botón +
                    de su cabecera en el rack (no se cambia solo).
                </template>
            </div>
            <div v-if="!cabeAncho" class="text-caption mr-disp__aviso">
                Con {{ columnas }} columnas el puerto queda de {{ anchoPuerto }} px, menos que el mínimo de {{ MINIMO.ancho }} px en un rack de
                {{ ANCHO_RACK_OBJETIVO }} px: considera 2 filas.
            </div>
        </template>
    </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { DISPOSICION_POR_DEFECTO, etiquetaRegla, posicionesPuertos, uMinimasDisposicion } from "../../helper/disposicionRack";
import { ANCHO_RACK_OBJETIVO, GAP, MARCO_RACK, MINIMO, PAD_X, gruposConRango } from "../../helper/placaRack";

const props = defineProps({
    /** data del equipo en edición (se modifica en su lugar: data.disposicion). */
    datos: { type: Object, required: true },
    /** El equipo guardado (null al crear): sus U y sus puertos. */
    equipo: { type: Object, default: null },
});

const ORDENES = [
    { label: "Impares arriba, pares abajo", value: "impares_arriba" },
    { label: "Pares arriba, impares abajo", value: "pares_arriba" },
    { label: "Por filas (primera mitad arriba)", value: "por_filas" },
];
const usar = ref(!!props.datos.disposicion);
const alternar = (v) => {
    if (v) props.datos.disposicion = { ...DISPOSICION_POR_DEFECTO, ...(props.datos.disposicion ?? {}) };
    else delete props.datos.disposicion;
};
/** Puertos de datos (sin consola): los del equipo guardado o, al crear, los que pide el formulario. */
const total = computed(() => {
    if (props.equipo?.ports?.length) return props.equipo.ports.filter((p) => p.type !== "console").length;
    const d = props.datos;
    return ["ports_eth", "ports_1_gb", "ports_10_gb", "ports_100_gb"].reduce((t, k) => t + (Number(d[k]) || 0), 0);
});
const grupos = computed(() => gruposConRango(props.equipo?.ports, props.datos));
const regla = computed(() => etiquetaRegla(props.datos.disposicion, 1, Math.max(1, total.value)));
const columnas = computed(() => posicionesPuertos(total.value, props.datos.disposicion).columnas);
const uMin = computed(() => uMinimasDisposicion(props.datos.disposicion));
const avisoU = computed(() => Number(props.equipo?.alto_u) > 0 && Number(props.equipo.alto_u) < uMin.value);
const anchoPuerto = computed(() => {
    const c = Math.max(1, columnas.value);
    return Math.round(((ANCHO_RACK_OBJETIVO - MARCO_RACK - 2 * PAD_X - (c - 1) * GAP) / c) * 10) / 10;
});
const cabeAncho = computed(() => anchoPuerto.value >= MINIMO.ancho);
</script>

<style scoped>
.mr-disp {
    margin-top: 10px;
    max-width: 360px;
}
.mr-disp__fila {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 6px;
}
.mr-disp__etq {
    width: 64px;
    font-size: 12px;
    color: #555;
}
.mr-disp__aviso {
    color: #b26a00;
}
</style>
