<template>
    <nav v-if="pasos.length > 1" class="mr-ruta-cajas" aria-label="Ruta de cajas recorridas">
        <template v-for="(c, i) in pasos" :key="c.id">
            <span v-if="i" class="mr-ruta-cajas__sep" aria-hidden="true">‹</span>
            <span v-if="!i" class="mr-ruta-cajas__actual" aria-current="location">{{ c.nombre }}</span>
            <button v-else type="button" class="mr-ruta-cajas__paso" :title="`Volver a ${c.nombre}`" @click="(ev) => volver(c, ev)">{{ c.nombre }}</button>
        </template>
    </nav>
</template>

<script setup>
// #2455 — ruta «Caja 3 ‹ Caja 2 ‹ Caja 1» arriba de la caja abierta: un clic regresa a cualquier caja anterior.
// Lee el estado que comparte el mapa (provide «rutaCajas»); sin él no pinta nada.
import { computed, inject } from "vue";
import { pasosRuta } from "../../helper/rutaCajas";

defineOptions({ name: "RutaCajas" });
const props = defineProps({ actualId: { type: Number, default: null } });
const ruta = inject("rutaCajas", null);
// Solo se ve en la caja que es la última de la ruta (la que se abrió con «Ir al otro extremo» o «volver»).
const pasos = computed(() => {
    const r = ruta?.estado.ruta ?? [];
    return r.length && r[r.length - 1].id === props.actualId ? pasosRuta(r) : [];
});
const volver = (c, ev) => ruta?.volverA(c, { ancla: ev?.currentTarget ?? null });
</script>

<style>
.mr-ruta-cajas { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; font-size: 12px; padding: 2px 12px 6px; color: rgba(255, 255, 255, 0.92); }
.mr-ruta-cajas__actual { font-weight: 600; }
.mr-ruta-cajas__sep { opacity: 0.7; }
.mr-ruta-cajas__paso { border: 0; background: rgba(255, 255, 255, 0.16); color: inherit; border-radius: 10px; padding: 1px 8px; cursor: pointer; font: inherit; }
.mr-ruta-cajas__paso:hover, .mr-ruta-cajas__paso:focus-visible { background: rgba(255, 255, 255, 0.3); outline: none; }
</style>
