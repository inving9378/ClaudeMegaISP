<template>
    <!-- #2220 — tipo de conector del equipo completo; por puerto se cambia en el acercamiento del equipo. -->
    <div class="mr-tipo-conector q-mt-sm">
        <div class="text-caption">Tipo de conector</div>
        <q-btn-toggle
            :model-value="modelValue ?? null"
            dense
            unelevated
            no-caps
            :clearable="!!equipo"
            toggle-color="primary"
            :options="CONECTORES_ALTA"
            aria-label="Tipo de conector"
            @update:model-value="emit('update:modelValue', $event)"
        />
        <div class="text-caption">{{ ayuda }}</div>
    </div>
</template>

<script setup>
import { computed, onMounted } from "vue";
import { CONECTORES_ALTA, pulidoDeEquipo } from "../../helper/tipoConector";

defineOptions({ name: "CampoTipoConector" });

const props = defineProps({
    modelValue: { type: String, default: null },
    /** Equipo que se edita; sin él es un alta (por defecto APC). */
    equipo: { type: Object, default: null },
    /** Switch y router: solo sus puertos ópticos (SFP). */
    soloOpticos: { type: Boolean, default: false },
});
const emit = defineEmits(["update:modelValue"]);

const NOMBRES = { apc: "APC", upc: "UPC", mixto: "mixto (APC y UPC)" };
const actual = computed(() => NOMBRES[pulidoDeEquipo(props.equipo)] ?? "sin puertos ópticos");
const ayuda = computed(() => {
    const alcance = props.soloOpticos ? "Aplica a los puertos ópticos (SFP)." : "Aplica a todos sus puertos ópticos.";
    if (!props.equipo) return alcance;
    return `Hoy: ${actual.value}. ${props.modelValue ? alcance + " Reemplaza lo elegido por puerto." : "Sin elegir, no cambia ningún puerto."}`;
});

onMounted(() => {
    if (!props.equipo && !props.modelValue) emit("update:modelValue", props.soloOpticos ? "lc_apc" : "sc_apc");
});
</script>
