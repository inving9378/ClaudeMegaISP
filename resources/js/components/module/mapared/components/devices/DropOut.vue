<template>
    <q-card-actions
        align="center"
        class="no-gutter-x bg-grey-3"
        style="padding: 0; height: 160px"
        v-if="showDropOut"
    >
        <q-item style="width: auto; padding: 0">
            <q-item-section
                v-for="port in ocupados"
                :key="`row-${port.id}`"
                style="max-width: 30px"
            >
                <q-bar
                    class="q-my-xs rotate-270"
                    :class="getBackground(port?.client)"
                    style="min-width: 146px; margin-left: -58px"
                    :draggable="ligable(port) ? 'true' : 'false'"
                    :style="ligable(port) ? { cursor: 'grab' } : null"
                    :data-drop-cliente="port.client_id"
                    @dragstart="tomar($event, port)"
                    @dragend="clienteArrastrado = null"
                >
                    <q-icon name="mdi-ethernet-cable" size="14px" />
                    <div class="col text-center">
                        {{ port.client.client_id }}
                        <q-tooltip>Dirección drop: {{ direccionDe(port) }}</q-tooltip>
                    </div>
                    <q-badge
                        v-if="sinSplitter(port)"
                        color="amber-8"
                        text-color="black"
                        class="q-mr-xs"
                        data-sin-puerto-splitter
                        label="Sin puerto de splitter"
                        ><q-tooltip>Falta unir a este cliente a una salida de splitter.</q-tooltip></q-badge
                    >
                    <q-btn
                        v-if="hasEdit"
                        round
                        size="8px"
                        :color="fusion(port).texto ? 'primary' : 'grey-8'"
                        icon="mdi-transit-connection-variant"
                        class="q-mr-xs"
                        :disable="!fusion(port).port"
                        @click="alFusionar(port)"
                        ><q-tooltip>{{ fusion(port).texto ?? (fusion(port).port ? "Sin fusión: elegir para conectar" : "Cliente sin tarjeta en la caja") }}</q-tooltip></q-btn
                    >
                    <q-btn
                        v-if="hasEdit && port.data?.reason && !fusion(port).port"
                        round
                        size="8px"
                        color="primary"
                        icon="mdi-link-variant"
                        class="q-mr-xs"
                        data-reactivar-cliente
                        @click="reactivar(port)"
                        ><q-tooltip>Reactivar: volver a poner al cliente en la caja para ligarlo a un puerto</q-tooltip></q-btn
                    >
                    <q-btn
                        round
                        size="8px"
                        color="secondary"
                        icon="mdi-information-variant"
                        class="q-mr-xs"
                        ><q-tooltip>Información</q-tooltip>
                        <q-menu style="max-width: 400px !important">
                            <q-item>
                                <q-item-section>
                                    <q-item-label>
                                        Dirección drop
                                    </q-item-label>
                                    <q-item-label caption>{{
                                        direccionDe(port)
                                    }}</q-item-label>
                                </q-item-section>
                            </q-item>
                            <q-item v-if="port.data?.reason">
                                <q-item-section>
                                    <q-item-label>
                                        <b>Motivo:</b>
                                        {{ port.data.reason }}
                                    </q-item-label>
                                </q-item-section>
                            </q-item>
                        </q-menu>
                    </q-btn>
                    <q-btn
                        v-if="hasEdit"
                        round
                        size="8px"
                        color="danger"
                        icon="delete"
                        @click="
                            {
                                currentPort = port;
                                showConfirm = true;
                            }
                        "
                        ><q-tooltip class="bg-danger"
                            >Eliminar</q-tooltip
                        ></q-btn
                    >
                </q-bar>
            </q-item-section>
        </q-item>
    </q-card-actions>
    <q-btn
        round
        :icon="showDropOut ? 'mdi-arrow-bottom-right' : 'mdi-arrow-top-left'"
        color="primary"
        size="10px"
        style="position: absolute; bottom: 10px; right: 10px"
        @click="showDropOut = !showDropOut"
    >
        <q-tooltip
            >{{ showDropOut ? "Ocultar" : "Mostrar" }} salida drop</q-tooltip
        >
    </q-btn>
    <dialog-confirm
        :show="showConfirm"
        :message="MENSAJE_QUITAR_DROP"
        @yes="destroy"
        @no="showConfirm = false"
    />
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { clienteArrastrado } from "../../helper/arrastreCliente";
import DialogConfirm from "../others/DialogConfirm.vue";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import { removeClientFromDrop } from "../../helper/connections-request";
import { addClientsToServiceBox } from "../../helper/request";
import { useQuasar } from "../../../../../../../public/plugins/quasar/js/quasar.umd.prod";
import { getLayerConfig } from "../../helper/layers-request";
import { connections, devices } from "../../../../../composables/useMapConnections";
import { MENSAJE_QUITAR_DROP, dropsOcupados, fusionDeCliente, sinPuertoDeSplitter } from "../../helper/derivacionCaja";

defineOptions({
    name: "DropOut",
});

const props = defineProps({
    device: Object,
    hasEdit: Boolean,
    // #2324: en «Banderas» un cliente sin ligar se arrastra a un puerto libre del splitter.
    arrastrable: Boolean,
    // #2409: charola (o null) donde se repone la tarjeta del cliente reactivado.
    charolaId: { type: Number, default: null },
});

const emits = defineEmits(["update", "toggle"]);

// #2058 — la tira lleva solo los drops ocupados; el botón de fusión usa el mismo puerto del cliente que su tarjeta.
const ocupados = computed(() => dropsOcupados(props.device));
const fusion = (port) =>
    fusionDeCliente(port.client_id, { connections: connections.value, devices: devices.value });
const alFusionar = (port) => {
    const f = fusion(port);
    if (f.port && !f.texto) emits("toggle", f.port);
};
const sinSplitter = (port) =>
    sinPuertoDeSplitter(port.client_id, { connections: connections.value, devices: devices.value });
// #2324 — solo se arrastra el cliente con tarjeta en la caja y sin unión.
const ligable = (port) => {
    if (!props.arrastrable || !props.hasEdit) return false;
    const f = fusion(port);
    return !!f.port && !f.texto;
};
const tomar = (ev, port) => {
    if (!ligable(port)) return;
    ev.dataTransfer.effectAllowed = "link";
    ev.dataTransfer.setData("text/plain", String(port.client?.client_id ?? ""));
    clienteArrastrado.value = port.client_id;
};
onBeforeUnmount(() => (clienteArrastrado.value = null));
const direccionDe = (port) =>
    (port.data?.reason === "Cambio de domicilio" ? port.data.old_address : port.client?.address) || "sin dato";

const expanded = ref(true);
const showConfirm = ref(false);
const currentPort = ref(null);
const showDropOut = ref(true);

onMounted(() => {
    expanded.value = true;
});

const $q = useQuasar();
// #2409 — un cliente desconectado (naranja, sin tarjeta) vuelve a la caja y queda en «clientes por ligar».
const reactivar = async (port) => {
    showLoading();
    const layerId = props.device?.layer_id;
    const ok = layerId ? await addClientsToServiceBox(layerId, { parent_id: props.charolaId, clients: [port.client_id] }) : null;
    const result = ok ? await getLayerConfig(layerId) : null;
    hideLoading();
    if (result) {
        emits("update", result);
        $q.notify({ type: "positive", message: "Cliente reactivado: arrástralo a un puerto libre del splitter." });
    } else {
        $q.notify({ type: "negative", message: "No se pudo reactivar al cliente. Intenta de nuevo." });
    }
};

const destroy = async () => {
    showLoading();
    const result = await removeClientFromDrop(currentPort.value.id);
    if (result) {
        showConfirm.value = false;
        emits("update", result);
    }
    hideLoading();
};

const getBackground = (client) => {
    if (client) {
        const clients = devices.value.filter((d) => d.type === "client");
        for (let i = 0; i < clients.length; i++) {
            for (let j = 0; j < clients[i].ports.length; j++) {
                if (client.client_id === clients[i].ports[j].client?.client_id) {
                    return client.css_state;
                }
            }
        }
        return "bg-orange";
    }
    return null;
};
</script>
