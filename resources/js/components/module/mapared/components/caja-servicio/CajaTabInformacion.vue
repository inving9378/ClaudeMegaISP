<template>
    <div class="q-pa-md caja-tab-informacion">
        <div class="text-subtitle2 q-mb-sm">Ficha</div>
        <div class="row q-col-gutter-sm q-mb-md">
            <div v-for="f in ficha" :key="f.clave" class="col-12 col-sm-6 col-md-3">
                <div class="text-caption text-grey-7">{{ f.etiqueta }}</div>
                <div>{{ f.valor }}</div>
            </div>
            <div v-if="vista.ficha?.qr_url" class="col-12 col-sm-6 col-md-3">
                <div class="text-caption text-grey-7">QR</div>
                <a :href="vista.ficha.qr_url" target="_blank" rel="noopener">Ver / imprimir QR</a>
            </div>
        </div>

        <potencia-entrada :potencia="vista.caja?.potencia_entrada" />
        <ficha-potencia-caja :caja-id="cajaId" />
        <drops-caja :caja-id="cajaId" />

        <div class="row items-center q-mb-xs">
            <div class="text-subtitle2">Entradas</div>
            <q-space />
            <q-btn v-if="puedeAgregar" dense flat color="primary" icon="add" label="Agregar entrada" @click="$emit('agregar-entrada')" />
        </div>
        <table class="caja-info-tabla q-mb-md">
            <thead><tr><th>Troncal</th><th>Lado</th><th>Troncal cercana</th><th>Distancia</th><th>Buffers</th></tr></thead>
            <tbody>
                <tr v-for="e in entradas" :key="e.id"><td>{{ e.ruta }}</td><td>{{ e.lado }}</td><td>{{ e.troncal }}</td><td>{{ e.distancia }}</td><td>{{ e.buffers }}</td></tr>
                <tr v-if="!entradas.length"><td colspan="5" class="text-grey-7">Sin entradas.</td></tr>
            </tbody>
        </table>

        <div class="text-subtitle2 q-mb-xs">Hilos por troncal</div>
        <div v-for="b in barras" :key="b.entrada_id" class="q-mb-sm">
            <div class="text-caption">{{ b.ruta }} · {{ b.total }} hilos</div>
            <div class="caja-barra">
                <span class="seg seg-linea" :style="{ width: b.pct.de_linea + '%' }" :title="`De línea: ${b.de_linea}`" />
                <span class="seg seg-fusion" :style="{ width: b.pct.fusionados + '%' }" :title="`Fusionados: ${b.fusionados}`" />
                <span class="seg seg-splitter" :style="{ width: b.pct.a_splitter + '%' }" :title="`A splitter: ${b.a_splitter}`" />
                <span class="seg seg-corte" :style="{ width: b.pct.cortes + '%' }" :title="`Cortes: ${b.cortes}`" />
            </div>
            <div class="text-caption text-grey-7">De línea {{ b.de_linea }} · Fusionados {{ b.fusionados }} · A splitter {{ b.a_splitter }} · Cortes {{ b.cortes }}</div>
        </div>

        <div class="text-subtitle2 q-mb-xs q-mt-md">Charolas</div>
        <div v-if="charolas.aviso" class="text-negative q-mb-xs">⚠ {{ charolas.aviso }}</div>
        <table class="caja-info-tabla">
            <thead><tr><th>Charola</th><th>Capacidad</th><th>Fusiones</th><th>Splitters</th></tr></thead>
            <tbody>
                <tr v-for="c in charolas.filas" :key="c.id"><td>{{ c.numero }}</td><td>{{ c.capacidad }}</td><td>{{ c.usadas }}</td><td>{{ c.splitters }}</td></tr>
                <tr v-if="!charolas.filas.length"><td colspan="4" class="text-grey-7">Sin charolas.</td></tr>
            </tbody>
        </table>
    </div>
</template>

<script setup>
import { computed } from "vue";
import PotenciaEntrada from "./PotenciaEntrada.vue";
import FichaPotenciaCaja from "./FichaPotenciaCaja.vue";
import DropsCaja from "./DropsCaja.vue";
import { filasFicha, filasEntradas, barrasHilosPorEntrada, resumenCharolas } from "../../helper/cajaInformacion";

defineOptions({ name: "CajaTabInformacion" });
const props = defineProps({
    vista: { type: Object, required: true },
    tipo: { type: Object, default: null },
    puedeAgregar: { type: Boolean, default: false },
    cajaId: { type: [Number, String], default: null },
});
defineEmits(["agregar-entrada"]);

const ficha = computed(() => filasFicha(props.vista, props.tipo));
const entradas = computed(() => filasEntradas(props.vista));
const barras = computed(() => barrasHilosPorEntrada(props.vista));
const charolas = computed(() => resumenCharolas(props.vista));
</script>

<style scoped>
.caja-info-tabla { width: 100%; border-collapse: collapse; }
.caja-info-tabla th, .caja-info-tabla td { text-align: left; padding: 4px 8px; border-bottom: 1px solid #e0e0e0; }
.caja-barra { display: flex; height: 12px; background: #eee; border-radius: 6px; overflow: hidden; }
.seg-linea { background: #4caf50; }
.seg-fusion { background: #2196f3; }
.seg-splitter { background: var(--mn-700); }
.seg-corte { background: #f44336; }
</style>
