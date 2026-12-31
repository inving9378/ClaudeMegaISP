<template>
    <q-dialog
        v-model="dialog"
        persistent
        full-width
        full-height
        @before-show="onShowDialog"
        @hide="onHide"
    >
        <q-layout
            view="hHh LpR lFr"
            container
            class="bg-white"
            style="height: 500px"
        >
            <q-header>
                <q-toolbar>
                    <q-toolbar-title
                        >Configurar rack {{ object.name }}</q-toolbar-title
                    >
                    <q-btn
                        v-if="mostrarBotonEmpalmes"
                        no-caps
                        flat
                        dense
                        icon="link"
                        label="Empalmes"
                        @click="showEmpalmes = true"
                        ><q-tooltip>Uniones de hilos de este rack</q-tooltip></q-btn
                    >
                    <q-btn
                        icon="close"
                        flat
                        round
                        dense
                        @click="dialog = false"
                    />
                </q-toolbar>

                <q-toolbar class="text-primary bg-grey-3 q-gutter-xs">
                    <q-btn
                        round
                        dense
                        icon="menu"
                        color="primary"
                        @click="drawerLeft = !drawerLeft"
                        v-if="tabDevice !== 'marker-information'"
                        ><q-tooltip>{{
                            drawerLeft
                                ? "Ocultar entradas de la izquierda"
                                : "Mostrar entradas de la izquierda"
                        }}</q-tooltip></q-btn
                    >
                    <q-btn
                        @click="loadData"
                        color="primary"
                        icon="mdi-sync"
                        round
                        style="font-size: 11px"
                        v-if="tabDevice === 'marker-config'"
                        ><q-tooltip>Actualizar</q-tooltip></q-btn
                    >
                    <form-organizer-component
                        :layer_id="object.id"
                        :btn="true"
                        @update="(obj) => devices.push(obj)"
                        v-if="hasEdit && tabDevice === 'marker-config'"
                    />
                    <form-router-component
                        :layer_id="object.id"
                        :btn="true"
                        @update="(obj) => devices.push(obj)"
                        v-if="hasEdit && tabDevice === 'marker-config'"
                    />
                    <form-switch-component
                        :layer_id="object.id"
                        :btn="true"
                        @update="(obj) => devices.push(obj)"
                        v-if="hasEdit && tabDevice === 'marker-config'"
                    />
                    <form-olt-component
                        :layer_id="object.id"
                        :btn="true"
                        @update="(obj) => devices.push(obj)"
                        v-if="hasEdit && tabDevice === 'marker-config'"
                    />

                    <q-btn
                        color="primary"
                        icon="add"
                        no-caps
                        dense
                        label="Equipo del catálogo"
                        v-if="hasEdit && tabDevice === 'marker-config'"
                        @click="$refs.agregarEquipoCatalogo.abrir()"
                    />
                    <agregar-equipo-catalogo-dialog
                        ref="agregarEquipoCatalogo"
                        :rack="object"
                        @created="loadData"
                    />
                    <form-splitter-component
                        :box="object"
                        :btn="true"
                        @created="(d) => devices.push(d)"
                        v-if="hasEdit && tabDevice === 'marker-config'"
                    />
                    <q-btn
                        :color="enableMultiConnections ? 'positive' : 'grey'"
                        icon="mdi-format-list-checkbox"
                        round
                        size="11px"
                        @click="
                            {
                                unselectAllPort();
                                enableMultiConnections =
                                    !enableMultiConnections;
                            }
                        "
                        v-if="hasEdit && tabDevice === 'marker-config'"
                        ><q-tooltip
                            >{{
                                enableMultiConnections
                                    ? "Deshabilitar"
                                    : "Habilitar"
                            }}
                            conexión múltiple</q-tooltip
                        ></q-btn
                    >
                    <q-space style="width: auto !important" />
                    <q-tabs
                        v-model="tabDevice"
                        dense
                        shrink
                        stretch
                        @update:model-value="onTabChange"
                    >
                        <q-tab
                            no-caps
                            name="marker-information"
                            label="Información"
                            style="width: auto"
                        />
                        <q-tab
                            no-caps
                            name="marker-config"
                            label="Dispositivos y conexiones"
                            style="width: auto"
                        />
                    </q-tabs>
                    <q-btn
                        round
                        dense
                        icon="menu"
                        color="primary"
                        @click="drawerRight = !drawerRight"
                        v-if="tabDevice !== 'marker-information'"
                    >
                        <q-tooltip>{{
                            drawerRight
                                ? "Ocultar entradas de la derecha"
                                : "Mostrar entradas de la derecha"
                        }}</q-tooltip></q-btn
                    >
                </q-toolbar>
            </q-header>

            <q-drawer
                v-model="drawerLeft"
                :width="200"
                class="bg-grey-3"
                v-show="tabDevice !== 'marker-information'"
            >
                <q-scroll-area class="fit">
                    <div class="q-pa-sm">
                        <troncal-input
                            :layer="object"
                            :has-edit="hasEdit"
                            position="left"
                            @update="update"
                        />
                    </div>
                </q-scroll-area>
            </q-drawer>

            <q-drawer
                v-model="drawerRight"
                side="right"
                :width="200"
                class="bg-grey-3"
                v-show="tabDevice !== 'marker-information'"
            >
                <q-scroll-area class="fit">
                    <div class="q-pa-sm">
                        <troncal-input
                            :layer="object"
                            :has-edit="hasEdit"
                            position="right"
                            @update="update"
                        />
                    </div>
                </q-scroll-area>
            </q-drawer>

            <q-page-container>
                <q-page>
                    <div
                        class="column marker-information q-pa-xl"
                        style="margin-right: 0px"
                        v-show="tabDevice === 'marker-information'"
                    >
                        <div class="self-center" style="width: 500px">
                            <cupboard-component
                                :in-dialog="false"
                                :object="object"
                                :has-edit="hasEdit"
                            />
                        </div>
                    </div>
                    <div
                        class="map-workspace-container"
                        ref="workspace"
                        v-show="tabDevice === 'marker-config'"
                    >
                        <svg-connections
                            :has-edit="hasEdit"
                            rejilla
                            @removed="update"
                        />
                        <template
                            v-for="(device, index) in routes"
                            :key="`route-${device.id}`"
                        >
                            <div
                                @mousedown="startDrag($event, index, 'routes')"
                            >
                                <route-component
                                    :route="device"
                                    :layer="object"
                                    :has-edit="hasEdit"
                                    @update="update"
                                    @unassigned="update"
                                    @toggle="togglePort"
                                    @change-direction="
                                        (direction) =>
                                            onChangeDirectionRoute(
                                                device,
                                                direction
                                            )
                                    "
                                    @redraw="onChangeStateMenu"
                                    @fusion-all="fusionAll(device)"
                                />
                            </div>
                        </template>

                        <template
                            v-for="(device, index) in devices"
                            :key="`device-${device.id}`"
                        >
                            <div
                                @mousedown="startDrag($event, index, 'devices')"
                            >
                                <router-component
                                    :device="device"
                                    :has-edit="hasEdit"
                                    @removed="update"
                                    @update="update"
                                    @toggle="togglePort"
                                    @redraw="onRedraw"
                                    v-if="device.type === 'router'"
                                />
                                <switch-component
                                    :device="device"
                                    :has-edit="hasEdit"
                                    @removed="update"
                                    @update="update"
                                    @toggle="togglePort"
                                    @redraw="onRedraw"
                                    v-if="device.type === 'switch'"
                                />
                                <organizer-component
                                    :device="device"
                                    :has-edit="hasEdit"
                                    @removed="update"
                                    @update="update"
                                    @change-direction="
                                        onChangeOrganizerView(device)
                                    "
                                    @toggle="togglePort"
                                    @redraw="onRedraw"
                                    v-else-if="device.type === 'organizer'"
                                />
                                <olt-component
                                    :device="device"
                                    :has-edit="hasEdit"
                                    @removed="update"
                                    @update="update"
                                    @toggle="togglePort"
                                    @redraw="onRedraw"
                                    v-else-if="device.type === 'olt'"
                                />
                                <splitter-component
                                    :device="device"
                                    :has-edit="hasEdit"
                                    cls="map-device"
                                    @toggle="togglePort"
                                    @redraw="onRedraw"
                                    @removed="update"
                                    @update="update"
                                    v-if="device.type === 'splitter'"
                                />
                            </div>
                        </template>
                    </div>
                </q-page>

                <q-page-scroller position="bottom" class="text-center">
                    <q-btn
                        fab
                        size="xs"
                        icon="keyboard_arrow_up"
                        color="primary"
                    />
                </q-page-scroller>
            </q-page-container>
        </q-layout>
    </q-dialog>

    <form-junction
        :show="showJunction"
        @hide="onHideJunction"
        @save="(data) => createConnection(data)"
    />

    <form-zone
        :show="showZone"
        @hide="onHideZone"
        @save="(data) => createConnection(data)"
    />

    <empalme-config-dialog
        :show="showEmpalmes"
        :object="object"
        :has-edit="hasEdit"
        @hide="showEmpalmes = false"
    />
</template>

<script setup>
import { nextTick, onUnmounted, ref, watch } from "vue";
import { dom } from "../../../../../../../public/plugins/quasar/js/quasar.umd.prod";
import { showLoading, hideLoading } from "../../../../../helpers/loading";
import FormRouterComponent from "../devices/FormRouterComponent.vue";
import FormOrganizerComponent from "../devices/FormOrganizerComponent.vue";
import FormSwitchComponent from "../devices/FormSwitchComponent.vue";
import OrganizerComponent from "../devices/OrganizerComponent.vue";
import RouterComponent from "../devices/RouterComponent.vue";
import SwitchComponent from "../devices/SwitchComponent.vue";
import FormOltComponent from "../devices/FormOltComponent.vue";
import OltComponent from "../devices/OltComponent.vue";
import RouteComponent from "../devices/RouteComponent.vue";
import SvgConnections from "../others/SvgConnections.vue";
import FormJunction from "../devices/FormJunction.vue";
import FormZone from "../devices/FormZone.vue";
import CupboardComponent from "../CupboardComponent.vue";
import TroncalInput from "../others/TroncalInput.vue";
import FormSplitterComponent from "../devices/FormSplitterComponent.vue";
import SplitterComponent from "../devices/SplitterComponent.vue";
import EmpalmeConfigDialog from "./EmpalmeConfigDialog.vue";
import AgregarEquipoCatalogoDialog from "./AgregarEquipoCatalogoDialog.vue";
import {
    changeRoutePosition,
    getLayerConfig,
} from "../../helper/layers-request";
import { saveDevice } from "../../helper/devices-request";
import { message } from "../../../../../helpers/toastMsg";
import {
    getAttributesConnection,
    getConnectionType,
    redrawConnections,
    validateConnection,
    hideAllMenu,
    fromSelected,
    fromSelected1,
    toSelected,
    getAvaiablesConnections,
    isOlt,
    isOutPort,
    unselectAllPort,
    getDeviceFromPort,
    getPortsFromDevice,
    isAvaiableConnection,
    getAvaiablesConnectionsPerRange,
    setNullablePorts,
    getDataFromType,
    routes,
    setDefaultConnections,
    devices,
    enableMultiConnections,
    isLayerModel,
    isDevicePort,
} from "../../../../../composables/useMapConnections";
import {
    saveConnection,
    saveConnectionMultiple,
    saveConnectionDual,
    saveConnectionLadoDual,
} from "../../helper/connections-request";
import { pasoDualSite } from "../../helper/conexionDual";
import {
    getFromLocalStorage,
    setToLocalStorage,
} from "../../../../../composables/useLocalStorage";
import { currentNode } from "../../../../../composables/useNodeMap";

defineOptions({
    name: "RackConfiguration",
});

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    object: Object,
    hasEdit: Boolean,
});

const emits = defineEmits(["created", "updated", "cancel", "hide"]);

const dialog = ref(false);
const workspace = ref(null);
let dragging = null;
const tabDevice = ref("marker-information");

const { ready } = dom;

const minX = 20;
const minY = 20;
const showJunction = ref(false);
const showZone = ref(false);
const showEmpalmes = ref(false);
// #2422: el botón usa el modelo antiguo (vacío); la clave la publica index.blade en una <meta>.
const mostrarBotonEmpalmes = document.querySelector('meta[name="mapared-boton-empalmes"]')?.content === "1";
let totalSelected = 0;
const drawerLeft = ref(true);
const drawerRight = ref(true);

ready(function () {
    document.addEventListener("mousemove", handleMouseMove);
    document.addEventListener("mouseup", handleMouseUp);
});

onUnmounted(() => {
    if (props.hasEdit) {
        document.removeEventListener("mousemove", handleMouseMove);
        document.removeEventListener("mouseup", handleMouseUp);
    }
});

watch(
    () => props.show,
    (n) => {
        if (n) {
            dialog.value = true;
        }
    }
);

const onShowDialog = () => {
    let tab = JSON.parse(getFromLocalStorage("tab-config")) ?? null;
    tabDevice.value =
        tab && tab.type === "rack" && tab.key === props.object.key
            ? tab.tab
            : "marker-information";
    setToLocalStorage("dialog-config", "cupboard_config");
    setToLocalStorage("layer-config", JSON.stringify(props.object));
    currentNode.value = props.object;
    loadData();
};

const onHide = () => {
    emits("hide");
    setDefaultConnections();
    setToLocalStorage("dialog-config", null);
    setToLocalStorage("layer-config", null);
    currentNode.value = null;
};

const startDrag = (e, index, type) => {
    if (!e.target.classList.contains("draggable")) return;
    e.preventDefault();
    const s = getDataFromType(type, index);
    dragging = {
        type,
        index,
        startX: e.clientX,
        startY: e.clientY,
        originalX: s.position_x,
        originalY: s.position_y,
    };
};

const handleMouseMove = (e) => {
    if (dragging && props.hasEdit) {
        const dx = e.clientX - dragging.startX;
        const dy = e.clientY - dragging.startY;
        const object = getDataFromType(dragging.type, dragging.index);
        object.position_x = Math.max(minX, dragging.originalX + dx);
        object.position_y = Math.max(minY, dragging.originalY + dy);
        redrawConnections(workspace);
    }
};

const handleMouseUp = () => {
    if (props.hasEdit) {
        const s = dragging
            ? getDataFromType(dragging.type, dragging.index) ?? null
            : null;
        if (
            s !== null &&
            (s.position_x !== dragging.originalX ||
                s.position_y !== dragging.originalY)
        ) {
            if (dragging.type === "devices") {
                saveDevice(s);
            } else if (dragging.type === "routes") {
                changeRoutePosition(s.route_id, {
                    position_x: s.position_x,
                    position_y: s.position_y,
                });
            }
        }
        dragging = null;
    }
};

const loadData = async () => {
    showLoading();
    const result = await getLayerConfig(props.object.id);
    hideLoading();
    update(result);
};

const update = async (data) => {
    setDefaultConnections(data);
    await nextTick(() => {
        redrawConnections(workspace);
    });
    setNullablePorts();
};

const fusionAll = async (fiber) => {
    if (!props.hasEdit) {
        return;
    }
    enableMultiConnections.value = false;
    if (
        !fromSelected.value ||
        !isLayerModel(fromSelected.value)
    ) {
        if (fromSelected.value) {
            fromSelected.value.selected = false;
        }
        fiber["selected"] = true;
        fromSelected.value = fiber;
    } else {
        if (fromSelected.value.route_id === fiber.route_id) {
            fiber.selected = !fiber.selected;
        } else {
            if (!fromSelected.value.selected) {
                fiber["selected"] = true;
                fromSelected.value = fiber;
            } else {
                fiber.selected = true;
                toSelected.value = fiber;
                showJunction.value = true;
            }
        }
    }
};

// #2852 — SFP dual → puertos A y B del mismo ODF. La regla (#3181, la misma del site): pasoDualSite.
const dualOdfA = ref(null);
// #3060 — para el flujo de un solo lado (cuadrito A o B).
const esSfpDual = (p) => isDevicePort(p) && p.device_type !== "organizer" && p.transceiver_modo === "dual";
const esPuertoOdf = (p) => isDevicePort(p) && p.device_type === "organizer";

const limpiarDual = () => {
    if (dualOdfA.value) dualOdfA.value.selected = false;
    dualOdfA.value = null;
};

const conectarDual = async (odfB) => {
    const sfp = fromSelected.value;
    const odfA = dualOdfA.value;
    showLoading();
    let aviso = null;
    const result = await saveConnectionDual(
        { layer_id: props.object.id, puerto_id: sfp.id, odf_a_id: odfA.id, odf_b_id: odfB.id },
        (m) => (aviso = m)
    );
    hideLoading();
    limpiarDual();
    if (result) {
        update(result);
        message("Conexión dual guardada: A y B quedaron ocupados en el ODF");
        (result.avisos ?? []).forEach((a) => message(a, "warning"));
        unselectAllPort();
    } else {
        message(aviso ?? "Error al tratar de crear la conexión dual", "error");
        odfB.selected = false;
    }
};

// #3060 — un lado (A o B) del puerto dual: se elige el cuadrito y luego UN puerto libre del ODF.
const ladoDual = ref(null);
const conectarLado = async (sfp, lado, odf) => {
    showLoading();
    let aviso = null;
    const result = await saveConnectionLadoDual({ layer_id: props.object.id, puerto_id: sfp.id, odf_id: odf.id, lado }, (m) => (aviso = m));
    hideLoading();
    ladoDual.value = null;
    sfp.ladoSel = null;
    if (result) {
        update(result);
        message(`Lado ${lado} conectado al ODF`);
        (result.avisos ?? []).forEach((a) => message(a, "warning"));
        unselectAllPort();
    } else {
        message(aviso ?? "Error al tratar de conectar el lado", "error");
        odf.selected = false;
    }
};

const togglePort = async (port, lado = null) => {
    if (!props.hasEdit) {
        return;
    }
    // #3060 — un lado (A o B) del SFP dual: cuadrito elegido y luego UN puerto libre del ODF (endpoint de #3057).
    if (lado && esSfpDual(port)) {
        if (fromSelected.value && fromSelected.value !== port) fromSelected.value.selected = false;
        if (ladoDual.value?.puerto === port && ladoDual.value.lado === lado) {
            port.selected = false;
            port.ladoSel = null;
            ladoDual.value = null;
            fromSelected.value = null;
            return;
        }
        limpiarDual();
        port.selected = true;
        port.ladoSel = lado;
        fromSelected.value = port;
        ladoDual.value = { puerto: port, lado };
        message(`Lado ${lado} elegido; elige ahora un puerto libre del ODF`);
        return;
    }
    if (ladoDual.value && esPuertoOdf(port)) {
        // #3181: un puerto del ODF ocupado no se deja elegir.
        if (!isAvaiableConnection(port)) {
            message("Ese puerto del ODF ya está ocupado", "error");
            return;
        }
        port.selected = true;
        await conectarLado(ladoDual.value.puerto, ladoDual.value.lado, port);
        return;
    }
    if (ladoDual.value) {
        ladoDual.value.puerto.selected = false;
        ladoDual.value.puerto.ladoSel = null;
        ladoDual.value = null;
    }
    const origen = fromSelected.value;
    if (origen?.selected && !isLayerModel(origen) && isDevicePort(origen)) {
        const { paso, error } = pasoDualSite(dualOdfA.value, origen, port);
        if (paso !== "normal") {
            if (paso === "rechazar") {
                message(error, "error");
            } else if (paso === "cancelarA") {
                limpiarDual();
            } else if (!isAvaiableConnection(port)) {
                message("Ese puerto del ODF ya está ocupado", "error");
            } else if (paso === "elegirA") {
                port.selected = true;
                dualOdfA.value = port;
                message("Puerto A del ODF elegido; elige ahora el puerto B");
            } else {
                port.selected = true;
                await conectarDual(port);
            }
            return;
        }
    }
    if (dualOdfA.value) limpiarDual();
    if (enableMultiConnections.value) {
        if (!fromSelected.value) {
            port.selected = true;
            fromSelected.value = port;
        } else if (!fromSelected1.value) {
            const startDevice = getDeviceFromPort(fromSelected.value);
            const endDevice = getDeviceFromPort(port);
            if (
                startDevice.type !== endDevice.type ||
                startDevice.id !== endDevice.id ||
                (startDevice.type === "polyline" &&
                    endDevice.type === "polyline" &&
                    startDevice.route_id !== endDevice.route_id)
            ) {
                message(
                    "El puerto a seleccionar debe pertenecer al dispositivo del puerto seleccionado anteriormente",
                    "error"
                );
                return;
            } else if (
                startDevice.type === endDevice.type &&
                startDevice.id === endDevice.id &&
                fromSelected.value.id === port.id
            ) {
                fromSelected.value = null;
                port.selected = false;
                return;
            }
            const ports = getPortsFromDevice(startDevice);
            let f = ports.findIndex((p) => p.id === fromSelected.value.id);
            let t = ports.findIndex((p) => p.id === port.id);
            if (f > t) {
                let temp = t;
                t = f;
                f = temp;
            }
            for (let i = f; i <= t; i++) {
                if (!isAvaiableConnection(ports[i])) {
                    message(
                        "Operación no permitida; puertos intermedios no disponibles en el origen",
                        "error"
                    );
                    unselectAllPort();
                    return;
                }
                ports[i].selected = true;
            }
            fromSelected1.value = port;
            totalSelected = t - f + 1;
        } else if (!toSelected.value) {
            const startDevice = getDeviceFromPort(fromSelected.value);
            const endDevice = getDeviceFromPort(port);
            if (
                (startDevice.type === endDevice.type &&
                    startDevice.id === endDevice.id &&
                    startDevice.type !== "polyline") ||
                (startDevice.type === endDevice.type &&
                    startDevice.id === endDevice.id &&
                    startDevice.type === "polyline" &&
                    startDevice.route_id === endDevice.route_id)
            ) {
                message(
                    "El puerto a seleccionar no debe pertenecer al dispositivo del puerto seleccionado anteriormente",
                    "error"
                );
                return;
            }
            const ports = getPortsFromDevice(endDevice);
            let f = ports.findIndex((p) => p.id === port.id);
            for (let i = f; i < f + totalSelected; i++) {
                if (!ports[i]) {
                    message(
                        "Operación no permitida; los puertos destinos no coinciden con la cantidad de puertos origen",
                        "error"
                    );
                    return;
                } else if (!isAvaiableConnection(ports[i])) {
                    message(
                        "Operación no permitida; puertos intermedios no disponibles en el destino",
                        "error"
                    );
                    return;
                }
            }
            toSelected.value = port;
        }
        if (fromSelected.value && fromSelected1.value && toSelected.value) {
            createConnection();
        }
    } else {
        if (
            !fromSelected.value ||
            isLayerModel(fromSelected.value)
        ) {
            if (fromSelected.value) {
                fromSelected.value.selected = false;
            }
            port["selected"] = true;
            fromSelected.value = port;
        } else {
            if (fromSelected.value.element_id === port.element_id) {
                port.selected = !port.selected;
            } else {
                if (!fromSelected.value.selected) {
                    port["selected"] = true;
                    fromSelected.value = port;
                } else {
                    const { valid, msg } = validateConnection(
                        fromSelected.value,
                        port
                    );
                    if (valid) {
                        const connectionType = getConnectionType(
                            fromSelected.value,
                            port
                        );
                        port.selected = true;
                        toSelected.value = port;
                        if (connectionType === "fiber-to-fiber") {
                            showJunction.value = true;
                        } else if (
                            (isOlt(fromSelected.value) &&
                                isOutPort(fromSelected.value)) ||
                            (isOlt(toSelected.value) &&
                                isOutPort(toSelected.value))
                        ) {
                            showZone.value = true;
                        } else {
                            createConnection();
                        }
                    } else {
                        if (msg !== null) {
                            message(msg, "error");
                        } else {
                            fromSelected.value.selected = false;
                        }
                        port.selected = false;
                    }
                }
            }
        }
    }
};

const onHideJunction = () => {
    showJunction.value = false;
    if (toSelected.value) {
        toSelected.value.selected = false;
    }
};

const onHideZone = () => {
    showZone.value = false;
    if (toSelected.value) {
        toSelected.value.selected = false;
    }
};

const createConnection = async (data = null) => {
    showLoading();
    let result;
    // #2337 — conflicto «un puerto, un cliente» que responda el servidor.
    let conflicto = null;
    const alFallar = (aviso, cambio) => (conflicto = { aviso, cambio });
    const multiple = isLayerModel(fromSelected.value);
    if (enableMultiConnections.value) {
        const avaiables = getAvaiablesConnectionsPerRange(
            props.object.id,
            data
        );
        if (avaiables.length === 0) {
            hideLoading();
            return;
        }
        result = await saveConnectionMultiple(props.object.id, avaiables, alFallar);
    } else if (multiple) {
        const avaiables = getAvaiablesConnections(props.object.id, data);
        if (avaiables.length === 0) {
            message("No existen conexiones disponibles entre estas troncales");
            hideLoading();
            return;
        }
        result = await saveConnectionMultiple(props.object.id, avaiables, alFallar);
    } else {
        result = await saveConnection(
            getAttributesConnection(
                fromSelected.value,
                toSelected.value,
                props.object.id,
                data
            ),
            alFallar
        );
    }
    hideLoading();
    if (result) {
        update(result);
        message(
            multiple
                ? "Conexiones guardadas correctamente"
                : "Conexión guardada correctamente"
        );
        showJunction.value = false;
        showZone.value = false;
    } else if (conflicto) {
        if (conflicto.cambio) update(conflicto.cambio);
        message(conflicto.aviso, "error");
    } else {
        message(
            multiple
                ? "Error al tratar de crear estas conexiones"
                : "Error al tratar de crear esta conexión",
            "error"
        );
    }
};

const onChangeOrganizerView = async (device) => {
    device.active = device.active === "in" ? "out" : "in";
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const onChangeDirectionRoute = async (route, direction) => {
    route.direction = direction;
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const onRedraw = async () => {
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const onChangeStateMenu = async () => {
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const onTabChange = async () => {
    setConfigToStorage();
    hideAllMenu.value = true;
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const setConfigToStorage = () => {
    setToLocalStorage(
        "tab-config",
        JSON.stringify({
            tab: tabDevice.value,
            charole: null,
            type: "rack",
            key: props.object.key,
        })
    );
};
</script>

<style>
/* #2054: número del puerto grande y en negritas en los equipos de la vista de rack (OLT, switch, router). */
.mr-fila-puertos .q-btn[id] .q-btn__content {
    font-size: 1.75em;
    font-weight: 800;
    line-height: 1;
}
.q-field.row,
.q-field__control.row {
    margin-left: 0px !important;
    margin-right: 0px !important;
    --bs-gutter-x: 0px !important;
}
.q-item__section.column {
    width: auto !important;
}
.q-item__section.column {
    min-width: 10px !important;
}
</style>
