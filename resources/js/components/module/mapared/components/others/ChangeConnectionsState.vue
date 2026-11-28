<template>
    <q-btn
        :padding="padding"
        :round="round"
        :size="size"
        :color="show ? 'dark' : 'primary'"
        :icon="show ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
        :loading="cargando"
        @click.stop="alternar"
        v-if="avaiable"
        ><q-tooltip
            >{{ show ? "Ocultar" : "Mostrar" }}
            {{ ports.length > 1 ? "conexiones" : "conexión" }}</q-tooltip
        ></q-btn
    >
    <q-btn
        :padding="padding"
        :round="round"
        :size="size"
        disable
        color="dark"
        icon="mdi-eye-off-outline"
        v-else
    />
</template>

<script setup>
import { computed, onMounted, ref, watch } from "vue";
import {
    asegurarConexiones,
    disableConnections,
    estadoOjoPuertos,
    connections,
    versionVisibilidad,
} from "../../../../../composables/useMapConnections";

defineOptions({
    name: "ChangeConnectionsState",
});

const props = defineProps({
    ports: {
        type: Array,
        defaul: [],
    },
    size: {
        type: String,
        default: "sm",
    },
    round: {
        type: Boolean,
        default: true,
    },
    padding: String,
});

const show = ref(true);
const cargando = ref(false);

/** #1338 — en el site, la primera vez que se enciende se piden sus conexiones (un solo envío). */
const alternar = async () => {
    const mostrar = !show.value;
    if (mostrar) {
        cargando.value = true;
        try {
            await asegurarConexiones(props.ports);
        } finally {
            cargando.value = false;
        }
    }
    show.value = mostrar;
    disableConnections(props.ports, mostrar);
};

onMounted(() => {
    updateState();
});

// #1442 — sin `deep`: solo cuando cambia la lista (reemplazo o altas/bajas) o sube la versión de visibilidad.
watch([connections, () => connections.value.length, versionVisibilidad], () => updateState());

// #1514 — consulta el índice único (una pasada por cambio) en vez de recorrer connections por cada ojo.
const updateState = () => {
    const { total, visibles, hayVisibles } = estadoOjoPuertos(props.ports);
    show.value = hayVisibles && visibles === total;
};

const avaiable = computed(() => estadoOjoPuertos(props.ports).total > 0);
</script>
