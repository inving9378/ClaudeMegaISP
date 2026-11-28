<template>
    <div class="q-mb-md">
        <div class="text-subtitle2">Organizador (frontal-trasera y fusión)</div>
        <div class="row q-col-gutter-sm items-end">
            <div class="col-6 col-md-3"><q-input v-model="ft" dense outlined type="number" step="0.01" label="Frontal-trasera (dB)" :disable="!editar" /></div>
            <div class="col-6 col-md-3"><q-input v-model="fu" dense outlined type="number" step="0.01" label="Fusión pigtail (dB)" :disable="!editar" /></div>
            <div class="col-auto"><q-btn v-if="editar" no-caps dense color="primary" label="Guardar organizador" :loading="guardando" @click="guardarOrganizador" /></div>
        </div>
        <div class="text-subtitle2 q-mt-sm">Excepción de este puerto</div>
        <div class="row q-col-gutter-sm items-end">
            <div class="col-6 col-md-3"><q-input v-model="eft" dense outlined type="number" step="0.01" label="Frontal-trasera (dB)" :disable="!editar" /></div>
            <div class="col-6 col-md-3"><q-input v-model="efu" dense outlined type="number" step="0.01" label="Fusión pigtail (dB)" :disable="!editar" /></div>
            <div class="col-12 col-md-4"><q-input v-model="motivo" dense outlined label="Motivo (obligatorio con excepción)" :disable="!editar" /></div>
            <div class="col-auto"><q-btn v-if="editar" no-caps dense color="primary" label="Guardar excepción" :loading="guardando" @click="guardarExcepcion" /></div>
        </div>
        <div v-if="paso?.detalle?.motivo" class="text-caption text-grey-7">Excepción vigente: {{ paso.detalle.motivo }}</div>
    </div>
</template>

<script setup>
import { ref } from "vue";
import axios from "axios";
import { errorValidation, message } from "../../../../../../helpers/toastMsg";
import { urlOrganizador, urlExcepcionPuerto, validarExcepcionPuerto } from "../../../helper/presupuestoCaja";

defineOptions({ name: "PresupuestoOrganizador" });
const props = defineProps({
    // Paso `frontal_trasera` del presupuesto (trae dispositivo_id y puerto_id).
    paso: { type: Object, default: null },
    editar: { type: Boolean, default: false },
});
const emits = defineEmits(["guardado"]);

const ft = ref("");
const fu = ref("");
const eft = ref("");
const efu = ref("");
const motivo = ref("");
const guardando = ref(false);

const num = (v) => (v === "" || v === null || v === undefined ? null : Number(v));

const enviar = async (url, cuerpo) => {
    guardando.value = true;
    try {
        await axios.put(url, cuerpo);
        message("Guardado");
        emits("guardado");
    } catch (e) {
        errorValidation(e);
    } finally {
        guardando.value = false;
    }
};

const guardarOrganizador = () => {
    if (!props.paso?.dispositivo_id) return message("Este organizador no se puede identificar.", "error");
    return enviar(urlOrganizador(props.paso.dispositivo_id), { frontal_trasera_db: num(ft.value), fusion_pigtail_db: num(fu.value) });
};

const guardarExcepcion = () => {
    const cuerpo = { frontal_trasera_db: num(eft.value), fusion_pigtail_db: num(efu.value), motivo: motivo.value.trim() || null };
    const error = validarExcepcionPuerto(cuerpo);
    if (error) return message(error, "error");
    if (!props.paso?.puerto_id) return message("Este puerto no se puede identificar.", "error");
    return enviar(urlExcepcionPuerto(props.paso.puerto_id), cuerpo);
};
</script>
