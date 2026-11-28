<template>
    <q-dialog :model-value="modelValue" @update:model-value="$emit('update:modelValue', $event)">
        <q-card class="caja-servicio-dlg" style="min-width: 320px; max-width: 92vw">
            <q-card-section class="text-subtitle1">Fusionar</q-card-section>
            <q-card-section class="q-gutter-sm">
                <q-btn-toggle v-model="f.alcance" no-caps dense toggle-color="primary" :options="ALCANCES.map((a) => ({ label: a.etiqueta, value: a.clave }))" />
                <q-select v-if="f.alcance === 'hilo'" v-model="f.hiloId" dense outlined label="Hilo" emit-value map-options :options="opcionesHilos" />
                <q-select v-if="f.alcance === 'buffer'" v-model="f.bufferId" dense outlined label="Buffer" emit-value map-options :options="opcionesBuffers" />
                <q-select v-model="f.destino" dense outlined label="Destino" emit-value map-options :options="DESTINOS.map((d) => ({ label: d.etiqueta, value: d.clave }))" />
                <template v-if="f.destino === 'entrada'">
                    <q-select v-model="f.entradaId" dense outlined label="Entrada de otra troncal" emit-value map-options :options="opcionesEntradas" />
                    <div class="row q-col-gutter-sm">
                        <q-input class="col" v-model.number="f.bufferNumero" dense outlined type="number" min="1" label="Buffer" />
                        <q-input class="col" v-model.number="f.hiloInicial" dense outlined type="number" min="1" label="Hilo inicial" />
                    </div>
                </template>
                <q-select v-if="f.destino === 'splitter'" v-model="f.splitterId" dense outlined label="Splitter" emit-value map-options :options="opcionesSplitters" />
                <q-input v-if="requierePerdida" v-model.number="f.perdidaDb" dense outlined type="number" step="0.01" min="0" max="5" label="Pérdida (dB)" />
                <div v-if="problemas.length" class="text-negative text-caption">{{ problemas.join(" ") }}</div>
                <div v-if="error" class="text-negative text-caption">{{ error }}</div>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cancelar" v-close-popup />
                <q-btn color="primary" no-caps label="Fusionar" :disable="problemas.length > 0" :loading="guardando" @click="$emit('confirmar', { ...f })" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { computed, reactive, watch } from "vue";
import { ALCANCES, DESTINOS, validarFusion } from "../../../helper/charolaCaja";

defineOptions({ name: "PopoverFusionar" });
const props = defineProps({
    modelValue: Boolean,
    modelo: { type: Object, required: true },
    inicial: { type: Object, default: () => ({}) },
    vista: { type: Object, required: true },
    guardando: Boolean,
    error: { type: String, default: "" },
});
defineEmits(["update:modelValue", "confirmar"]);

const nuevo = () => ({ alcance: "hilo", hiloId: null, bufferId: null, destino: "linea", entradaId: null, bufferNumero: null, hiloInicial: null, splitterId: null, perdidaDb: 0.1 });
const f = reactive({ ...nuevo() });
watch(() => props.modelValue, (v) => v && Object.assign(f, nuevo(), props.inicial));
const requierePerdida = computed(() => DESTINOS.find((d) => d.clave === f.destino)?.requierePerdida);
const problemas = computed(() => validarFusion(f));
const opcionesHilos = computed(() => props.modelo.hilos.map((h) => ({ label: `Buffer ${props.vista.buffers.find((b) => b.id === h.bufferId)?.numero} · h${h.numero} ${h.color}`, value: h.id })));
const opcionesBuffers = computed(() => props.modelo.entradas.flatMap((e) => e.buffers.map((b) => ({ label: `${e.ruta} · buffer ${b.numero}`, value: b.id }))));
const opcionesEntradas = computed(() => (props.vista.entradas ?? []).map((e) => ({ label: e.ruta, value: e.id })));
const opcionesSplitters = computed(() => (props.vista.splitters ?? []).map((s) => ({ label: `PLC ${s.relacion}`, value: s.id })));
</script>
