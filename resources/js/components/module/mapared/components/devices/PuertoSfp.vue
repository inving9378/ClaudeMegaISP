<template>
    <!-- #2831 (F3a de #2827) — dibujo del puerto SFP: vacío (gris punteado), simple (un punto) o dual A/B (dos puntos). -->
    <button
        type="button"
        class="puerto-sfp shadow-3"
        :class="[`puerto-sfp--${modo}`, `puerto-sfp--${pulido}`, { 'map-port-active': port.selected }]"
        :id="port.element_id"
        :disabled="disable"
        :title="titulo"
        :aria-label="titulo"
        @click.stop="emit('toggle', port)"
    >
        <span v-if="modo === 'dual'" class="puerto-sfp__punto" title="A (ida)" />
        <span v-if="modo !== 'vacio'" class="puerto-sfp__punto" :title="modo === 'dual' ? 'B (regreso)' : ''" />
        <span class="puerto-sfp__num">{{ numero }}</span>
    </button>
</template>

<script setup>
import { computed } from "vue";
import { pulidoDePuerto } from "../../helper/tipoConector";

defineOptions({ name: "PuertoSfp" });

const props = defineProps({
    port: { type: Object, required: true },
    disable: { type: Boolean, default: false },
});
const emit = defineEmits(["toggle"]);

/** "vacio" | "dual" | "simple". Un puerto legacy (sin dato de modo) se ve como simple. */
const modo = computed(() => {
    const m = String(props.port.sfp_modo ?? props.port.modo_fibra ?? "").toLowerCase();
    return m === "vacio" || m === "dual" ? m : "simple";
});
/** UPC azul / APC verde, igual que en los organizadores; sin dato es APC. */
const pulido = computed(() => pulidoDePuerto("router", { ...props.port, transfer: true }) ?? "apc");
const numero = computed(() => String(props.port.name ?? "").replace(/\D+/g, "") || props.port.name);
const titulo = computed(() => {
    const nombre = props.port.name ?? "";
    if (modo.value === "vacio") return `${nombre} — vacío`;
    return `${nombre} — ${modo.value === "dual" ? "dual A/B" : "simple"} ${pulido.value.toUpperCase()}`;
});
</script>

<style scoped>
.puerto-sfp {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 3px;
    min-width: 22px;
    height: 22px;
    padding: 0 4px;
    border: 2px solid transparent;
    border-radius: 3px;
    cursor: pointer;
    color: #fff;
    font-size: 10px;
    line-height: 1;
}
.puerto-sfp--simple { min-width: 22px; }
.puerto-sfp--dual { min-width: 38px; }
.puerto-sfp--apc { background: #21ba45; }
.puerto-sfp--upc { background: #1976d2; }
.puerto-sfp--vacio { background: #e0e0e0; border: 2px dashed #9e9e9e; color: #616161; }
.puerto-sfp:disabled { opacity: 0.6; cursor: not-allowed; }
.puerto-sfp__punto {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: #fff;
}
.puerto-sfp__num {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 1px;
    text-align: center;
    font-size: 8px;
    pointer-events: none;
}
.puerto-sfp--simple, .puerto-sfp--dual { padding-bottom: 8px; }
</style>
