<template>
    <div v-if="drops.length" class="q-mb-md">
        <div class="text-subtitle2 q-mb-xs">Drops</div>
        <div v-for="d in drops" :key="d.id" class="drop-caja q-py-xs">
            <form class="drop-fila" @submit.prevent="guardar(d)">
                <span class="drop-nombre">{{ d.salida ? `Salida ${d.salida}` : `Drop ${d.id}` }} · {{ ESTADOS[d.estado] || d.estado }}</span>
                <q-input
                    v-model="d.captura"
                    dense
                    outlined
                    maxlength="40"
                    label="Folio de etiqueta"
                    input-class="text-uppercase"
                    :readonly="!puedeEditar"
                    :error="!!d.error"
                    :error-message="d.error"
                    hide-bottom-space
                />
                <q-btn v-if="puedeEditar" type="submit" dense no-caps flat color="primary" label="Guardar" :loading="d.guardando" :disable="limpio(d.captura) === (d.folio || '')" />
            </form>
            <details v-if="d.historial.length" class="text-caption text-grey-8">
                <summary>Historial</summary>
                <div v-for="(h, i) in d.historial" :key="i">{{ h.fecha }} · {{ ESTADOS[h.estado] || h.estado }} · {{ h.folio || "sin folio" }} · {{ h.servicio || "sin servicio" }}</div>
            </details>
        </div>
    </div>
</template>

<script setup>
import { ref, watch } from "vue";
import axios from "axios";

defineOptions({ name: "DropsCaja" });
const props = defineProps({ cajaId: { type: [Number, String], default: null } });

const ESTADOS = { activo: "En uso", dejado: "Instalado sin cliente", retirado: "Retirado" };
const drops = ref([]);
const puedeEditar = ref(false);
const limpio = (v) => String(v || "").trim().toUpperCase();

const cargar = async () => {
    drops.value = [];
    if (!props.cajaId) return;
    try {
        const { data } = await axios.get(`/mapa-red/api/cajas/${props.cajaId}/drops`);
        puedeEditar.value = data.puede_editar;
        drops.value = data.drops.map((d) => ({ ...d, captura: d.folio || "", error: "", guardando: false }));
    } catch (e) {
        drops.value = []; // sin drops no se muestra el bloque
    }
};

const guardar = async (d) => {
    d.guardando = true;
    d.error = "";
    try {
        await axios.put(`/mapa-red/api/drops/${d.id}/folio`, { folio: limpio(d.captura) || null });
        await cargar();
    } catch (e) {
        d.error = e?.response?.data?.message || "No se pudo guardar el folio.";
        d.guardando = false;
    }
};

watch(() => props.cajaId, cargar, { immediate: true });
</script>

<style scoped>
.drop-caja { border-bottom: 1px solid #e0e0e0; }
.drop-fila { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.drop-nombre { min-width: 210px; }
</style>
