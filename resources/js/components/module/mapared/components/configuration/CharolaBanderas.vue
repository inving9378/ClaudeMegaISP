<template>
    <div ref="raiz" class="mr-ban" :class="{ 'mr-ban--potencia': potenciaHilos }" :style="altoCaja ? { minHeight: `${altoCaja}px` } : null">
        <div class="mr-ban__barra">
            <template v-if="hasEdit">
                <span class="mr-ban__sub">Fusionar:</span>
                <q-btn-toggle v-model="modo" class="mr-ban__modos" :options="MODOS" dense no-caps unelevated toggle-color="primary" padding="2px 10px" />
                <span class="mr-ban__sub">{{ AYUDA_MODO[modo] }}</span>
            </template>
            <span v-else class="mr-ban__sub">Clic en un cable para ver sus buffers y en un buffer para ver sus hilos.</span>
            <span class="mr-ban__leyenda">
                <i class="mr-ban__muestra"></i>hilo fusionado
                <span class="mr-ban__medias" aria-hidden="true">◐</span>buffer a medias
                <template v-for="c in leyenda" :key="c.calidad"><i class="mr-ban__rombo" :class="`mr-ban__rombo--${c.calidad}`"></i>{{ c.texto }}</template>
            </span>
            <template v-if="hasEdit">
                <menu-route class="mr-ban__agregar" :layer="layer" :current-input="nueva" :inputs="inputs" :selected-routes="routes" label="Agregar cable" elegir-lado dense @update="(d) => emit('update', d)" />
                <q-btn flat dense no-caps color="primary" icon="account_tree" label="Conectar varios hilos" class="mr-ban__varios" :disable="routes.length < 2" @click="variosAbierto = true"><q-tooltip>Buffer completo o rango de hilos (con desfase) entre dos cables</q-tooltip></q-btn>
                <q-btn flat dense no-caps color="primary" class="mr-ban__capacidad" :label="capacidadEntradas ? `Capacidad: ${capacidadEntradas}` : 'Capacidad'">
                    <q-tooltip>Capacidad de entradas de la caja (opcional, solo avisa)</q-tooltip>
                    <q-popup-edit :model-value="capacidadEntradas" buttons label-set="Guardar" label-cancel="Cancelar" v-slot="scope" @save="guardarCapacidad">
                        <q-input v-model.number="scope.value" type="number" min="1" max="999" label="Capacidad de entradas (vacío = sin aviso)" dense outlined autofocus />
                    </q-popup-edit>
                </q-btn>
            </template>
            <span v-if="excedida" class="mr-ban__aviso" role="status"><q-icon name="warning" /> {{ routes.length }} entradas en una caja de capacidad {{ capacidadEntradas }}</span>
            <q-btn flat dense no-caps color="primary" label="Cerrar todo" :disable="!abiertas.length" @click="emit('update:abiertas', [])" />
            <!-- #2456: en la fila de herramientas, no encima del dibujo (tapaba la esquina de la tarjeta de arriba a la derecha). -->
            <barra-zoom v-if="zoomActivo && (routes.length || splitters.length)" class="mr-barra-zoom--en-fila" :zoom="zl.zoom.value" :min="ZOOM_MIN" :max="ZOOM_MAX" @cambiar="zl.cambiar" @cien="zl.zoomEn(1)" @ajustar="zl.ajustar" />
        </div>

        <div v-if="!hayDibujo" class="mr-ban__vacio">Esta caja aún no tiene cables. Usa «Agregar cable».</div>

        <!-- #2231: el lienzo crece hasta lo dibujado (un splitter movido abajo y sus líneas no se recortan). -->
        <!-- #2456: marco del zoom (solo con la clave): recorta y recibe rueda, pinza y arrastre desde el fondo. -->
        <div
            v-else
            ref="vistaZoom"
            class="mr-zoom-vista"
            :class="{ 'mr-zoom-vista--activa': zoomActivo, 'mr-zoom-vista--moviendo': zl.moviendo.value }"
            @pointerdown="zoomActivo && zl.alPulsar($event)"
            @pointermove="zoomActivo && zl.alMoverDedo($event)"
            @pointerup="zoomActivo && zl.alSoltarDedo($event)"
            @pointercancel="zoomActivo && zl.alSoltarDedo($event)"
            @wheel="zoomActivo && zl.alRueda($event)"
        >
        <div ref="lienzo" class="mr-ban__columnas" :class="{ 'mr-ban__columnas--splitter': splitters.length }" :style="[altoLienzo ? { minHeight: `${altoLienzo}px` } : null, zoomActivo ? zl.estilo.value : null]">
            <lineas-banderas :lineas="trazos" :movidos="movidos" :has-edit="hasEdit" @alto="(v) => (altoLienzo = v)" @editar="(l) => acciones.editar(l)" @eliminar="(l) => acciones.eliminar(l)" />
            <div
                v-for="lado in LADOS"
                :key="lado"
                class="mr-ban__columna"
                :class="[`mr-ban__columna--${lado}`, { 'mr-ban__columna--destino': arrastrada !== null }]"
                :data-lado="lado"
                @dragover="(ev) => arrastrada !== null && ev.preventDefault()"
                @drop.prevent="soltarEntrada($event, lado)"
            >
                <!-- Cada entrada abre hacia el centro la bandera del cable (#2154): datos · buffer · hilos. -->
                <template v-for="f in filas[lado]" :key="f.clave">
                <!-- #3277: entrada sin cable, igual en todas las charolas. -->
                <div v-if="f.libre" class="mr-ban__libre" :class="`mr-ban__libre--${lado}`">
                    <menu-route v-if="hasEdit" class="mr-ban__libreCaja" :layer="layer" :current-input="f.libre" :inputs="inputs" :selected-routes="routes" elegir-lado sin-etiqueta :aria-label="`Entrada ${f.libre}: libre, conectar un cable`" @update="(d) => emit('update', d)">
                        <span class="mr-ban__entradaNum">Entrada {{ f.libre }}</span>
                        <span class="mr-ban__sub">libre, lista para usar</span>
                    </menu-route>
                    <div v-else class="mr-ban__libreCaja mr-ban__libreCaja--fija">
                        <span class="mr-ban__entradaNum">Entrada {{ f.libre }}</span>
                        <span class="mr-ban__sub">libre, lista para usar</span>
                    </div>
                </div>
                <div v-else v-for="e in [f.cable]" :key="e.route_id" class="mr-ban__entrada" :class="[`mr-ban__entrada--${lado}`, { 'mr-ban__entrada--resaltada': resaltadas.has(e.route_id) }]" :data-route="e.route_id">
                    <div class="mr-ban__cable" :class="[estados.has(e.route_id) && `mr-ban__cable--${estados.get(e.route_id).tipo}`, { 'mr-ban__cable--abierto': e.abierto }]" :style="estados.get(e.route_id)?.color ? { borderLeftColor: estados.get(e.route_id).color } : null" :data-ancla="e.route_id" data-suelta :data-route="e.route_id">
                        <span v-if="puedeJalar('cable', e)" class="mr-ban__punta mr-ban__punta--cable" title="Jalar: lleva el cable completo" @pointerdown.stop.prevent="jalar($event, { route_id: e.route_id, buffer: null, n: null }, GRIS)"></span>
                        <button type="button" class="mr-ban__tarjeta" :aria-expanded="e.abierto" :title="distancia(e.cable)" @click="emit('update:abiertas', alternarCable(abiertas, e.route_id))">
                            <span class="mr-ban__entradaNum">Entrada {{ e.input }}</span>
                            <span v-if="estados.has(e.route_id)" class="mr-ban__estado">{{ estados.get(e.route_id).subtitulo }}</span>
                            <span class="mr-ban__nombre" :title="e.nombre">{{ e.nombre }}</span>
                            <span class="mr-ban__sub">{{ e.total }} hilos</span>
                            <span class="mr-ban__dist" aria-label="Distancias del cable">
                                <span v-for="d in distancias(e.cable)" :key="d.etiqueta" class="mr-ban__distDato" :class="{ 'mr-ban__distDato--raqueta': d.raqueta }"><b>{{ d.valor }}</b><small>{{ d.etiqueta }}</small></span>
                                <small v-if="reservaDe(e.cable) > 0" class="mr-ban__distNota">Medida desde el sitio principal</small>
                            </span>
                            <!-- #2318: con la caja cerrada se ve qué queda sin fusionar y qué buffers van a medias. -->
                            <span v-if="pendientes.get(e.route_id)" class="mr-ban__pendientes">
                                <span class="mr-ban__libres">{{ pendientes.get(e.route_id).libres ? `${pendientes.get(e.route_id).libres} sin fusionar` : "Sin hilos libres" }}</span>
                                <span
                                    v-for="b in pendientes.get(e.route_id).buffers"
                                    :key="b.clave"
                                    class="mr-ban__chip"
                                    :class="{ 'mr-ban__chip--medias': b.medias }"
                                    :title="`Buffer ${b.nombre}: ${b.libres} de ${b.total} sin fusionar${b.medias ? ' (a medias)' : ' (sin usar)'}`"
                                ><span v-if="b.medias" class="mr-ban__medias" aria-label="A medias">◐</span>B{{ b.nombre }}: {{ b.libres }}</span>
                            </span>
                        </button>
                        <!-- #2836: lista de las raquetas de esta entrada (fuera del botón: no se anidan controles). -->
                        <div v-if="raquetasDe(e).length" class="mr-ban__raquetas">
                            <button type="button" class="mr-ban__raquetasLinea" :aria-expanded="!!raquetasAbiertas[e.route_id]" @click="raquetasAbiertas[e.route_id] = !raquetasAbiertas[e.route_id]">
                                {{ raquetasDe(e).length }} {{ raquetasDe(e).length === 1 ? "raqueta" : "raquetas" }} de {{ miles(reservaDe(e.cable)) }} m. Toca para ver cuáles
                            </button>
                            <template v-if="raquetasAbiertas[e.route_id]">
                                <label class="mr-ban__raquetasExtremo"><input type="checkbox" v-model="desdeOtroExtremo" /> Medir desde el otro extremo</label>
                                <button v-for="r in raquetasDe(e)" :key="r.id" type="button" class="mr-ban__raquetaFila" @click="centrarRaqueta(e, r)">
                                    <b>{{ miles(r.largo_m) }} m</b> a {{ miles(posicionVista(e, r)) }} m {{ desdeOtroExtremo ? "del otro extremo" : "del sitio principal" }}
                                </button>
                            </template>
                        </div>
                        <!-- #2455: abre la caja del otro lado del cable en lugar de esta, con el cable resaltado. -->
                        <ir-otro-extremo v-if="irOtroExtremo" :destinos="destinosDeEntrada(extremos, e.route_id)" @ir="(d, ancla) => irA(e, d, ancla)" />
                        <div v-if="hasEdit" class="mr-ban__acciones mr-ban__colocar">
                            <span class="mr-ban__asa" draggable="true" title="Arrastrar para cambiar de lugar o de lado" @dragstart="tomarEntrada($event, e.route_id)" @dragend="arrastrada = null"><q-icon name="drag_indicator" size="16px" /></span>
                            <q-btn flat round dense size="7px" color="primary" icon="arrow_upward" :aria-label="`Subir la entrada ${e.input}`" :disable="guardando || posicion(lado, e) === 0" @click="colocar(paso(cols, e.route_id, -1))"><q-tooltip>Subir</q-tooltip></q-btn>
                            <q-btn flat round dense size="7px" color="primary" icon="arrow_downward" :aria-label="`Bajar la entrada ${e.input}`" :disable="guardando || posicion(lado, e) === vista[lado].length - 1" @click="colocar(paso(cols, e.route_id, 1))"><q-tooltip>Bajar</q-tooltip></q-btn>
                            <q-btn flat round dense size="7px" color="primary" :icon="lado === 'izq' ? 'arrow_forward' : 'arrow_back'" :aria-label="`Mover la entrada ${e.input} al lado ${NOMBRE_LADO[OTRO_LADO[lado]]}`" :disable="guardando" @click="colocar(mover(cols, e.route_id, OTRO_LADO[lado]))"><q-tooltip>Mover al lado {{ NOMBRE_LADO[OTRO_LADO[lado]] }}</q-tooltip></q-btn>
                        </div>
                        <div class="mr-ban__acciones mr-ban__acciones--cable">
                            <menu-route v-if="hasEdit" :layer="layer" :current-input="e.input" :inputs="inputs" :selected-routes="routes" :object="e.edicion" @update="(d) => emit('update', d)" />
                            <cut-fiber v-if="hasEdit" :ports="e.cable.fibers" :layer="layer" :route="e.cable" size="7px" @update="(d) => emit('update', d)" />
                            <change-connections-state :ports="e.cable.fibers" size="7px" />
                            <q-btn v-if="hasEdit" round dense size="7px" color="negative" icon="delete" aria-label="Quitar el cable de la caja" @click="acciones.quitar({ route_id: e.route_id, titulo: e.nombre })"><q-tooltip>Quitar el cable de la caja</q-tooltip></q-btn>
                        </div>
                    </div>

                    <bandera-cable
                        v-if="e.buffers"
                        class="mr-ban__bandera"
                        data-suelta
                        :data-route="e.route_id"
                        modo="caja"
                        :titulo="`E${e.input} · ${e.nombre}`"
                        :resumen="datos(e)"
                        :buffers="filasBuffer(e)"
                        :buffer-sel="elegido(e)?.clave ?? null"
                        :hilos="filasHilo(e)"
                        @cerrar="emit('update:abiertas', alternarCable(abiertas, e.route_id))"
                        @elegir-buffer="(clave) => emit('update:abiertas', elegirBuffer(abiertas, e.route_id, clave))"
                        @punto="(p) => jalar(p.evento, { route_id: e.route_id, buffer: p.clave, n: p.n }, p.color)"
                    >
                        <!-- #3299/#3300: última potencia del hilo (abre su historial), «registrar» y captura del buffer; solo en la caja de empalme. -->
                        <template v-if="potenciaHilos && hasEdit && puedeRegistrar && elegido(e)" #fin-titulo-hilos>
                            <button type="button" class="mr-ban__registrar mr-ban__registrar--buffer" @pointerdown.stop @click.stop="registrarBuffer(e)">Registrar potencia del buffer</button>
                        </template>
                        <template v-if="potenciaHilos" #dato-hilo="{ hilo }">
                            <!-- #3337: medida en este extremo, o estimada desde el otro lado de la fusión. -->
                            <template v-if="lecturas">
                                <button v-if="extremoDe(e, hilo)?.propia" type="button" class="mr-ban__potencia" :title="tooltipPropia(extremoDe(e, hilo).propia, extremoDe(e, hilo).estimado)" @pointerdown.stop @click.stop="verHistorial(e, hilo)">{{ textoLectura(extremoDe(e, hilo).propia) }}</button>
                                <button v-else-if="!extremoDe(e, hilo)" type="button" class="mr-ban__potencia mr-ban__potencia--sin" title="Ver historial" @pointerdown.stop @click.stop="verHistorial(e, hilo)">{{ textoLectura() }}</button>
                                <button v-else-if="extremoDe(e, hilo).estimado.dbm === null" type="button" class="mr-ban__potencia mr-ban__potencia--sin mr-ban__potencia--falta" :title="SIN_ESTIMAR" @pointerdown.stop @click.stop="verHistorial(e, hilo)">{{ SIN_ESTIMAR }}</button>
                                <button v-else type="button" class="mr-ban__potencia mr-ban__potencia--estimada" :title="tooltipEstimado(extremoDe(e, hilo).estimado)" @pointerdown.stop @click.stop="verHistorial(e, hilo)">
                                    <span>≈ {{ formatoDbm(extremoDe(e, hilo).estimado.dbm) }}</span>
                                    <small>Estimado · no medido</small>
                                </button>
                            </template>
                        </template>
                        <template v-if="potenciaHilos && hasEdit && puedeRegistrar" #fin-hilo="{ hilo }">
                            <button type="button" class="mr-ban__registrar" @pointerdown.stop @click.stop="registrar(e, hilo)">registrar</button>
                        </template>
                        <template #accion-buffer="{ buffer }">
                            <span class="mr-ban__acciones" @click.stop>
                                <cut-fiber v-if="hasEdit" :ports="buffer.fibras" :layer="layer" :route="e.cable" size="6px" @update="(d) => emit('update', d)" />
                                <change-connections-state :ports="buffer.fibras" size="6px" />
                            </span>
                        </template>
                        <template #accion-hilo="{ hilo }">
                            <span class="mr-ban__acciones">
                                <cut-fiber v-if="hasEdit" :ports="[hilo.fibra]" :layer="layer" :route="e.cable" size="6px" @update="(d) => emit('update', d)" />
                                <change-connections-state :ports="[hilo.fibra]" size="6px" />
                            </span>
                        </template>
                    </bandera-cable>
                </div>
                </template>
            </div>
            <!-- #2174: los splitters de la charola, al centro, entre las entradas de ambos lados. -->
            <div v-if="splitters.length" class="mr-ban__splitters">
                <splitter-bandera
                    v-for="s in splitters"
                    :key="s.id"
                    :splitter="s"
                    :has-edit="hasEdit"
                    :umbrales="umbrales"
                    :lugar="movidos[s.id] ?? s"
                    :por-ligar="porLigar"
                    :franja="franjaDrops"
                    @ligar="(salida, cliente) => acciones.ligar(salida, cliente)"
                    @mover="(l) => (movidos = { ...movidos, [s.id]: l })"
                    @soltar="(l) => guardarLugar(s.id, l)"
                    @cancelar="olvidarLugar(s.id)"
                    @punto="(p) => jalar(p.evento, { puerto: p.puerto }, p.color)"
                    @editar="(f) => acciones.editar(f)"
                    @eliminar="(f) => acciones.eliminar(f)"
                    @editar-splitter="editarSplitter(s.id)"
                    @invertir="acciones.invertir(equipoDe(s.id))"
                    @eliminar-splitter="acciones.quitarSplitter(s)"
                >
                    <template #acciones>
                        <span class="mr-ban__acciones"><change-connections-state :ports="s.puertos" size="6px" /></span>
                    </template>
                    <!-- #2334: notas del puerto del splitter, con el mismo guardado que «Equipos y puertos». -->
                    <template #nota="{ puerto }">
                        <port-note-component v-if="hasEdit || puerto.port.note" :object="puerto.port" :has-edit="hasEdit" @save="(nota) => (puerto.port.note = nota)" />
                    </template>
                    <!-- #2320: la misma bandera de cliente de la caja de servicio, con sus mismos botones. -->
                    <template #cliente="{ salida, lado }">
                        <client-component :device="salida.cliente.device" :potencia="potenciaDe(salida.cliente.port)" :has-edit="hasEdit" :bandera="lado" @update="(d) => emit('update', d)" @desconectar="acciones.desligar(salida)" />
                    </template>
                </splitter-bandera>
            </div>
        </div>
        </div>

        <!-- #2423: franja de drops en la parte baja del lienzo (apagada por defecto). -->
        <franja-drops :has-edit="hasEdit" :layer-id="layer?.id ?? null" :libres="libresTotal" :tipicas="completa?.perdida_splitter_db" :por-ligar="porLigar" @plegado="ajustarAlAbrir" @update="(d) => emit('update', d)" @desconectar="(salida) => acciones.desligar(salida)" />
        <!-- #2333: el mismo formulario (y guardado) de «Equipos y puertos». -->
        <form-splitter-component ref="formSplitter" sin-boton :object="porEditar" @updated="(d) => emit('update', d)" />
        <dialogo-potencia-hilo v-if="potenciaHilos" :hilo="hiloPorMedir" :caja-id="layer?.id ?? null" :medidores="medidores" @cerrar="hiloPorMedir = null" @guardado="ponerLecturas" />
        <dialogo-potencia-buffer v-if="potenciaHilos" :buffer="bufferPorMedir" :caja-id="layer?.id ?? null" :medidores="medidores" @cerrar="bufferPorMedir = null" @guardado="ponerLecturas" />
        <dialogo-historial-potencia-hilo v-if="potenciaHilos" :hilo="hiloEnHistorial" :caja-id="layer?.id ?? null" @cerrar="hiloEnHistorial = null" />
        <!-- #2367: «Conectar varios hilos» (buffer completo o rango con desfase). -->
        <conectar-varios-hilos v-if="hasEdit" :show="variosAbierto" :layer="layer" @cerrar="variosAbierto = false" @update="(d) => emit('update', d)" @conectado="variosListo" />
        <acciones-fusion ref="acciones" :layer="layer" :modo="modo" destinos=".mr-ban [data-suelta]" @update="(d) => emit('update', d)" />
    </div>
</template>

<script setup>
// #2151 / #2169 (etapas 1 y 2 de #2150) — cables como tarjeta, banderas desplegables y fusión por arrastre. El cálculo
// vive en helper/banderasCaja.js; las líneas en LineasBanderas y las escrituras en AccionesFusion.
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import axios from "axios";
import CutFiber from "../others/CutFiber.vue";
import ChangeConnectionsState from "../others/ChangeConnectionsState.vue";
import AccionesFusion from "./AccionesFusion.vue";
import ConectarVariosHilos from "./ConectarVariosHilos.vue";
import LineasBanderas from "./LineasBanderas.vue";
import BanderaCable from "../BanderaCable.vue";
import DialogoPotenciaHilo from "./DialogoPotenciaHilo.vue";
import DialogoPotenciaBuffer from "./DialogoPotenciaBuffer.vue";
import DialogoHistorialPotenciaHilo from "./DialogoHistorialPotenciaHilo.vue";
import { SIN_ESTIMAR, formatoDbm, potenciaPorExtremo, textoLectura, tooltipEstimado, tooltipPropia } from "../../helper/potenciaHilo";
import MenuRoute from "../others/MenuRoute.vue";
import SplitterBandera from "./SplitterBandera.vue";
import FranjaDrops from "./FranjaDrops.vue";
import IrOtroExtremo from "../others/IrOtroExtremo.vue";
import BarraZoom from "../others/BarraZoom.vue";
import { ZOOM_MAX, ZOOM_MIN, useZoomLienzo } from "../../helper/useZoomLienzo";
import { destinosDeEntrada } from "../../helper/rutaCajas";
import FormSplitterComponent from "../devices/FormSplitterComponent.vue";
import ClientComponent from "../devices/ClientComponent.vue";
import PortNoteComponent from "../PortNoteComponent.vue";
import { clientesPorLigar, hilosASplitter, lineasSplitter, tarjetasSplitter } from "../../helper/splitterBanderas";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";
import { leerListasDelUsuario } from "../../helper/rutasEncendidasMapa";
import { UMBRALES_DB, alternarCable, banderas, claveCable, conLuz, elegirBuffer, estiloBuffersCerrados, lineas, pendientesDeCable } from "../../helper/banderasCaja";
import { AYUDA_MODO, MODOS, empalmesComoConexiones, resumenCables } from "../../helper/fusionesCaja";
import { capacidadEntradas, connections, devices, inputs, routes, isAvaiableConnection } from "../../../../../composables/useMapConnections";
import { coloresDeLinea, columnaConLibres, entradasLibres, estadoEntrada, fusionesDeCharola, usaEntradasFijas, usoPorEntrada } from "../../helper/entradasFijas";
import { OTRO_LADO, columnas, mover, paso, siguienteEntrada } from "../../helper/colocacionEntradas";
import { guardarColocacionEntradas, saveDisposicion } from "../../helper/layers-request";
import { message } from "../../../../../helpers/toastMsg";

defineOptions({ name: "CharolaBanderas" });

const props = defineProps({
    layer: Object,
    hasEdit: Boolean,
    // Lectura `completa` de la caja (empalmes del modelo #2011/#2013), o null.
    completa: { type: Object, default: null },
    // Claves desplegadas; las guarda la ventana de la caja mientras está abierta.
    abiertas: { type: Array, default: () => [] },
    // Charola que se ve: de ella salen los splitters.
    charolaId: { type: Number, default: null },
    // #2665 — potencias de la caja (`potencia.clientes`), la misma lista con la que el encabezado calcula el peor cliente.
    potencias: { type: Array, default: () => [] },
    // #3299 — potencia de llegada por hilo (solo la caja de empalme la pide).
    potenciaHilos: Boolean,
});
const emit = defineEmits(["update", "update:abiertas"]);

// #2423: clave mapared.franja_drops_enabled (la entrega LeafletMapRed con provide).
const franjaDrops = inject("franjaDropsEnabled", false);

const LADOS = ["izq", "der"];

const todas = computed(() => [...connections.value, ...empalmesComoConexiones(props.completa, routes.value)]);
const umbrales = computed(() => props.completa?.calidad_empalme_db ?? UMBRALES_DB);
// #2665 — la potencia de cada cliente sale de la lista del encabezado por port_id; respaldo: la que trae el puerto.
const potenciasPorPuerto = computed(() => new Map(props.potencias.map((c) => [c.port_id, c])));
const potenciaDe = (port) => potenciasPorPuerto.value.get(port?.id) ?? port?.potencia ?? null;
const splitters = computed(() => tarjetasSplitter(devices.value, routes.value, todas.value, props.charolaId, props.completa?.perdida_splitter_db));
const libresTotal = computed(() => splitters.value.reduce((n, s) => n + s.salidas.filter((p) => p.libre || !p.cliente).length, 0));
const porLigar = computed(() => clientesPorLigar(devices.value, connections.value, props.charolaId));
const aSplitter = computed(() => hilosASplitter(devices.value, routes.value, todas.value));
// #2176 — sentido de la luz (solo si la ruta llega a una OLT). Se pide al abrir y cuando cambian uniones o cortes.
const pasos = ref([]);
const firma = computed(() => {
    const cortes = routes.value.flatMap((r) => (r.fibers ?? []).filter((f) => f.current_cut).map((f) => f.id));
    return `${props.layer?.id}|${connections.value.map((c) => c.id).join()}|${cortes.join()}`;
});
// #2475 — con rutas encendidas, la luz de la caja se limita a ellas (un puerto encendido = un hilo, no todo el cable).
const rutasEncendidas = () => {
    try {
        const usuario = document.querySelector('meta[name="user-id"]')?.content;
        return [...new Set(leerListasDelUsuario(window.localStorage, usuario).flatMap((l) => l.ids))].slice(0, 12);
    } catch (e) {
        return [];
    }
};
let pedido = 0;
watch(
    firma,
    async () => {
        const mio = ++pedido;
        let nuevos = [];
        if (props.layer?.id && connections.value.length) {
            try {
                nuevos = (await axios.get(`/mapa-red/api/rutas-encendidas/caja/${props.layer.id}/pasos`, { params: { rutas: rutasEncendidas() } })).data?.pasos ?? [];
            } catch (e) {
                nuevos = []; // sin respuesta las líneas quedan fijas
            }
        }
        if (mio === pedido) pasos.value = nuevos;
    },
    { immediate: true }
);
// #3311 — entradas fijas solo en charolas nuevas; las que ya existían se ven como antes de #3277.
const fijas = computed(() => usaEntradasFijas(devices.value, props.charolaId));
// #3277 — las fusiones capturadas en otra charola no se dibujan en esta.
const deEstaCharola = computed(() => (fijas.value ? fusionesDeCharola(todas.value, props.completa, props.charolaId) : todas.value));
const trazos = computed(() =>
    estiloBuffersCerrados(
        conLuz(
            [
                ...lineas(routes.value, deEstaCharola.value, props.abiertas, umbrales.value).map((l) => (fijas.value ? { ...l, colores: coloresDeLinea(l.uniones, colorPorNumero) } : l)),
                ...lineasSplitter(splitters.value, routes.value, todas.value, props.abiertas, umbrales.value, potenciaDe),
            ],
            routes.value,
            pasos.value
        ),
        props.abiertas
    )
);
const resumen = computed(() => resumenCables(routes.value, todas.value));
const pendientes = computed(() => new Map([...resumen.value].map(([id, c]) => [id, pendientesDeCable(c)])));
const leyenda = computed(() => [
    { calidad: "buena", texto: `≤ ${umbrales.value.buena_max} dB` },
    { calidad: "regular", texto: `≤ ${umbrales.value.regular_max} dB` },
    { calidad: "mala", texto: "mayor" },
    { calidad: "sin-dato", texto: "sin medir" },
]);

// ── #2177 — lado y orden de las entradas (el número de la entrada no cambia) ──
const NOMBRE_LADO = { izq: "izquierdo", der: "derecho" };
const cols = computed(() => columnas(routes.value));
const nueva = computed(() => siguienteEntrada(routes.value, inputs.value));
// ── #3277 — entradas fijas 1..N, iguales en todas las charolas ──
const libres = computed(() => (fijas.value ? entradasLibres(routes.value, inputs.value) : []));
const filas = computed(() => Object.fromEntries(LADOS.map((lado) => [lado, columnaConLibres(vista.value[lado], libres.value, lado)])));
const posicion = (lado, e) => cols.value[lado].indexOf(e.route_id);
const hayDibujo = computed(() => routes.value.length > 0 || splitters.value.length > 0 || libres.value.length > 0);
const estados = computed(() => {
    if (!fijas.value) return new Map();
    const uso = usoPorEntrada(routes.value, todas.value, devices.value, props.completa);
    const charolas = devices.value.filter((d) => d.type === "charole").map((d) => d.id);
    return new Map(routes.value.map((r) => [r.route_id, estadoEntrada(uso.get(r.route_id), props.charolaId, charolas, colorPorNumero)]));
});
const excedida = computed(() => !!capacidadEntradas.value && routes.value.length > capacidadEntradas.value);
const guardando = ref(false);
const arrastrada = ref(null);
const guardar = async (cambio, error) => {
    guardando.value = true;
    const data = await guardarColocacionEntradas(props.layer.id, cambio);
    guardando.value = false;
    if (data) emit("update", data);
    else message(error, "error");
};
const colocar = (nuevas) => nuevas && !guardando.value && guardar(nuevas, "No se pudo mover la entrada. Actualiza la caja e inténtalo de nuevo.");
const guardarCapacidad = (v) => guardar({ capacidad_entradas: v === "" || v === null ? null : Number(v) }, "No se pudo guardar la capacidad: usa un número de 1 a 999.");
const tomarEntrada = (ev, routeId) => {
    ev.dataTransfer.effectAllowed = "move";
    ev.dataTransfer.setData("text/plain", String(routeId));
    ev.dataTransfer.setDragImage(ev.target.closest(".mr-ban__cable"), 10, 10);
    arrastrada.value = routeId;
};
/** Cae antes de la primera entrada de la columna cuya tarjeta quede (por su mitad) debajo del puntero. */
const soltarEntrada = (ev, lado) => {
    const id = arrastrada.value;
    arrastrada.value = null;
    if (id === null) return;
    const indice = [...ev.currentTarget.querySelectorAll(":scope > .mr-ban__entrada")]
        .filter((e) => Number(e.dataset.route) !== id)
        .filter((e) => {
            const r = e.querySelector(".mr-ban__cable").getBoundingClientRect();
            return r.top + r.height / 2 < ev.clientY;
        }).length;
    colocar(mover(cols.value, id, lado, indice));
};

// ── #2231 — mover el splitter (mismo guardado que la disposición de la caja, con «Deshacer») ──
// Solo lo que se está arrastrando o guardando; lo demás sale del equipo.
const movidos = ref({});
const lienzo = ref(null);
const altoLienzo = ref(0);
const olvidarLugar = (id) => {
    const { [id]: fuera, ...resto } = movidos.value;
    movidos.value = resto;
};
const escribirLugar = async (id, { dx, dy }) => {
    const r = await saveDisposicion(props.layer.id, { splitters_banderas: [{ id, dx, dy }] });
    const equipo = devices.value.find((d) => d.id === id);
    if (r.ok && equipo) Object.assign(equipo, { banderas_dx: dx, banderas_dy: dy });
    olvidarLugar(id);
    if (!r.ok) message(r.message, "error");
    return r.ok;
};
/** #2313 — la vista se desplaza lo justo para ver completo el splitter; si ya se ve, `nearest` no mueve nada. */
const verCompleto = async (id) => {
    // El lienzo crece un cuadro después (LineasBanderas mide y avisa su alto) y Vue lo pinta en el siguiente.
    await nextTick();
    await new Promise((listo) => requestAnimationFrame(() => requestAnimationFrame(listo)));
    const sinAnimar = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    lienzo.value?.querySelector(`[data-splitter="${id}"]`)?.scrollIntoView({ block: "nearest", behavior: sinAnimar ? "instant" : "smooth" });
};
const guardarLugar = async (id, lugar) => {
    const equipo = devices.value.find((d) => d.id === id);
    const antes = { dx: equipo?.banderas_dx ?? null, dy: equipo?.banderas_dy ?? null };
    // Al soltar, sin esperar la respuesta del guardado.
    verCompleto(id);
    if (await escribirLugar(id, lugar)) {
        acciones.value.avisar("Splitter movido.", null, async () => (await escribirLugar(id, antes)) && acciones.value.avisar("Splitter de regreso."));
    }
};

// ── #2333 — administrar el splitter ──────────────────────────────────────────
const equipoDe = (id) => devices.value.find((d) => d.id === id);
const formSplitter = ref(null);
const porEditar = ref(null);
const editarSplitter = async (id) => {
    const d = equipoDe(id);
    // Copia de `data`: el formulario escribe en ella la relación y «Cancelar» no debe cambiar lo que se ve.
    porEditar.value = { ...d, data: { ...d.data } };
    await nextTick();
    formSplitter.value.abrir();
};

// ── Fusionar por arrastre ────────────────────────────────────────────────────
const GRIS = "#78909c";
const modo = ref("buffer");
const acciones = ref(null);
// #2367 — «Conectar varios hilos»: el aviso con «Deshacer» es el mismo de las demás fusiones.
const variosAbierto = ref(false);
const variosListo = (r) => (r.error ? acciones.value.avisar(r.error) : acciones.value.avisar(`${r.n} hilo${r.n === 1 ? "" : "s"} conectado${r.n === 1 ? "" : "s"}.`, r.ids, "quitar"));
const jalar = (e, origen, color) => acciones.value.empezar(e, origen, color);
/** La punta sale solo donde el modo elegido puede llevar algo libre. */
const puedeJalar = (nivel, e, b = null, h = null) => {
    if (!props.hasEdit || modo.value !== nivel) return false;
    if (nivel === "hilo") return (h.estado === "libre" || h.estado === "equipo") && isAvaiableConnection(h.fibra);
    const c = resumen.value.get(e.route_id);
    return !!(nivel === "cable" ? c?.libres : c?.buffers.get(b.clave)?.libres);
};

// ── #2456 — zoom del lienzo (clave MAPARED_CAJA_ZOOM; viaja en la lectura `completa`). Misma pieza en las dos cajas. ──
const zoomActivo = computed(() => !!props.completa?.caja_zoom);
const vistaZoom = ref(null);
// #3148 — la caja mide al menos lo visible del diálogo: así la franja queda pegada abajo y el dibujo toma el resto.
const raiz = ref(null);
const altoCaja = ref(0);
// Fondo = donde no hay tarjeta, bandera, hilo, fusión, latiguillo ni drop: ahí arrastrar mueve el dibujo.
const esFondoZoom = (t) => t === vistaZoom.value || t === lienzo.value || !!t?.matches?.(".mr-ban__columna, .mr-ban__entrada, .mr-ban__splitters");
// Una lista con scroll propio (hilos de una bandera) conserva su rueda.
const noRuedaZoom = (t) => !!t?.closest?.(".mr-band__lista, textarea, select");
const zl = useZoomLienzo({ vista: vistaZoom, lienzo, esFondo: esFondoZoom, noRueda: noRuedaZoom });
const medirCaja = () => {
    const marco = raiz.value?.closest(".scroll");
    if (!marco?.clientHeight) return;
    const arriba = raiz.value.getBoundingClientRect().top - marco.getBoundingClientRect().top + marco.scrollTop;
    const pie = raiz.value.closest(".q-layout")?.querySelector(".q-footer")?.offsetHeight ?? 0;
    altoCaja.value = Math.max(0, Math.floor(marco.clientHeight - arriba - pie));
};
// Al abrir la caja (o cambiar de charola / de caja) vuelve a «Ajustar a pantalla»; el zoom no se guarda.
let pedidoAjuste = 0;
const ajustarAlAbrir = async () => {
    const n = ++pedidoAjuste;
    zl.reiniciar();
    await nextTick();
    medirCaja();
    if (!zoomActivo.value) return;
    await nextTick();
    for (let i = 0; i < 30 && n === pedidoAjuste; i++) {
        await new Promise((r) => requestAnimationFrame(() => setTimeout(r, 60)));
        if (zl.ajustar()) return;
    }
};
watch(() => [zoomActivo.value, props.layer?.id, props.charolaId, routes.value.length > 0 || splitters.value.length > 0], ajustarAlAbrir, { immediate: true });
const alRedimensionar = () => medirCaja();
// El diálogo termina de tomar su tamaño después de montar: se observa el marco, no solo la ventana.
let observaMarco = null;
onMounted(() => {
    window.addEventListener("resize", alRedimensionar);
    const marco = raiz.value?.closest(".scroll");
    if (marco && window.ResizeObserver) {
        observaMarco = new ResizeObserver(alRedimensionar);
        observaMarco.observe(marco);
    }
});
onBeforeUnmount(() => {
    window.removeEventListener("resize", alRedimensionar);
    observaMarco?.disconnect();
});

// ── #2455 — «Ir al otro extremo» (clave MAPARED_CAJA_IR_OTRO_EXTREMO; viaja en la lectura `completa`) ──
const rutaCajas = inject("rutaCajas", null);
const irOtroExtremo = computed(() => !!props.completa?.caja_ir_otro_extremo && !!rutaCajas);
const extremos = ref(null);
let pedidoExtremos = 0;
const cargarExtremos = async () => {
    const n = ++pedidoExtremos;
    if (!irOtroExtremo.value || !props.layer?.id) {
        extremos.value = null;
        return;
    }
    try {
        const { data } = await axios.get(`/mapa-red/api/cajas/${props.layer.id}/otros-extremos`);
        if (n === pedidoExtremos) extremos.value = data?.entradas ?? {};
    } catch (e) {
        if (n === pedidoExtremos) extremos.value = {}; // sin respuesta: los botones quedan «sin dato»
    }
};
watch(() => [irOtroExtremo.value, props.layer?.id, routes.value.map((r) => r.route_id).join(",")], cargarExtremos, { immediate: true });
const irA = (e, destino, ancla) => rutaCajas?.saltar(destino, { desde: props.layer, cableId: e.cable?.id, ancla });
// Al llegar con «Ir al otro extremo», el mismo cable queda abierto y resaltado unos segundos.
const resaltadas = computed(() => {
    const r = rutaCajas?.estado.resaltar;
    if (!r || r.layerId !== props.layer?.id) return new Set();
    return new Set(routes.value.filter((x) => Number(x.id) === r.cableId).map((x) => x.route_id));
});
watch(
    resaltadas,
    async (ids) => {
        if (!ids.size) return;
        const faltan = [...ids].map(claveCable).filter((k) => !props.abiertas.includes(k));
        if (faltan.length) emit("update:abiertas", [...props.abiertas, ...faltan]);
        await nextTick();
        // #2456: con zoom el dibujo no se desplaza con scroll: se centra el cable dentro del marco.
        setTimeout(() => {
            const el = document.querySelector(".mr-ban__entrada--resaltada");
            if (!el) return;
            if (zoomActivo.value) zl.centrarElemento(el.querySelector(".mr-ban__cable") ?? el);
            else el.scrollIntoView({ block: "center", behavior: "smooth" });
        }, zoomActivo.value ? 900 : 250);
        const r = rutaCajas.estado.resaltar;
        setTimeout(() => {
            if (rutaCajas.estado.resaltar === r) rutaCajas.estado.resaltar = null;
        }, 8000);
    },
    { immediate: true }
);

const vista = computed(() => {
    const v = banderas(routes.value, todas.value, props.abiertas);
    LADOS.forEach((lado) => v[lado].forEach((e) => (e.edicion = { route: e.cable })));
    return v;
});

const detalle = (h) => {
    if (h.estado === "fusionado") return `Fusionado con ${h.con}`;
    if (h.estado === "paso") return "Pasa sin cortar";
    if (h.estado === "equipo") return "Conectado a un equipo";
    return "Sin fusionar";
};

/** En el renglón cabe la versión corta; la completa queda en el título. */
const corto = (h) => (h.estado === "fusionado" ? `→ ${h.con.replace("buffer ", "").replace("hilo ", "h")}` : detalle(h));
/** Un hilo unido a un splitter dice a cuál y a qué puerto. */
const conSplitter = (e, h) => (h.estado === "equipo" ? aSplitter.value.get(`${e.route_id}:${h.fibra.id}`) : null);

// ── #3299 · Potencia por hilo: una sola petición por caja ────────────────────
const lecturas = ref(null); // null = sin cargar: no se pinta «sin medir» de algo que no se sabe.
const medidores = ref([]);
const puedeRegistrar = ref(false);
const hiloPorMedir = ref(null);
const bufferPorMedir = ref(null);
const hiloEnHistorial = ref(null);
const ponerLecturas = (filas) => (lecturas.value = filas ?? []);
const porExtremo = computed(() => potenciaPorExtremo(routes.value, todas.value, lecturas.value));
const extremoDe = (e, h) => porExtremo.value.get(`${e.route_id}:${h.fibra.id}`);
watch(
    () => (props.potenciaHilos ? props.layer?.id : null),
    async (caja) => {
        lecturas.value = null;
        puedeRegistrar.value = false;
        hiloPorMedir.value = null;
        bufferPorMedir.value = null;
        hiloEnHistorial.value = null;
        if (!caja) return;
        try {
            const { data } = await axios.get(`/mapa-red/api/layers/${caja}/potencia-hilos`);
            if (caja !== props.layer?.id) return;
            ponerLecturas(data.lecturas);
            medidores.value = data.medidores ?? [];
            puedeRegistrar.value = !!data.puede_registrar;
        } catch {
            message("No se pudo leer la potencia de los hilos.", "error");
        }
    },
    { immediate: true }
);
const tituloBuffer = (e) => `E${e.input} · buffer ${elegido(e)?.nombre}`;
const registrar = (e, h) => (hiloPorMedir.value = { entrada_id: e.route_id, fiber_id: h.fibra.id, titulo: `${tituloBuffer(e)} · hilo ${h.n}` });
const verHistorial = (e, h) => (hiloEnHistorial.value = { fiber_id: h.fibra.id, titulo: `${tituloBuffer(e)} · hilo ${h.n}` });
const registrarBuffer = (e) => (bufferPorMedir.value = { entrada_id: e.route_id, titulo: tituloBuffer(e), hilos: filasHilo(e).map((h) => ({ fiber_id: h.fibra.id, n: h.n, color: h.color })) });

// ── Filas de la bandera del cable ────────────────────────────────────────────
const elegido = (e) => e.buffers.find((b) => b.hilos) ?? null;
const datos = (e) => [
    `Entrada ${e.input}`,
    `${e.total} hilos`,
    `${e.buffers.length} buffer${e.buffers.length === 1 ? "" : "s"}`,
    `${e.buffers.reduce((t, b) => t + b.fusionados, 0)} fusionados`,
];
const OTRO_MODO = (nivel) => (props.hasEdit && modo.value !== nivel ? `Para jalar, elige el modo «Un ${nivel}»` : null);
// `data-ancla` es de donde salen las líneas y `data-suelta` donde se puede soltar la punta.
const atributos = (e, clave, n = null) => ({
    "data-ancla": n === null ? `${e.route_id}|${clave}` : `${e.route_id}|${clave}|${n}`,
    "data-suelta": "",
    "data-route": e.route_id,
    "data-buffer": clave,
    "data-n": n,
});
const filasBuffer = (e) =>
    e.buffers.map((b) => {
        const libres = resumen.value.get(e.route_id)?.buffers.get(b.clave)?.libres ?? 0;
        const conteo = b.fusionados ? `${b.fusionados}/${b.total}` : `${b.total}`;
        return {
            clave: b.clave,
            nombre: b.nombre,
            color: colorPorNumero(b.color).hex,
            total: libres ? `${conteo} · ${libres} ${libres === 1 ? "libre" : "libres"}` : conteo,
            jalable: puedeJalar("buffer", e, b),
            motivo: OTRO_MODO("buffer"),
            fibras: b.fibras,
            atributos: { ...atributos(e, b.clave), class: ["mr-ban__buffer", { "mr-ban__buffer--medias": libres && libres < b.total }] },
        };
    });
const filasHilo = (e) => {
    const b = elegido(e);
    return (b?.hilos ?? []).map((h) => ({
        n: h.n,
        color: colorPorNumero(Number(h.n)).hex,
        estado: `${h.cortado ? "✂ " : ""}${conSplitter(e, h) ? `→ ${conSplitter(e, h)}` : corto(h)}`,
        detalle: conSplitter(e, h) ? `Conectado a ${conSplitter(e, h)}` : detalle(h),
        jalable: puedeJalar("hilo", e, b, h),
        motivo: OTRO_MODO("hilo"),
        fibra: h.fibra,
        atributos: { ...atributos(e, b.clave, h.n), class: ["mr-ban__hilo", `mr-ban__hilo--${h.estado}`] },
    }));
};

// Mismos tres datos que mostraba el panel lateral de la entrada (#2418), en metros con dos decimales; sin dato, «—».
const metros = (v) => (v === null || v === undefined || v === "" || isNaN(Number(v)) ? "—" : `${Number(v).toFixed(2)} m`);
// #2781: la API (#2797) ya suma las raquetas a Total; aquí solo se separa «Por el mapa» de «Raquetas» sin recalcular nada.
const reservaDe = (c) => Number(c?.reserva_raquetas_m) || 0;
const miles = (v) => Number(v).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const distancias = (c) => (reservaDe(c) > 0 && Number(c.distance) >= reservaDe(c)
    ? [
        { etiqueta: "Por el mapa", valor: `${miles(Number(c.distance) - reservaDe(c))} m` },
        { etiqueta: "Raquetas antes de la caja", valor: `+ ${miles(reservaDe(c))} m`, raqueta: true },
        { etiqueta: "Total", valor: `${miles(c.distance)} m` },
        { etiqueta: "Calculada", valor: metros(c.calculate_distance) },
        { etiqueta: "Real", valor: metros(c.real_distance) },
    ]
    : distanciasBase(c));
// #2836 — raquetas por entrada: lista, centrado en el mapa, conmutador de extremo (solo vista) y refresco al cambiar.
const raquetasPorRuta = ref({});
const raquetasAbiertas = ref({});
const desdeOtroExtremo = ref(false);
const raquetasDe = (e) => raquetasPorRuta.value[e.cable?.id]?.raquetas ?? [];
const posicionVista = (e, r) => (desdeOtroExtremo.value ? Math.max(0, Number(raquetasPorRuta.value[e.cable?.id]?.largo_geometrico_m) - Number(r.posicion_m)) : Number(r.posicion_m));
const centrarRaqueta = (e, r) => window.dispatchEvent(new CustomEvent("mapared:centrar-raqueta", { detail: { rutaId: e.cable.id, raqueta: r } }));
const cargarRaquetas = async () => {
    const ids = routes.value.map((r) => r.id).filter(Boolean);
    if (!ids.length) { raquetasPorRuta.value = {}; return; }
    try {
        const { data } = await axios.get("/mapa-red/api/rutas/raquetas", { params: { ids: ids.join(",") } });
        // Total y Calculada se corrigen por la diferencia de reserva, sin recargar la caja; «Real» no se toca.
        for (const r of routes.value) {
            const nueva = (data?.[r.id]?.raquetas ?? []).reduce((n, x) => n + Number(x.largo_m), 0);
            const delta = Math.round((nueva - reservaDe(r)) * 100) / 100;
            if (delta !== 0) {
                r.reserva_raquetas_m = Math.round(nueva * 100) / 100;
                r.distance = Number(r.distance) + delta;
                if (r.calculate_distance !== null && r.calculate_distance !== undefined) r.calculate_distance = Number(r.calculate_distance) + delta;
            }
        }
        raquetasPorRuta.value = data ?? {};
    } catch { /* sin lista: la tarjeta queda como antes */ }
};
const alCambiarRaquetas = () => cargarRaquetas();
watch(() => routes.value.map((r) => r.id).join(","), cargarRaquetas);
onMounted(() => { cargarRaquetas(); window.addEventListener("mapared:raquetas-cambiaron", alCambiarRaquetas); });
onBeforeUnmount(() => window.removeEventListener("mapared:raquetas-cambiaron", alCambiarRaquetas));

const distanciasBase = (c) => [
    { etiqueta: "Total", valor: metros(c.distance) },
    { etiqueta: "Calculada", valor: metros(c.calculate_distance) },
    { etiqueta: "Real", valor: metros(c.real_distance) },
];
const distancia = (c) => `Distancia total: ${c.distance ?? "—"} m · calculada: ${c.calculate_distance ?? "—"} m · real: ${c.real_distance ?? "—"} m`;
</script>

<style>
.mr-ban { --ban-bg: #fff; --ban-fg: #1e1e1e; --ban-sub: #5f6368; --ban-borde: #0000002b; --ban-tarjeta: #eceff1; --ban-azul: var(--mn-principal, #1e88e5); --ban-fusion: #1e88e533;
    display: flex; flex-direction: column; padding: 0 12px; background: var(--ban-bg); color: var(--ban-fg); }
[data-layout-mode="dark"] .mr-ban { --ban-bg: var(--bg-surface); --ban-fg: var(--text-primary); --ban-sub: var(--text-secondary); --ban-borde: var(--border-default); --ban-tarjeta: var(--bg-hover); --ban-fusion: #1e88e55c; }
/* #3148 — el dibujo toma todo el alto que deja la franja de drops. */
.mr-ban > .mr-zoom-vista { flex: 1 0 auto; }
.mr-ban > .mr-zoom-vista--activa { flex: 1 1 0; min-height: 240px; }
.mr-ban__barra { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--ban-borde); }
.mr-ban__sub { color: var(--ban-sub); font-size: 12px; }
.mr-ban__distDato--raqueta b { color: #1E88E5; font-weight: 700; }
.mr-ban__raquetas { display: flex; flex-direction: column; gap: 2px; padding: 2px 6px; font-size: 11px; }
.mr-ban__raquetasLinea, .mr-ban__raquetaFila { background: none; border: 0; padding: 2px 0; text-align: left; color: var(--ban-sub); cursor: pointer; font-size: 11px; text-decoration: underline dotted; }
.mr-ban__raquetaFila { text-decoration: none; }
.mr-ban__raquetaFila:hover, .mr-ban__raquetasLinea:hover { color: #1976d2; }
.mr-ban__raquetasExtremo { color: var(--ban-sub); font-size: 10px; }
.mr-ban__distNota { color: var(--ban-sub); font-size: 10px; }
.mr-ban__leyenda { margin-left: auto; display: flex; align-items: center; gap: 6px; font-size: 11px; color: var(--ban-sub); }
.mr-ban__muestra { width: 22px; height: 12px; background: var(--ban-fusion); border-left: 4px solid var(--ban-azul); }
.mr-ban__vacio { padding: 24px; text-align: center; color: var(--ban-sub); }
/* El centro queda libre para las líneas y sus rombos. */
.mr-ban__columnas { position: relative; container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: clamp(150px, 14vw, 260px); align-items: start; }
.mr-ban__columna { display: flex; flex-direction: column; gap: 10px; min-width: 0; padding-top: 10px; grid-row: 1; }
.mr-ban__columna--izq { grid-column: 1; }
.mr-ban__columna--der { grid-column: -2; }
/* #2231: 178 px = bloque izquierdo (relación, típica, IN) + dB y número de cada puerto y el hueco de la nota del puerto (#2334)
   (SplitterBandera usa la mitad, MEDIO).
   #2320: a eso se suman 380 px para las banderas de cliente (ANCHO_LADO en SplitterBandera). */
.mr-ban__columnas--splitter { grid-template-columns: minmax(128px, 1fr) 558px minmax(128px, 1fr); gap: clamp(24px, 3vw, 110px); }
.mr-ban__splitters > .mr-spl { width: 178px; align-self: flex-start; margin-right: 380px; }
.mr-ban__splitters > .mr-spl--left { align-self: flex-end; margin-right: 0; margin-left: 380px; }
.mr-ban__columnas--splitter .mr-ban__cable { flex-basis: 160px; }
.mr-ban__splitters { grid-column: 2; grid-row: 1; display: flex; flex-direction: column; gap: 14px; min-width: 0; padding-top: 10px; }
.mr-ban__entrada { display: flex; align-items: flex-start; gap: 8px; min-width: 0; }
/* #2456 — marco del zoom: recorta el dibujo; se arrastra desde el fondo. */
.mr-zoom-vista--activa { position: relative; overflow: hidden; touch-action: none; border: 1px solid var(--ban-borde, #e0e0e0); border-radius: 8px; cursor: grab; }
/* #2640 — la capa se promueve SOLO mientras se arrastra: fija, Chrome la rasterizaba a una escala y el texto con zoom
   ≠ 100 % (caja de servicio con splitter y clientes) quedaba borroso hasta que un hover lo repintaba. */
.mr-zoom-vista--moviendo .mr-ban__columnas { will-change: transform; }
.mr-zoom-vista--moviendo, .mr-zoom-vista--moviendo * { cursor: grabbing !important; user-select: none; }
/* #2455 — el cable con el que se llegó desde otra caja. */
.mr-ban__entrada--resaltada .mr-ban__cable { box-shadow: 0 0 0 3px #ffb300; animation: mr-ban-resalta 1.2s ease-in-out 3; }
@keyframes mr-ban-resalta { 50% { box-shadow: 0 0 0 6px rgba(255, 179, 0, 0.35); } }
.mr-ban__entrada--der { flex-direction: row-reverse; }
.mr-ban__colocar { justify-content: flex-end; padding: 0 6px; }
.mr-ban__asa { margin-right: auto; display: inline-flex; color: var(--ban-sub); cursor: grab; }
.mr-ban__columna--destino { outline: 1px dashed var(--ban-azul); outline-offset: 2px; min-height: 120px; align-self: stretch; }
.mr-ban__aviso { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 6px; background: #ffb30033; border: 1px solid #ffb300; font-size: 12px; }
.mr-ban__cable { position: relative; flex: 0 1 220px; min-width: 0; background: var(--ban-tarjeta); border: 1px solid var(--ban-borde); border-radius: 8px; }
/* #3277 — estados de la entrada: en esta charola (color), en otra (gris) y libre (azul punteado). */
.mr-ban__cable--aqui { border-left-width: 4px; }
.mr-ban__cable--otra { border-left-width: 4px; border-left-color: #9e9e9e; }
.mr-ban__cable--otra .mr-ban__entradaNum, .mr-ban__cable--otra .mr-ban__estado, .mr-ban__cable--otra .mr-ban__nombre { color: var(--ban-sub); }
.mr-ban__estado { font-size: 11px; color: var(--ban-fg); }
.mr-ban__libre { display: flex; min-width: 0; }
.mr-ban__libre--der { justify-content: flex-end; }
.mr-ban__libreCaja { width: 160px; max-width: 100%; border: 2px dashed #1e88e5; border-radius: 8px; padding: 4px 8px; text-align: left; }
.mr-ban__libreCaja .q-btn__content { flex-direction: column; align-items: flex-start; }
.mr-ban__libreCaja--fija { display: flex; flex-direction: column; }
.mr-ban__cable--abierto { border-color: var(--ban-azul); box-shadow: 0 0 0 1px var(--ban-azul); }
.mr-ban__tarjeta { display: flex; flex-direction: column; width: 100%; min-width: 0; padding: 6px 10px 2px; border: 0; background: none; color: inherit; text-align: left; cursor: pointer; }
.mr-ban__entradaNum { font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--ban-azul); }
.mr-ban__tarjeta .mr-ban__nombre { flex: none; font-weight: 600; font-size: 13px; }
.mr-ban__dist { display: flex; gap: 8px; margin-top: 3px; padding-top: 3px; border-top: 1px solid var(--ban-sub); font-size: 11px; line-height: 1.2; }
.mr-ban__distDato { display: flex; flex-direction: column; }
.mr-ban__distDato b { font-weight: 600; }
.mr-ban__distDato small { color: var(--ban-sub); font-size: 10px; }
.mr-ban__pendientes { display: flex; flex-wrap: wrap; gap: 3px; padding: 2px 0 1px; font-size: 11px; line-height: 1.4; }
.mr-ban__libres { flex-basis: 100%; font-weight: 600; }
.mr-ban__chip { display: inline-flex; align-items: center; gap: 2px; padding: 0 4px; border: 1px dashed var(--ban-borde); border-radius: 4px; color: var(--ban-sub); white-space: nowrap; }
.mr-ban__chip--medias { border: 1px solid #ffb300; background: #ffb30033; color: var(--ban-fg); font-weight: 600; }
.mr-ban__medias { color: #e65100; }
[data-layout-mode="dark"] .mr-ban__medias { color: #ffb300; }
.mr-ban .mr-ban__buffer--medias .mr-band__etiqueta::after { content: " ◐"; color: #ef6c00; }
.mr-ban__nombre { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mr-ban__acciones { flex: none; display: flex; align-items: center; gap: 3px; }
.mr-ban__acciones .q-btn { min-height: 1.8em; min-width: 1.8em; }
/* El `.row` de Bootstrap ensancha el contenido y el icono a 30 px en un botón de 11 px: el «ver» tapaba el clic de «cortar». */
.mr-ban__acciones .q-btn .q-btn__content { margin: 0; }
.mr-ban__acciones .q-btn .q-btn__content > .q-icon { padding: 0; margin: 0; }
.mr-ban__acciones--cable { flex-wrap: wrap; justify-content: flex-end; padding: 2px 6px 6px; }
/* Punta del cable completo: asoma hacia el centro. En buffers e hilos el conector es el punto de color de la bandera. */
.mr-ban__punta { flex: none; z-index: 2; width: 14px; height: 14px; border-radius: 50%; background: var(--ban-azul); border: 2px solid #fff; box-shadow: 0 0 0 1px #0006; cursor: grab; touch-action: none; }
.mr-ban__punta--cable { position: absolute; top: 8px; right: -10px; width: 18px; height: 18px; }
.mr-ban__entrada--der .mr-ban__punta--cable { right: auto; left: -10px; }
.mr-ban__leyenda .mr-ban__rombo { width: 9px; height: 9px; margin-left: 8px; transform: rotate(45deg); }
.mr-ban__rombo { background: #546e7a; }
.mr-ban__rombo--buena { background: #2e7d32; }
.mr-ban__rombo--regular { background: #ffb300; }
.mr-ban__rombo--mala { background: #d32f2f; }
[data-layout-mode="dark"] .mr-ban__modos .q-btn:not(.bg-primary) *:not(#_) { color: var(--text-primary) !important; }
/* La bandera compartida mide 640 px en el site; aquí cabe en media pantalla y en la derecha va en espejo. */
.mr-ban .mr-ban__bandera { flex: 1 1 0; min-width: 0; max-width: 560px; width: auto; }
/* #2414: en espejo con `order` y no con row-reverse. Con row-reverse, si la bandera no cabía, lo que sobraba se
   recortaba por el lado de los buffers (sin punto de color, un «12» suelto, sin hilos); así sobra por el lado de «Datos». */
@media (min-width: 1366px) {
    .mr-ban__entrada--der .mr-band__col--datos { order: 3; }
    .mr-ban__entrada--der .mr-band__col--buffers { order: 2; }
    .mr-ban__entrada--der .mr-band__col--hilos { order: 1; }
}
.mr-ban__entrada--der .mr-band__col + .mr-band__col { border-left: 0; border-right: 1px solid var(--band-borde); }
.mr-ban .mr-band__col--datos { width: 92px; padding: 6px; }
.mr-ban .mr-band__col--buffers { width: auto; flex: 1 1 0; }
.mr-ban .mr-band__col--hilos { flex: 1.5 1 0; }
.mr-ban .mr-band__fila { gap: 3px; padding: 0 4px 0 2px; }
.mr-ban .mr-band__fila.mr-ban__hilo--fusionado { background: var(--ban-fusion); border-left-color: var(--ban-azul); }
/* #2231 — entradas «al mínimo» (opción elegida por Irving, 28-nov): cada columna mide lo que su contenido, con relleno
   chico y renglones compactos; lo largo se recorta con «…» y sale completo al pasar el cursor. Así el centro queda libre
   para el splitter y las líneas. Solo en la caja: el site sigue con su bandera de 640 px. */
.mr-ban .mr-ban__cable, .mr-ban__columnas--splitter .mr-ban__cable { flex: 0 0 auto; width: max-content; min-width: 104px; max-width: 160px; }
.mr-ban .mr-ban__tarjeta { padding: 4px 8px 1px; }
.mr-ban .mr-ban__acciones--cable { padding: 1px 4px 4px; }
.mr-ban .mr-ban__bandera { flex: 0 1 auto; width: max-content; max-width: 460px; }
.mr-ban .mr-band__cab { padding: 3px 6px 3px 8px; }
.mr-ban .mr-band__nombre { font-size: 12px; }
/* #3299 — potencia por hilo: la bandera se ensancha para que quepan el dato y el enlace. */
.mr-ban--potencia .mr-ban__bandera { max-width: 600px; }
.mr-ban__potencia { flex: none; border: 0; background: none; padding: 0; color: inherit; font-size: 11px; white-space: nowrap; cursor: pointer; }
.mr-ban__potencia:hover { text-decoration: underline; }
.mr-ban__potencia--sin { color: var(--band-sub); }
.mr-ban__potencia--estimada { display: flex; flex-direction: column; border: 1px dashed #1e88e5; border-radius: 3px; padding: 0 3px; color: #1e88e5; font-size: 10px; line-height: 10px; text-align: left; }
.mr-ban__potencia--estimada small { font-size: 8px; line-height: 9px; }
.mr-ban__potencia--falta { max-width: 96px; white-space: normal; font-size: 8px; line-height: 9px; text-align: left; }
.mr-ban__registrar { flex: none; border: 0; background: none; padding: 0 2px; color: #1e88e5; font-size: 11px; cursor: pointer; }
.mr-ban__registrar:hover { text-decoration: underline; }
.mr-ban__registrar--buffer { display: block; padding: 2px 0 0; font-weight: 400; }
.mr-ban .mr-band__col--datos { width: max-content; min-width: 64px; max-width: 104px; padding: 4px 6px; gap: 4px; font-size: 11px; line-height: 1.3; }
.mr-ban .mr-band__col--buffers { flex: 0 0 auto; width: max-content; }
.mr-ban .mr-band__col--hilos { flex: 0 1 auto; width: max-content; max-width: 230px; }
.mr-ban .mr-band__titulo { padding: 3px 6px; font-size: 11px; }
.mr-ban .mr-band__lista { max-height: 264px; }
.mr-ban .mr-band__fila { height: 22px; font-size: 12px; gap: 3px; padding: 0 5px 0 2px; }
.mr-ban .mr-band__etiqueta { min-width: 18px; }
.mr-ban .mr-band__fin { font-size: 11px; max-width: 150px; }
.mr-ban .mr-band__punto { width: 18px; height: 18px; }
.mr-ban .mr-band__punto::after { inset: 3px; }
</style>
