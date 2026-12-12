<template>
    <div v-if="r" class="ficha-potencia-caja">
        <div class="row items-center q-mb-xs">
            <div class="text-subtitle2">Potencia de la caja</div>
            <q-badge :color="r.estado.color" class="q-ml-sm">{{ r.estado.texto }}</q-badge>
        </div>
        <div class="text-caption">Esperada <b>{{ r.esperada }}</b> · Real <b>{{ r.real }}</b><span v-if="r.diferencia"> · Diferencia {{ r.diferencia }}</span></div>
        <div class="text-caption text-grey-7">OLT: {{ r.olt }}<span v-if="r.inicial"> · salida {{ r.inicial }}</span></div>
        <div v-if="r.filas.length" class="q-mt-xs">
            <div class="text-caption text-grey-7">Cómo sale la esperada</div>
            <table class="caja-info-tabla">
                <tbody>
                    <tr v-for="f in r.filas" :key="f.clave"><td>{{ f.nombre }}</td><td>{{ f.db }}</td></tr>
                    <tr><td><b>Total</b></td><td><b>{{ r.total }}</b></td></tr>
                </tbody>
            </table>
        </div>
        <div v-if="r.mejor" class="q-mt-xs text-caption"><span class="text-grey-7">Cómo sale la real:</span> {{ r.mejor }}</div>
        <div v-if="r.peor" class="text-caption text-grey-7">Peor cliente: {{ r.peor }}</div>
        <div v-if="r.leyenda" class="text-caption text-grey-7 q-mt-xs ficha-potencia-caja__leyenda">{{ r.leyenda }}</div>
        <ul v-if="r.faltantes.length" class="ficha-potencia-caja__faltan">
            <li v-for="(m, i) in r.faltantes" :key="i">{{ m }}</li>
        </ul>
    </div>
    <div v-else-if="error" class="text-caption text-grey-7 q-mb-md">No se pudo cargar la potencia de la caja.</div>
</template>

<script setup>
// #2834 (F3b de #2808) — ficha de potencia esperada vs real. Solo lectura: toda la cuenta es del servidor.
import { ref, computed, watch } from "vue";
import axios from "axios";
import { resumenFicha, urlPotenciaCalculo } from "../../helper/potenciaCajaFicha";

defineOptions({ name: "FichaPotenciaCaja" });
const props = defineProps({ cajaId: { type: [Number, String], default: null } });
const datos = ref(null);
const error = ref(false);
const r = computed(() => resumenFicha(datos.value));

watch(
    () => props.cajaId,
    async (id) => {
        datos.value = null;
        error.value = false;
        if (!id) return;
        try {
            datos.value = (await axios.get(urlPotenciaCalculo(id))).data;
        } catch (e) {
            error.value = true;
        }
    },
    { immediate: true }
);
</script>

<style scoped>
.ficha-potencia-caja { border: 1px solid rgba(128, 128, 128, 0.45); border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; font-size: 13px; }
.ficha-potencia-caja table { width: 100%; border-collapse: collapse; }
.ficha-potencia-caja td { padding: 2px 8px; border-bottom: 1px solid #e0e0e0; }
.ficha-potencia-caja__faltan { margin: 6px 0 0; padding-left: 18px; font-size: 12px; color: #8a6d00; }
[data-layout-mode="dark"] .ficha-potencia-caja { background: var(--bg-surface); color: var(--text-primary); }
</style>
