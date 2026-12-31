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
            class="bg-white mr-caja-layout"
            style="height: 500px"
        >
            <q-header>
                <q-toolbar>
                    <q-toolbar-title
                        >Configurar caja de servicio
                        {{ object.name }}</q-toolbar-title
                    >
                    <q-btn
                        v-if="vistaVieja && mostrarBotonEmpalmes"
                        no-caps
                        flat
                        dense
                        icon="link"
                        label="Empalmes"
                        @click="showEmpalmes = true"
                        ><q-tooltip>Uniones de hilos de esta caja de servicio</q-tooltip></q-btn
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

                <q-toolbar class="text-primary bg-grey-3 q-gutter-xs mr-caja-barra">
                    <q-btn
                        round
                        dense
                        icon="menu"
                        color="primary"
                        @click="drawerLeft = !drawerLeft"
                        v-if="!esPestanaFicha && vistaVieja"
                        ><q-tooltip>{{
                            drawerLeft
                                ? "Ocultar entradas de la izquierda"
                                : "Mostrar entradas de la izquierda"
                        }}</q-tooltip></q-btn
                    >
                    <q-btn
                        @click="loadConfig"
                        color="primary"
                        icon="mdi-sync"
                        round
                        style="font-size: 11px"
                        v-if="!esPestanaFicha && vistaVieja"
                        ><q-tooltip>Actualizar</q-tooltip></q-btn
                    >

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
                        v-if="hasEdit && !esPestanaFicha && vistaVieja"
                        ><q-tooltip
                            >{{
                                enableMultiConnections
                                    ? "Deshabilitar"
                                    : "Habilitar"
                            }}
                            conexión múltiple</q-tooltip
                        ></q-btn
                    >
                    <!-- #2473 — potencia de la caja en una sola línea, en la barra gris, a la izquierda de las pestañas. -->
                    <div
                        v-if="!esPestanaFicha && !(tabCharoles === 'derivacion' && vacia)"
                        class="mr-potencia-chip potencia-caja-badge"
                        :class="barraEsperada != null || barraSalida != null ? 'mr-potencia-azul' : 'mr-potencia-sin'"
                    >
                        <q-icon name="cell_tower" size="16px" />
                        <!-- #2807 — solo Esperada y Salida del splitter (línea vertical fina entre ambas). -->
                        <span class="mr-potencia-etq">Esperada</span>
                        <b v-if="barraEsperada != null" class="mr-potencia-valor">{{ barraEsperada.toFixed(1) }} dBm</b>
                        <span v-else class="mr-potencia-valor">{{ cargandoPotencia && !calculoCaja ? "Calculando…" : barraEsperadaTexto }}</span>
                        <span class="mr-potencia-sep"></span>
                        <span class="mr-potencia-etq">Salida del splitter</span>
                        <b v-if="barraSalida != null" class="mr-potencia-valor">{{ barraSalida.toFixed(1) }} dBm</b>
                        <span v-else class="mr-potencia-valor">{{ cargandoPotencia && !calculoCaja ? "Calculando…" : "Sin datos suficientes" }}</span>
                        <q-btn flat round dense size="xs" icon="refresh" :loading="cargandoPotencia" @click.stop="cargarPotencia(true)">
                            <q-tooltip>Actualizar potencia</q-tooltip>
                        </q-btn>
                        <!-- #3025 — capturas antes/después de la potencia: lectura en cola, con permiso propio. -->
                        <q-btn v-hasPermission="'mapa_red.caja.potencia.capturar'" flat dense no-caps size="xs" icon="save"
                               :loading="capturando === 'antes'" :disable="!!capturando"
                               @click.stop="guardarCaptura('antes')">
                            <span class="q-ml-xs"><span class="mr-guardar-palabra">Guardar </span>antes</span>
                            <q-tooltip>Lee la caja y guarda la foto de «antes» de la reparación</q-tooltip>
                        </q-btn>
                        <q-btn v-hasPermission="'mapa_red.caja.potencia.capturar'" flat dense no-caps size="xs" icon="save"
                               :loading="capturando === 'despues'" :disable="!!capturando"
                               @click.stop="guardarCaptura('despues')">
                            <span class="q-ml-xs"><span class="mr-guardar-palabra">Guardar </span>después</span>
                            <q-tooltip>Lee la caja y guarda la foto de «después» de la reparación</q-tooltip>
                        </q-btn>
                        <q-btn flat round dense size="xs" icon="compare_arrows" @click.stop="abrirComparativa">
                            <q-tooltip>Comparativa antes/después</q-tooltip>
                        </q-btn>
                        <q-btn flat round dense size="xs" icon="show_chart" @click.stop="abrirHistorial">
                            <q-tooltip>Historial de potencia</q-tooltip>
                        </q-btn>
                        <q-tooltip v-if="potencia?.cliente_mas_fuerte_dbm != null">
                            Mejor cliente
                            {{ potencia.cliente_mas_fuerte_dbm.toFixed(1) }} ·
                            Peor cliente
                            {{ potencia.cliente_mas_debil_dbm.toFixed(1) }} ·
                            {{ potencia.con_lectura }} con lectura,
                            {{ potencia.sin_onu }} sin ONU
                        </q-tooltip>
                    </div>
                    <q-space style="width: auto !important" />
                    <q-tabs
                        v-model="tabCharoles"
                        dense
                        shrink
                        inline-label
                        class="mr-carpetas mr-pestanas-caja"
                        active-color="blue-6"
                        indicator-color="transparent"
                        @update:model-value="onTabChange"
                    >
                        <q-tab
                            no-caps
                            name="marker-information"
                            label="Información"
                            style="width: auto"
                        />
                        <q-tab
                            v-if="mostrarDerivacion"
                            no-caps
                            name="derivacion"
                            label="Derivación"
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
                        <q-tab no-caps name="potencia" label="Historial" style="width: auto" />
                        <q-tab no-caps name="evidencias" icon="photo_camera" :label="contadorEvidencias ? `Evidencias · ${contadorEvidencias}` : 'Evidencias'" style="width: auto" />
                    </q-tabs>
                    <q-btn
                        round
                        dense
                        icon="menu"
                        color="primary"
                        @click="drawerRight = !drawerRight"
                        v-if="!esPestanaFicha && vistaVieja"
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
                v-show="!esPestanaFicha && !nuevaEnCharola && !esperandoVista"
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
                v-show="!esPestanaFicha && !nuevaEnCharola && !esperandoVista"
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
                    <historial-caja-tab v-if="tabCharoles === 'potencia'" :layer-id="object.id" />
                    <evidencias-tab
                        v-if="tabCharoles === 'evidencias'"
                        :key="evidenciasKey"
                        tipo="caja_servicio"
                        :objeto-id="object.id"
                        :puede-editar="hasEdit"
                        @contador="(n) => (contadorEvidencias = n)"
                    />
                    <div
                        v-if="tabCharoles === 'derivacion' && vacia"
                        class="q-pa-lg text-grey-7 mr-caja-vacia"
                    >
                        Esta caja está vacía: no tiene troncales, splitters, clientes ni drops.
                    </div>
                    <!-- #2432 — el chip de potencia queda fuera del lienzo viejo para servir a las dos vistas. -->
                    <div class="mr-potencia-wrap" v-show="!esPestanaFicha && !(tabCharoles === 'derivacion' && vacia)">
                        <!-- #3026 — comparativa antes/después por cliente (última captura de cada tipo). -->
                        <q-dialog v-model="comparativaAbierta">
                            <q-card style="min-width: 520px">
                                <q-card-section class="text-subtitle1">Comparativa antes / después</q-card-section>
                                <q-card-section>
                                    <div v-if="!comparativa?.antes || !comparativa?.despues" class="text-grey">
                                        Faltan capturas: guarda un «antes» y un «después» de la caja para compararlos.
                                    </div>
                                    <q-markup-table v-else flat dense>
                                        <thead>
                                            <tr>
                                                <th class="text-left">Cliente</th>
                                                <th class="text-right">Antes (dBm)</th>
                                                <th class="text-right">Después (dBm)</th>
                                                <th class="text-right">Diferencia (dB)</th>
                                                <th class="text-left">ONU</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="f in comparativa.clientes" :key="f.client_id ?? f.puerto_id">
                                                <td class="text-left">{{ f.numero ?? f.client_id ?? "—" }}</td>
                                                <td class="text-right">{{ f.antes_dbm ?? "—" }}</td>
                                                <td class="text-right">{{ f.despues_dbm ?? "—" }}</td>
                                                <td class="text-right" :class="f.diferencia_db > 0 ? 'text-positive' : f.diferencia_db < 0 ? 'text-negative' : ''">
                                                    {{ f.diferencia_db == null ? "—" : (f.diferencia_db > 0 ? "+" : "") + f.diferencia_db }}
                                                </td>
                                                <td class="text-left">{{ f.estado_antes ?? "—" }} → {{ f.estado_despues ?? "—" }}</td>
                                            </tr>
                                        </tbody>
                                    </q-markup-table>
                                </q-card-section>
                            </q-card>
                        </q-dialog>
                        <q-dialog v-model="historialAbierto">
                            <q-card style="min-width: 360px">
                                <q-card-section class="text-subtitle1">
                                    Historial de potencia de la caja
                                </q-card-section>
                                <q-card-section>
                                    <q-btn-toggle
                                        v-model="historialDias"
                                        dense
                                        no-caps
                                        toggle-color="primary"
                                        :options="[
                                            { label: '30 días', value: 30 },
                                            { label: '90 días', value: 90 },
                                        ]"
                                        @update:model-value="cargarHistorial"
                                    />
                                    <div
                                        v-if="historial?.puntos?.length"
                                        class="q-mt-md"
                                    >
                                        <svg viewBox="0 0 300 100" width="100%" height="120">
                                            <polyline
                                                :points="historialPuntosSvg"
                                                fill="none"
                                                stroke="#1976d2"
                                                stroke-width="2"
                                            />
                                        </svg>
                                        <div>
                                            Actual:
                                            {{ historial.potencia_actual_dbm.toFixed(1) }} dBm
                                        </div>
                                        <div v-if="historial.bajo_db != null">
                                            <span
                                                v-if="historial.bajo_db > 0"
                                                class="text-negative"
                                            >
                                                Bajó {{ historial.bajo_db }} dB desde la instalación
                                            </span>
                                            <span v-else>
                                                Sin pérdida desde la instalación
                                                ({{ historial.bajo_db }} dB)
                                            </span>
                                        </div>
                                    </div>
                                    <div v-else class="q-mt-md text-grey">
                                        Sin lecturas en este periodo.
                                    </div>
                                </q-card-section>
                            </q-card>
                        </q-dialog>
                    </div>
                                        <div v-if="nuevaEnCharola && !esperandoVista" class="mr-banderas-servicio" style="padding-top: 8px">
                        <charola-banderas
                            v-model:abiertas="desplegado"
                            :layer="object"
                            :has-edit="hasEdit"
                            :completa="completa"
                            :charola-id="currentCharole?.id ?? null"
                            :potencias="potencia?.clientes ?? []"
                            @update="update"
                        />
                    </div>
                    <!-- #3206 — si falla o tarda demasiado: error claro con «Reintentar», nunca un cargando sin fin. -->
                    <div v-if="estadoVista === 'error'" class="q-pa-md" role="alert">
                        <div class="text-negative q-mb-sm">No se pudo cargar la caja: el servidor no respondió o devolvió un error.</div>
                        <q-btn no-caps unelevated color="primary" icon="refresh" label="Reintentar" @click="reintentar" />
                    </div>
                    <div v-else-if="estadoVista === 'cargando'" class="text-grey-7 q-pa-md">Cargando caja…</div>
                    <div
                        class="map-workspace-container"
                        ref="workspace"
                        :class="{ 'mr-moviendo': !!arrastrando }"
                        :style="altoLienzo ? { height: `${altoLienzo}px` } : null"
                        v-show="!esPestanaFicha && !nuevaEnCharola && !esperandoVista && !(tabCharoles === 'derivacion' && vacia)"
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
                                <hilos-entrada
                                    v-if="tabCharoles === 'derivacion'"
                                    :route="device"
                                    @abrir="onRedraw"
                                />
                            </div>
                        </template>
                        <template
                            v-for="device in equiposVisibles"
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
                                    @redraw="onRedraw"
                                    @removed="update"
                                    @update="update"
                                    v-if="device.type === 'splitter'"
                                />
                                <client-component
                                    :potencia="potenciaDe(device)"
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
                    <!-- #2058 — lo de las tablas nuevas (empalmes con pérdida, cortes con distancia) se SUMA debajo. -->
                    <caja-derivacion
                        v-if="tabCharoles === 'derivacion' && hayDatosNuevos(completa)"
                        :datos="completa"
                        @recargar="cargarCompleta"
                    />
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
            <!-- #1334 — aviso propio del lienzo (mismo estilo que el del site): los de SweetAlert
                 quedan debajo del diálogo. -->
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
                v-if="
                    datosListos &&
                    dropOut &&
                    !esPestanaFicha &&
                    !nuevaEnCharola &&
                    showFooter &&
                    dropsOcupados(dropOut).length
                "
            >
                <drop-out
                    :device="dropOut"
                    :has-edit="hasEdit"
                    :arrastrable="nuevaEnCharola"
                    @update="update"
                    @toggle="togglePort"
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
import FormSplitterComponent from "../devices/FormSplitterComponent.vue";
import SplitterComponent from "../devices/SplitterComponent.vue";
import ClientComponent from "../devices/ClientComponent.vue";
import ClientToServiceBoxComponent from "../ClientToServiceBoxComponent.vue";
import RouteComponent from "../devices/RouteComponent.vue";
import SvgConnections from "../others/SvgConnections.vue";
import FormJunction from "../devices/FormJunction.vue";
import CajaInformacionForm from "./CajaInformacionForm.vue";
import EvidenciasTab from "../others/EvidenciasTab.vue";
import HistorialCajaTab from "../others/HistorialCajaTab.vue";
import TroncalInput from "../others/TroncalInput.vue";
import DropOut from "../devices/DropOut.vue";
import EmpalmeConfigDialog from "./EmpalmeConfigDialog.vue";
import CajaDerivacion from "./CajaDerivacion.vue";
import CharolaBanderas from "./CharolaBanderas.vue";
import { ESPERA_MAXIMA_CAJA_MS, datosCajaListos, estadoCharola, sinVistaNueva } from "../../helper/cargaCharola";
import RutaCajas from "../others/RutaCajas.vue";
import { claveAbiertas, guardarAbiertas, leerAbiertas } from "../../helper/banderasCaja";
import HilosEntrada from "../devices/HilosEntrada.vue";
import {
    ANCHO_CON_COLUMNAS,
    altoDelLienzo,
    cajaVacia,
    dropsOcupados,
    equiposDelLienzo,
    hayDatosNuevos,
    sinAcomodar,
} from "../../helper/derivacionCaja";
import { message } from "../../../../../helpers/toastMsg";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import {
    saveConnection,
    saveConnectionMultiple,
} from "../../helper/connections-request";
import { getLayerConfig, guardarColocacionEntradas, saveDisposicion } from "../../helper/layers-request";
import { contenedorConScroll, useArrastre } from "../../helper/useArrastre";
import { ajustar, primerHueco, resolverPosicion } from "../../helper/lienzoSite";
import { saveDevice } from "../../helper/devices-request";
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
    unselectAllPort,
    isAvaiableConnection,
    getPortsFromDevice,
    getDeviceFromPort,
    getAvaiablesConnectionsPerRange,
    setNullablePorts,
    addDevice,
    devices,
    inputs,
    routes,
    setDefaultConnections,
    enableMultiConnections,
    isLayerModel,
} from "../../../../../composables/useMapConnections";
import {
    getFromLocalStorage,
    setToLocalStorage,
} from "../../../../../composables/useLocalStorage";
import { currentNode } from "../../../../../composables/useNodeMap";
import { valorChip, leyendaChip, peorCliente, colorPotencia, esperadaBarra, esperadaBarraTexto, salidaSplitterBarra } from "../../helper/potenciaCaja";

defineOptions({
    name: "ServiceBoxConfiguration",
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

const showFooter = ref(true);

const dialog = ref(false);
const workspace = ref(null);
const showJunction = ref(false);
const tabCharoles = ref("marker-information");
const contadorEvidencias = ref(0);
// #2360: «Información» y «Evidencias» son pestañas de ficha, sin la interfaz de charolas.
const rutaCajas = inject("rutaCajas", null); // #2455
const esPestanaFicha = computed(() => tabCharoles.value === "marker-information" || tabCharoles.value === "evidencias" || tabCharoles.value === "potencia");
const currentCharole = ref(null);
let totalSelected = 0;
const drawerLeft = ref(true);
const drawerRight = ref(true);
const showEmpalmes = ref(false);
// #2422: el botón usa el modelo antiguo (vacío); la clave la publica index.blade en una <meta>.
const mostrarBotonEmpalmes = document.querySelector('meta[name="mapared-boton-empalmes"]')?.content === "1";


watch(
    () => props.show,
    // #2455: también se cierra cuando el mapa apaga `show` (como la caja de empalme desde #2334): «Ir al otro extremo»
    // cierra esta caja para abrir la del otro lado, e iluminar la ruta de un cliente deja ver el mapa.
    (n) => {
        dialog.value = !!n;
    }
);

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

// #2058 — la Derivación pinta el modelo existente (todos los splitters y clientes de la caja) y suma lo nuevo.
const completa = ref(null);
const configCargada = ref(false);
// #3008 — mientras /completa no responde, en una charola no se pinta la vista vieja (evita el destello).
// #3206 — solo «sin permiso / no existe» cae a la vista vieja; cualquier otra falla muestra el error con «Reintentar».
const completaLista = ref(false);
const errorCompleta = ref(false);
const errorConfig = ref(false);
const cargarCompleta = async () => {
    const caja = props.object.id;
    try {
        const { data } = await axios.get(`/mapa-red/api/cajas/${caja}/completa`, { timeout: ESPERA_MAXIMA_CAJA_MS });
        if (caja !== props.object?.id) return; // respuesta tardía de otra caja
        completa.value = data;
        errorCompleta.value = false;
    } catch (e) {
        if (caja !== props.object?.id) return;
        if (sinVistaNueva(e)) completa.value = null; // queda lo del modelo existente
        else errorCompleta.value = !completa.value; // al recargar se conserva lo que ya se veía
    }
    completaLista.value = true;
};
const estadoVista = computed(() =>
    estadoCharola({
        esCharola: String(tabCharoles.value).startsWith("charole-"),
        completaLista: completaLista.value,
        configCargada: configCargada.value,
        error: errorCompleta.value || errorConfig.value,
    })
);
const esperandoVista = computed(() => estadoVista.value !== "lista");
// #3227 — también fuera de las charolas: nada de la vista vieja (tira de drops, botones) antes de tener los datos.
const datosListos = computed(() =>
    datosCajaListos({
        completaLista: completaLista.value,
        configCargada: configCargada.value,
        error: errorCompleta.value || errorConfig.value,
    })
);
// Lo oculto no se puede medir: al aparecer la charola se vuelven a trazar las líneas.
watch(esperandoVista, async (v) => {
    if (v) return;
    await nextTick();
    redrawConnections(workspace);
});
const reintentar = async () => {
    errorCompleta.value = false;
    completaLista.value = false;
    const lectura = cargarCompleta();
    if (!configCargada.value) await loadConfig();
    await lectura;
};
// #2432 — con la clave `mapared.caja_servicio.vista_banderas` encendida, las charolas usan la vista «Banderas» de la caja
// de empalme (sin paneles laterales ni botones de la vista vieja). Sin el dato del servidor queda la vista de siempre.
const vistaNueva = computed(() => !!completa.value?.caja_servicio_vista_banderas);
const vistaVieja = computed(() => datosListos.value && !vistaNueva.value);
const nuevaEnCharola = computed(() => vistaNueva.value && tabCharoles.value.startsWith("charole-"));
// #2454 — la pestaña «Derivación» solo se ve con la clave `mapared.caja_servicio.mostrar_derivacion` (apagada por defecto).
const mostrarDerivacion = computed(() => !!completa.value?.caja_servicio_mostrar_derivacion);
// #2453 — con la franja de drops encendida (MAPARED_FRANJA_DROPS_ENABLED) y la vista Banderas, la charola ya no lleva la
// tira vieja del drop (etiqueta vertical «ID» + botones): el drop se ve una sola vez, en la franja. Misma regla que la caja
// de empalme (#2423). Apagando la franja vuelve la tira vieja. No se borra código ni datos.
const franjaDrops = inject("franjaDropsEnabled", false);
watch(nuevaEnCharola, (n) => {
    if (n) {
        drawerLeft.value = false;
        drawerRight.value = false;
    }
});
const desplegado = ref([]);
const claveDesplegado = () => claveAbiertas(document.querySelector('meta[name="user-id"]')?.content, props.object?.id);
const almacen = () => { try { return window.localStorage; } catch (e) { return null; } };
watch(desplegado, (v) => props.object?.id && guardarAbiertas(almacen(), claveDesplegado(), v));
const equiposVisibles = computed(() =>
    equiposDelLienzo(devices.value, {
        derivacion: tabCharoles.value === "derivacion",
        charolaId: currentCharole.value?.id ?? null,
        completa: completa.value,
    })
);
const vacia = computed(
    () => configCargada.value && cajaVacia({ routes: routes.value, devices: devices.value, completa: completa.value })
);

const onShowDialog = async () => {
    let tab = JSON.parse(getFromLocalStorage("tab-config")) ?? null;
    const hasStoredTab =
        tab && tab.type === "service_box" && tab.key === props.object.key;
    tabCharoles.value = hasStoredTab ? tab.tab : "marker-information";
    currentCharole.value = hasStoredTab ? tab.charole : null;
    setToLocalStorage("dialog-config", "service_box_config");
    setToLocalStorage("layer-config", JSON.stringify(props.object));
    currentNode.value = props.object;
    completa.value = null;
    completaLista.value = false;
    configCargada.value = false;
    errorCompleta.value = false;
    errorConfig.value = false;
    desplegado.value = leerAbiertas(almacen(), claveDesplegado());
    const lectura = cargarCompleta();
    await loadConfig();
    cargarPotencia(true);
    if (!hasStoredTab && charoles.value.length > 0) {
        tabCharoles.value = `charole-${charoles.value[0].id}`;
    }
    await lectura;
    // #2454 — si la pestaña guardada era la Derivación y está oculta, abre en la primera charola (o en Información).
    if (tabCharoles.value === "derivacion" && !mostrarDerivacion.value) {
        currentCharole.value = charoles.value[0] ?? null;
        tabCharoles.value = currentCharole.value ? `charole-${currentCharole.value.id}` : "marker-information";
        setConfigToStorage();
    }
    await acomodarDerivacion();
    // #2455 — llegando con «Ir al otro extremo», abre en la primera charola para que se vea el cable resaltado.
    if (rutaCajas?.estado.resaltar?.layerId === props.object?.id && charoles.value.length && !String(tabCharoles.value).startsWith("charole-")) {
        currentCharole.value = charoles.value[0];
        tabCharoles.value = `charole-${charoles.value[0].id}`;
    }
};

const onChangeClients = async (change) => {
    if (change) {
        // #1334 — los clientes recién agregados nacen en el primer hueco libre de su charola.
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

// #2064 — en pantallas angostas la Derivación recoge las columnas para que las tarjetas quepan; al salir regresan.
let columnasRecogidas = false;
watch(tabCharoles, async (n) => {
    if (n) {
        if (n === "marker-information" || n === "evidencias") {
            drawerLeft.value = false;
            drawerRight.value = false;
            columnasRecogidas = false;
        } else if (n === "derivacion" && window.innerWidth < ANCHO_CON_COLUMNAS) {
            drawerLeft.value = false;
            drawerRight.value = false;
            columnasRecogidas = true;
        } else if (columnasRecogidas) {
            drawerLeft.value = true;
            drawerRight.value = true;
            columnasRecogidas = false;
        }
        await nextTick(() => {
            redrawConnections(workspace);
        });
        await acomodarDerivacion();
    }
});

// #2064 — solo en pantalla (no guarda): lo que sigue en la esquina encima de otra caja se muestra en un hueco libre.
// El alto del lienzo se ajusta al dibujo únicamente cuando hay bloque de tablas nuevas debajo.
const altoLienzo = ref(null);
const ajustarAlto = () => {
    altoLienzo.value =
        tabCharoles.value === "derivacion" && hayDatosNuevos(completa.value) ? altoDelLienzo(cajasDelLienzo()) : null;
};
const acomodarDerivacion = async () => {
    if (tabCharoles.value !== "derivacion" || !configCargada.value) return ajustarAlto();
    await nextTick();
    const pendientes = sinAcomodar(cajasDelLienzo());
    for (const [i, clave] of pendientes.entries()) {
        const d = devicesDeCharola().find((x) => claveDe("dispositivo", x) === clave);
        const faltan = new Set(pendientes.slice(i));
        const yo = d && cajaDe("dispositivo", d);
        if (!yo) continue;
        const otras = cajasDelLienzo().filter((c) => !faltan.has(c.clave));
        const lugar = primerHueco(otras, yo.ancho, yo.alto, {
            ...LIENZO,
            pasillo: LIENZO.margen,
            anchoMax: workspace.value?.clientWidth || Infinity,
        });
        d.position_x = lugar.x;
        d.position_y = lugar.y;
        await nextTick();
    }
    ajustarAlto();
    await nextTick();
    redrawConnections(workspace);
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

const potencia = ref(null);
const calculoCaja = ref(null);
const cargandoPotencia = ref(false);

const cargarPotencia = async (enVivo = true) => {
    cargandoPotencia.value = true;
    // #3390 — el cálculo no depende de la lectura en vivo (lenta): se pide en paralelo
    // para que la barra se llene al abrir la ventana sin esperar al equipo.
    const id = props.object.id;
    const pVivo = axios
        .get(`/mapa-red/api/service-box/${id}/potencia`, { params: enVivo ? {} : { sin_vivo: 1 } })
        .then(({ data }) => { potencia.value = data; })
        .catch(() => { potencia.value = null; });
    const pCalculo = axios
        .get(`/mapa-red/api/service-box/${id}/potencia-calculo`)
        .then(({ data }) => { calculoCaja.value = data; })
        .catch(() => { calculoCaja.value = null; });
    try {
        await Promise.all([pVivo, pCalculo]);
    } finally {
        cargandoPotencia.value = false;
    }
};

// #3025 — «Guardar antes/después»: se encola la lectura y se consulta su estado hasta que termine.
const capturando = ref(null);
const evidenciasKey = ref(0);

const guardarCaptura = async (tipo) => {
    capturando.value = tipo;
    try {
        const base = `/mapa-red/api/cajas/${props.object.id}/potencia/capturas`;
        const { data } = await axios.post(base, { tipo });
        let estado = data;
        for (let i = 0; i < 60 && ["en_cola", "leyendo"].includes(estado.estado); i++) {
            await new Promise((r) => setTimeout(r, 2000));
            estado = (await axios.get(`${base}/estado/${data.token}`)).data;
        }
        if (estado.estado === "listo") {
            // #3073 — dice dónde quedó y, si es «después», cuánto cambió contra el «antes» más reciente.
            let extra = "";
            try {
                const ultima = (await axios.get(`/mapa-red/api/evidencias/caja_servicio/${props.object.id}/lecturas`)).data?.[0];
                const d = ultima?.cambio_vs_antes_db;
                if (tipo === "despues" && d != null) {
                    extra = d >= 0 ? ` Mejoró ${d.toFixed(1)} dB.` : ` Empeoró ${Math.abs(d).toFixed(1)} dB.`;
                }
            } catch (e) { /* el guardado ya quedó; solo falta el comparativo */ }
            Quasar.Notify.create({
                type: "positive",
                message: `Guardado en Evidencias («${tipo === "antes" ? "antes" : "después"}», ${estado.lecturas} lecturas${estado.en_vivo ? "" : ", con datos guardados: la lectura en vivo estaba en enfriamiento"}).${extra}`,
            });
            evidenciasKey.value++;
            cargarPotencia(false);
        } else {
            Quasar.Notify.create({ type: "negative", message: estado.mensaje || "La captura no terminó, intenta de nuevo." });
        }
    } catch (e) {
        Quasar.Notify.create({ type: "negative", message: e.response?.data?.message || "No se pudo guardar la captura" });
    } finally {
        capturando.value = null;
    }
};

const comparativaAbierta = ref(false);
const comparativa = ref(null);

const abrirComparativa = async () => {
    comparativaAbierta.value = true;
    try {
        comparativa.value = (await axios.get(`/mapa-red/api/service-box/${props.object.id}/potencia-comparativa`)).data;
    } catch (e) {
        comparativa.value = null;
    }
};

const historialAbierto = ref(false);
const historialDias = ref(30);
const historial = ref(null);

const cargarHistorial = async () => {
    try {
        const { data } = await axios.get(
            `/mapa-red/api/naps/${props.object.id}/potencia-historial`,
            { params: { dias: historialDias.value } }
        );
        historial.value = data;
    } catch (e) {
        historial.value = null;
    }
};

const abrirHistorial = () => {
    historialAbierto.value = true;
    cargarHistorial();
};

// Polilínea 300x100; más arriba = mejor señal (más cercano a cero).
const historialPuntosSvg = computed(() => {
    const pts = historial.value?.puntos ?? [];
    if (!pts.length) return "";
    const vals = pts.map((p) => p.minima_dbm);
    const min = Math.min(...vals);
    const max = Math.max(...vals);
    const rango = max - min || 1;
    return pts
        .map((p, i) => {
            const x = pts.length === 1 ? 150 : (i / (pts.length - 1)) * 300;
            const y = 95 - ((p.minima_dbm - min) / rango) * 90;
            return `${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .join(" ");
});

const potenciaDe = (device) => {
    const portId = device.ports?.[0]?.id;
    return potencia.value?.clientes?.find((c) => c.port_id === portId) ?? null;
};

// #2790 — valor del chip: MEJOR cliente (lectura más alta), sin margen, en ambas vistas; sin lecturas, salida del splitter.
// El peor cliente queda como dato secundario con su color de aviso. Lógica en helper/potenciaCaja.js.
const potenciaChip = computed(() => valorChip(potencia.value));

const leyendaPotencia = computed(() => {
    const p = potencia.value;
    const fila = (p?.clientes ?? []).find((c) => c.actual_dbm === p.cliente_mas_fuerte_dbm);
    const puerto = devices.value.flatMap((d) => d.ports ?? []).find((x) => x.id === fila?.port_id);
    return leyendaChip(p, puerto?.client?.client_id);
});

const barraEsperada = computed(() => esperadaBarra(calculoCaja.value));
const barraEsperadaTexto = computed(() => esperadaBarraTexto(calculoCaja.value));
const barraSalida = computed(() => salidaSplitterBarra(calculoCaja.value));

const peorClienteChip = computed(() => peorCliente(potencia.value));

const cajaColor = computed(() => colorPotencia(potenciaChip.value));

const loadConfig = async () => {
    errorConfig.value = false;
    showLoading();
    const result = await getLayerConfig(props.object.id, { timeout: ESPERA_MAXIMA_CAJA_MS });
    hideLoading();
    errorConfig.value = !result;
    if (result) {
        await update(result);
        configCargada.value = true;
        await acomodarDerivacion();
    } else {
        message(
            "Error al tratar de obtener la configuración. Consulte al administrador",
            "error"
        );
    }
};

const update = async (data) => {
    setDefaultConnections(data);
    await nextTick(() => {
        redrawConnections(workspace);
    });
    setNullablePorts();
    await acomodarDerivacion();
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

const onChangeDirectionRoute = async (route, direction) => {
    route.direction = direction;
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const onRedraw = async () => {
    await nextTick(() => {
        ajustarAlto();
        redrawConnections(workspace);
    });
};

const onChangeStateMenu = async () => {
    redrawConnections(workspace);
};

const onTabChange = async (val) => {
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
            type: "service_box",
            key: props.object.key,
        })
    );
};

// ---------------------------------------------------------------------------------------------
// #1334 (Fase D de #1330) — arrastre directo en la caja de servicio, igual que el site (B) y el rack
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

/** Splitters y clientes que están en pantalla (los de la charola, o todos en Derivación). */
const devicesDeCharola = () => equiposVisibles.value;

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
    ajustarAlto();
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
    await nextTick();
    await ubicarNuevos([d]);
};
</script>

<style>
/* #3070 — pestañas con formato de carpeta de archivero (plano, claro y oscuro, con scroll horizontal). */
.mr-carpetas { --mr-carpeta-borde: rgba(128, 128, 128, 0.45); --mr-carpeta-fondo: #e9ecef; --mr-carpeta-panel: #fff; align-self: flex-end; max-width: 100%; }
/* #3332 — la app marca el oscuro con body[data-layout-mode]; `.body--dark` (Quasar) no se activa. */
.body--dark .mr-carpetas, [data-layout-mode="dark"] .mr-carpetas { --mr-carpeta-fondo: #2b2b2b; --mr-carpeta-panel: #1d1d1d; }
.mr-carpetas .q-tabs__content { flex-wrap: nowrap; overflow-x: auto; }
.mr-carpetas .q-tab { border: 1px solid var(--mr-carpeta-borde); border-bottom: 0; border-radius: 8px 8px 0 0; background: var(--mr-carpeta-fondo); white-space: nowrap; }
.mr-carpetas .q-tab--active { background: var(--mr-carpeta-panel); border-top: 3px solid #1E88E5; color: #1E88E5; margin-bottom: -1px; position: relative; z-index: 1; }
/* #3207 — pestañas de la caja (servicio y empalme) ajustadas a la letra. Los `> *` anulan el `.row > *` de Bootstrap. */
@media (min-width: 1200px) { .mr-pestanas-caja.q-tabs { flex: 0 0 auto; } }
.mr-pestanas-caja .q-tabs__content { margin: 0; padding: 0; }
.mr-pestanas-caja .q-tab { min-height: 32px; padding: 0 10px; margin: 0 2px 0 0; width: auto; flex: 0 0 auto; }
.mr-pestanas-caja .q-tab__content { margin: 0; padding: 6px 0; }
.mr-pestanas-caja .q-tab__content > * { width: auto; margin-top: 0; padding-left: 0; padding-right: 0; }
.mr-pestanas-caja .q-tab__label { line-height: 1.2; }
.mr-pestanas-caja .q-tab__icon { width: 18px; height: 18px; font-size: 18px; }
.mr-pestanas-caja .q-tab__icon + .q-tab__label { padding-left: 4px; }
.mr-carpetas-chicas .q-tab { min-height: 28px; font-size: 12px; padding: 0 10px; }
/* #3253 — ancho propio de la barra de la caja: Bootstrap da `width: 100%` a todo hijo de `.row` (el «+» llenaba la barra
   y salía la flecha). Antes lo tapaba un estilo global de otra pantalla, que ya no se carga aquí (app.js por módulo). */
/* `.mr-barra-caja` es la barra de pestañas de la caja de empalme (su ventana no usa `.mr-caja-layout`). */
.mr-caja-layout .q-toolbar.row, .q-toolbar.row.mr-barra-caja, .mr-pestanas-caja.q-tabs.row { --bs-gutter-x: 0px; }
.mr-caja-layout .q-toolbar.row.no-wrap, .q-toolbar.row.no-wrap.mr-barra-caja { flex-wrap: nowrap; }
.mr-caja-layout .q-toolbar > *, .mr-barra-caja > * { width: auto; }
.mr-caja-layout .q-toolbar > .q-btn, .mr-barra-caja > .q-btn, .mr-pestanas-caja .q-tabs__content > .q-btn { width: auto; flex: 0 0 auto; }
@media (max-width: 1365px) {
    .mr-pestanas-caja.q-tabs .q-tab { padding: 0 6px; }
    .mr-pestanas-caja.q-tabs .q-tab__label { font-size: 13px; }
}
.mr-carpeta-panel { border-top: 1px solid var(--mr-carpeta-borde, rgba(128,128,128,.45)); }
/* #2064 — potencia legible sobre el color de estado de la tarjeta (claro y oscuro). */
.mr-caja-layout .potencia-cliente {
    background: #fff;
    color: #1f1f1f;
    border-radius: 4px;
    padding: 1px 4px;
    font-weight: 600;
}
.mr-caja-layout .potencia-cliente .text-warning { color: #8a5300 !important; }
.mr-caja-layout .potencia-cliente .text-negative { color: #a3000f !important; }
.mr-caja-layout .potencia-cliente .text-positive { color: #1b6b22 !important; }
.mr-caja-layout .potencia-cliente .text-grey-7 { color: #4a4a4a !important; font-weight: 400; }
/* #2473 — chip de potencia en una línea dentro de la barra gris (claro y oscuro). */
.mr-caja-layout .mr-potencia-chip {
    display: inline-flex; align-items: center; gap: 4px; flex: 0 1 auto; min-width: 0;
    white-space: nowrap; padding: 2px 8px; border-radius: 12px; font-size: 12px;
    background: rgba(255,255,255,0.92); color: #222; border: 1px solid #999; margin-left: 8px;
}
.mr-caja-layout .mr-potencia-chip.mr-potencia-sin { color: #555; }
.mr-caja-layout .mr-potencia-chip.mr-potencia-azul { color: #1E88E5; }
.mr-caja-layout .mr-potencia-chip .mr-potencia-sep { display: inline-block; width: 1px; height: 14px; background: currentColor; opacity: .4; margin: 0 6px; }
.mr-caja-layout .mr-potencia-chip .mr-potencia-origen { font-weight: 400; overflow: hidden; text-overflow: ellipsis; }
@media (max-width: 1100px) { .mr-caja-layout .mr-potencia-chip .mr-potencia-origen { display: none; } }
@media (max-width: 600px) { .mr-caja-layout .mr-potencia-chip .mr-potencia-etq { display: none; } }
/* #3322 — bajo 1600 px los botones de captura quedan en «antes»/«después» para no tapar comparativa e historial. */
@media (max-width: 1599px) { .mr-caja-layout .mr-potencia-chip .mr-guardar-palabra { display: none; } }
[data-layout-mode="dark"] .mr-caja-layout .potencia-caja-badge {
    background: var(--bg-surface) !important;
    color: var(--text-primary) !important;
}
[data-layout-mode="dark"] .mr-caja-barra { background: var(--bg-surface) !important; }
/* #2031 — marco del diálogo en oscuro: columnas laterales, franja inferior, fondo y pestañas (mismos tokens que #2030). */
[data-layout-mode="dark"] .mr-caja-layout,
[data-layout-mode="dark"] .mr-caja-layout .q-page-container,
[data-layout-mode="dark"] .mr-caja-layout .q-page,
[data-layout-mode="dark"] .mr-caja-layout .q-drawer,
[data-layout-mode="dark"] .mr-caja-layout .q-drawer__content,
[data-layout-mode="dark"] .mr-caja-layout .bg-grey-1,
[data-layout-mode="dark"] .mr-caja-layout .bg-grey-2,
[data-layout-mode="dark"] .mr-caja-layout .bg-grey-3,
[data-layout-mode="dark"] .mr-caja-layout .bg-grey-4,
[data-layout-mode="dark"] .mr-caja-layout .bg-white,
[data-layout-mode="dark"] .mr-caja-layout .q-footer {
    background: var(--bg-surface) !important;
    color: var(--text-primary) !important;
}
[data-layout-mode="dark"] .mr-caja-layout .q-tab { color: var(--text-secondary); }
[data-layout-mode="dark"] .mr-caja-layout .q-tab--active { color: var(--text-primary); background: var(--bg-hover); }
[data-layout-mode="dark"] .mr-caja-layout .q-tab__indicator { color: var(--text-primary); height: 3px; }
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
/* #1334 — el cliente se agarra de su nombre (no tiene encabezado); el splitter y la entrada, de su
   encabezado (regla común en SiteConfiguration.vue). */
.mr-movible .map-client .draggable {
    cursor: move;
}
.mr-rechazado > .map-client {
    outline: 3px solid #c10015 !important;
    outline-offset: 2px;
}
</style>
