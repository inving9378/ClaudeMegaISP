<template>
    <!-- #2320: con `bandera` es la misma tarjeta puesta al final de la línea en «Banderas» (mismos botones). -->
    <q-item
        class="rounded-borders"
        :class="bandera ? ['mr-cli', `mr-cli--${bandera}`, `mr-cli--${franjaEstado(port?.client?.estado)}`] : ['map-client', 'q-gutter-x-xs', port?.client?.css_state]"
        dense
        :style="
            bandera
                ? null
                : {
                      'max-with': `${clientWidth}px !important`,
                      border: '1px solid #000',
                      padding: '2px',
                      left: device.position_x + 'px',
                      top: device.position_y + 'px',
                      position: 'absolute',
                  }
        "
        :id="bandera ? undefined : `${device.type}-${device.id}`"
    >
        <template v-if="bandera || device.orientation === 'left'">
            <q-item-section avatar class="mr-cli__circulo" :style="bandera ? null : 'margin-left: -15px'">
                <span v-if="bandera" class="mr-cli__punto" :data-ancla="anclaCliente(port.id)" :data-sale="bandera" title="Cliente"><q-icon name="person_outline" size="16px" /></span>
                <q-btn
                    v-else
                    round
                    size="sm"
                    padding="5px"
                    :id="port.element_id"
                    :color="port.color"
                    :text-color="port.textColor"
                    :style="port.border"
                    icon="person_outline"
                    :class="port.selected ? 'map-port-active' : null"
                    :disable="getConnectionByPort(port) !== null"
                    @click.stop="emits('toggle', port)"
                >
                    <q-tooltip v-if="port.dbs">
                        {{ port.dbs }}
                    </q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar class="mr-cli__accion" style="padding: 0">
                <q-btn
                    size="sm"
                    padding="5px"
                    color="grey"
                    icon="compare_arrows"
                    @click.stop="changePortDirection"
                >
                    <q-tooltip class="bg-grey">Intercambiar puerto</q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar class="mr-cli__accion" style="padding: 0">
                <q-btn
                    size="sm"
                    padding="5px"
                    color="amber-8"
                    icon="lightbulb"
                    @click.stop="encenderLampara"
                >
                    <q-tooltip class="bg-grey">Iluminar recorrido hasta la OLT</q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar class="mr-cli__accion" style="padding: 0">
                <q-btn size="sm" padding="5px" color="teal-7" icon="route" @click.stop="encenderRutaMapa">
                    <q-tooltip class="bg-grey">Dejar encendida la ruta en el mapa (panel «Rutas encendidas»)</q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar class="mr-cli__accion" style="padding: 0">
                <port-note-component
                    :object="port"
                    :has-edit="hasEdit"
                    @save="(note) => (port.note = note)"
                />
            </q-item-section>
            <q-item-section avatar class="mr-cli__accion" v-if="hasEdit">
                <form-disconnect-client
                    :object="port"
                    @removed="(data) => emits('update', data)"
                />
            </q-item-section>
            <q-item-section class="draggable mr-cli__nombre">
                <q-item-label class="q-ml-sm draggable" lines="1" :title="bandera ? nombre : null">
                    {{ port.client?.client_id ?? "Sin ficha" }} - {{ nombre }}
                </q-item-label>
                <q-item-label v-if="bandera" class="q-ml-sm mr-cli__detalle" lines="1" :title="detalle">{{ detalle }}</q-item-label>
            </q-item-section>
        <q-item-section side class="potencia-cliente mr-cli__potencia" style="font-size: 11px; line-height: 1.2">
            <span :class="colorActual">{{ textoPotencia(potencia) }}</span>
            <template v-if="potencia && potencia.actual_dbm != null">
                <small v-if="!potencia.en_vivo && potencia.leida_at" class="block" style="white-space: nowrap">{{ potencia.leida_at.slice(5, 16) }}<q-tooltip>Última lectura guardada</q-tooltip></small>
                <span v-if="potencia.inicial_dbm != null" class="block text-grey-7">
                    inicial: {{ potencia.inicial_dbm.toFixed(1) }}
                    <span v-if="potencia.diferencia_db != null">(Δ {{ potencia.diferencia_db > 0 ? "+" : "" }}{{ potencia.diferencia_db.toFixed(1) }})</span>
                </span>
            </template>
        </q-item-section>
        </template>
        <template v-else>
            <q-item-section class="draggable">
                <q-item-label class="q-ml-sm draggable" lines="1">
                    {{ port.client?.client_id ?? "Sin ficha" }} - {{ nombre }}
                </q-item-label>
            </q-item-section>
        <q-item-section side class="potencia-cliente" style="font-size: 11px; line-height: 1.2">
            <span :class="colorActual">{{ textoPotencia(potencia) }}</span>
            <template v-if="potencia && potencia.actual_dbm != null">
                <small v-if="!potencia.en_vivo && potencia.leida_at" class="block" style="white-space: nowrap">{{ potencia.leida_at.slice(5, 16) }}<q-tooltip>Última lectura guardada</q-tooltip></small>
                <span v-if="potencia.inicial_dbm != null" class="block text-grey-7">
                    inicial: {{ potencia.inicial_dbm.toFixed(1) }}
                    <span v-if="potencia.diferencia_db != null">(Δ {{ potencia.diferencia_db > 0 ? "+" : "" }}{{ potencia.diferencia_db.toFixed(1) }})</span>
                </span>
            </template>
        </q-item-section>
            <q-item-section avatar v-if="hasEdit">
                <form-disconnect-client
                    :object="port"
                    @removed="(data) => emits('update', data)"
                />
            </q-item-section>
            <q-item-section avatar style="padding: 0">
                <q-btn
                    size="sm"
                    padding="5px"
                    color="amber-8"
                    icon="lightbulb"
                    @click.stop="encenderLampara"
                >
                    <q-tooltip class="bg-grey">Iluminar recorrido hasta la OLT</q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar style="padding: 0">
                <q-btn size="sm" padding="5px" color="teal-7" icon="route" @click.stop="encenderRutaMapa">
                    <q-tooltip class="bg-grey">Dejar encendida la ruta en el mapa (panel «Rutas encendidas»)</q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar style="padding: 0">
                <port-note-component
                    :object="port"
                    :has-edit="hasEdit"
                    @save="(note) => (port.note = note)"
                />
            </q-item-section>
            <q-item-section avatar style="padding: 0">
                <q-btn
                    size="sm"
                    padding="5px"
                    color="grey"
                    icon="compare_arrows"
                    @click.stop="changePortDirection"
                >
                    <q-tooltip class="bg-grey">Intercambiar puerto</q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar style="margin-right: -15px; padding: 0">
                <q-btn
                    round
                    size="sm"
                    padding="5px"
                    class="shadow-3"
                    :id="port.element_id"
                    :color="port.color"
                    :text-color="port.textColor"
                    :style="port.border"
                    icon="person_outline"
                    :class="port.selected ? 'map-port-active' : null"
                    :disable="getConnectionByPort(port) !== null"
                    @click.stop="emits('toggle', port)"
                >
                    <q-tooltip v-if="port.dbs">
                        {{ port.dbs }}
                    </q-tooltip>
                </q-btn>
            </q-item-section></template
        >
    </q-item>
</template>

<script setup>
import { computed, onBeforeMount, ref, watch } from "vue";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import { saveDevice } from "../../helper/devices-request";
import { textoPotencia } from "../../helper/derivacionCaja";
import { anclaCliente, franjaEstado, nivelPotencia } from "../../helper/splitterBanderas";
import PortNoteComponent from "../PortNoteComponent.vue";
import FormDisconnectClient from "../others/FormDisconnectClient.vue";
import {
    getColorFromPort,
    getConnectionByPort,
} from "../../../../../composables/useMapConnections";

defineOptions({
    name: "ClientComponent",
});

const props = defineProps({
    device: Object,
    hasEdit: Boolean,
    potencia: { type: Object, default: null },
    // #2320: "izq" | "der" = lado de la bandera por donde llega la línea; null = tarjeta del lienzo.
    bandera: { type: String, default: null },
});

const emits = defineEmits(["toggle", "change-port-direction", "update"]);

const port = ref(null);

const clientWidth = 400;

// #2058 — nombre del cliente de la ficha; sin él, el del puerto.
const nombre = computed(() => port.value?.client?.client_name_with_fathers_names || port.value?.name || "");

const CLASE_POTENCIA = { verde: "text-positive", ambar: "text-warning", rojo: "text-negative", gris: "" };
const colorActual = computed(() => CLASE_POTENCIA[nivelPotencia(props.potencia?.actual_dbm)]);

// #2320 — segunda línea de la bandera: estado del servicio y plan.
const detalle = computed(() => [port.value?.client?.estado ?? "Sin estado", port.value?.client?.plan ?? "sin plan"].join(" · "));

onBeforeMount(() => {
    port.value = props.device.ports[0];
    const { border, color, textColor } = getColorFromPort(port.value);
    port.value["color"] = color;
    port.value["border"] = border;
    port.value["textColor"] = textColor;
});

watch(
    () => props.device,
    (n) => {
        port.value = n.ports[0];
    }
);

// Item #1241: avisa al mapa (LeafletMapRed) que ilumine el recorrido cliente→OLT.
const encenderLampara = () => {
    const clientId = port.value?.client?.id ?? port.value?.client_id;
    const c = port.value?.client;
    const etiqueta = c?.name ?? c?.full_name ?? (clientId ? `Cliente ${clientId}` : undefined);
    window.dispatchEvent(new CustomEvent("mapared:lampara", { detail: { clientId, etiqueta } }));
};

// #1947: deja la ruta cliente→OLT encendida y persistente en el mapa (panel «Rutas encendidas»).
const encenderRutaMapa = () => {
    if (!port.value?.id) return;
    window.dispatchEvent(new CustomEvent("mapared:ruta-encender", { detail: { id: `cliente-port-in-${port.value.id}` } }));
};

const changePortDirection = async () => {
    showLoading();
    const result = await saveDevice({
        id: props.device.id,
        orientation: props.device.orientation === "left" ? "right" : "left",
    });
    hideLoading();
    if (result) {
        emits("update", result);
    }
};
</script>
<style scoped>
.organizer-ports {
    display: grid;
    grid-template-columns: repeat(12, 1fr);
    gap: 5px;
    margin: 20px;
}
</style>
<style>
/* #2320 — bandera de cliente en «Banderas»: círculo | número y nombre, estado y plan, botones | potencia. */
.q-item.mr-cli { display: grid; grid-template-columns: 30px repeat(5, 30px) minmax(0, 1fr) auto; grid-template-rows: auto auto; align-content: center; align-items: center; height: 76px; min-height: 0; padding: 2px 6px 2px 0; margin: 0; background: var(--ban-tarjeta); color: var(--ban-fg); border: 1px solid var(--ban-borde); border-left: 5px solid #ffb300; }
.q-item.mr-cli--der { grid-template-columns: auto repeat(5, 30px) minmax(0, 1fr) 30px; border-left: 1px solid var(--ban-borde); border-right: 5px solid #ffb300; }
.q-item.mr-cli--verde { border-left-color: #21ba45; }
.q-item.mr-cli--rojo { border-left-color: #d32f2f; }
.q-item.mr-cli--gris { border-left-color: #9e9e9e; }
.q-item.mr-cli--der.mr-cli--verde { border-right-color: #21ba45; border-left-color: var(--ban-borde); }
.q-item.mr-cli--der.mr-cli--rojo { border-right-color: #d32f2f; border-left-color: var(--ban-borde); }
.q-item.mr-cli--der.mr-cli--gris { border-right-color: #9e9e9e; border-left-color: var(--ban-borde); }
.q-item.mr-cli > .q-item__section { margin: 0; padding: 0; min-width: 0; }
.mr-cli > .mr-cli__circulo { grid-column: 1; grid-row: 1 / span 2; justify-self: start; }
.mr-cli > .mr-cli__nombre { grid-column: 2 / span 6; grid-row: 1; font-size: 12px; font-weight: 600; line-height: 1.25; }
.mr-cli__detalle { font-size: 11px; font-weight: 400; color: var(--ban-sub); }
.mr-cli > .mr-cli__potencia { grid-column: 8; grid-row: 1 / span 2; justify-self: end; text-align: right; }
.mr-cli > .mr-cli__accion { grid-row: 2; justify-self: center; }
/* El `.row` de Bootstrap ensancha el icono de un botón chico. */
.mr-cli .q-btn .q-btn__content > .q-icon { padding: 0; margin: 0; }
.mr-cli .q-btn .q-btn__content { margin: 0; }
.mr-cli__punto { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; margin-left: 2px; border-radius: 50%; background: #1e88e5; color: #fff; border: 2px solid #fff; box-shadow: 0 0 0 1px #0006; }
.mr-cli--der > .mr-cli__circulo { grid-column: 8; justify-self: end; }
.mr-cli--der > .mr-cli__potencia { grid-column: 1; justify-self: start; text-align: left; }
[data-layout-mode="dark"] .mr-cli__punto *:not(#_) { color: #fff !important; }
.mr-cli .potencia-cliente .text-warning { color: #8a5300 !important; }
.mr-cli .potencia-cliente .text-negative { color: #a3000f !important; }
.mr-cli .potencia-cliente .text-positive { color: #1b6b22 !important; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente .text-warning:not(#_) { color: #ffc14d !important; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente .text-negative:not(#_) { color: #ff8a80 !important; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente .text-positive:not(#_) { color: #7ee08a !important; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente .text-grey-7:not(#_) { color: var(--ban-sub) !important; }
</style>
