<template>
    <div v-if="info && info.nomenclatura" class="nomenclatura-caja-link">
        <span class="text-muted">Nomenclatura:</span>
        <a v-if="info.enlace" class="ms-2 fw-bold" :href="info.enlace" data-spa-skip>{{ info.nomenclatura }}</a>
        <strong v-else class="ms-2">{{ info.nomenclatura }}</strong>
        <small v-if="!info.ligada" class="ms-2 text-muted">(no está ligada a una caja en Red)</small>
    </div>
</template>

<script setup>
// #1933 — la nomenclatura del cliente es el enlace a su caja en el Mapa de red (?nodo=caja:<id>).
// Sin permiso de Mapa de red o sin caja ligada se muestra texto (con aviso si no está ligada).
import { ref, watch } from "vue";

defineOptions({ name: "NomenclaturaCajaLink" });
const props = defineProps({ clientId: { type: [Number, String], required: true }, version: { type: [Number, String], default: 0 } });
const info = ref(null);

const cargar = async () => {
    try {
        info.value = (await axios.get(`/cliente/nomenclatura-cajas/de-cliente/${props.clientId}`)).data;
    } catch (e) {
        info.value = null;
    }
};
watch(() => [props.clientId, props.version], cargar, { immediate: true });
</script>
