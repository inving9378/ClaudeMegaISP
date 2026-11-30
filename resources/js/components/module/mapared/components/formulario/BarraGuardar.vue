<template>
    <!-- #2305 — barra de «Descartar / Guardar cambios». Va dentro de un contenedor .si-pagina. -->
    <div class="si-barra" :class="{ 'si-barra--pegada': pegada }">
        <span class="text-caption text-grey-7" v-if="hayCambios">Tienes cambios sin guardar</span>
        <q-space />
        <q-btn no-caps flat label="Descartar" :disable="!hayCambios || guardando" @click="emits('descartar')" />
        <q-btn no-caps unelevated color="primary" label="Guardar cambios" :disable="!hayCambios"
            :loading="guardando" @click="emits('guardar')" />
    </div>
</template>

<script setup>
defineOptions({ name: "BarraGuardar" });

defineProps({
    hayCambios: Boolean,
    guardando: Boolean,
    pegada: { type: Boolean, default: false },
});
const emits = defineEmits(["descartar", "guardar"]);
</script>

<style src="./formulario.css"></style>
