<template>
    <q-dialog :model-value="modelValue" persistent @update:model-value="cerrar">
        <q-card style="min-width: 320px; max-width: 460px">
            <q-card-section class="text-subtitle1 text-weight-medium">Quitar entrada</q-card-section>
            <q-card-section class="q-pt-none">
                <div v-if="cargando" class="text-grey-7">Revisando…</div>
                <div v-else-if="error" class="text-negative">{{ error }}</div>
                <template v-else>
                    <div v-if="cables > 0">
                        Quedarán {{ cables }} cable(s) sin ducto. Las troncales no se borran del mapa.
                    </div>
                    <div v-else>El ducto no tiene cables: se quita sin desconectar nada.</div>
                    <div v-if="cables > 0" class="text-caption text-grey-7 q-mt-sm">{{ resumen }}</div>
                </template>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cancelar" @click="cerrar(false)" />
                <q-btn unelevated no-caps color="negative" label="Quitar entrada" :loading="ocupado" :disable="cargando || !!error" @click="quitar" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
// #1990 — confirmación corta de Quitar entrada: dice cuántos cables quedan sin ducto y no borra troncales.
// Los cables se SUELTAN del ducto (accion=quitar del servidor desconecta sus hilos); la troncal sigue en el mapa.
import { ref, watch } from "vue";
import { deleteEntradaSite, previsualizarBorrarEntrada } from "../../helper/layers-request";

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    siteId: { type: [Number, String], required: true },
    entrada: { type: Object, default: null }, // { id, nombre }
});
const emit = defineEmits(["update:modelValue", "quitada"]);

const cargando = ref(false);
const ocupado = ref(false);
const error = ref("");
const cables = ref(0);
const resumen = ref("");

watch(() => props.modelValue, async (v) => {
    if (!v || !props.entrada?.id) return;
    cargando.value = true;
    error.value = "";
    const r = await previsualizarBorrarEntrada(props.siteId, props.entrada.id);
    cargando.value = false;
    if (!r.ok) {
        error.value = r.message;
        return;
    }
    cables.value = r.data.cables_sin_ducto ?? 0;
    resumen.value = r.data.resumen ?? "";
});

const cerrar = (v) => emit("update:modelValue", !!v);
const quitar = async () => {
    ocupado.value = true;
    const r = await deleteEntradaSite(props.siteId, props.entrada.id, cables.value ? { accion: "quitar" } : null);
    ocupado.value = false;
    if (!r.ok) {
        error.value = r.message;
        return;
    }
    emit("quitada", r.data);
    cerrar(false);
};
</script>
