<template>
    <q-dialog :model-value="modelValue" persistent @update:model-value="cerrar">
        <q-card style="min-width: 320px; max-width: 460px">
            <q-card-section class="text-subtitle1 text-weight-medium">Quitar cable</q-card-section>
            <q-card-section class="q-pt-none">
                <div v-if="cargando" class="text-grey-7">Revisando qué se desconecta…</div>
                <div v-else-if="error" class="text-negative">{{ error }}</div>
                <template v-else>
                    <div>{{ resumen }}</div>
                    <div class="text-caption text-grey-7 q-mt-sm">La troncal no se borra del mapa.</div>
                </template>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cancelar" @click="cerrar(false)" />
                <q-btn unelevated no-caps color="negative" label="Quitar cable" :loading="ocupado" :disable="cargando || !!error" @click="quitar" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
// #1990 — confirmación corta de Quitar cable. Contrato: docs/mapared/contrato-ducto-cables.md.
import { ref, watch } from "vue";
import { previsualizarQuitarCable, quitarCableEntrada } from "../../helper/layers-request";

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    siteId: { type: [Number, String], required: true },
    entradaId: { type: Number, default: null },
    cable: { type: Object, default: null }, // { cable_id, nombre }
});
const emit = defineEmits(["update:modelValue", "quitado"]);

const cargando = ref(false);
const ocupado = ref(false);
const error = ref("");
const resumen = ref("");

watch(() => props.modelValue, async (v) => {
    if (!v || !props.entradaId || !props.cable) return;
    cargando.value = true;
    error.value = "";
    const r = await previsualizarQuitarCable(props.siteId, props.entradaId, props.cable.cable_id);
    cargando.value = false;
    if (r.ok) resumen.value = r.data.resumen;
    else error.value = r.message;
});

const cerrar = (v) => emit("update:modelValue", !!v);
const quitar = async () => {
    ocupado.value = true;
    const r = await quitarCableEntrada(props.siteId, props.entradaId, props.cable.cable_id);
    ocupado.value = false;
    if (!r.ok) {
        error.value = r.message;
        return;
    }
    emit("quitado", r.data);
    cerrar(false);
};
</script>
