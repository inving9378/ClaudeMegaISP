<template>
    <!-- #1690 (E2c de #1677): avisos del plan (rojo/ámbar) y detalle hilo por hilo de la troncal fijada, bajo el rack.
         Solo lectura; reutiliza avisosDePlan y detalleHilos del helper (la misma lógica del componente suelto E2). -->
    <div v-if="avisosTodos.length || detalle.length || ligable" class="eop" data-no-arrastre @pointerdown.stop>
        <!-- #1901 (F2 de #1892): acción «Ligar troncal» (PUT del plan); al guardar, el padre refresca device.data.entradas_odf -->
        <ligar-entrada-odf
            v-if="ligable"
            :site-id="siteId"
            :device="device"
            :entradas="entradas"
            :columnas="columnas"
            :filas="cuadricula?.filas ?? 1"
            @guardado="(r) => emit('guardado', r)"
        />
        <div v-for="(a, i) in avisosTodos" :key="'a' + i" class="eop__aviso" :class="'eop__aviso--' + a.nivel">{{ a.texto }}</div>
        <table v-if="detalle.length" class="eop__detalle">
            <caption>
                {{ device.name }} · Detalle · {{ mostrada.etiqueta }}
                <q-btn flat dense round size="xs" icon="close" @click="emit('cerrar')" />
            </caption>
            <thead><tr><th>Hilo</th><th>Color de fibra</th><th>Puerto del ODF</th></tr></thead>
            <tbody>
                <tr v-for="h in detalle" :key="h.hilo">
                    <td>{{ h.hilo }}</td>
                    <td><span v-if="h.color" class="eop__chip" :style="{ background: h.color.hex }" />{{ h.color ? h.color.nombre : "—" }}</td>
                    <td>{{ h.puerto }} <small>(B{{ h.fila }} · col. {{ h.columna }})</small></td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script setup>
import { computed } from "vue";
import { coloresFibra } from "../../../../../helpers/coloresFibra.js";
import { avisosDeEntrada, avisosDePlan, detalleHilos, troncalesConColor, troncalesDePlan } from "../../helper/entradasOdf.js";
import LigarEntradaOdf from "./LigarEntradaOdf.vue";
import { cuadriculaDe } from "../../helper/placaRack.js";

const props = defineProps({ device: { type: Object, required: true }, fijada: { type: String, default: null }, siteId: { type: Number, default: null }, entradas: { type: Array, default: () => [] } });
const emit = defineEmits(["cerrar", "guardado"]);
// #2218: el formulario «Entrada / Hilos / Desfase» queda oculto: lo reemplaza la «Bandeja de llegada». No se borra porque
// además ligaba una entrada sin troncal con las troncales cercanas (#1904); falta decidir dónde queda esa acción.
const FORMULARIO_VIEJO = false;
const ligable = computed(() => FORMULARIO_VIEJO && props.siteId != null && props.device.type === "organizer" && props.entradas.length > 0);

const troncales = computed(() => (props.device.type === "organizer" ? troncalesConColor(troncalesDePlan(props.device.data)) : []));
const cuadricula = computed(() => cuadriculaDe(props.device.type, props.device.data));
const columnas = computed(() => cuadricula.value?.cols ?? 12);
const avisos = computed(() => avisosDePlan(troncales.value, { columnas: columnas.value, filas: cuadricula.value?.filas ?? 1 }));
// #1894: avisos de buffer incompleto / sin hilos de las entradas ya ligadas (se dibujan igual, solo con aviso).
const avisosBuffer = computed(() =>
    troncales.value.flatMap((t) => avisosDeEntrada(props.entradas.find((e) => Number(e.id) === Number(t.entrada_id)), columnas.value))
);
const avisosTodos = computed(() => [...avisos.value, ...avisosBuffer.value]);
const mostrada = computed(() => troncales.value.find((t) => t.id === props.fijada) ?? null);
const detalle = computed(() => (mostrada.value ? detalleHilos(mostrada.value, { columnas: columnas.value, colores: cuadricula.value?.buffer ? coloresFibra : null }) : []));
</script>

<style scoped>
.eop { background: #fff; color: #222; font-size: 12px; padding: 4px 6px; border-top: 1px solid #ddd; max-height: 260px; overflow: auto; }
.eop__aviso { margin: 2px 0; padding: 3px 8px; border-radius: 4px; }
.eop__aviso--rojo { background: #fdecea; color: #b71c1c; }
.eop__aviso--ambar { background: #fff4e0; color: #8a5a00; }
.eop__detalle { border-collapse: collapse; margin-top: 4px; }
.eop__detalle caption { text-align: left; font-weight: 600; padding-bottom: 2px; }
.eop__detalle th, .eop__detalle td { padding: 1px 10px; border-bottom: 1px solid #ddd; text-align: left; }
.eop__chip { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; border: 1px solid #888; }
</style>
