<template>
    <div v-if="datos && (datos.puede_generar || datos.ordenes.length)" class="ordenes-elemento mr-fn-ordenes">
        <div v-for="o in datos.ordenes" :key="o.id" class="element-side-panel__coords">
            <q-icon name="assignment" size="14px" />
            <a v-if="!o.eliminada" :href="`/talento/ordenes?orden=${o.id}`" target="_blank" data-spa-skip>Orden #{{ o.id }}</a>
            <span v-else>Orden #{{ o.id }}</span>
            <span>{{ o.tipo }} · {{ o.eliminada ? "Eliminada" : ESTADOS[o.estado] || o.estado }}</span>
        </div>

        <template v-if="datos.puede_generar && disponible">
            <q-select
                v-model="extras"
                :options="otros"
                option-value="id"
                option-label="nombre"
                label="Sumar otros elementos de la carpeta"
                multiple
                use-chips
                dense
                outlined
                emit-value
                map-options
            />
            <q-btn
                class="q-mt-xs"
                color="primary"
                icon="add_task"
                label="Crear tarea de Talento"
                dense
                no-caps
                unelevated
                @click="crear"
            />
        </template>
    </div>
</template>

<script setup>
import axios from "axios";
import { computed, onMounted, ref } from "vue";

/** #3095 — órdenes de Talento ligadas al elemento y el paso al alta de una nueva. */
const props = defineProps({ layerId: { type: Number, required: true } });

const ESTADOS = { ToDo: "Pendiente", InProgress: "En curso", Done: "Terminada" };
const datos = ref(null);
const extras = ref([]);

const disponible = computed(() => datos.value.disponibles.some((e) => e.id === props.layerId));
const otros = computed(() => datos.value.disponibles.filter((e) => e.id !== props.layerId));

const crear = () => {
    const ids = [props.layerId, ...extras.value].join(",");
    window.open(`/talento/ordenes?mapa_elementos=${ids}`, "_blank");
};

onMounted(async () => {
    try {
        datos.value = (await axios.get(`/mapa-red/api/layers/${props.layerId}/ordenes`)).data;
    } catch (e) {
        datos.value = null; // sin el bloque: la ficha sigue igual
    }
});
</script>

<style scoped>
.ordenes-elemento {
    padding: 4px 0;
}
</style>
