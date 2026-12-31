<template>
    <transition name="element-side-panel-fade">
        <button
            v-if="sidePanelOpen && sidePanelNode && sidePanelColapsado"
            type="button"
            class="element-side-panel__pestana"
            :class="{ 'element-side-panel--dark': darkMode }"
            title="Mostrar la ficha del elemento"
            aria-label="Mostrar la ficha del elemento"
            @click="fijarColapsadoFicha(false)"
        >
            <q-icon name="chevron_left" size="20px" />
        </button>
        <div
            v-else-if="sidePanelOpen && sidePanelNode"
            class="element-side-panel"
            :class="{ 'element-side-panel--dark': darkMode }"
            :style="{ width: sidePanelAncho + 'px' }"
        >
            <div
                class="element-side-panel__resize"
                role="separator"
                aria-orientation="vertical"
                aria-label="Arrastrar para cambiar el ancho de la ficha"
                title="Arrastra para cambiar el ancho"
                @pointerdown.prevent="iniciarArrastre"
            ></div>
            <div class="element-side-panel__header">
                <q-btn
                    v-if="sidePanelHistorial.length"
                    icon="arrow_back"
                    flat
                    round
                    dense
                    size="sm"
                    aria-label="Volver al elemento anterior"
                    title="Volver al elemento anterior"
                    @click="volverElementSidePanel"
                />
                <q-icon
                    :name="sidePanelNode.icon || 'mdi-help-circle-outline'"
                    :style="{ color: sidePanelNode.color }"
                    size="22px"
                />
                <div class="element-side-panel__titulos">
                    <div class="element-side-panel__title" :title="sidePanelNode.text_node">
                        {{ sidePanelNode.text_node }}
                    </div>
                    <div class="element-side-panel__sub">
                        <span class="element-side-panel__etiqueta">{{ classificationLabel }}</span>
                        {{ typeLabel }}<span v-if="sidePanelNode.id != null"> · #{{ sidePanelNode.id }}</span>
                    </div>
                </div>
                <q-btn
                    v-if="hayEnlace"
                    flat
                    round
                    dense
                    size="sm"
                    class="mr-fn-enlace"
                    icon="link"
                    title="Copiar enlace a este elemento del mapa"
                    aria-label="Copiar enlace a este elemento del mapa"
                    @click="copiarEnlace"
                />
                <q-btn
                    :icon="'push_pin'"
                    :color="sidePanelFijada ? 'primary' : undefined"
                    flat
                    round
                    dense
                    size="sm"
                    :title="sidePanelFijada ? 'Ficha fijada: empuja al mapa. Clic para que flote sobre él' : 'Fijar ficha: que empuje al mapa en vez de flotar sobre él'"
                    aria-label="Fijar la ficha"
                    :aria-pressed="sidePanelFijada ? 'true' : 'false'"
                    @click="fijarFichaEmpujando(!sidePanelFijada)"
                />
                <q-btn
                    icon="chevron_right"
                    flat
                    round
                    dense
                    size="sm"
                    title="Colapsar a una pestaña"
                    aria-label="Colapsar la ficha"
                    @click="fijarColapsadoFicha(true)"
                />
                <q-btn
                    icon="close"
                    flat
                    round
                    dense
                    size="sm"
                    title="Cerrar la ficha"
                    aria-label="Cerrar la ficha"
                    @click="close"
                />
            </div>

            <div class="element-side-panel__body">
                <div class="element-side-panel__coords">
                    <q-icon name="place" size="14px" />
                    <template v-if="sidePanelNode.coords">
                        <span>{{ sidePanelNode.coords.lat }}, {{ sidePanelNode.coords.lng }}</span>
                        <q-btn
                            flat
                            round
                            dense
                            size="xs"
                            icon="content_copy"
                            title="Copiar coordenadas"
                            aria-label="Copiar coordenadas"
                            @click="copiarCoordenadas"
                        />
                    </template>
                    <span v-else class="text-grey">Sin coordenadas asignadas</span>
                </div>

                <template v-if="sidePanelNode.coords">
                    <div v-if="resumen" class="element-side-panel__coords mr-fn-estado-obra">
                        <q-icon name="engineering" size="14px" />
                        <span>Estado de obra: <b>{{ textoEstadoObra(resumen.estado_obra) }}</b></span>
                        <span v-if="textoFusionesPorEstado">· Fusiones: {{ textoFusionesPorEstado }}</span>
                    </div>

                    <OrdenesElemento :key="sidePanelNode.id" :layer-id="sidePanelNode.id" />

                    <div class="element-side-panel__tarjetas">
                        <div class="element-side-panel__tarjeta mr-fn-puertos" title="Puertos ocupados / total">
                            <q-icon name="settings_input_hdmi" size="16px" />
                            <template v-if="loadingResumen"><span class="text-grey">…</span></template>
                            <template v-else-if="resumen">
                                <b>{{ resumen.puertos.ocupados }}/{{ resumen.puertos.total }}</b>
                                <span class="element-side-panel__barra"
                                    ><span :style="{ width: porcentajeOcupacion + '%' }"></span
                                ></span>
                                <small>{{ resumen.puertos.libres }} libres</small>
                            </template>
                            <span v-else class="text-grey">—</span>
                            <small class="element-side-panel__tarjeta-nombre">Puertos</small>
                        </div>
                        <div class="element-side-panel__tarjeta mr-fn-empalmes" title="Empalmes">
                            <q-icon name="call_merge" size="16px" />
                            <template v-if="loadingResumen"><span class="text-grey">…</span></template>
                            <b v-else-if="resumen">{{ resumen.empalmes.total }}</b>
                            <span v-else class="text-grey">—</span>
                            <small class="element-side-panel__tarjeta-nombre">Empalmes</small>
                        </div>
                        <div class="element-side-panel__tarjeta mr-fn-clientes" title="Clientes colgados activos / total">
                            <q-icon name="people" size="16px" />
                            <template v-if="loadingResumen"><span class="text-grey">…</span></template>
                            <b v-else-if="resumen">{{ resumen.clientes.activos }}/{{ resumen.clientes.total }}</b>
                            <span v-else class="text-grey">—</span>
                            <small class="element-side-panel__tarjeta-nombre">Clientes</small>
                        </div>
                    </div>

                    <div class="element-side-panel__fila-botones">
                        <q-btn
                            dense
                            no-caps
                            outline
                            size="sm"
                            class="mr-fn-impacto"
                            icon="account_tree"
                            label="¿Quién depende de esto?"
                            title="¿Quién depende de esto?"
                            @click="abrirImpacto"
                        />
                        <a
                            v-if="sidePanelNode.dialog === 'site' && sidePanelNode.id != null"
                            :href="`/mapa-red/cajas/etiquetas?site=${sidePanelNode.id}`"
                            target="_blank"
                            rel="noopener"
                            data-spa-skip
                            class="q-btn q-btn-item non-selectable no-outline q-btn--outline q-btn--rectangle q-btn--actionable q-focusable q-hoverable q-btn--dense mr-fn-qr"
                            title="Etiquetas QR de las cajas"
                            style="padding: 2px 8px; text-decoration: none; font-size: 12px"
                        >
                            <span class="q-btn__content"
                                ><q-icon name="qr_code_2" size="16px" class="q-mr-xs" />Etiquetas QR de las cajas</span
                            >
                        </a>
                        <q-btn
                            v-if="clienteIdRuta != null"
                            dense
                            no-caps
                            size="sm"
                            color="primary"
                            icon="mdi-lightbulb-on-outline"
                            label="Ver ruta de luz"
                            @click="verRutaLuzCliente"
                        />
                    </div>

                    <div
                        v-if="['service_box', 'junction_box'].includes(sidePanelNode.dialog) && sidePanelNode.id != null"
                        class="element-side-panel__section"
                    >
                        <FichaCajaPanel :key="sidePanelNode.id" :caja-id="Number(sidePanelNode.id)" />
                    </div>

                    <div
                        v-if="mostrarUnionHilos"
                        class="element-side-panel__section"
                    >
                        <div class="element-side-panel__label">
                            Unión de hilos
                        </div>
                        <EmpalmesPanel
                            :key="sidePanelNode.id"
                            :elemento-contenedor-type="MAPA_RED_LAYER_MODEL"
                            :elemento-contenedor-id="sidePanelNode.id"
                        />
                    </div>

                    <div
                        v-if="sidePanelNode.dialog === 'service_box'"
                        class="element-side-panel__section"
                    >
                        <div class="element-side-panel__label">
                            Enlaces de servicio (presupuesto óptico)
                        </div>
                        <div v-if="loadingEnlaces" class="text-caption text-grey">
                            Cargando…
                        </div>
                        <div
                            v-else-if="enlacesServicio && enlacesServicio.length === 0"
                            class="text-caption text-grey"
                        >
                            Sin enlaces de servicio registrados en esta caja de servicio.
                        </div>
                        <div v-else-if="enlacesServicio">
                            <div
                                v-for="enlace in enlacesServicio"
                                :key="enlace.id"
                                class="element-side-panel__enlace"
                            >
                                <div
                                    class="element-side-panel__enlace-row"
                                    @click="toggleEnlace(enlace.id)"
                                >
                                    <span>{{ enlace.cliente_nombre }}</span>
                                    <div class="element-side-panel__enlace-actions">
                                        <q-btn
                                            v-if="enlace.puerto_nap_id"
                                            flat
                                            dense
                                            round
                                            size="sm"
                                            icon="settings_input_antenna"
                                            color="primary"
                                            title="Ir a su OLT / puerto PON"
                                            aria-label="Ir a su OLT / puerto PON"
                                            @click.stop="irAPuertoPon(enlace.id)"
                                        />
                                        <q-btn
                                            flat
                                            dense
                                            round
                                            size="sm"
                                            icon="route"
                                            color="primary"
                                            title="Ver su recorrido (trazar ruta a OLT)"
                                            aria-label="Ver su recorrido"
                                            @click.stop="
                                                $emit('trazar-ruta', enlace.id)
                                            "
                                        />
                                        <q-icon
                                            :name="
                                                enlaceAbierto === enlace.id
                                                    ? 'expand_less'
                                                    : 'expand_more'
                                            "
                                        />
                                    </div>
                                </div>
                                <template v-if="enlaceAbierto === enlace.id">
                                    <OpticalBudgetPanel :enlace-id="enlace.id" />

                                    <div class="element-side-panel__enlace-fotos">
                                        <div class="element-side-panel__label">
                                            Fotos
                                        </div>
                                        <FotosPanel
                                            :key="enlace.id"
                                            tipo="enlace"
                                            :id="enlace.id"
                                            :can-subir="canSubirFotos"
                                            :can-eliminar="canEliminarFotos"
                                        />
                                    </div>
                                </template>
                            </div>
                        </div>
                        <div v-else class="text-caption text-grey">
                            Sin datos disponibles
                        </div>
                    </div>

                    <div
                        v-if="sidePanelNode.dialog === 'service_box'"
                        class="element-side-panel__section"
                    >
                        <div class="element-side-panel__salud-header">
                            <div class="element-side-panel__label">
                                Salud de la red (D17)
                            </div>
                            <q-btn
                                icon="mdi-refresh"
                                flat
                                round
                                dense
                                size="sm"
                                :loading="loadingSalud"
                                @click="refrescarSalud"
                            />
                        </div>
                        <div v-if="loadingSalud" class="text-caption text-grey">
                            Cargando…
                        </div>
                        <div v-else-if="salud">
                            <q-badge :color="semaforoInfo.color">
                                {{ semaforoInfo.texto }}
                            </q-badge>
                            <div class="text-caption text-grey q-mt-xs">
                                Potencia promedio:
                                {{
                                    salud.potencia_promedio_dbm ?? "N/A"
                                }}
                                <span v-if="salud.potencia_promedio_dbm != null">
                                    dBm
                                </span>
                            </div>
                            <div class="text-caption text-grey">
                                {{ salud.onus_activas }} activas ·
                                {{ salud.onus_offline }} offline ·
                                {{ salud.onus_senal_baja }} señal baja ·
                                {{ salud.onus_sin_lectura }} sin lectura
                            </div>

                            <!-- MR-21 (sesión 2026-10-09) — potencia de instalación (referencia)
                                 vs. potencia mínima actual, con alerta si cayó demasiado. -->
                            <q-banner
                                v-if="salud.caida_detectada"
                                dense
                                class="bg-orange-2 text-orange-10 q-mt-sm"
                            >
                                <template v-slot:avatar>
                                    <q-icon name="mdi-alert" color="orange-9" />
                                </template>
                                Caída de potencia detectada respecto a la instalación.
                            </q-banner>

                            <div class="row items-center q-gutter-xs q-mt-sm">
                                <div class="text-caption text-grey">
                                    Instalación:
                                    {{ salud.potencia_instalacion_dbm ?? "sin capturar" }}
                                    <span v-if="salud.potencia_instalacion_dbm != null">dBm</span>
                                </div>
                                <div
                                    v-if="salud.potencia_minima_dbm != null"
                                    class="text-caption"
                                    :class="salud.caida_detectada ? 'text-orange-9' : 'text-grey'"
                                >
                                    · Mínima actual: {{ salud.potencia_minima_dbm }} dBm
                                </div>
                            </div>

                            <div class="row items-center q-gutter-xs q-mt-xs">
                                <q-input
                                    v-model.number="potenciaInstalacionEdit"
                                    type="number"
                                    step="0.01"
                                    dense
                                    outlined
                                    label="Corregir potencia de instalación (dBm)"
                                    style="max-width: 220px"
                                />
                                <q-btn
                                    flat
                                    dense
                                    no-caps
                                    icon="mdi-content-save"
                                    label="Guardar"
                                    :loading="guardandoPotenciaInstalacion"
                                    @click="guardarPotenciaInstalacion"
                                />
                            </div>

                            <div
                                v-if="salud.onus && salud.onus.length"
                                class="element-side-panel__salud-table"
                            >
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Cliente</th>
                                            <th>Serie ONT</th>
                                            <th>Estado</th>
                                            <th>Señal</th>
                                            <th>Puerto</th>
                                            <th title="Potencia que llega al cliente (bajada)">Llega al cliente dBm</th>
                                            <th title="Potencia que recibe la OLT del cliente (subida)">Recibe la OLT dBm</th>
                                            <th>OLT</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="(onu, index) in salud.onus"
                                            :key="`${onu.ont_serie}-${index}`"
                                        >
                                            <td>{{ onu.cliente_nombre }}</td>
                                            <td>{{ onu.ont_serie }}</td>
                                            <td>{{ onu.estado }}</td>
                                            <td>{{ onu.senal }}</td>
                                            <td>{{ onu.puerto_nap ?? "—" }}</td>
                                            <td>{{ onu.rx_dbm ?? "—" }}</td>
                                            <td>{{ onu.tx_dbm ?? "—" }}</td>
                                            <td>{{ onu.olt_nombre ?? "—" }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div v-else class="text-caption text-grey q-mt-xs">
                                Sin ONUs asociadas a esta caja de servicio.
                            </div>
                        </div>
                        <div v-else class="text-caption text-grey">
                            Sin datos disponibles
                        </div>
                    </div>

                    <q-expansion-item
                        dense
                        class="element-side-panel__fotos mr-fn-fotos"
                        icon="photo_camera"
                        :label="`Fotos${conteoFotos != null ? ' (' + conteoFotos + ')' : ''}`"
                        default-opened
                    >
                        <FotosPanel
                            v-if="!fichaTapada"
                            :key="sidePanelNode.id"
                            tipo="layer"
                            :id="sidePanelNode.id"
                            :can-subir="canSubirFotos"
                            :can-eliminar="canEliminarFotos"
                            @contar="(n) => (conteoFotos = n)"
                        />
                    </q-expansion-item>
                </template>

                <div
                    v-if="sidePanelNode.coords && canVerHistorial"
                    class="element-side-panel__section"
                >
                    <div class="element-side-panel__label">Historial de cambios</div>
                    <HistorialPanel v-if="!fichaTapada" :key="sidePanelNode.id" :id="sidePanelNode.id" />
                </div>
                <div
                    v-else-if="!sidePanelNode.coords"
                    class="element-side-panel__section text-caption text-grey"
                >
                    Puertos, empalmes, clientes colgados, fotos e
                    historial de cambios aplican solo a elementos
                    ubicados en el mapa.
                </div>
            </div>

            <div class="element-side-panel__actions">
                <q-btn
                    v-if="canEdit"
                    flat
                    round
                    dense
                    class="mr-fn-editar"
                    icon="edit"
                    title="Editar"
                    aria-label="Editar"
                    @click="$emit('edit', sidePanelNode)"
                />
                <q-btn
                    v-if="sidePanelNode.coords"
                    flat
                    round
                    dense
                    class="mr-fn-mostrar"
                    icon="map"
                    title="Mostrar en el mapa"
                    aria-label="Mostrar en el mapa"
                    @click="$emit('show-on-map', sidePanelNode)"
                />
                <q-btn
                    v-if="canDelete"
                    flat
                    round
                    dense
                    class="mr-fn-eliminar"
                    icon="delete"
                    title="Eliminar"
                    aria-label="Eliminar"
                    @click="$emit('delete', sidePanelNode)"
                />
            </div>
        </div>
    </transition>

    <q-dialog v-model="impactoDialogAbierto">
        <ImpactoPanel
            v-if="impactoDialogAbierto && sidePanelNode"
            tipo="nap"
            :id="sidePanelNode.id"
        />
    </q-dialog>
</template>

<script setup>
import { computed, ref, watch, onMounted, onBeforeUnmount } from "vue";
import { anchoPorArrastre } from "../../../../../composables/fichaPanelEstado";
import { fichaTapada,
    sidePanelNode,
    sidePanelOpen,
    sidePanelHistorial,
    volverElementSidePanel,
    closeElementSidePanel,
    sidePanelAncho,
    sidePanelColapsado,
    sidePanelFijada,
    fijarFichaEmpujando,
    fijarAnchoFicha,
    fijarColapsadoFicha,
    cargarPreferenciasFicha,
} from "../../../../../composables/useElementSidePanel";
import { darkMode } from "../../../../../hook/appConfig";
import { getLayerResumen } from "../../helper/layers-request";
import { textoEstadoObra } from "../../helper/estado-obra";
import { getEnlacesPorNap, getTrazoEnlace } from "../../helper/enlaces-request";
import { getSalud, actualizarPotenciaInstalacion } from "../../helper/naps-request";
import { message } from "../../../../../helpers/toastMsg";
import { enlaceNodo } from "../../helper/enlaceNodo";
import { copiarEnlaceNodo } from "../../helper/copiarEnlaceNodo";
import OpticalBudgetPanel from "./OpticalBudgetPanel.vue";
import EmpalmesPanel from "./EmpalmesPanel.vue";
import ImpactoPanel from "./ImpactoPanel.vue";
import FotosPanel from "./FotosPanel.vue";
import HistorialPanel from "./HistorialPanel.vue";
import FichaCajaPanel from "./FichaCajaPanel.vue";
import OrdenesElemento from "./OrdenesElemento.vue";

defineOptions({
    name: "ElementSidePanel",
});

const props = defineProps({
    permissons: Object,
});

// Mismo modelo polimórfico que ya usa `aplicarOcupacionNaps()` en LeafletMapRed.vue
// (puertable_type = MapaRedLayer, puertable_id = id del nodo NAP en el mapa).
const MAPA_RED_LAYER_MODEL = "App\\Modules\\Addons\\MapaRed\\Models\\MapaRedLayer";

// MR-12 Fase B (item #9990408) — panel de unión de hilos, solo para los 3 marcadores que
// representan Rack/Mufa/NAP en el mapa (los 3 son MapaRedLayer: cupboard/junction_box/service_box
// — decisión ya tomada, ver comentarios_claude del item).
const DIALOGS_CON_UNION_HILOS = ["cupboard", "junction_box", "service_box"];
const mostrarUnionHilos = computed(
    () =>
        !!sidePanelNode.value?.coords &&
        DIALOGS_CON_UNION_HILOS.includes(sidePanelNode.value?.dialog)
);

// Puertos/empalmes/clientes colgados (MR-23 fase 3, item #9990428): se
// consultan bajo demanda al seleccionar un elemento con coordenadas (los
// nodos de organización de árbol —carpetas/proyectos— no tienen puertos).
const resumen = ref(null);
const loadingResumen = ref(false);

const textoFusionesPorEstado = computed(() =>
    Object.entries(resumen.value?.fusiones_por_estado ?? {})
        .map(([estado, total]) => `${total} ${textoEstadoObra(estado).toLowerCase()}`)
        .join(", ")
);

// Enlaces de servicio + presupuesto óptico (MR-18/#954, UI seguimiento #9990440):
// solo aplica a nodos NAP (dialog === 'service_box'), que son los que agrupan
// enlaces de servicio vía `MapaRedEnlaceServicio::porNap()`.
const enlacesServicio = ref(null);
const loadingEnlaces = ref(false);
const enlaceAbierto = ref(null);

const toggleEnlace = (enlaceId) => {
    enlaceAbierto.value = enlaceAbierto.value === enlaceId ? null : enlaceId;
};

// Salud de la NAP (D17, MR-21/#957, UI seguimiento #9990490): semáforo +
// tabla de ONUs. Cálculo on-load + botón de refrescar manual (decisión de
// Irving, sin polling). Mismo alcance que enlacesServicio (solo NAPs).
const salud = ref(null);
const loadingSalud = ref(false);

// Trazo inverso de impacto (MR-17 Fase 3b, item #9990594): quién depende de este elemento
// (clientes/MRR afectados). Aplica a CUALQUIER Layer con coords (NAP, mufa, rack, OLT, ODF…),
// no solo a NAPs — `RedGraphService::fanOutDesde('nap', id)` resuelve genérico por id de
// MapaRedLayer sin importar su `dialog`. Panel self-contained (q-dialog local, sin bubbling
// por ProjectsComponent/LeafletMapRed): mismo alcance de datos que trazar-ruta, pero acá no
// hace falta dibujar nada en el mapa, solo mostrar el panel.
const impactoDialogAbierto = ref(false);
const abrirImpacto = () => {
    impactoDialogAbierto.value = true;
};

const cargarSalud = async (id) => {
    loadingSalud.value = true;
    salud.value = await getSalud(MAPA_RED_LAYER_MODEL, id);
    loadingSalud.value = false;
};

const refrescarSalud = () => {
    const id = sidePanelNode.value?.id;
    if (id) cargarSalud(id);
};

// MR-21 (sesión 2026-10-09) — corrección manual de la potencia de instalación, sincronizada
// con lo que devuelve el dashboard de salud cada vez que se (re)carga.
const potenciaInstalacionEdit = ref(null);
const guardandoPotenciaInstalacion = ref(false);

watch(salud, (nuevo) => {
    potenciaInstalacionEdit.value = nuevo?.potencia_instalacion_dbm ?? null;
});

const guardarPotenciaInstalacion = async () => {
    const id = sidePanelNode.value?.id;
    if (!id) return;

    guardandoPotenciaInstalacion.value = true;
    const resultado = await actualizarPotenciaInstalacion(id, potenciaInstalacionEdit.value);
    guardandoPotenciaInstalacion.value = false;

    if (!resultado.ok) {
        message(resultado.message, "error");
        return;
    }

    message("Potencia de instalación guardada.");
    if (salud.value) {
        salud.value = {
            ...salud.value,
            potencia_instalacion_dbm: resultado.data.potencia_instalacion_dbm,
        };
    }
};

watch(
    () => (sidePanelOpen.value && !fichaTapada.value ? sidePanelNode.value?.id : null),
    async (id) => {
        resumen.value = null;
        enlacesServicio.value = null;
        enlaceAbierto.value = null;
        salud.value = null;
        impactoDialogAbierto.value = false;
        if (!id || !sidePanelNode.value?.coords) return;

        loadingResumen.value = true;
        resumen.value = await getLayerResumen(id);
        loadingResumen.value = false;

        if (sidePanelNode.value?.dialog === "service_box") {
            loadingEnlaces.value = true;
            const respuesta = await getEnlacesPorNap(MAPA_RED_LAYER_MODEL, id);
            enlacesServicio.value = respuesta?.enlaces ?? null;
            loadingEnlaces.value = false;

            cargarSalud(id);
        }
    },
    { immediate: true }
);

const SEMAFORO_LABELS = {
    verde: { texto: "Estable", color: "positive" },
    amarillo: { texto: "Aviso", color: "warning" },
    rojo: { texto: "Crítico", color: "negative" },
    gris: { texto: "Sin datos", color: "grey" },
};

const semaforoInfo = computed(
    () => SEMAFORO_LABELS[salud.value?.semaforo] ?? SEMAFORO_LABELS.gris
);

defineEmits(["edit", "delete", "show-on-map", "trazar-ruta"]);

const DIALOG_LABELS = {
    folder: "Carpeta",
    project: "Proyecto",
    client: "Cliente",
    service_box: "Caja de servicio",
    junction_box: "Caja de empalme",
    site: "Sitio",
    rack: "Rack",
    cupboard: "Gabinete",
    olt: "OLT",
    switch: "Switch",
    splitter: "Splitter",
    router: "Router",
    organizer: "Organizador",
    route: "Ruta",
    zone: "Zona",
    pole: "Poste",
    building: "Edificio",
    note: "Nota",
    pack: "Paquete",
    source: "Fuente",
    region: "Región",
};

const typeLabel = computed(() => {
    const dialog = sidePanelNode.value?.dialog;
    return DIALOG_LABELS[dialog] ?? dialog ?? "Elemento";
});

const classificationLabel = computed(() => {
    const classification = sidePanelNode.value?.classification;
    if (classification === "project") return "Proyecto";
    if (classification === "network") return "Red";
    if (classification === "client") return "Cliente";
    return classification ?? "Sin clasificar";
});

// #1653: ruta de luz del cliente (el mapa pinta la rama y avisa el motivo si no tiene liga).
const clienteIdRuta = computed(() => {
    const n = sidePanelNode.value;
    if (!n || n.classification !== "client") return null;
    // #3296: los puertos del mapa guardan la ficha (properties.id); properties.client_id es de otra tabla.
    return n.properties?.id ?? null;
});
const verRutaLuzCliente = () =>
    window.dispatchEvent(new CustomEvent("mapared:ruta-luz", { detail: { tipo: "cliente", id: clienteIdRuta.value } }));

// M5 Fase 1b (#1558) · #2147: mismo enlace y copia que el menú de clic derecho.
const hayEnlace = computed(() => !!enlaceNodo(location.origin, sidePanelNode.value));

// M5 Fase 3a (#1576): salto de un clic al puerto PON (y su OLT) del enlace, con el trazo ya existente
// y el evento que abre la ficha del puerto PON en el mapa (#1551). Sin dato: aviso, sin cambios.
const irAPuertoPon = async (enlaceId) => {
    const trazo = await getTrazoEnlace(enlaceId);
    const pon = (trazo?.elementos ?? []).find((el) => el.tipo === "puerto_pon" && el.id);
    if (!pon) {
        message("Este enlace no tiene puerto PON identificado.", "warning");
        return;
    }
    window.dispatchEvent(
        new CustomEvent("mapared:ficha-puerto-pon", { detail: { puertoId: pon.id } })
    );
};

const copiarEnlace = () => copiarEnlaceNodo(sidePanelNode.value);
const copiarCoordenadas = () => {
    const c = sidePanelNode.value?.coords;
    if (c) copiarTexto(`${c.lat}, ${c.lng}`, "Coordenadas copiadas.", "No se pudieron copiar las coordenadas.");
};

const copiarTexto = async (url, ok_msg, error_msg) => {
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
    } catch (e) {
        try {
            const ta = document.createElement("textarea");
            ta.value = url;
            ta.style.position = "fixed";
            ta.style.opacity = "0";
            document.body.appendChild(ta);
            ta.select();
            const ok = document.execCommand("copy");
            document.body.removeChild(ta);
            if (!ok) throw new Error("copy");
        } catch (e2) {
            message(error_msg, "error");
            return;
        }
    }
    message(ok_msg);
};

const canEdit = computed(() => {
    if (!sidePanelNode.value) return false;
    // Se llama sobre su objeto: desprendido, Permission.canView pierde `this` y el panel se cae al pintarse.
    const perms = props.permissons?.data;
    const check = typeof perms?.canView === "function" ? (permiso) => perms.canView(permiso) : null;
    return typeof check === "function"
        ? check(`maps_${sidePanelNode.value.dialog}_edit`)
        : true;
});

const canDelete = computed(() => {
    if (!sidePanelNode.value) return false;
    // Se llama sobre su objeto: desprendido, Permission.canView pierde `this` y el panel se cae al pintarse.
    const perms = props.permissons?.data;
    const check = typeof perms?.canView === "function" ? (permiso) => perms.canView(permiso) : null;
    return typeof check === "function"
        ? check(`maps_${sidePanelNode.value.dialog}_remove`)
        : true;
});

// MR-23 fase 4c (item #9990544): a diferencia de canEdit/canDelete (permiso por tipo de
// dialog), fotos usa 3 permisos fijos del módulo (mapa_red_fotos_ver/subir/eliminar,
// item #9990455) — mismos para cualquier nodo.
const canSubirFotos = computed(() => {
    // Se llama sobre su objeto: desprendido, Permission.canView pierde `this` y el panel se cae al pintarse.
    const perms = props.permissons?.data;
    const check = typeof perms?.canView === "function" ? (permiso) => perms.canView(permiso) : null;
    return typeof check === "function" ? check("mapa_red_fotos_subir") : true;
});

const canEliminarFotos = computed(() => {
    // Se llama sobre su objeto: desprendido, Permission.canView pierde `this` y el panel se cae al pintarse.
    const perms = props.permissons?.data;
    const check = typeof perms?.canView === "function" ? (permiso) => perms.canView(permiso) : null;
    return typeof check === "function" ? check("mapa_red_fotos_eliminar") : true;
});

// MR-23 fase 4d-C (item #9990561) — igual patrón que fotos: permiso fijo del módulo,
// mismo para cualquier nodo.
const canVerHistorial = computed(() => {
    // Se llama sobre su objeto: desprendido, Permission.canView pierde `this` y el panel se cae al pintarse.
    const perms = props.permissons?.data;
    const check = typeof perms?.canView === "function" ? (permiso) => perms.canView(permiso) : null;
    return typeof check === "function" ? check("mapa_red_historial_ver") : true;
});

const close = () => closeElementSidePanel();

// Fotos (#1995): contador en la sección plegable; lo informa FotosPanel.
const conteoFotos = ref(null);
watch(() => sidePanelNode.value?.id, () => (conteoFotos.value = null));

const porcentajeOcupacion = computed(() => {
    const p = resumen.value?.puertos;
    return p && p.total > 0 ? Math.min(100, Math.round((p.ocupados / p.total) * 100)) : 0;
});

// Arrastre del borde izquierdo (#1995): cambia el ancho y, al soltar, lo guarda por usuario.
let arrastre = null;
const alMover = (e) => {
    if (!arrastre) return;
    fijarAnchoFicha(anchoPorArrastre(arrastre.ancho, arrastre.x, e.clientX, window.innerWidth));
};
const alSoltar = () => {
    if (!arrastre) return;
    arrastre = null;
    document.body.style.userSelect = "";
    window.removeEventListener("pointermove", alMover);
    window.removeEventListener("pointerup", alSoltar);
    fijarAnchoFicha(sidePanelAncho.value, true);
};
const iniciarArrastre = (e) => {
    arrastre = { x: e.clientX, ancho: sidePanelAncho.value };
    document.body.style.userSelect = "none";
    window.addEventListener("pointermove", alMover);
    window.addEventListener("pointerup", alSoltar);
};
onMounted(cargarPreferenciasFicha);
onBeforeUnmount(alSoltar);
</script>

<style scoped>
.element-side-panel {
    position: fixed;
    top: 70px;
    right: 0;
    height: calc(100vh - 70px);
    width: 340px;
    max-width: 90vw;
    background: #fff;
    box-shadow: -2px 0 10px rgba(0, 0, 0, 0.2);
    z-index: 2000;
    display: flex;
    flex-direction: column;
    /* #2026: la esquina inferior derecha es de los botones flotantes (JARVIS 56 px a 24 px
       del borde + teléfono y ayuda); sin este relleno tapaban la fila de acciones. */
    box-sizing: border-box;
    padding-bottom: 92px;
}

.element-side-panel--dark {
    background: #1d1d1d;
    color: #fff;
}

/* #1811: en modo oscuro el panel arrancaba en top:0 y la esquina del usuario de la
   barra superior (70px) se encimaba con su encabezado/«Identificación». Se baja bajo
   la barra; el modo claro no cambia. */

.element-side-panel__header {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 6px 6px 6px 12px;
    border-bottom: 1px solid rgba(128, 128, 128, 0.25);
}
.element-side-panel__titulos {
    flex: 1;
    min-width: 0;
    line-height: 1.2;
}
.element-side-panel__sub {
    font-size: 11px;
    color: #757575;
}
.element-side-panel__etiqueta {
    display: inline-block;
    padding: 0 6px;
    margin-right: 4px;
    border-radius: 8px;
    background: rgba(128, 128, 128, 0.2);
    font-weight: 600;
}
.element-side-panel--dark .element-side-panel__sub {
    color: #bdbdbd;
}
.element-side-panel__resize {
    position: absolute;
    left: -3px;
    top: 0;
    bottom: 0;
    width: 7px;
    cursor: col-resize;
    z-index: 1;
    touch-action: none;
}
.element-side-panel__resize:hover {
    background: rgba(25, 118, 210, 0.35);
}
.element-side-panel__pestana {
    position: fixed;
    top: 50%;
    right: 0;
    width: 28px;
    height: 72px;
    margin-top: -36px;
    border: 0;
    border-radius: 8px 0 0 8px;
    background: #fff;
    color: #1976d2;
    box-shadow: -2px 0 8px rgba(0, 0, 0, 0.25);
    z-index: 2000;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}
.element-side-panel__pestana.element-side-panel--dark {
    background: #1d1d1d;
    color: #64b5f6;
}
.element-side-panel__coords {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    margin-bottom: 8px;
}
.element-side-panel__tarjetas {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
    margin-bottom: 8px;
}
.element-side-panel__tarjeta {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 1px;
    padding: 6px 8px;
    border-radius: 6px;
    border: 1px solid rgba(128, 128, 128, 0.3);
    border-left: 3px solid var(--mr-fn-color);
    font-size: 13px;
    min-width: 0;
}
.element-side-panel__tarjeta .q-icon {
    color: var(--mr-fn-color);
}
.element-side-panel__tarjeta small {
    font-size: 10px;
    color: #757575;
}
.element-side-panel--dark .element-side-panel__tarjeta small {
    color: #bdbdbd;
}
.element-side-panel__tarjeta-nombre {
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.element-side-panel__barra {
    display: block;
    width: 100%;
    height: 4px;
    border-radius: 2px;
    background: rgba(128, 128, 128, 0.25);
}
.element-side-panel__barra > span {
    display: block;
    height: 100%;
    border-radius: 2px;
    background: var(--mr-fn-color);
}
.element-side-panel__fila-botones {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 8px;
}
.element-side-panel__fotos {
    border: 1px solid rgba(128, 128, 128, 0.25);
    border-radius: 6px;
    margin-bottom: 8px;
}
.element-side-panel__fotos :deep(.q-item__section--avatar .q-icon) {
    color: var(--mr-fn-fotos);
}
.mr-fn-puertos { --mr-fn-color: var(--mr-fn-puertos); }
.mr-fn-empalmes { --mr-fn-color: var(--mr-fn-empalmes); }
.mr-fn-clientes { --mr-fn-color: var(--mr-fn-clientes); }
.mr-fn-impacto { color: var(--mr-fn-impacto); }
.mr-fn-qr { color: var(--mr-fn-qr); }
.mr-fn-enlace { color: var(--mr-fn-enlace); }
.mr-fn-editar { color: var(--mr-fn-editar); }
.mr-fn-mostrar { color: var(--mr-fn-mostrar); }
.mr-fn-eliminar { color: var(--mr-fn-eliminar); }
/* #2147/#2160: en oscuro una regla global pinta de blanco el contenido del botón; el ícono conserva su color. */
.mr-fn-enlace :deep(.q-icon) { color: var(--mr-fn-enlace) !important; }
.mr-fn-editar :deep(.q-icon) { color: var(--mr-fn-editar) !important; }
.mr-fn-mostrar :deep(.q-icon) { color: var(--mr-fn-mostrar) !important; }
.mr-fn-eliminar :deep(.q-icon) { color: var(--mr-fn-eliminar) !important; }

.element-side-panel__title {
    flex: 1;
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.element-side-panel__body {
    flex: 1;
    overflow-y: auto;
    padding: 8px 12px;
}

.element-side-panel__section {
    margin-bottom: 10px;
}

.element-side-panel__label {
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #9e9e9e;
    margin-bottom: 4px;
}

.element-side-panel__salud-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.element-side-panel__salud-table {
    max-width: 100%;
    margin-top: 8px;
}

.element-side-panel__salud-table table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    font-size: 11px;
}

.element-side-panel__salud-table th,
.element-side-panel__salud-table td {
    padding: 4px 6px;
    text-align: left;
    white-space: normal;
    overflow-wrap: anywhere;
    border-bottom: 1px solid rgba(128, 128, 128, 0.2);
}

.element-side-panel__enlace {
    border: 1px solid rgba(128, 128, 128, 0.25);
    border-radius: 4px;
    margin-bottom: 6px;
    padding: 0 8px;
}

.element-side-panel__enlace-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 6px 0;
    cursor: pointer;
    font-size: 13px;
}

.element-side-panel__enlace-actions {
    display: flex;
    align-items: center;
    gap: 2px;
}

.element-side-panel__enlace-fotos {
    padding: 4px 0 10px;
}

.element-side-panel__actions {
    display: flex;
    justify-content: space-around;
    gap: 4px;
    padding: 6px 8px;
    flex: none;
    border-top: 1px solid rgba(128, 128, 128, 0.25);
}

.element-side-panel-fade-enter-active,
.element-side-panel-fade-leave-active {
    transition: transform 0.18s ease;
}

.element-side-panel-fade-enter-from,
.element-side-panel-fade-leave-to {
    transform: translateX(100%);
}
</style>
