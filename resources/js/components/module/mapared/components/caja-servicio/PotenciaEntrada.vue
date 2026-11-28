<template>
    <div v-if="r" class="potencia-entrada">
        <div>
            <span class="potencia-entrada__tit">Potencia de entrada:</span>
            <b class="potencia-entrada__valor">{{ r.valor }}</b>
            <span v-if="r.etiqueta"> · {{ r.etiqueta }}</span>
        </div>
        <div v-if="r.motivo">{{ r.motivo }}</div>
        <div v-if="r.origen">Sale de {{ r.origen }}<span v-if="r.pon"> · PON {{ r.pon }}</span></div>
        <div v-if="r.calculada">Calculada desde la OLT: {{ r.calculada }}</div>
        <div v-if="r.perdidas.length">
            Recorrido {{ r.metros }} · pérdidas {{ r.total }}:
            <span v-for="(p, i) in r.perdidas" :key="p.clave">{{ i ? " · " : " " }}{{ p.nombre }}{{ p.detalle ? ` (${p.detalle})` : "" }} {{ p.db }}</span>
        </div>
    </div>
</template>

<script setup>
// #2087 — mismo bloque en la ficha, el Diagrama y la Derivación de la caja.
import { computed } from "vue";
import { resumenEntrada } from "../../helper/potenciaEntrada";

defineOptions({ name: "PotenciaEntrada" });
const props = defineProps({ potencia: { type: Object, default: null } });
const r = computed(() => resumenEntrada(props.potencia));
</script>

<style>
/* En claro hereda el color; en oscuro pone fondo y texto propios (la ventana de la caja sigue clara). */
.potencia-entrada { border: 1px solid rgba(128, 128, 128, 0.45); border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; font-size: 13px; line-height: 1.6; }
.potencia-entrada__tit { margin-right: 6px; }
.potencia-entrada__valor { font-size: 15px; }
[data-layout-mode="dark"] .potencia-entrada { background: var(--bg-surface); color: var(--text-primary); }
</style>
