<template>
    <!-- #1671: cabecera de acciones ÚNICA de los equipos del mapa. El orden sale de helper/cabeceraEquipo.js:
         ojito, editar, resto y, al final y separado, eliminar (con su confirmación en quien lo usa). -->
    <span class="mr-cabecera-equipo" @pointerdown.stop>
        <template v-for="a in acciones" :key="a">
            <change-connections-state v-if="a === ACCION.VER" :ports="device.ports" :size="tam" round />
            <component :is="formulario" v-else-if="a === ACCION.EDITAR" :object="device" @update="(d) => emit('update', d)" @updated="(d) => emit('update', d)" />
            <q-btn v-else-if="a === ACCION.AGREGAR_PUERTOS" icon="add" color="primary" round :size="tam" @click.stop="emit('agregar-puertos')"><q-tooltip>Agregar puertos</q-tooltip></q-btn>
            <q-icon
                v-else-if="a === ACCION.AVISO_U"
                name="warning"
                size="14px"
                class="mr-placa-equipo__avisoU"
                role="button"
                tabindex="0"
                aria-label="Ver todos los puertos (vista detalle)"
                @click.stop="emit('acercar')"
                @keydown.enter.stop="emit('acercar')"
                ><q-tooltip>Con esta altura no caben todos sus puertos. Clic: vista detalle con todos (o aumenta las U del equipo)</q-tooltip></q-icon
            >
            <q-btn v-else-if="a === ACCION.INTERCAMBIAR" round :size="tam" color="primary" icon="compare_arrows" @click.stop="emit('change-direction')"><q-tooltip>{{ device.type === "splitter" ? "Invertir" : "Intercambiar vista" }}</q-tooltip></q-btn>
            <q-btn v-else-if="a === ACCION.LIGAR_OLT" flat dense round :size="tam" :icon="device.olt_id ? 'link' : 'link_off'" :class="{ 'mr-placa-equipo__ligada': device.olt_id }" @click.stop="emit('ligar-olt')"
                ><q-tooltip>{{ oltDatos?.olt ? `Ligada a ${oltDatos.olt.nombre} (módulo OLTs)` : device.olt_id ? "Ligada al módulo OLTs" : "Sin ligar al módulo OLTs" }}</q-tooltip></q-btn
            >
            <q-btn v-else-if="a === ACCION.MOVER" flat dense round :size="tam" icon="move_up" aria-label="Mover a otro rack" @click.stop="emit('mover')"><q-tooltip>Mover a otro rack</q-tooltip></q-btn>
            <q-btn v-else-if="a === ACCION.ACERCAR" flat dense round :size="tam" icon="zoom_in" @click.stop="emit('acercar')"><q-tooltip>{{ movible ? "Ver puertos y conexiones" : "Acercar a este equipo" }}</q-tooltip></q-btn>
            <q-btn v-else-if="a === ACCION.ELIMINAR" round :size="tam" color="negative" icon="delete" class="mr-cabecera-equipo__eliminar" @click.stop="emit('eliminar')"><q-tooltip>Eliminar</q-tooltip></q-btn>
        </template>
    </span>
</template>

<script setup>
import { computed } from "vue";
import { accionesCabecera, ACCION } from "../../helper/cabeceraEquipo";
import ChangeConnectionsState from "./ChangeConnectionsState.vue";
import FormRouterComponent from "../devices/FormRouterComponent.vue";
import FormSwitchComponent from "../devices/FormSwitchComponent.vue";
import FormOrganizerComponent from "../devices/FormOrganizerComponent.vue";
import FormOltComponent from "../devices/FormOltComponent.vue";
import FormSplitterComponent from "../devices/FormSplitterComponent.vue";

const props = defineProps({
    device: { type: Object, required: true },
    hasEdit: Boolean,
    avisoU: Boolean,
    oltDatos: { type: Object, default: null },
    // #1676: «lista» = cabecera de las listas de equipos (rack y cajas); «placa» = placa del rack.
    variante: { type: String, default: "placa" },
    // #2182: la placa de un rack del site ofrece «Mover a otro rack».
    movible: Boolean,
});
const emit = defineEmits(["update", "acercar", "change-direction", "ligar-olt", "eliminar", "agregar-puertos", "mover"]);
const tam = computed(() => (props.variante === "lista" ? "sm" : "xs"));

const formularios = {
    router: FormRouterComponent,
    switch: FormSwitchComponent,
    organizer: FormOrganizerComponent,
    olt: FormOltComponent,
    splitter: FormSplitterComponent,
};
const formulario = computed(() => formularios[props.device.type]);
const acciones = computed(() => accionesCabecera({ tipo: props.device.type, hasEdit: props.hasEdit, avisoU: props.avisoU, variante: props.variante, movible: props.movible }));
</script>

<style scoped>
.mr-cabecera-equipo {
    display: inline-flex;
    align-items: center;
    gap: 2px;
}
/* Eliminar va al final y separado, para evitar clics por error. */
.mr-cabecera-equipo__eliminar {
    margin-left: 10px;
}
</style>
