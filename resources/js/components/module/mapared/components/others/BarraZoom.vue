<template>
    <div class="mr-barra-zoom" data-no-arrastre role="toolbar" aria-label="Zoom del dibujo">
        <q-btn flat dense round size="sm" icon="remove" aria-label="Alejar" :disable="zoom <= min" @click="emit('cambiar', -0.1)"><q-tooltip>Alejar</q-tooltip></q-btn>
        <q-btn flat dense no-caps size="sm" class="mr-barra-zoom__pct" :label="`${Math.round(zoom * 100)}%`" aria-label="Volver a 100 %" @click="emit('cien')"><q-tooltip>Volver a 100 %</q-tooltip></q-btn>
        <q-btn flat dense round size="sm" icon="add" aria-label="Acercar" :disable="zoom >= max" @click="emit('cambiar', 0.1)"><q-tooltip>Acercar</q-tooltip></q-btn>
        <q-btn flat dense round size="sm" icon="fit_screen" aria-label="Ajustar a pantalla" @click="emit('ajustar')"><q-tooltip>Ajustar a pantalla</q-tooltip></q-btn>
    </div>
</template>

<script setup>
// #2456 — barra de zoom de los lienzos de caja (mismos controles que la del site: −, %, +, Ajustar a pantalla).
defineOptions({ name: "BarraZoom" });
defineProps({ zoom: { type: Number, default: 1 }, min: { type: Number, default: 0.5 }, max: { type: Number, default: 3 } });
const emit = defineEmits(["cambiar", "cien", "ajustar"]);
</script>

<style>
.mr-barra-zoom { position: absolute; top: 6px; right: 8px; z-index: 6; display: flex; align-items: center; gap: 2px; padding: 2px 4px; border-radius: 16px; background: rgba(255, 255, 255, 0.94); box-shadow: 0 1px 4px rgba(0, 0, 0, 0.18); }
.mr-barra-zoom__pct { min-width: 46px; font-variant-numeric: tabular-nums; }
.body--dark .mr-barra-zoom, [data-layout-mode="dark"] .mr-barra-zoom { background: rgba(38, 50, 56, 0.94); }
.mr-barra-zoom.mr-barra-zoom--en-fila { position: static; margin-left: auto; box-shadow: none; background: transparent; border: 1px solid rgba(0, 0, 0, 0.12); }
.body--dark .mr-barra-zoom.mr-barra-zoom--en-fila, [data-layout-mode="dark"] .mr-barra-zoom.mr-barra-zoom--en-fila { background: transparent; border-color: rgba(255, 255, 255, 0.16); }
</style>
