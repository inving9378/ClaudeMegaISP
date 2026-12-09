<template>
    <!-- #2305 — barra de «Descartar / Guardar cambios». Va dentro de un contenedor .si-pagina. -->
    <!-- #2726 — sin cambios el botón izquierdo es «Cerrar» (activo); con cambios es «Descartar cambios» y pide confirmación. -->
    <div class="si-barra" :class="{ 'si-barra--pegada': pegada }">
        <span class="text-caption text-grey-7" v-if="hayCambios">Tienes cambios sin guardar</span>
        <q-space />
        <q-btn no-caps flat :label="hayCambios ? 'Descartar cambios' : 'Cerrar'" :disable="guardando" @click="alSalir" />
        <!-- q-btn deshabilitado no dispara el tooltip: se envuelve en un span. -->
        <span class="si-barra__guardar">
            <q-btn no-caps unelevated color="primary" label="Guardar cambios" :disable="!hayCambios"
                :loading="guardando" @click="emits('guardar')" />
            <q-tooltip v-if="!hayCambios">No hay cambios por guardar</q-tooltip>
        </span>
    </div>
</template>

<script setup>
import { useQuasar } from "../../../../../../../public/plugins/quasar/js/quasar.umd.prod";

defineOptions({ name: "BarraGuardar" });

const props = defineProps({
    hayCambios: Boolean,
    guardando: Boolean,
    pegada: { type: Boolean, default: false },
});
const emits = defineEmits(["descartar", "guardar", "cerrar"]);
const $q = useQuasar();

function alSalir() {
    if (!props.hayCambios) {
        emits("cerrar");
        return;
    }
    $q.dialog({
        title: "¿Descartar los cambios?",
        ok: { label: "Descartar", color: "negative", flat: true, noCaps: true },
        cancel: { label: "Seguir editando", flat: true, noCaps: true },
        persistent: false,
    }).onOk(() => emits("descartar"));
}
</script>

<style src="./formulario.css"></style>
