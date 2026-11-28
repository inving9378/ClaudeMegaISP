<template>
    <div v-if="visible" class="calculo-plegado">
        <q-expansion-item dense expand-separator icon="calculate" label="Cálculo del presupuesto" :caption="resumen.motivo || undefined">
            <div class="row items-center q-gutter-md q-pa-sm">
                <div>Esperada: <b>{{ resumen.esperada }}</b></div>
                <div>Declarada: <b>{{ resumen.declarada }}</b></div>
                <div>Desviación: <b>{{ resumen.desviacion }}</b></div>
                <semaforo-punto :desviacion-db="presupuesto?.desviacion_db ?? null" :tolerancias="presupuesto?.tolerancias_db" etiqueta />
                <q-badge v-if="!resumen.exacta" color="warning" label="Cálculo aproximado" />
            </div>
            <q-banner v-for="(a, i) in alertas" :key="i" dense :class="'bg-' + a.color + ' text-white q-mb-xs'">{{ a.mensaje }}</q-banner>
            <ruta-perdidas :presupuesto="presupuesto" :can="can" />
        </q-expansion-item>
    </div>
</template>

<script setup>
// #1745 (S11-b) — resumen esperada/declarada/desviación con la tabla tramo a tramo plegada.
import { computed } from "vue";
import RutaPerdidas from "./RutaPerdidas.vue";
import SemaforoPunto from "./SemaforoPunto.vue";
import { alertasPresupuesto, PERMISOS_PRESUPUESTO, resumenPresupuesto } from "../../../helper/presupuestoCaja";
defineOptions({ name: "CalculoPlegado" });
const props = defineProps({
    presupuesto: { type: Object, default: null },
    can: { type: Function, default: () => true },
});
const visible = computed(() => !!props.can(PERMISOS_PRESUPUESTO.ver));
const resumen = computed(() => resumenPresupuesto(props.presupuesto));
const alertas = computed(() => alertasPresupuesto(props.presupuesto));
</script>
