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
                <q-btn size="sm" padding="5px" :color="rutaEncendida ? 'primary' : 'grey-6'" :icon="rutaEncendida ? 'lightbulb' : 'lightbulb_outline'" :aria-pressed="rutaEncendida" @click.stop="alternarRutaCliente">
                    <q-tooltip class="bg-grey">{{ rutaEncendida ? "Apagar" : "Encender" }} la ruta hasta la OLT (panel «Rutas encendidas»)</q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar :class="bandera ? 'mr-cli__accion' : null" style="padding: 0" v-if="port?.client?.client_id">
                <!-- 16-dic-2026 (pedido de Irving): velocidad del cliente: su plan y «Medir ahora» en su MikroTik. -->
                <q-btn size="sm" padding="5px" color="grey" icon="speed" aria-label="Velocidad del cliente" @click.stop>
                    <q-tooltip class="bg-grey">Velocidad del cliente</q-tooltip>
                    <q-menu anchor="bottom left" self="top left" @click.stop>
                        <q-card style="min-width: 260px; max-width: 340px" class="q-pa-sm">
                            <div class="text-subtitle2 q-mb-xs">Velocidad de {{ port.client.client_id }}</div>
                            <velocidad-cliente
                                :url-resumen="`/mapa-red/api/clientes/${port.client.client_id}/velocidad`"
                                :url-medir="`/mapa-red/api/clientes/${port.client.client_id}/velocidad/medir`"
                            />
                        </q-card>
                    </q-menu>
                </q-btn>
            </q-item-section>
            <q-item-section avatar class="mr-cli__accion" style="padding: 0">
                <port-note-component
                    :object="port"
                    :has-edit="hasEdit"
                    @save="(note) => (port.note = note)"
                />
            </q-item-section>
            <q-item-section avatar class="mr-cli__accion" style="padding: 0" v-if="bandera && hasEdit">
                <q-btn size="sm" padding="5px" color="blue-grey-7" icon="link_off" aria-label="Desconectar del puerto" @click.stop="emits('desconectar')">
                    <q-tooltip class="bg-grey">Desconectar del puerto</q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar class="mr-cli__accion" v-if="hasEdit">
                <form-disconnect-client
                    :object="port"
                    :titulo="bandera ? 'Desconectar cliente con motivo' : undefined"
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
                <q-btn size="sm" padding="5px" :color="rutaEncendida ? 'primary' : 'grey-6'" :icon="rutaEncendida ? 'lightbulb' : 'lightbulb_outline'" :aria-pressed="rutaEncendida" @click.stop="alternarRutaCliente">
                    <q-tooltip class="bg-grey">{{ rutaEncendida ? "Apagar" : "Encender" }} la ruta hasta la OLT (panel «Rutas encendidas»)</q-tooltip>
                </q-btn>
            </q-item-section>
            <q-item-section avatar :class="bandera ? 'mr-cli__accion' : null" style="padding: 0" v-if="port?.client?.client_id">
                <!-- 16-dic-2026 (pedido de Irving): velocidad del cliente: su plan y «Medir ahora» en su MikroTik. -->
                <q-btn size="sm" padding="5px" color="grey" icon="speed" aria-label="Velocidad del cliente" @click.stop>
                    <q-tooltip class="bg-grey">Velocidad del cliente</q-tooltip>
                    <q-menu anchor="bottom left" self="top left" @click.stop>
                        <q-card style="min-width: 260px; max-width: 340px" class="q-pa-sm">
                            <div class="text-subtitle2 q-mb-xs">Velocidad de {{ port.client.client_id }}</div>
                            <velocidad-cliente
                                :url-resumen="`/mapa-red/api/clientes/${port.client.client_id}/velocidad`"
                                :url-medir="`/mapa-red/api/clientes/${port.client.client_id}/velocidad/medir`"
                            />
                        </q-card>
                    </q-menu>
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
import { puertosRutasMapa } from "../../../../../composables/useRutasEncendidasMapa";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import { saveDevice } from "../../helper/devices-request";
import { textoPotencia } from "../../helper/derivacionCaja";
import { anclaCliente, franjaEstado, nivelPotencia } from "../../helper/splitterBanderas";
import PortNoteComponent from "../PortNoteComponent.vue";
import VelocidadCliente from "../../../../base/shared/VelocidadCliente.vue";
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

const emits = defineEmits(["toggle", "change-port-direction", "update", "desconectar"]);

const port = ref(null);

const clientWidth = 400;

// #2058 — nombre del cliente de la ficha; sin él, el del puerto.
const nombre = computed(() => port.value?.client?.client_name_with_fathers_names || port.value?.name || "");

const CLASE_POTENCIA = { verde: "text-positive", ambar: "text-warning", rojo: "text-negative", gris: "" };
const colorActual = computed(() => CLASE_POTENCIA[nivelPotencia(props.potencia?.actual_dbm)]);

// #2320 — segunda línea de la bandera: estado del servicio y plan.
// 16-dic-2026: + la velocidad del plan en Mbps (bajada/subida), si el plan la tiene.
const detalle = computed(() =>
    [port.value?.client?.estado ?? "Sin estado", port.value?.client?.plan ?? "sin plan", port.value?.client?.velocidad]
        .filter(Boolean)
        .join(" · ")
);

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

// #2412: el foco es el interruptor de la ruta cliente→OLT; mismo estado y misma capa que «Encender ruta» desde la OLT.
const idRuta = computed(() => `cliente-port-in-${port.value?.id}`);
const rutaEncendida = computed(() => !!port.value?.id && puertosRutasMapa.value.has(Number(port.value.id)));
const alternarRutaCliente = () => {
    if (!port.value?.id) return;
    window.dispatchEvent(new CustomEvent("mapared:ruta-alternar", { detail: { id: idRuta.value, puertoId: port.value.id } }));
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
.q-item.mr-cli { display: grid; grid-template-columns: 30px repeat(6, 28px) minmax(0, 1fr) auto; grid-template-rows: auto auto; align-content: center; align-items: center; height: 76px; min-height: 0; padding: 2px 6px 2px 0; margin: 0; background: var(--ban-tarjeta); color: var(--ban-fg); border: 1px solid var(--ban-borde); border-left: 5px solid #ffb300; }
.q-item.mr-cli--der { grid-template-columns: auto repeat(6, 28px) minmax(0, 1fr) 30px; border-left: 1px solid var(--ban-borde); border-right: 5px solid #ffb300; }
.q-item.mr-cli--verde { border-left-color: #21ba45; }
.q-item.mr-cli--rojo { border-left-color: #d32f2f; }
.q-item.mr-cli--gris { border-left-color: #9e9e9e; }
.q-item.mr-cli--der.mr-cli--verde { border-right-color: #21ba45; border-left-color: var(--ban-borde); }
.q-item.mr-cli--der.mr-cli--rojo { border-right-color: #d32f2f; border-left-color: var(--ban-borde); }
.q-item.mr-cli--der.mr-cli--gris { border-right-color: #9e9e9e; border-left-color: var(--ban-borde); }
.q-item.mr-cli > .q-item__section { margin: 0; padding: 0; min-width: 0; }
.mr-cli > .mr-cli__circulo { grid-column: 1; grid-row: 1 / span 2; justify-self: start; }
.mr-cli > .mr-cli__nombre { grid-column: 2 / span 7; grid-row: 1; font-size: 12px; font-weight: 600; line-height: 1.25; }
.mr-cli__detalle { font-size: 11px; font-weight: 400; color: var(--ban-sub); }
.mr-cli > .mr-cli__potencia { grid-column: 9; grid-row: 1 / span 2; justify-self: end; text-align: right; }
.mr-cli > .mr-cli__accion { grid-row: 2; justify-self: center; }
/* El `.row` de Bootstrap ensancha el icono de un botón chico. */
.mr-cli .q-btn .q-btn__content > .q-icon { padding: 0; margin: 0; }
.mr-cli .q-btn .q-btn__content { margin: 0; }
.mr-cli__punto { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; margin-left: 2px; border-radius: 50%; background: #1e88e5; color: #fff; border: 2px solid #fff; box-shadow: 0 0 0 1px #0006; }
.mr-cli--der > .mr-cli__circulo { grid-column: 9; justify-self: end; }
.mr-cli--der > .mr-cli__potencia { grid-column: 1; justify-self: start; text-align: left; }
[data-layout-mode="dark"] .mr-cli__punto *:not(#_) { color: #fff !important; }
/* #3374 — claro: texto oscuro (el chip es blanco en la caja de servicio). Oscuro: chip oscuro con texto claro del color de cada nivel (caja de servicio, empalme y charola). */
.mr-cli .potencia-cliente { color: #1f1f1f; }
.mr-cli .potencia-cliente .text-warning { color: #8a5300 !important; }
.mr-cli .potencia-cliente .text-negative { color: #a3000f !important; }
.mr-cli .potencia-cliente .text-positive { color: #1b6b22 !important; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente:not(#_) { background: var(--bg-surface, #2b2b2b); color: #e8e8e8 !important; border-radius: 4px; padding: 1px 4px; }
[data-layout-mode="dark"] .map-client .potencia-cliente:not(#_) { background: var(--bg-surface, #2b2b2b); color: #e8e8e8 !important; border-radius: 4px; padding: 1px 4px; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente .text-warning:not(#_) { color: #ffb74d !important; }
[data-layout-mode="dark"] .map-client .potencia-cliente .text-warning:not(#_) { color: #ffb74d !important; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente .text-negative:not(#_) { color: #ff8a80 !important; }
[data-layout-mode="dark"] .map-client .potencia-cliente .text-negative:not(#_) { color: #ff8a80 !important; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente .text-positive:not(#_) { color: #81c784 !important; }
[data-layout-mode="dark"] .map-client .potencia-cliente .text-positive:not(#_) { color: #81c784 !important; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente .text-grey-7:not(#_) { color: #c8c8c8 !important; }
[data-layout-mode="dark"] .map-client .potencia-cliente .text-grey-7:not(#_) { color: #c8c8c8 !important; }
[data-layout-mode="dark"] .mr-cli .potencia-cliente small:not(#_) { color: #c8c8c8 !important; }
[data-layout-mode="dark"] .map-client .potencia-cliente small:not(#_) { color: #c8c8c8 !important; }
</style>
