<template>
    <div class="q-mb-md">
        <div class="text-subtitle2">Potencia del puerto PON</div>
        <div class="text-caption text-grey-7">{{ textoPon(pon) }}</div>
        <div class="row q-col-gutter-sm items-end">
            <div class="col-6 col-md-3"><q-input v-model="dbm" dense outlined type="number" step="0.01" label="Potencia (dBm)" hint="Vacío = quitar" :disable="!editar || esOlt" /></div>
            <div class="col-auto"><q-btn v-if="editar" no-caps dense color="primary" label="Guardar potencia" :disable="esOlt" :loading="guardando" @click="guardar" /></div>
        </div>
        <div v-if="esOlt" class="text-caption text-grey-7">La OLT entrega este valor y gana a la captura.</div>
    </div>
</template>

<script setup>
import { computed, ref } from "vue";
import axios from "axios";
import { errorValidation, message } from "../../../../../../helpers/toastMsg";
import { textoPon, urlPuertoPon } from "../../../helper/presupuestoCaja";

defineOptions({ name: "PresupuestoPotenciaPon" });
const props = defineProps({
    // `presupuesto.pon`: {puerto_id, dbm, origen}.
    pon: { type: Object, default: null },
    editar: { type: Boolean, default: false },
});
const emits = defineEmits(["guardado"]);

const dbm = ref("");
const guardando = ref(false);
const esOlt = computed(() => props.pon?.origen === "olt");

const guardar = async () => {
    if (!props.pon?.puerto_id) return message("El puerto PON no se puede identificar.", "error");
    guardando.value = true;
    try {
        await axios.put(urlPuertoPon(props.pon.puerto_id), { potencia_dbm: dbm.value === "" ? null : Number(dbm.value) });
        message("Guardado");
        emits("guardado");
    } catch (e) {
        errorValidation(e);
    } finally {
        guardando.value = false;
    }
};
</script>
