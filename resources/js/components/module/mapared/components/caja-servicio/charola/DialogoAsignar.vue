<template>
    <q-dialog :model-value="modelValue" @update:model-value="$emit('update:modelValue', $event)">
        <q-card class="caja-servicio-dlg" style="min-width: 320px; max-width: 92vw">
            <q-card-section class="text-subtitle1">Asignar hilos a la charola {{ charola.numero }}</q-card-section>
            <q-card-section class="q-gutter-sm">
                <q-select v-model="f.entradaId" dense outlined label="Entrada" emit-value map-options :options="(vista.entradas ?? []).map((e) => ({ label: e.ruta, value: e.id }))" />
                <q-select v-model="f.bufferNumero" dense outlined label="Buffer" emit-value map-options :options="opcionesBuffer" />
                <div class="row q-col-gutter-sm">
                    <q-input class="col" v-model.number="f.desde" dense outlined type="number" min="1" max="12" label="Desde hilo" />
                    <q-input class="col" v-model.number="f.hasta" dense outlined type="number" min="1" max="12" label="Hasta hilo" />
                </div>
                <div v-if="problemas.length" class="text-negative text-caption">{{ problemas.join(" ") }}</div>
                <div v-if="error" class="text-negative text-caption">{{ error }}</div>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cancelar" v-close-popup />
                <q-btn color="primary" no-caps label="Asignar" :disable="problemas.length > 0" :loading="guardando" @click="$emit('confirmar', { ...f })" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { computed, reactive, watch } from "vue";
import { validarAsignacion } from "../../../helper/charolaCaja";

defineOptions({ name: "DialogoAsignar" });
const props = defineProps({
    modelValue: Boolean,
    vista: { type: Object, required: true },
    charola: { type: Object, required: true },
    hilosActuales: { type: Number, default: 0 },
    guardando: Boolean,
    error: { type: String, default: "" },
});
defineEmits(["update:modelValue", "confirmar"]);

const f = reactive({ entradaId: null, bufferNumero: null, desde: 1, hasta: 12 });
watch(() => props.modelValue, (v) => v && Object.assign(f, { entradaId: null, bufferNumero: null, desde: 1, hasta: 12 }));
const opcionesBuffer = computed(() =>
    (props.vista.buffers ?? []).filter((b) => b.entrada_id === f.entradaId).map((b) => ({ label: `Buffer ${b.numero} · ${b.color}`, value: b.numero }))
);
const problemas = computed(() => validarAsignacion(f, props.charola, props.hilosActuales));
</script>
