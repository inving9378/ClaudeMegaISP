<template>
    <!-- #2767 (F2 de #2755): columna «Bandeja de llegada» de la vista trasera. SOLO UI: no escribe nada (conectar y arrastrar es F3). -->
    <Teleport to="body">
        <section class="mr-blc" :style="lugar" role="region" aria-label="Bandeja de llegada" data-bandeja-columna>
            <header class="mr-blc__cab">Bandeja de llegada</header>
            <div class="mr-blc__cuerpo">
                <div v-if="error" class="mr-blc__sub mr-blc__sub--no">{{ error }}</div>
                <div v-else-if="!buffers" class="mr-blc__sub">Cargando hilos…</div>
                <div v-else-if="!buffers.length" class="mr-blc__sub">Este cable no tiene hilos registrados.</div>
                <table v-else class="mr-blc__tabla">
                    <thead>
                        <tr><th scope="col">Buffer</th><th scope="col">Hilo</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="b in buffers" :key="b.tubo">
                            <td>
                                <button
                                    type="button"
                                    class="mr-blc__buf"
                                    :class="{ 'mr-blc__buf--on': encendido === b.tubo }"
                                    :style="{ background: b.hex, '--blc-halo': b.hex }"
                                    :data-tubo="b.tubo"
                                    :aria-pressed="encendido === b.tubo"
                                    :title="`Buffer ${b.tubo} ${b.nombre} · ${b.hilos.length} hilos${b.colocados ? ` · ${b.colocados} con puerto` : ''}`"
                                    @click="encendido = encendido === b.tubo ? null : b.tubo"
                                >B{{ b.tubo }}</button>
                            </td>
                            <td>
                                <ul class="mr-blc__hilos" :class="{ 'mr-blc__hilos--on': encendido === b.tubo }" :aria-label="`Hilos del buffer ${b.tubo}`">
                                    <li
                                        v-for="h in b.hilos"
                                        :key="h.hilo_id"
                                        class="mr-blc__hilo"
                                        :class="{ 'mr-blc__hilo--puesto': h.colocado }"
                                        :style="{ background: h.hex }"
                                        :title="`Hilo ${h.numero} · ${h.estado}`"
                                    ></li>
                                </ul>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <footer class="mr-blc__pie" :class="{ 'mr-blc__pie--ok': !!cable }">
                <template v-if="cable"><span class="mr-blc__ok">Conectado</span><span class="mr-blc__origen" :title="cable.nombre">{{ cable.nombre }}</span></template>
                <span v-else class="mr-blc__origen">Sin cable de entrada</span>
            </footer>
        </section>
    </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from "vue";
import { getHilosCable, getLineasDucto } from "../../helper/layers-request";
import { buffersDeBandeja, cableDeBandeja, posicionBandeja } from "../../helper/bandejaLlegada";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";

const props = defineProps({
    siteId: { type: Number, required: true },
    equipoId: { type: Number, required: true },
});

const ANCHO = 190;
const ducto = shallowRef(null);
const hilos = shallowRef(null);
const error = ref("");
const encendido = ref(null); // solo en Vue (q3): no se guarda
const lugar = ref({});

const cable = computed(() => cableDeBandeja(ducto.value?.cables ?? [], null, props.equipoId));
const buffers = computed(() => {
    if (!hilos.value || hilos.value.cableId !== cable.value?.cable_id) return null;
    return buffersDeBandeja(hilos.value.buffers, cable.value.conexiones, (n) => colorPorNumero(n).hex).map((b) => ({ ...b, nombre: colorPorNumero(b.tubo).nombre ?? "" }));
});

const cargar = async () => {
    const d = await getLineasDucto(props.siteId);
    if (!d) return (error.value = "No se pudo leer el cable que llega.");
    ducto.value = d;
    const id = cable.value?.cable_id;
    if (!id) return (hilos.value = { cableId: null, buffers: {} });
    const h = await getHilosCable(id);
    if (!h) return (error.value = "No se pudieron cargar los hilos del cable.");
    hilos.value = { ...h, cableId: id };
};

// La columna se pega a la izquierda del ODF y lo sigue (zoom, arrastre, redimensionado).
const ubicar = () => {
    const r = document.querySelector(`[data-mr-equipo="${props.equipoId}"]`)?.getBoundingClientRect();
    const p = posicionBandeja(r?.width ? r : null, { ancho: window.innerWidth, alto: window.innerHeight }, 6, ANCHO);
    const nuevo = { left: `${p.left}px`, top: `${p.top}px`, maxHeight: `calc(100vh - ${p.top + 12}px)` };
    if (nuevo.left !== lugar.value.left || nuevo.top !== lugar.value.top) lugar.value = nuevo;
};
let reloj = 0;
onMounted(() => {
    ubicar();
    reloj = window.setInterval(ubicar, 250);
    window.addEventListener("resize", ubicar);
    cargar();
});
onBeforeUnmount(() => {
    clearInterval(reloj);
    window.removeEventListener("resize", ubicar);
});
</script>

<style>
.mr-blc { --blc-bg: #fff; --blc-fg: #1e1e1e; --blc-sub: #555; --blc-borde: #0003; --blc-ok: #2e7d32;
    position: fixed; z-index: 6600; width: 190px; display: flex; flex-direction: column; overflow: auto;
    background: var(--blc-bg); color: var(--blc-fg); border: 1px solid var(--blc-borde); border-radius: 8px; box-shadow: 0 8px 28px #0006; }
.body--dark .mr-blc, [data-layout-mode="dark"] .mr-blc { --blc-bg: #1e1e1e; --blc-fg: #eee; --blc-sub: #bbb; --blc-borde: #fff3; --blc-ok: #66bb6a; }
.mr-blc__cab { padding: 6px 10px; background: #1e88e5; color: #fff; font-size: 11px; font-weight: 600; }
.mr-blc__cuerpo { padding: 6px; }
.mr-blc__sub { font-size: 12px; color: var(--blc-sub); }
.mr-blc__sub--no { color: #b71c1c; }
.mr-blc__tabla { width: 100%; border-collapse: collapse; font-size: 11px; }
.mr-blc__tabla th { text-align: left; font-weight: 600; color: var(--blc-sub); padding: 0 2px 4px; }
.mr-blc__tabla td { padding: 2px; vertical-align: middle; }
.mr-blc__buf { width: 34px; height: 26px; border: 2px solid transparent; border-radius: 4px; color: #000; font-weight: 700; font-size: 11px; cursor: pointer; text-shadow: 0 0 2px #fff8; }
.mr-blc__buf--on { border-color: var(--blc-fg); box-shadow: 0 0 0 3px var(--blc-halo), 0 0 12px 4px var(--blc-halo); }
.mr-blc__hilos { display: grid; grid-template-columns: repeat(12, 1fr); gap: 2px; margin: 0; padding: 0; list-style: none; opacity: 0.45; }
.mr-blc__hilos--on { opacity: 1; }
.mr-blc__hilo { aspect-ratio: 1; min-width: 8px; border: 1px solid var(--blc-borde); border-radius: 2px; }
.mr-blc__hilo--puesto { box-shadow: inset 0 0 0 2px var(--blc-bg); }
.mr-blc__pie { display: flex; flex-direction: column; gap: 2px; padding: 6px 10px; border-top: 1px solid var(--blc-borde); font-size: 11px; color: var(--blc-sub); }
.mr-blc__pie--ok { border-top: 3px solid var(--blc-ok); }
.mr-blc__ok { color: var(--blc-ok); font-weight: 700; }
.mr-blc__origen { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
</style>
