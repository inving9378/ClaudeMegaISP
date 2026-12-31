<template>
    <span class="olt-etiqueta" :class="`olt-tono-${tono}`">
        <q-icon v-if="icono" :name="icono" size="14px" />
        <slot>{{ texto }}</slot>
    </span>
</template>

<script setup>
defineOptions({ name: "EtiquetaOlt" });

defineProps({
    texto: [String, Number],
    tono: { type: String, default: "gris" },
    icono: String,
});
</script>

<style scoped>
.olt-etiqueta {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: 999px;
    background: var(--olt-tono-fondo);
    color: var(--olt-tono);
    font-size: 12px;
    font-weight: 600;
    line-height: 1.5;
    white-space: nowrap;
}
</style>
