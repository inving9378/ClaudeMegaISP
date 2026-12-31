<template>
    <div v-if="texto" class="olt-aviso olt-tono-ambar" role="status">
        <q-icon name="warning" size="20px" />
        <span>{{ texto }}</span>
    </div>
</template>

<script setup>
import { computed, onUnmounted, ref } from "vue";
import { avisoDatosViejos } from "./formato";

defineOptions({ name: "AvisoDatosViejos" });

const props = defineProps({
    origen: String,
    sincronizadoEn: String,
});

const ahora = ref(Date.now());
const reloj = setInterval(() => (ahora.value = Date.now()), 60000);
onUnmounted(() => clearInterval(reloj));

const texto = computed(() =>
    avisoDatosViejos(props.sincronizadoEn, props.origen, Math.max(ahora.value, Date.now()))
);
</script>

<style scoped>
.olt-aviso {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    border: 1px solid var(--olt-tono);
    border-radius: 8px;
    background: var(--olt-tono-fondo);
    color: var(--olt-tono);
    font-weight: 600;
}
</style>
