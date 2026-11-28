<template>
    <div class="q-pa-md">
        <div v-if="cargando" class="text-grey-7">Cargando…</div>
        <div v-else-if="!presupuesto || presupuesto.motivo && !presupuesto.pasos?.length" class="text-grey-7">{{ presupuesto?.motivo ?? "Sin presupuesto disponible." }}</div>
        <template v-else>
            <div class="q-mb-md">
                <span>Esperada {{ resumen.esperada }}</span> · <span>Declarada {{ resumen.declarada }}</span> ·
                <q-chip dense :color="resumen.semaforo.color" text-color="white">{{ resumen.semaforo.etiqueta }} {{ resumen.desviacion }}</q-chip>
                <div v-if="!acciones.declarar" class="text-caption text-grey-7">La declarada la captura el técnico en la ficha de la caja.</div>
            </div>
            <presupuesto-potencia-pon :pon="presupuesto.pon" :editar="acciones.editar" @guardado="cargar" />
            <presupuesto-organizador v-for="p in organizadores" :key="p.nodo" :paso="p" :editar="acciones.editar" @guardado="cargar" />
            <presupuesto-troncal v-for="p in troncales" :key="p.nodo" :paso="p" :editar="acciones.editar" @guardado="cargar" />
        </template>
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from "vue";
import axios from "axios";
import store from "../../../../../../store";
import PresupuestoOrganizador from "./PresupuestoOrganizador.vue";
import PresupuestoTroncal from "./PresupuestoTroncal.vue";
import PresupuestoPotenciaPon from "./PresupuestoPotenciaPon.vue";
import { accionesPermitidas, resumenPresupuesto, urlPresupuesto } from "../../../helper/presupuestoCaja";

defineOptions({ name: "PresupuestoSite" });
const props = defineProps({ layerId: { type: [Number, String], default: null } });

const cargando = ref(false);
const presupuesto = ref(null);
const acciones = computed(() => accionesPermitidas((p) => store.getters.hasPermission(p)));
const resumen = computed(() => resumenPresupuesto(presupuesto.value));
const organizadores = computed(() => (presupuesto.value?.pasos ?? []).filter((p) => p.concepto === "frontal_trasera"));
const troncales = computed(() => (presupuesto.value?.pasos ?? []).filter((p) => p.concepto === "troncal"));

const cargar = async () => {
    if (!props.layerId) return;
    cargando.value = true;
    try {
        presupuesto.value = (await axios.get(urlPresupuesto(props.layerId))).data;
    } catch (e) {
        presupuesto.value = null;
    } finally {
        cargando.value = false;
    }
};
onMounted(cargar);
watch(() => props.layerId, cargar);
</script>
