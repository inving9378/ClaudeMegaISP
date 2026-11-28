<template>
    <q-list
        class="q-pa-xs q-my-xs shadow-3 bg-white"
        :class="device.parent_id ? '' : 'map-device map-organizer'"
        dense
        :id="`${device.type}-${device.id}`"
        :style="{
            left: device.position_x + 'px',
            top: device.position_y + 'px',
        }"
    >
        <q-expansion-item
            class="bg-grey-5 map-device-header"
            :id="`${device.type}-header-${device.id}`"
            v-model="expanded"
            @after-show="emits('redraw')"
            @after-hide="emits('redraw')"
        >
            <template v-slot:header>
                <q-item-section
                    @click.stop="(ev) => ev.preventDefault()"
                    class="draggable"
                >
                    <q-item-label lines="1" class="draggable">
                        {{ device.name }}
                        ({{ device.active === "in" ? "VF" : "VT" }})
                    </q-item-label>
                </q-item-section>
                <q-item-section avatar @click.stop="(ev) => ev.preventDefault()">
                    <!-- #1676: cabecera única de acciones (helper/cabeceraEquipo.js): ver, editar, resto, eliminar al final -->
                    <cabecera-equipo
                        variante="lista"
                        :device="device"
                        :has-edit="hasEdit"
                        @update="(data) => emits('update', data)" @change-direction="onChangeDirection"
                        @eliminar="showConfirm = true"
                    />
                </q-item-section>
            </template>
            <q-card v-if="expanded">
                <q-card-section class="q-pa-none">
                    <q-list dense>
                        <q-item class="mr-fila-puertos">
                            <puertos-svg
                                :puertos="puertosActivos"
                                :columnas="device.data.columns"
                                @toggle="(p) => emits('toggle', p)"
                            />
                        </q-item>
                    </q-list>
                </q-card-section>
            </q-card>
        </q-expansion-item>
    </q-list>

    <dialog-confirm
        :show="showConfirm"
        message="Seguro que deseas eliminar este dispositivo"
        @yes="destroy"
        @no="showConfirm = false"
    />
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import { message } from "../../../../../helpers/toastMsg";
import { destroyDevice } from "../../helper/devices-request";
import FormOrganizerComponent from "./FormOrganizerComponent.vue";
import CabeceraEquipo from "../others/CabeceraEquipo.vue";
import PuertosSvg from "../others/PuertosSvg.vue";
import ChangeConnectionsState from "../others/ChangeConnectionsState.vue";
import DialogConfirm from "../others/DialogConfirm.vue";
import {
    getConnectionByPort,
    getColorFromPort,
} from "../../../../../composables/useMapConnections";
defineOptions({
    name: "OrganizerComponent",
});

const props = defineProps({
    device: Object,
    hasEdit: Boolean,
});

const emits = defineEmits([
    "removed",
    "toggle",
    "change-direction",
    "update",
    "redraw",
]);
const showConfirm = ref(false);

const expanded = ref(true);

onMounted(() => {
    expanded.value = true;
});

const puertosActivos = computed(() =>
    props.device.ports.filter((p) => p.type === props.device.active)
);

const onChangeDirection = (device) => {
    emits("change-direction");
};

const destroy = async () => {
    showLoading();
    let result = await destroyDevice(props.device.id);
    hideLoading();
    if (result) {
        emits("removed", result);
        message("Dispositivo eliminado correctamente", "success");
    } else {
        message("No se ha podido eliminar este dispositivo", "error");
    }
    showConfirm.value = false;
};
</script>
