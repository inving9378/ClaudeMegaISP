<template>
    <q-badge :color="sem.color" :label="etiqueta ? sem.etiqueta : ''" :title="sem.etiqueta" rounded :class="{ 'semaforo-punto': !etiqueta }">
        <q-tooltip v-if="!etiqueta">{{ sem.etiqueta }}</q-tooltip>
    </q-badge>
</template>

<script setup>
// #1745 (S11-b) — semáforo de la desviación declarada − esperada (lógica en helper/presupuestoCaja.js).
import { computed } from "vue";
import { semaforoDeDesviacion } from "../../../helper/presupuestoCaja";
defineOptions({ name: "SemaforoPunto" });
const props = defineProps({
    desviacionDb: { type: Number, default: null },
    tolerancias: { type: Object, default: undefined },
    etiqueta: { type: Boolean, default: false },
});
const sem = computed(() => semaforoDeDesviacion(props.desviacionDb, props.tolerancias));
</script>

<style scoped>
.semaforo-punto { width: 14px; height: 14px; padding: 0; }
</style>
