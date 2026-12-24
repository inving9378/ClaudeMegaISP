<template>
    <div class="mr-historial">
        <div class="mr-historial-barra">
            <q-tabs
                v-model="carpeta"
                dense
                shrink
                inline-label
                no-caps
                :class="CLASES_SUBPESTANAS"
                active-color="blue-6"
                indicator-color="transparent"
                @update:model-value="guardar"
            >
                <q-tab v-for="s in subpestanas" :key="s.name" no-caps :name="s.name" :label="s.label" style="width: auto" />
            </q-tabs>
        </div>
        <div class="mr-carpeta-panel">
            <potencia-historial-tab v-if="carpeta === 'potencia'" :layer-id="layerId" />
            <caja-ordenes-tab v-else :layer-id="layerId" />
        </div>
    </div>
</template>

<script setup>
import { ref } from "vue";
import PotenciaHistorialTab from "./PotenciaHistorialTab.vue";
import CajaOrdenesTab from "./CajaOrdenesTab.vue";
import { CLASES_SUBPESTANAS, subpestanasDe, subpestanaValida } from "../../helper/historialCaja";

const props = defineProps({
    layerId: { type: [Number, String], required: true },
    tipo: { type: String, default: "servicio" },
});
const subpestanas = subpestanasDe(props.tipo);

// #3070 — recuerda la última carpeta abierta (como «Configurar site»).
const CLAVE = "mr-caja-historial-carpeta";
const leer = () => {
    try {
        return subpestanaValida(localStorage.getItem(CLAVE), props.tipo);
    } catch (e) {
        return subpestanas[0].name;
    }
};
const carpeta = ref(leer());
const guardar = (v) => {
    if (props.tipo === "empalme") return; // con una sola subpestaña no se pisa lo recordado
    try {
        localStorage.setItem(CLAVE, v);
    } catch (e) {
        /* sin almacenamiento: no pasa nada */
    }
};
</script>

<style scoped>
/* #3231 — renglón propio, del mismo lado que las pestañas principales (.row de Bootstrap no sirve aquí). */
.mr-historial-barra { display: flex; justify-content: flex-end; padding: 4px 8px 0; }
</style>
