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
            class="bg-white mr-empalme-layout"
            style="height: 500px"
        >
            <q-header>
                <q-toolbar>
                    <q-toolbar-title
                        >Configurar caja de empalme
                        {{ object?.name }}</q-toolbar-title
                    >
                    <q-btn
                        v-if="mostrarBotonEmpalmes"
                        no-caps
                        flat
                        dense
                        icon="link"
                        label="Empalmes"
                        @click="showEmpalmes = true"
                        ><q-tooltip>Uniones de hilos de esta caja de empalme</q-tooltip></q-btn
                    >
                    <q-btn
                        icon="close"
                        flat
                        round
                        dense
                        @click="dialog = false"
                    />
                </q-toolbar>
                <!-- #2455: ruta de cajas recorridas con «Ir al otro extremo» (un clic vuelve). -->
                <ruta-cajas :actual-id="object?.id ?? null" />

                <q-toolbar class="text-primary bg-grey-3 q-gutter-xs mr-barra-caja">
                    <q-btn
                        round
                        dense
                        icon="menu"
                        color="primary"
                        @click="drawerLeft = !drawerLeft"
                        v-if="ajustes.mostrar_paneles_entrada && !esPestanaFicha"
                        ><q-tooltip>{{
                            drawerLeft
                                ? "Ocultar entradas de la izquierda"
                                : "Mostrar entradas de la izquierda"
                        }}</q-tooltip></q-btn
                    >
                    <q-btn-toggle
                        v-model="vista"
                        :options="vistas"
                        dense
                        no-caps
                        unelevated
                        toggle-color="primary"
                        color="white"
                        text-color="primary"
                        padding="2px 10px"
                        style="width: auto"
                        class="mr-vistas"
                        v-if="!esPestanaFicha && vistas.length > 1"
                    />
                    <form-splitter-component
                        :box="object"
                        :parent_id="currentCharole?.id ?? null"
                        :btn="true"
                        @created="alCrearSplitter"
                        v-if="hasEdit && !esPestanaFicha"
                    />

                    <client-to-service-box-component
                        :object="object"
                        :parent_id="currentCharole?.id ?? null"
                        @change="onChangeClients"
                        v-if="hasEdit && !esPestanaFicha"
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
                        v-if="hasEdit && vista === 'equipos' && !esPestanaFicha"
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
                        v-model="tabCharoles"
                        class="mr-pestanas-caja"
                        active-color="blue-6"
                        dense
                        shrink
                        inline-label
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
                            v-for="(charole, index) in charoles"
                            :key="`charole-${charole.id}`"
                            :name="`charole-${charole.id}`"
                            :label="`Charola-${index + 1}`"
                            style="width: auto"
                            @click="currentCharole = charole"
                        />
                        <!-- #3277: el mismo «+» agrega una entrada de la caja o una charola. -->
                        <q-btn no-caps icon="add" flat dense size="sm" class="q-mx-xs self-center" aria-label="Agregar entrada o charola" v-if="hasEdit">
                            <q-tooltip>Agregar entrada o charola</q-tooltip>
                            <q-menu>
                                <q-list dense style="min-width: 180px">
                                    <q-item v-if="!currentCharole?.sin_entradas_fijas" v-close-popup clickable @click="agregarEntrada">
                                        <q-item-section>Agregar entrada</q-item-section>
                                    </q-item>
                                    <q-item v-close-popup clickable @click="createCharole">
                                        <q-item-section>Agregar charola</q-item-section>
                                    </q-item>
                                </q-list>
                            </q-menu>
                        </q-btn>
                        <q-tab no-caps name="evidencias" icon="photo_camera" :label="contadorEvidencias ? `Evidencias · ${contadorEvidencias}` : 'Evidencias'" style="width: auto" />
                        <q-tab no-caps name="historial" icon="history" label="Historial" style="width: auto" />
                    </q-tabs>
                    <q-btn
                        round
                        dense
                        icon="menu"
                        color="primary"
                        @click="drawerRight = !drawerRight"
                        v-if="ajustes.mostrar_paneles_entrada && !esPestanaFicha"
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
                v-if="ajustes.mostrar_paneles_entrada"
                v-show="!esPestanaFicha"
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
                v-if="ajustes.mostrar_paneles_entrada"
                v-show="!esPestanaFicha"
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
                        class="marker-information"
                        style="margin-right: 0px"
                        v-show="tabCharoles === 'marker-information'"
                    >
                        <caja-informacion-form :object="object" :has-edit="hasEdit" @cerrar="dialog = false" />
                    </div>
                    <historial-caja-tab v-if="tabCharoles === 'historial'" :layer-id="object.id" tipo="empalme" />
                    <evidencias-tab
                        v-if="tabCharoles === 'evidencias'"
                        tipo="caja_empalme"
                        :objeto-id="object.id"
                        :puede-editar="hasEdit"
                        @contador="(n) => (contadorEvidencias = n)"
                    />
                    <charola-banderas
                        v-if="vista === 'banderas' && !esPestanaFicha"
                        v-model:abiertas="desplegado"
                        :layer="object"
                        :has-edit="hasEdit"
                        :completa="completa"
                        :charola-id="currentCharole?.id ?? null"
                        potencia-hilos
                        @update="update"
                    />
                    <div
                        class="map-workspace-container"
                        ref="workspace"
                        :class="{ 'mr-moviendo': !!arrastrando }"
                        v-show="vista === 'equipos' && !esPestanaFicha"
                    >
                        <template
                            v-for="device in routes"
                            :key="`route-${device.id}`"
                        >
                            <div
                                :class="{
                                    'mr-movible': hasEdit,
                                    'mr-rechazado': rechazada === `entrada-${device.route_id}`,
                                }"
                                @pointerdown="(e) => moverDesde(e, 'entrada', device)"
                            >
                                <route-component
                                    :route="device"
                                    :layer="object"
                                    :has-edit="hasEdit"
                                    @update="update"
                                    @unassigned="update"
                                    @change-direction="
                                        (direction) =>
                                            onChangeDirectionRoute(
                                                device,
                                                direction
                                            )
                                    "
                                    @toggle="togglePort"
                                    @redraw="onRedraw"
                                    @fusion-all="fusionAll(device)"
                                />
                            </div>
                        </template>
                        <template
                            v-for="device in devices.filter(
                                (d) => d.parent_id === currentCharole.id
                            )"
                            :key="'device-' + device.id"
                        >
                            <div
                                :class="{
                                    'mr-movible': hasEdit,
                                    'mr-rechazado': rechazada === `dispositivo-${device.id}`,
                                }"
                                @pointerdown="(e) => moverDesde(e, 'dispositivo', device)"
                            >
                                <splitter-component
                                    :device="device"
                                    :has-edit="hasEdit"
                                    cls="map-device"
                                    @toggle="togglePort"
                                    @removed="update"
                                    @update="update"
                                    @redraw="onRedraw"
                                    v-if="device.type === 'splitter'"
                                />
                                <client-component
                                    :device="device"
                                    :has-edit="hasEdit"
                                    @toggle="togglePort"
                                    @update="update"
                                    v-else-if="device.type === 'client'"
                                />
                            </div>
                        </template>
                        <svg-connections
                            :has-edit="hasEdit"
                            @removed="update"
                        />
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

            <div
                v-if="aviso"
                class="mr-aviso"
                :class="`mr-aviso--${aviso.tipo}`"
                role="status"
                aria-live="polite"
            >
                <span>{{ aviso.texto }}</span>
            </div>

            <q-footer
                elevated
                class="bg-grey-3 text-black"
                v-if="dropOut && !esPestanaFicha && vista !== 'banderas'"
            >
                <drop-out
                    :device="dropOut"
                    :has-edit="hasEdit"
                    :arrastrable="vista === 'banderas'"
                    :charola-id="currentCharole?.id ?? null"
                    @update="update"
                />
            </q-footer>
        </q-layout>
    </q-dialog>

    <form-junction
        :show="showJunction"
        @hide="onHideJunction"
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
import { computed, inject, nextTick, ref, watch } from "vue";
import RouteComponent from "../devices/RouteComponent.vue";
import SvgConnections from "../others/SvgConnections.vue";
import FormJunction from "../devices/FormJunction.vue";
import SplitterComponent from "../devices/SplitterComponent.vue";
import CajaInformacionForm from "./CajaInformacionForm.vue";
import EvidenciasTab from "../others/EvidenciasTab.vue";
import HistorialCajaTab from "../others/HistorialCajaTab.vue";
import FormSplitterComponent from "../devices/FormSplitterComponent.vue";
import TroncalInput from "../others/TroncalInput.vue";
import ClientToServiceBoxComponent from "../ClientToServiceBoxComponent.vue";
import DropOut from "../devices/DropOut.vue";
import ClientComponent from "../devices/ClientComponent.vue";
import EmpalmeConfigDialog from "./EmpalmeConfigDialog.vue";
import { claveAbiertas, guardarAbiertas, leerAbiertas } from "../../helper/banderasCaja";
import CharolaBanderas from "./CharolaBanderas.vue";
import RutaCajas from "../others/RutaCajas.vue";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import { message } from "../../../../../helpers/toastMsg";
import { getLayerConfig, guardarColocacionEntradas, saveDisposicion } from "../../helper/layers-request";
import { contenedorConScroll, useArrastre } from "../../helper/useArrastre";
import { ajustar, primerHueco, resolverPosicion } from "../../helper/lienzoSite";
import {
    getAttributesConnection,
    getConnectionType,
    hideAllMenu,
    redrawConnections,
    validateConnection,
    fromSelected,
    fromSelected1,
    toSelected,
    getAvaiablesConnections,
    unselectAllPort,
    isAvaiableConnection,
    getPortsFromDevice,
    getDeviceFromPort,
    getAvaiablesConnectionsPerRange,
    setNullablePorts,
    addDevice,
    setDefaultConnections,
    devices,
    routes,
    enableMultiConnections,
    isLayerModel,
} from "../../../../../composables/useMapConnections";
import {
    saveConnection,
    saveConnectionMultiple,
} from "../../helper/connections-request";
import { saveDevice } from "../../helper/devices-request";
import {
    getFromLocalStorage,
    setToLocalStorage,
} from "../../../../../composables/useLocalStorage";
import { currentNode } from "../../../../../composables/useNodeMap";

defineOptions({
    name: "JunctionBoxConfiguration",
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

const showJunction = ref(false);
const tabCharoles = ref("marker-information");
const contadorEvidencias = ref(0);
// #2360/#3232: «Información», «Evidencias» e «Historial» son pestañas de ficha, sin la interfaz de charolas.
const rutaCajas = inject("rutaCajas", null); // #2455
const esPestanaFicha = computed(() => ["marker-information", "evidencias", "historial"].includes(tabCharoles.value));
const currentCharole = ref(null);
let totalSelected = 0;
const drawerLeft = ref(true);
const drawerRight = ref(true);
const showEmpalmes = ref(false);
// #2422: el botón usa el modelo antiguo (vacío); la clave la publica index.blade en una <meta>.
const mostrarBotonEmpalmes = document.querySelector('meta[name="mapared-boton-empalmes"]')?.content === "1";

// «Banderas» (vista inicial, #2318) o «Equipos y puertos» (lienzo libre con splitters y clientes). La vista «Fusiones»
// (#2063) y el botón de actualizar se retiraron en #2458 (estaban ocultos por clave desde #2318).
const ajustes = computed(() => completa.value?.caja_empalme ?? {});
const vistas = computed(() => [
    { label: "Banderas (nueva)", value: "banderas" },
    ...(ajustes.value.mostrar_equipos ? [{ label: "Equipos y puertos", value: "equipos" }] : []),
]);
const vista = ref("banderas");
// #2423: con la franja de drops encendida, «Banderas» ya no lleva la tira vieja del pie.
const franjaDrops = inject("franjaDropsEnabled", false);
// #2151 / #2176 — banderas desplegadas: se recuerdan por usuario y por caja (localStorage) y vuelven al reabrirla.
const desplegado = ref([]);
const claveDesplegado = () => claveAbiertas(document.querySelector('meta[name="user-id"]')?.content, props.object?.id);
const almacen = () => { try { return window.localStorage; } catch (e) { return null; } };
watch(desplegado, (v) => props.object?.id && guardarAbiertas(almacen(), claveDesplegado(), v));
watch(vista, async (n) => {
    // En el diagrama las entradas ya se ven a los lados: los paneles de asignación se recogen si hay cables.
    const abrir = n === "equipos" || !routes.value.length;
    drawerLeft.value = abrir;
    drawerRight.value = abrir;
    await nextTick();
    if (n === "equipos") {
        redrawConnections(workspace);
        // Los splitters agregados desde otra vista se acomodan al entrar aquí, donde ya se pueden medir.
        const nuevos = devicesDeCharola().filter((d) => sinAcomodar.delete(d.id));
        await ubicarNuevos(nuevos);
    }
});
const sinAcomodar = new Set();
// Empalmes del modelo de la caja (#2011/#2013); sin permiso o sin datos, el diagrama sigue con las conexiones.
const completa = ref(null);
const cargarCompleta = async () => {
    completa.value = null;
    try {
        completa.value = (await axios.get(`/mapa-red/api/cajas/${props.object.id}/completa`)).data;
    } catch (e) {
        completa.value = null;
    }
};

watch(
    () => props.show,
    // #2334: también se cierra cuando el mapa apaga `show` (iluminar la ruta deja ver el mapa).
    (n) => {
        dialog.value = !!n;
    }
);

watch(tabCharoles, async (n) => {
    if (n) {
        await nextTick(() => {
            redrawConnections(workspace);
        });
    }
});

watch(currentCharole, async () => {
    setConfigToStorage();
});

const dropOut = computed(() => {
    return devices.value.find((d) => d.type === "drop") || null;
});

const charoles = computed(() => {
    const list = devices.value.filter((d) => d.type === "charole");
    if (currentCharole.value === null) {
        if (list.length > 0) {
            currentCharole.value = list[0];
        }
    }
    return list;
});

const onShowDialog = async () => {
    let tab = JSON.parse(getFromLocalStorage("tab-config")) ?? null;
    const hasStoredTab =
        tab && tab.type === "junction_box" && tab.key === props.object.key;
    tabCharoles.value = hasStoredTab ? tab.tab : "marker-information";
    currentCharole.value = hasStoredTab ? tab.charole : null;
    setToLocalStorage("dialog-config", "junction_box_config");
    setToLocalStorage("layer-config", JSON.stringify(props.object));
    currentNode.value = props.object;
    vista.value = "banderas";
    desplegado.value = leerAbiertas(almacen(), claveDesplegado());
    sinAcomodar.clear();
    cargarCompleta();
    await loadConfig();
    drawerLeft.value = drawerRight.value = !routes.value.length;
    if (!hasStoredTab && charoles.value.length > 0) {
        tabCharoles.value = `charole-${charoles.value[0].id}`;
    }
    // #2455 — llegando con «Ir al otro extremo», abre en la primera charola para que se vea el cable resaltado.
    if (rutaCajas?.estado.resaltar?.layerId === props.object?.id && charoles.value.length && !String(tabCharoles.value).startsWith("charole-")) {
        currentCharole.value = charoles.value[0];
        tabCharoles.value = `charole-${charoles.value[0].id}`;
    }
};

const onChangeClients = async (change) => {
    if (change) {
        // #1377 — los clientes recién agregados nacen en el primer hueco libre de su charola.
        const antes = new Set(devicesDeCharola().map((d) => d.id));
        await loadConfig();
        await nextTick();
        await ubicarNuevos(devicesDeCharola().filter((d) => !antes.has(d.id)));
    }
};

const onHide = () => {
    setDefaultConnections();
    emits("hide");
    setToLocalStorage("dialog-config", null);
    setToLocalStorage("layer-config", null);
    currentNode.value = null;
};

const agregarEntrada = async () => {
    const data = await guardarColocacionEntradas(props.object.id, { agregar_entrada: true });
    if (data) update(data);
    else message("No se pudo agregar la entrada. Actualiza la caja e inténtalo de nuevo.", "error");
};
const createCharole = async () => {
    showLoading();
    const result = await saveDevice({
        name: "Charole",
        layer_id: props.object.id,
        position_x: 20,
        position_y: 20,
        type: "charole",
    });
    hideLoading();
    if (result) {
        currentCharole.value = result;
        addDevice(currentCharole.value);
        tabCharoles.value = `charole-${currentCharole.value.id}`;
        message("Charola adicionada correctamente", "success");
    } else {
        message(
            "Error al tratar de agregar la charola; consulte al administrador",
            "error"
        );
    }
};

const loadConfig = async () => {
    showLoading();
    const result = await getLayerConfig(props.object.id);
    hideLoading();
    if (result) {
        update(result);
    } else {
        message(
            "Error al tratar de obtener la configuración. Consulte al administrador",
            "error"
        );
    }
};

const onChangeDirectionRoute = async (route, direction) => {
    route.direction = direction;
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const update = (data) => {
    setDefaultConnections(data);
    nextTick(() => {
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

const togglePort = async (port) => {
    if (!props.hasEdit) {
        return;
    }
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

const onRedraw = async () => {
    redrawConnections(workspace);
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
            tab: tabCharoles.value,
            charole: currentCharole.value,
            type: "junction_box",
            key: props.object.key,
        })
    );
};
// ---------------------------------------------------------------------------------------------
// #1377 — arrastre directo en la mufa, igual que el site (B) y el rack
// (A): helper/useArrastre.js (un solo mecanismo) + helper/lienzoSite.js (mismas reglas). Con permiso
// se agarra del encabezado (cursor de 4 flechas), empieza tras unos píxeles, se guarda al soltar con
// el endpoint validado de disposición y, si choca, se acomoda en el lugar libre más cercano (10 px
// entre splitters, clientes y entradas). Sin aviso de «Deshacer» (ajuste de Irving del 12-nov).
// ---------------------------------------------------------------------------------------------
const LIENZO = { margen: 10, min: 20, paso: 10 };
const rechazada = ref(null);
const aviso = ref(null);
let avisoTimer = null;
const avisoLienzo = (texto, tipo = "info", ms = 5000) => {
    clearTimeout(avisoTimer);
    aviso.value = { texto, tipo };
    avisoTimer = setTimeout(() => (aviso.value = null), ms);
};

/** Splitters y clientes de la charola que se ve (las demás charolas no están en pantalla). */
const devicesDeCharola = () =>
    devices.value.filter(
        (d) => d.parent_id === currentCharole.value?.id && (d.type === "splitter" || d.type === "client")
    );

const claveDe = (tipo, item) => (tipo === "entrada" ? `entrada-${item.route_id}` : `dispositivo-${item.id}`);
const elementoDe = (tipo, item) =>
    document.getElementById(tipo === "entrada" ? `polyline-${item.route_id}` : `${item.type}-${item.id}`);

const cajaDe = (tipo, item) => {
    const el = elementoDe(tipo, item);
    if (!el || !el.offsetWidth) return null;
    return {
        clave: claveDe(tipo, item),
        tipo,
        nombre: tipo === "entrada" ? `Entrada ${item.current_input ?? ""}`.trim() : item.type === "client" ? "un cliente" : item.name,
        x: Number(item.position_x) || 0,
        y: Number(item.position_y) || 0,
        ancho: el.offsetWidth,
        alto: el.offsetHeight,
    };
};

const cajasDelLienzo = () =>
    [
        ...routes.value.map((e) => cajaDe("entrada", e)),
        ...devicesDeCharola().map((d) => cajaDe("dispositivo", d)),
    ].filter(Boolean);

const guardarLienzo = (movidas) => {
    const cajas = cajasDelLienzo();
    const lado = (c) => ({ position_x: c.x, position_y: c.y, ancho_px: c.ancho, alto_px: c.alto });
    return saveDisposicion(props.object.id, {
        entradas: cajas.filter((c) => c.tipo === "entrada").map((c) => ({ id: Number(c.clave.slice(8)), ...lado(c) })),
        dispositivos: cajas.filter((c) => c.tipo === "dispositivo").map((c) => ({ id: Number(c.clave.slice(12)), ...lado(c) })),
        movidas,
    });
};

const regresar = ({ item, x0, y0 }) => {
    item.position_x = x0;
    item.position_y = y0;
    nextTick(() => redrawConnections(workspace));
};

const marcarRechazo = (clave) => {
    rechazada.value = clave;
    setTimeout(() => {
        if (rechazada.value === clave) rechazada.value = null;
    }, 2500);
};

const soltar = async (ctx) => {
    const { tipo, item, x0, y0 } = ctx;
    item.position_x = ajustar(item.position_x, LIENZO.paso, LIENZO.min);
    item.position_y = ajustar(item.position_y, LIENZO.paso, LIENZO.min);
    await nextTick();
    if (item.position_x === x0 && item.position_y === y0) {
        redrawConnections(workspace);
        return;
    }
    const clave = claveDe(tipo, item);
    const lugar = resolverPosicion(cajasDelLienzo(), clave, { ...LIENZO, pasillo: LIENZO.margen });
    if (!lugar) {
        regresar(ctx);
        marcarRechazo(clave);
        avisoLienzo("Ahí no cabe y no hay un lugar libre cerca: acércalo a un espacio vacío.", "error");
        return;
    }
    item.position_x = lugar.x;
    item.position_y = lugar.y;
    await nextTick();
    const r = await guardarLienzo([clave]);
    if (!r.ok) {
        regresar(ctx);
        marcarRechazo(clave);
        avisoLienzo(r.message, "error");
        return;
    }
    redrawConnections(workspace);
};

// Mientras se arrastra, las líneas se ocultan (.mr-moviendo) y se redibujan una vez al soltar.
const { iniciar: iniciarArrastre, arrastrando } = useArrastre({
    umbral: 5,
    scrollDe: () => contenedorConScroll(workspace.value),
    alMover: ({ dx, dy, contexto }) => {
        contexto.item.position_x = Math.max(LIENZO.min, contexto.x0 + dx);
        contexto.item.position_y = Math.max(LIENZO.min, contexto.y0 + dy);
    },
    alSoltar: ({ contexto }) => soltar(contexto),
    alCancelar: ({ contexto }) => regresar(contexto),
});

/** Solo con permiso y solo desde el encabezado (el nombre, en el cliente); nunca desde sus botones. */
const moverDesde = (e, tipo, item) => {
    if (!props.hasEdit) return;
    const zona = tipo === "dispositivo" && item.type === "client" ? ".draggable" : ".map-device-header";
    if (!e.target?.closest?.(zona)) return;
    iniciarArrastre(e, {
        tipo,
        item,
        x0: Number(item.position_x) || 0,
        y0: Number(item.position_y) || 0,
    });
};

/**
 * Un splitter o cliente nuevo nace en el primer hueco libre de su charola, no encima de otro en la
 * esquina (decisión de Irving sobre #1373). Se acomodan uno por uno y se guardan en un solo envío.
 */
const ubicarNuevos = async (nuevos) => {
    if (!props.hasEdit || !nuevos.length) return;
    const ancho = workspace.value?.clientWidth || Infinity;
    const claves = [];
    // Los nuevos que aún no se acomodan (todos en la esquina) no estorban a los demás.
    const sinUbicar = new Set(nuevos.map((d) => claveDe("dispositivo", d)));
    for (const d of nuevos) {
        const yo = cajaDe("dispositivo", d);
        sinUbicar.delete(claveDe("dispositivo", d));
        if (!yo) continue;
        const otras = cajasDelLienzo().filter((c) => c.clave !== yo.clave && !sinUbicar.has(c.clave));
        const lugar = primerHueco(otras, yo.ancho, yo.alto, { ...LIENZO, pasillo: LIENZO.margen, anchoMax: ancho });
        d.position_x = lugar.x;
        d.position_y = lugar.y;
        claves.push(yo.clave);
        await nextTick();
    }
    if (!claves.length) return;
    const r = await guardarLienzo(claves);
    if (!r.ok) avisoLienzo(r.message, "error");
    redrawConnections(workspace);
};

const alCrearSplitter = async (d) => {
    devices.value.push(d);
    if (vista.value !== "equipos") return sinAcomodar.add(d.id);
    await nextTick();
    await ubicarNuevos([d]);
};
</script>

<style>
/* #2151 — en oscuro las vistas no elegidas quedaban en blanco (regla global de span). */
/* #2356 — en oscuro el marco, la página y la franja inferior (bandeja de clientes) quedaban en blanco fijo. */
[data-layout-mode="dark"] .mr-empalme-layout,
[data-layout-mode="dark"] .mr-empalme-layout .q-page-container,
[data-layout-mode="dark"] .mr-empalme-layout .q-page,
[data-layout-mode="dark"] .mr-empalme-layout .q-drawer,
[data-layout-mode="dark"] .mr-empalme-layout .q-drawer__content,
[data-layout-mode="dark"] .mr-empalme-layout .q-footer { background: var(--bg-surface) !important; color: var(--text-primary) !important; }
/* #3332 — la barra de pestañas (bg-grey-3) quedaba clara en oscuro y las pestañas se veían lavadas. */
[data-layout-mode="dark"] .mr-empalme-layout .mr-barra-caja { background: var(--bg-surface) !important; }
[data-layout-mode="dark"] .mr-barra-caja .q-tab { color: var(--text-secondary); }
[data-layout-mode="dark"] .mr-barra-caja .q-tab--active { color: var(--text-primary); background: var(--bg-hover); }
[data-layout-mode="dark"] .mr-vistas .q-btn.bg-white *:not(#_) { color: var(--mn-principal, #1e88e5) !important; }
[data-layout-mode="dark"] .mr-vistas .q-btn.bg-primary *:not(#_) { color: #fff !important; }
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
/* #1377 — el cliente se agarra de su nombre; el splitter y la entrada, de su encabezado. */
.mr-movible .map-client .draggable {
    cursor: move;
}
.mr-rechazado > .map-client {
    outline: 3px solid #c10015 !important;
    outline-offset: 2px;
}
</style>
