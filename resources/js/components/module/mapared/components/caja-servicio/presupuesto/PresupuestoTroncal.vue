<template>
    <div class="q-mb-md">
        <div class="text-subtitle2">Troncal</div>
        <div class="text-caption text-grey-7">Longitud {{ origenLongitud }}: {{ longitud }}</div>
        <div class="row q-col-gutter-sm items-end">
            <div class="col-6 col-md-3"><q-input v-model="manual" dense outlined type="number" step="1" label="Ajuste manual (m)" hint="Vacío = automática" :disable="!editar" /></div>
            <div class="col-6 col-md-3"><q-input v-model="atenuacion" dense outlined type="number" step="0.01" label="Atenuación propia (dB/km)" hint="Vacío = la global" :disable="!editar" /></div>
            <div class="col-auto"><q-btn v-if="editar" no-caps dense color="primary" label="Guardar troncal" :loading="guardando" @click="guardar" /></div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from "vue";
import axios from "axios";
import { errorValidation, message } from "../../../../../../helpers/toastMsg";
import { urlTroncal } from "../../../helper/presupuestoCaja";

defineOptions({ name: "PresupuestoTroncal" });
const props = defineProps({
    // Paso `troncal` del presupuesto (trae cable_id y detalle.longitud_m / longitud_origen).
    paso: { type: Object, default: null },
    editar: { type: Boolean, default: false },
});
const emits = defineEmits(["guardado"]);

const manual = ref("");
const atenuacion = ref("");
const guardando = ref(false);

const longitud = computed(() => (Number.isFinite(props.paso?.detalle?.longitud_m) ? `${Math.round(props.paso.detalle.longitud_m)} m` : "sin dato"));
const origenLongitud = computed(() => ({ automatico: "automática", capturado: "manual", sin_dato: "sin dato" })[props.paso?.detalle?.longitud_origen] ?? "—");

const num = (v) => (v === "" || v === null || v === undefined ? null : Number(v));

const guardar = async () => {
    if (!props.paso?.cable_id) return message("Esta troncal no se puede identificar.", "error");
    guardando.value = true;
    try {
        await axios.put(urlTroncal(props.paso.cable_id), { longitud_manual_m: num(manual.value), atenuacion_db_km: num(atenuacion.value) });
        message("Guardado");
        emits("guardado");
    } catch (e) {
        errorValidation(e);
    } finally {
        guardando.value = false;
    }
};
</script>
