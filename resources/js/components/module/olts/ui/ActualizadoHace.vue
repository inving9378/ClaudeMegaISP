<template>
    <span class="olt-actualizado">
        <q-icon name="history" size="16px" />
        Copia local · origen {{ origen || "—" }} ·
        <strong>actualizado {{ texto }}</strong>
        <q-tooltip v-if="sincronizadoEn">{{ fechaCorta(sincronizadoEn) }}</q-tooltip>
    </span>
</template>

<script setup>
import { computed, onUnmounted, ref } from "vue";
import { fechaCorta, haceCuanto } from "./formato";

defineOptions({ name: "ActualizadoHace" });

const props = defineProps({
    origen: String,
    sincronizadoEn: String,
});

const ahora = ref(Date.now());
const reloj = setInterval(() => (ahora.value = Date.now()), 30000);
onUnmounted(() => clearInterval(reloj));

const texto = computed(() =>
    props.sincronizadoEn
        ? haceCuanto(props.sincronizadoEn, Math.max(ahora.value, Date.now()))
        : "sin sincronizar"
);
</script>

<style scoped>
.olt-actualizado {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    flex-wrap: wrap;
    font-size: 12.5px;
    color: var(--olt-texto-tenue);
}
</style>
