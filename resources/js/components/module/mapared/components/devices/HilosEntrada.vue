<template>
    <div
        class="mr-hilos shadow-2"
        :style="{ left: `${route.position_x}px`, top: `${route.position_y + alto + 8}px` }"
        @pointerdown.stop
    >
        <q-btn flat dense no-caps size="sm" :icon="abierto ? 'expand_less' : 'expand_more'" @click="alternar">
            {{ hilos.length }} hilos · {{ usados }} en uso
        </q-btn>
        <div v-if="abierto" class="mr-hilos__lista">
            <div v-for="h in hilos" :key="h.id" :class="{ 'mr-hilos--libre': h.libre, 'mr-hilos--corte': h.cortado }">
                <b>{{ h.hilo }}</b> {{ h.texto }}
            </div>
        </div>
    </div>
</template>

<script setup>
// #2058 — cuántos hilos trae la entrada y qué hace cada uno (cuelga debajo de su tarjeta).
import { computed, nextTick, onMounted, ref, watch } from "vue";
import { connections, devices, routes } from "../../../../../composables/useMapConnections";
import { destinosDeHilos } from "../../helper/derivacionCaja";

defineOptions({ name: "HilosEntrada" });
const props = defineProps({ route: { type: Object, required: true } });
const emits = defineEmits(["abrir"]);

const abierto = ref(false);
const alto = ref(0);
const hilos = computed(() =>
    destinosDeHilos(props.route, { connections: connections.value, routes: routes.value, devices: devices.value })
);
const usados = computed(() => hilos.value.filter((h) => !h.libre).length);

// La tarjeta crece al abrir un tubo: se mide cada vez que cambia.
const medir = () => {
    alto.value = document.getElementById(`polyline-${props.route.route_id}`)?.offsetHeight ?? 0;
};
onMounted(async () => {
    await nextTick();
    setTimeout(medir, 150);
});
watch(() => [props.route.fibers, props.route.position_y], () => nextTick(medir));
const alternar = () => {
    medir();
    abierto.value = !abierto.value;
    emits("abrir");
};
</script>

<style>
.mr-hilos { position: absolute; z-index: 4; width: max-content; max-width: 320px; white-space: nowrap; border-radius: 4px; background: #fff; color: #222; font-size: 12px; }
.mr-hilos__lista { max-height: 240px; overflow: auto; padding: 4px 8px; }
.mr-hilos__lista > div { white-space: nowrap; }
.mr-hilos--libre { opacity: 0.6; }
.mr-hilos--corte { color: #c10015; }
[data-layout-mode="dark"] .mr-hilos { background: var(--bg-surface); color: var(--text-primary); border: 1px solid var(--text-secondary); }
</style>
