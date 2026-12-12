<template>
    <div class="mr-acerca" :class="{ 'mr-acerca--rack': enRack }" tabindex="0" ref="raiz" @keydown="teclas">
        <!-- #2221: `en-rack` = el equipo desplegado debajo de su renglón; sin él, la pantalla ampliada. -->
        <div v-if="enRack" class="mr-acerca__barra">
            <span class="mr-acerca__ruta ellipsis">
                {{ datos?.equipo?.name ?? "Cargando equipo…" }}
                <template v-if="datos?.equipo?.rack_u"> · U{{ datos.equipo.rack_u }}</template>
            </span>
            <q-space />
            <q-btn v-if="hasEdit && datos?.conexiones?.length" flat dense no-caps size="sm" color="white" icon="link_off" class="mr-acerca__quitar-todas" label="Quitar todas las de este equipo" @click="quitarVarias(datos.conexiones, 'de este equipo')" />
            <q-btn-toggle v-model="cara" dense unelevated no-caps size="sm" toggle-color="primary" color="grey-7" text-color="white" :options="[{ label: 'Frente', value: 'frente' }, { label: 'Atrás', value: 'atras' }]" />
            <q-btn flat dense no-caps size="sm" color="white" icon="open_in_full" label="Ampliar" class="mr-acerca__ampliar" @click="emit('ampliar', idActual)" />
            <q-btn flat dense no-caps size="sm" color="white" icon="close" label="cerrar" class="mr-acerca__cerrar" @click="cerrar" />
        </div>
        <div v-else class="mr-acerca__barra">
            <q-btn flat dense color="white" icon="arrow_back" label="Cerrar" @click="cerrar" />
            <span class="mr-acerca__ruta" v-if="datos">
                {{ siteNombre }} › {{ datos.rack?.name ?? "Sin rack" }} › {{ datos.equipo.name }}
                <template v-if="datos.equipo.rack_u"> · U{{ datos.equipo.rack_u }}</template>
            </span>
            <q-space />
            <!-- #1663: en modo buffer, la franja de color en cada puerto es opcional aquí (en la placa va por columna) -->
            <q-toggle v-if="cuadricula?.buffer" v-model="franjaPorPuerto" dense dark color="amber" label="Franja de color por puerto" />
            <q-btn flat dense color="white" icon="chevron_left" :disable="!anterior" @click="ir(anterior)"><q-tooltip>Equipo anterior (←)</q-tooltip></q-btn>
            <q-btn flat dense color="white" icon="chevron_right" :disable="!siguiente" @click="ir(siguiente)"><q-tooltip>Equipo siguiente (→)</q-tooltip></q-btn>
            <q-btn v-if="hasEdit && datos?.conexiones?.length" flat dense no-caps size="sm" color="white" icon="link_off" class="mr-acerca__quitar-todas" label="Quitar todas las de este equipo" @click="quitarVarias(datos.conexiones, 'de este equipo')" />
            <q-btn-toggle v-model="cara" dense unelevated toggle-color="primary" color="grey-7" text-color="white" :options="[{ label: 'Frente', value: 'frente' }, { label: 'Atrás', value: 'atras' }]" />
            <q-btn flat dense color="white" icon="remove" @click="zoomBoton(1 / 1.25)" />
            <span class="mr-acerca__pct">{{ Math.round(vista.zoom * 100) }}%</span>
            <q-btn flat dense color="white" icon="add" @click="zoomBoton(1.25)" />
        </div>

        <div v-if="enRack" class="mr-acerca__acciones"><slot name="acciones" /></div>

        <div class="mr-acerca__cuerpo">
            <div ref="lienzo" class="mr-acerca__lienzo" @wheel="rueda" @pointerdown="inicioPan" @pointermove="muevePan" @pointerup="finPan">
                <q-inner-loading :showing="cargando" />
                <div v-if="datos" class="mr-acerca__escena" :style="enRack ? null : { transform: `translate(${vista.x}px, ${vista.y}px) scale(${vista.zoom})` }">
                    <div class="mr-acerca__panel" :class="{ 'mr-acerca__panel--atras': cara === 'atras' }">
                        <div v-if="!enRack" class="mr-acerca__titulo">{{ datos.equipo.name }} <small>{{ datos.equipo.type }}</small></div>
                        <div v-if="cara === 'atras' && datos.modelo?.imagen_trasera" class="mr-acerca__trasera" :style="{ backgroundImage: `url(${datos.modelo.imagen_trasera})` }">
                            <span v-for="p in puertosCara" :key="p.id" class="mr-acerca__puerto-abs" :style="{ left: (p.pos_x ?? 0) + '%', top: (p.pos_y ?? 0) + '%' }" @click.stop="tocarPuerto(p)">
                                <span class="mr-acerca__boca" :style="bocaEstilo(p)"></span>
                                <span v-if="hilosDePuerto(p.id).length" class="mr-acerca__conectado" :style="{ background: hilosDePuerto(p.id)[0].hex }" :title="origenDe(p)"></span>
                                <button type="button" class="mr-acerca__lampara" :class="{ 'mr-acerca__lampara--on': puertoEncendido(p.id) }" :style="{ '--mr-ruta-ambar': colorRuta(conectorDePuerto(p.id)) }" :title="TITULO_PUNTO" :aria-label="etiquetaPunto(puertoEncendido(p.id))" :aria-pressed="puertoEncendido(p.id) ? 'true' : 'false'" v-on="eventosPunto(elementoDe(p))"></button>
                            </span>
                        </div>
                        <div v-else-if="cara === 'atras' && !puertosCara.length" class="mr-acerca__nota">Este equipo no tiene puertos ni imagen en su vista posterior.</div>
                        <template v-else>
                            <div v-for="g in grupos" :key="g.titulo" class="mr-acerca__grupo">
                                <div class="mr-acerca__rotulo" v-if="g.titulo">{{ g.titulo }}</div>
                                <div class="mr-acerca__fila" :style="{ gridTemplateColumns: `repeat(${g.porFila}, 34px)` }">
                                    <div v-for="(p, i) in g.puertos" :key="p.id" class="mr-acerca__puerto" :style="estiloLugar(g, p, i)" :class="{ 'mr-acerca__puerto--sel': seleccionado?.id === p.id, 'mr-acerca__puerto--ocupado': hilosDePuerto(p.id).length, 'mr-acerca__puerto--resaltado': puertoResaltado(p.id), 'mr-acerca__puerto--cero': esOlt && esPuertoCero(p), 'mr-acerca__puerto--primero': lugar.get(p.id)?.numero === 1 }" @click.stop="tocarPuerto(p)" @mouseenter="tip = p" @mouseleave="tip = null">
                                        <i class="mr-acerca__led" :class="{ on: p.connected }"></i>
                                        <!-- #2053: control de la ruta (mismo que en la placa del rack); el clic no selecciona el puerto -->
                                        <button type="button" class="mr-acerca__lampara" :class="{ 'mr-acerca__lampara--on': puertoEncendido(p.id) }" :style="{ '--mr-ruta-ambar': colorRuta(conectorDePuerto(p.id)) }" :title="TITULO_PUNTO" :aria-label="etiquetaPunto(puertoEncendido(p.id))" :aria-pressed="puertoEncendido(p.id) ? 'true' : 'false'" v-on="eventosPunto(elementoDe(p))"></button>
                                        <span class="mr-acerca__boca" :style="bocaEstilo(p)"></span>
                                        <span class="mr-acerca__num">{{ etiquetaDe(p) }}</span>
                                        <!-- #2158: punto del color del hilo conectado -->
                                        <span v-if="hilosDePuerto(p.id).length" class="mr-acerca__conectado" :style="{ background: hilosDePuerto(p.id)[0].hex }"></span>
                                        <span v-if="franjaPorPuerto && hiloDe(p)" class="mr-acerca__hilo" :style="{ background: hiloDe(p).hilo.hex }" :title="textoHilo(hiloDe(p))"></span>
                                        <span v-if="lugar.get(p.id)?.numero === 1" class="mr-acerca__primero">1º</span>
                                        <span v-if="conexionDe(p)" class="mr-acerca__cable" :style="{ background: conexionDe(p).color || 'var(--mn-principal)' }"><b>{{ etiquetaDe(p) }}</b></span>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
                <div v-if="tip" class="mr-acerca__tip">{{ esOlt && tip.type === "out" && tip.zone ? `Zona ${tip.zone} · ` : "" }}Puerto {{ etiquetaDe(tip) }} · {{ textoConectorDe(tip, "sin conector") }}{{ hiloDe(tip) ? " · " + textoHilo(hiloDe(tip)) : "" }}{{ origenDe(tip) ? " · " + origenDe(tip) : conexionDe(tip) ? " · " + (conexionDe(tip).destino || "conectado") : " · libre" }}</div>
            </div>

            <aside class="mr-acerca__lado" v-if="datos">
                <q-card flat bordered class="q-mb-sm" v-if="seleccionado">
                    <q-card-section class="q-pa-sm">
                        <div class="text-subtitle2">Puerto seleccionado</div>
                        <div>Puerto {{ etiquetaDe(seleccionado) }} · Conector: {{ textoConectorDe(seleccionado) }}</div>
                        <div v-if="hiloDe(seleccionado)">
                            Color: hilo {{ hiloDe(seleccionado).hilo.nombre }}
                            <span class="mr-acerca__punto" :style="{ background: hiloDe(seleccionado).hilo.hex }"></span>
                            · Buffer {{ hiloDe(seleccionado).fila }} {{ hiloDe(seleccionado).buffer.nombre }}
                            <span class="mr-acerca__punto" :style="{ background: hiloDe(seleccionado).buffer.hex }"></span>
                        </div>
                        <div v-if="conexionDe(seleccionado)?.tubo != null">Tubo {{ conexionDe(seleccionado).tubo }} · Hilo {{ conexionDe(seleccionado).hilo }}
                            <span class="mr-acerca__punto" :style="{ background: colorHilo(conexionDe(seleccionado).hilo) }"></span></div>
                        <div>Transceiver: {{ seleccionado.transceiver || "—" }}</div>
                        <div>Destino: {{ conexionDe(seleccionado)?.destino || "libre" }}</div>
                        <!-- #1534 (M-S8 F4b): fibra asignada a este puerto -->
                        <div v-if="seleccionado.asignacion">
                            Tubo {{ seleccionado.asignacion.tubo ?? "—" }} · Hilo {{ seleccionado.asignacion.hilo ?? "—" }}
                            · Entrada: {{ seleccionado.asignacion.entrada || seleccionado.asignacion.cable || "—" }}
                            · Estado: {{ seleccionado.asignacion.estado === "instalado" ? "instalado" : "planeado" }}
                        </div>
                        <div v-else-if="!hilosDePuerto(seleccionado.id).length">Sin hilo asignado</div>
                        <!-- #2158: de dónde viene lo conectado (lienzo y mapa viejo) -->
                        <div v-if="hilosDePuerto(seleccionado.id).length">
                            Conectado a: {{ origenDe(seleccionado) }}
                            <span class="mr-acerca__punto" :style="{ background: hilosDePuerto(seleccionado.id)[0].hex }"></span>
                        </div>
                        <q-btn v-if="hasEdit && desconectables(seleccionado).length" size="sm" flat color="negative" label="Desconectar hilo" @click="desconectarHilo(seleccionado)" />
                        <div v-if="conexionDe(seleccionado)">Largo: {{ conexionDe(seleccionado).largo_m ?? "—" }} m</div>
                        <q-btn v-if="hasEdit && conexionDe(seleccionado)" size="sm" flat color="negative" label="Quitar conexiones de este puerto" @click="quitarVarias(datos.conexiones.filter((c) => c.puerto_id === seleccionado.id), 'de este puerto')" />
                        <q-btn v-if="conexionDe(seleccionado)" size="sm" flat color="primary" label="Resaltar recorrido" @click="resaltada = resaltada === conexionDe(seleccionado).id ? null : conexionDe(seleccionado).id" />
                        <q-btn v-if="hasEdit" size="sm" flat color="primary" label="Editar puerto" @click="abrirEdicion" />
                        <q-btn v-if="conexionDe(seleccionado)" size="sm" flat color="primary" label="Datos del latiguillo" @click="abrirLatiguillo(conexionDe(seleccionado).id)" />
                    </q-card-section>
                </q-card>
                <q-card flat bordered class="q-mb-sm" v-if="lat">
                    <q-card-section class="q-pa-sm">
                        <div class="text-subtitle2">Latiguillo {{ lat.etiqueta || "#" + lat.id }}</div>
                        <div>Largo: <b>{{ lat.largo_m ?? "—" }} m</b> <small class="text-grey-7">(calculado: {{ lat.largo_calculado_m ?? "sin trazo o escala" }})</small></div>
                        <q-banner v-if="lat.aviso" dense class="bg-orange-2 q-my-xs">{{ lat.aviso }}</q-banner>
                        <q-input dense outlined type="number" min="0" step="0.01" v-model="form.largo_manual_m" label="Largo manual (m)" />
                        <q-input dense outlined type="number" min="0" step="0.01" v-model="form.holgura_m" label="Holgura (m)" />
                        <q-select dense outlined emit-value map-options clearable v-model="form.conector_a" :options="conectores" label="Conector extremo A" />
                        <q-select dense outlined emit-value map-options clearable v-model="form.conector_b" :options="conectores" label="Conector extremo B" />
                        <q-input dense outlined v-model="form.etiqueta" label="Etiqueta" maxlength="120" />
                        <q-input dense outlined autogrow v-model="form.nota" label="Nota" maxlength="2000" />
                        <div class="q-mt-xs">Estado: <b>{{ lat.estado }}</b><span v-if="lat.instalado_at"> · {{ lat.instalado_at }}</span></div>
                        <div class="row q-gutter-xs q-mt-xs">
                            <q-btn size="sm" color="primary" label="Guardar" :loading="guardandoLat" @click="guardarLatiguillo" />
                            <q-btn size="sm" outline color="primary" :label="lat.estado === 'instalado' ? 'Marcar planeado' : 'Marcar instalado'" @click="marcarLatiguillo" />
                            <q-btn size="sm" flat label="Cerrar" @click="lat = null" />
                        </div>
                        <div v-if="errorLat" class="text-negative q-mt-xs">{{ errorLat }}</div>
                    </q-card-section>
                </q-card>
                <q-dialog v-model="editando">
                    <q-card class="mr-editar-puerto" style="min-width: 320px">
                        <q-card-section class="text-subtitle2">Editar puerto {{ seleccionado ? etiquetaDe(seleccionado) : "" }}</q-card-section>
                        <q-card-section class="q-gutter-sm">
                            <q-select dense outlined v-model="formPuerto.conector_tipo" :options="CONECTORES" emit-value map-options label="Tipo de conector (APC o UPC)" hint="Sin elegir, un puerto de fibra se lee APC" clearable />
                            <q-input dense outlined v-model="formPuerto.transceiver" label="Transceiver" />
                            <q-btn-toggle v-model="formPuerto.vista" dense unelevated toggle-color="primary" :options="[{ label: 'Frente', value: 'frente' }, { label: 'Atrás', value: 'atras' }]" />
                        </q-card-section>
                        <q-card-actions align="right">
                            <q-btn flat label="Cancelar" v-close-popup />
                            <q-btn flat color="primary" label="Guardar" :loading="guardando" @click="guardarPuerto" />
                        </q-card-actions>
                    </q-card>
                </q-dialog>
                <q-card flat bordered class="q-mb-sm">
                    <q-card-section class="q-pa-sm">
                        <div class="text-subtitle2">Conexiones de este equipo ({{ datos.conexiones.length }})</div>
                        <div v-for="c in datos.conexiones" :key="c.id" class="mr-acerca__conex" :class="{ resaltada: resaltada === c.id }">
                            <span class="mr-acerca__punto" :style="{ background: c.color || 'var(--mn-principal)' }"></span>
                            <span><b v-if="enRack">Puerto {{ etiquetaDePuerto(c.puerto_id) }} → </b>{{ c.destino || "—" }}</span>
                            <small>{{ nombreConector(c.conector, "") }} {{ c.largo_m ? c.largo_m + " m" : "" }}</small>
                            <q-space />
                            <q-btn flat dense round size="sm" icon="visibility" title="Ver / enfocar" @click="enfocar(c)" />
                            <q-btn v-if="hasEdit" flat dense round size="sm" color="negative" icon="delete" title="Quitar conexión" @click="quitar(c)" />
                        </div>
                        <!-- #2221: puertos con hilo (lienzo y mapa viejo) que no salen en la lista de latiguillos -->
                        <div v-for="p in soloConHilo" :key="`h-${p.id}`" class="mr-acerca__conex">
                            <span class="mr-acerca__punto" :style="{ background: hilosDePuerto(p.id)[0].hex }"></span>
                            <span><b>Puerto {{ etiquetaDe(p) }} → </b>{{ origenDe(p) }}</span>
                        </div>
                        <div v-if="!datos.conexiones.length && !soloConHilo.length" class="text-grey-7">Sin conexiones.</div>
                        <q-btn v-if="hasEdit && datos.conexiones.length" size="sm" flat color="negative" label="Quitar todas las de este equipo" @click="quitarVarias(datos.conexiones, 'de este equipo')" />
                    </q-card-section>
                </q-card>
                <div v-if="enRack" class="mr-acerca__material">
                    <b>Material de este equipo:</b> {{ materialResumido }}
                </div>
                <q-card v-else flat bordered>
                    <q-card-section class="q-pa-sm">
                        <div class="text-subtitle2">Material de este equipo</div>
                        <div v-for="l in datos.material.lineas" :key="l.concepto">{{ l.concepto }}: {{ l.cantidad }} · {{ l.subtotal === null ? "sin precio" : "$" + l.subtotal }}</div>
                        <div>Latiguillos: {{ datos.material.metros }} m</div>
                        <div class="text-weight-bold">Total con precio: ${{ datos.material.total }}</div>
                    </q-card-section>
                </q-card>
            </aside>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref, watch } from "vue";
import Swal from "sweetalert2";
import { destroyConnection, quitarConexiones, restaurarConexiones, restoreConnection, textoRechazadas } from "../../helper/connections-request";
import { message } from "../../../../../helpers/toastMsg";
import { colorConector, conLargoDeTrazo, formaConector, gruposDePuertos, nombreConector, vecino, zoomEnPunto } from "../../helper/acercamiento";
import { connections } from "../../../../../composables/useMapConnections";
import { pulidoDePuerto } from "../../helper/tipoConector";
import { colorHiloBuffer, cuadriculaDe, espejarFilas, esPuertoCero, columnaUltimaFila, ordenarPorNumero, puertosConDisposicion, tarjetasDeOlt, textoHilo } from "../../helper/placaRack";
import { puertoEncendido, eventosPunto, conectorDePuerto, alternarRutaDePuerto } from "../../../../../composables/useRutasFijas";
import { colorRuta } from "../../helper/trazoSite";
import { etiquetaPunto, TITULO_PUNTO } from "../../helper/rutasFijas";
import { hilosDePuerto, puertoResaltado } from "../../../../../composables/useHilosPuerto";
import { hilosDesconectables, textoHiloPuerto } from "../../helper/hilosPuerto";
import { colorPorNumero, coloresFibra } from "../../../../../helpers/coloresFibra";

const props = defineProps({
    siteId: { type: Number, required: true },
    equipoId: { type: Number, required: true },
    siteNombre: { type: String, default: "Site" },
    hasEdit: Boolean,
    // #2158: desconecta esos hilos (con su aviso y Deshacer) desde la configuración del site.
    alDesconectar: { type: Function, default: null },
    // #2221: desplegado dentro del rack (sin zoom ni arrastre propios).
    enRack: Boolean,
    caraInicial: { type: String, default: "frente" },
    // #2221: sube cuando el site cambia conexiones por fuera; el equipo desplegado relee.
    version: { type: Number, default: 0 },
});
const emit = defineEmits(["cerrar", "cambiar", "actualizar", "ampliar"]);

const raiz = ref(null);
const lienzo = ref(null);
const datos = ref(null);
const cargando = ref(false);
const cara = ref(props.caraInicial);
const seleccionado = ref(null);
const resaltada = ref(null);
const tip = ref(null);
const vista = ref({ zoom: 1.6, x: 40, y: 40 });
const claveVista = () => `mr-acerca-vista-${props.siteId}`;
const vistaGuardada = () => { try { return JSON.parse(sessionStorage.getItem(claveVista())); } catch { return null; } };
const cerrar = () => { if (!props.enRack) sessionStorage.setItem(claveVista(), JSON.stringify(vista.value)); emit("cerrar"); };
// Los avisos con diálogo se montan dentro de la pantalla ampliada; desplegado va en <body> (el rack está escalado).
const destinoAviso = () => (props.enRack ? "body" : raiz.value ?? "body");
const idActual = ref(props.equipoId);
// #2053: mismo id de elemento que el puerto en el lienzo (`<equipo>-port-<tipo>-<id>`).
const elementoDe = (p) => `${datos.value?.equipo?.type}-port-${p.type}-${p.id}`;

const cargar = async (id, puertoId = null) => {
    cargando.value = true;
    try {
        const { data } = await axios.get(`/mapa-red/api/layers/${props.siteId}/equipos/${id}/acercamiento`);
        datos.value = conLargoDeTrazo(data, new Map(connections.value.map((c) => [c.id, c.largoPasilloPx])));
        idActual.value = id;
        seleccionado.value = puertoId ? data.puertos.find((p) => p.id === puertoId) ?? null : null;
        lat.value = null;
        resaltada.value = null;
        emit("cambiar", id);
    } finally {
        cargando.value = false;
    }
};

// #1500 — datos del latiguillo (API #1499); sin permiso de escritura el servidor responde 403 y se muestra.
const conectores = ["SC/APC", "SC/UPC", "LC/APC", "LC/UPC"];
const lat = ref(null);
const form = ref({});
const guardandoLat = ref(false);
const errorLat = ref("");
const urlLat = (id) => `/mapa-red/api/layers/${props.siteId}/latiguillos/${id}`;
const aForm = (d) => ({ largo_manual_m: d.largo_manual_m, holgura_m: d.holgura_m, conector_a: d.conector_a, conector_b: d.conector_b, etiqueta: d.etiqueta, nota: d.nota });
const msgErr = (e) => e?.response?.data?.message || "No se pudo guardar.";
// #2044: largo en px del trazo por pasillos dibujado en el lienzo; sin trazo no se manda (queda el largo manual).
const trazoDe = (id) => {
    const px = connections.value.find((c) => c.id === id)?.largoPasilloPx;
    return px ? { trazo_px: px } : {};
};
const abrirLatiguillo = async (id) => {
    errorLat.value = "";
    const { data } = await axios.get(urlLat(id), { params: trazoDe(id) });
    lat.value = data;
    form.value = aForm(data);
};
const guardarLatiguillo = async () => {
    guardandoLat.value = true;
    errorLat.value = "";
    try {
        const f = form.value;
        const vacio = (v) => (v === "" ? null : v);
        const { data } = await axios.put(urlLat(lat.value.id), { ...f, ...trazoDe(lat.value.id), largo_manual_m: vacio(f.largo_manual_m), holgura_m: vacio(f.holgura_m) });
        lat.value = data;
        form.value = aForm(data);
        await cargar(idActual.value);
    } catch (e) {
        errorLat.value = msgErr(e);
    } finally {
        guardandoLat.value = false;
    }
};
const marcarLatiguillo = async () => {
    errorLat.value = "";
    try {
        const { data } = await axios.post(urlLat(lat.value.id) + "/estado", { estado: lat.value.estado === "instalado" ? "planeado" : "instalado" });
        // Solo cambia el estado: los largos ya mostrados (calculados con el trazo) se conservan.
        lat.value = { ...lat.value, estado: data.estado, instalado_por: data.instalado_por, instalado_at: data.instalado_at };
    } catch (e) {
        errorLat.value = msgErr(e);
    }
};

const puertosCara = computed(() => (datos.value?.puertos ?? []).filter((p) => p.vista === cara.value));
// #1614: una OLT se agrupa por tarjeta, con el sentido de numeración de cada una y etiquetas únicas («2/09»),
// igual que la placa del rack. Las etiquetas van en un mapa por id: los puertos no se copian.
const esOlt = computed(() => datos.value?.equipo?.type === "olt");
const bloquesOlt = computed(() =>
    esOlt.value ? tarjetasDeOlt(puertosCara.value, datos.value?.equipo?.data?.service_cards ?? [], datos.value?.equipo?.data?.primera_tarjeta ?? 1) : []
);
// #1663: router/switch con disposición → mismo motor que la placa (número del camino y lugar de cada puerto).
const motor = computed(() => puertosConDisposicion(datos.value?.equipo?.type, puertosCara.value, datos.value?.equipo?.data));
const lugar = computed(() => new Map((motor.value?.principales ?? []).map((x) => [x.p.id, x])));
const etiquetas = computed(() => {
    const m = new Map();
    for (const b of bloquesOlt.value) b.puertos.forEach((p, i) => m.set(p.id, b.etiquetas[i]));
    const total = motor.value?.principales.length ?? 0;
    for (const x of motor.value?.principales ?? []) m.set(x.p.id, String(x.numero).padStart(Math.max(2, String(total).length), "0"));
    return m;
});
// #1663: en la vista detalle la franja de color por puerto queda como OPCIÓN (en la placa va el encabezado por columna).
const franjaPorPuerto = ref(false);
const etiquetaDe = (p) => (p ? etiquetas.value.get(p.id) ?? p.name : "");
// #1657: ODF con su cuadrícula guardada: misma cantidad de columnas que la placa, numerado por filas, y el
// color del hilo (modo buffer de 12) en cada puerto, con su nombre en el aviso y en «Puerto seleccionado».
const cuadricula = computed(() => cuadriculaDe(datos.value?.equipo?.type, datos.value?.equipo?.data));
const hiloDe = (p) => {
    const c = cuadricula.value;
    if (!p || !c?.buffer || c.preset !== "tia598_12") return null;
    const m = String(p.name ?? "").match(/(\d+)\s*$/);
    return m ? colorHiloBuffer(Number(m[1]), coloresFibra) : null;
};
const grupos = computed(() =>
    esOlt.value
        ? bloquesOlt.value.map((b) => ({ titulo: b.sentido ? `${b.titulo} · ${b.sentido.texto}` : b.titulo, porFila: 16, puertos: b.puertos }))
        : motor.value
          ? [
                { titulo: `Datos · ${motor.value.regla}`, porFila: Math.max(1, motor.value.columnas), puertos: motor.value.principales.map((x) => x.p), conLugar: true },
                ...(motor.value.secundarios.length ? [{ titulo: "Consola", porFila: Math.min(12, motor.value.secundarios.length), puertos: motor.value.secundarios }] : []),
            ]
          : cuadricula.value
            ? gruposDePuertos(ordenarPorNumero(puertosCara.value), cuadricula.value.cols).map((g) => ({ ...g, puertos: espejarFilas(g.puertos, cuadricula.value.cols, cuadricula.value.origen), colUltima: (i) => columnaUltimaFila(i, g.puertos.length, cuadricula.value.cols, cuadricula.value.origen) })) // #1673 #1693
            : gruposDePuertos(puertosCara.value)
);
const estiloLugar = (g, p, i) => {
    const x = g.conLugar ? lugar.value.get(p.id) : null;
    const col = g.colUltima ? g.colUltima(i) : null; // #1693: última fila incompleta pegada a la derecha
    return x ? { gridRow: x.fila, gridColumn: x.columna } : col ? { gridColumn: col } : null;
};
const colorHilo = (n) => colorPorNumero(n).hex;

// #2221 — en el rack, clic en un puerto lo elige y enciende su ruta (otro clic la apaga) con el motor de siempre.
const tocarPuerto = (p) => {
    seleccionado.value = p;
    if (props.enRack) alternarRutaDePuerto(`puerto-${p.id}`);
};
const etiquetaDePuerto = (id) => etiquetaDe((datos.value?.puertos ?? []).find((p) => p.id === id)) || "—";
const soloConHilo = computed(() =>
    props.enRack ? (datos.value?.puertos ?? []).filter((p) => hilosDePuerto(p.id).length && !porPuerto.value.has(p.id)) : []
);
const materialResumido = computed(() => {
    const m = datos.value?.material;
    if (!m) return "—";
    return [...m.lineas.map((l) => `${l.concepto}: ${l.cantidad}`), `Latiguillos: ${m.metros} m`, `Total con precio: $${m.total}`].join(" · ");
});

const CONECTORES = [{ label: "SC/APC", value: "sc_apc" }, { label: "SC/UPC", value: "sc_upc" }, { label: "LC/APC", value: "lc_apc" }, { label: "LC/UPC", value: "lc_upc" }];
const editando = ref(false);
const guardando = ref(false);
const formPuerto = ref({ conector_tipo: null, transceiver: "", vista: "frente" });
const abrirEdicion = () => {
    const p = seleccionado.value;
    formPuerto.value = { conector_tipo: p.conector, transceiver: p.transceiver ?? "", vista: p.vista };
    editando.value = true;
};
const guardarPuerto = async () => {
    guardando.value = true;
    try {
        const id = seleccionado.value.id;
        await axios.post(`/mapa-red/api/devices/save-port/${id}`, { conector_tipo: formPuerto.value.conector_tipo, transceiver: formPuerto.value.transceiver || null, vista: formPuerto.value.vista });
        editando.value = false;
        await cargar(idActual.value, id);
    } finally {
        guardando.value = false;
    }
};
const origenDe = (p) => hilosDePuerto(p.id).map(textoHiloPuerto).join(" / ");
const desconectables = (p) => (props.alDesconectar ? hilosDesconectables(hilosDePuerto(p.id)) : []);
const desconectarHilo = async (p) => {
    await props.alDesconectar(desconectables(p));
    await cargar(idActual.value, p.id);
};
const porPuerto = computed(() => {
    const m = new Map();
    (datos.value?.conexiones ?? []).forEach((c) => m.set(c.puerto_id, c));
    return m;
});
const conexionDe = (p) => porPuerto.value.get(p.id) ?? null;
const anterior = computed(() => vecino(datos.value?.vecinos ?? [], idActual.value, -1));
const siguiente = computed(() => vecino(datos.value?.vecinos ?? [], idActual.value, 1));
// #1473 — ojo: resalta la conexión y selecciona su puerto; papelera: elimina con Deshacer de 6 s.
const enfocar = (c) => {
    resaltada.value = resaltada.value === c.id ? null : c.id;
    seleccionado.value = datos.value.puertos.find((p) => p.id === c.puerto_id) ?? null;
};
/** #2337 — el Deshacer no se hizo: si fue por conflicto, aviso del servidor y estado de los puertos al día. */
const noRestaurada = async (conflicto) => {
    if (conflicto) {
        if (conflicto.cambio) emit("actualizar", conflicto.cambio);
        await cargar(idActual.value);
    }
    message(conflicto?.aviso ?? "Ya no se puede deshacer esta eliminación", "error");
};
const quitar = async (c) => {
    const result = await destroyConnection(c.id);
    if (!result) return message("No se ha podido eliminar esta conexión", "error");
    emit("actualizar", result);
    await cargar(idActual.value);
    const r = await Swal.fire({
        toast: true, position: "top-end", icon: "success", text: "Conexión eliminada",
        showConfirmButton: true, confirmButtonText: "Deshacer", timer: 6000, timerProgressBar: true,
        target: destinoAviso(),
    });
    if (!r.isConfirmed) return;
    let conflicto = null;
    const vuelta = await restoreConnection(c.id, (aviso, cambio) => (conflicto = { aviso, cambio }));
    if (!vuelta) return noRestaurada(conflicto);
    emit("actualizar", vuelta);
    await cargar(idActual.value);
    message("Conexión restaurada", "success");
};
// #1474 — quitar varias: vista previa con el número exacto, luego Deshacer de 6 s (mismo patrón que quitar()).
const quitarVarias = async (lista, donde) => {
    if (!lista.length) return;
    const ids = lista.map((c) => c.id);
    const detalle = lista.slice(0, 8).map((c) => `<li>${String(c.destino || "—").replace(/[<>&]/g, "")}</li>`).join("");
    const mas = lista.length > 8 ? `<li>… y ${lista.length - 8} más</li>` : "";
    const ok = await Swal.fire({
        icon: "warning", title: `Se quitarán ${lista.length} ${lista.length === 1 ? "conexión" : "conexiones"} ${donde}`,
        html: `<ul style="text-align:left">${detalle}${mas}</ul>`, showCancelButton: true,
        confirmButtonText: `Quitar ${lista.length}`, cancelButtonText: "Cancelar", target: destinoAviso(),
    });
    if (!ok.isConfirmed) return;
    const result = await quitarConexiones(props.siteId, ids);
    if (!result) return message("No se han podido quitar las conexiones", "error");
    emit("actualizar", result);
    await cargar(idActual.value);
    const r = await Swal.fire({
        toast: true, position: "top-end", icon: "success", text: `${ids.length} conexiones quitadas`,
        showConfirmButton: true, confirmButtonText: "Deshacer", timer: 6000, timerProgressBar: true,
        target: destinoAviso(),
    });
    if (!r.isConfirmed) return;
    let conflicto = null;
    const vuelta = await restaurarConexiones(props.siteId, ids, (aviso, cambio) => (conflicto = { aviso, cambio }));
    if (!vuelta) return noRestaurada(conflicto);
    emit("actualizar", vuelta);
    await cargar(idActual.value);
    if (vuelta.rechazadas) return message(textoRechazadas(vuelta.rechazadas), "warning");
    message("Conexiones restauradas", "success");
};
const ir = (v) => v && cargar(v.id);

// #2220: el tipo sale del punto único (helper/tipoConector.js): un puerto de fibra sin dato es APC.
const pulidoDe = (p) => pulidoDePuerto(datos.value?.equipo?.type, { ...p, conector_tipo: p.conector });
const textoConectorDe = (p, vacio = "—") => {
    if (p.conector) return nombreConector(p.conector);
    const pulido = pulidoDe(p);
    return pulido ? "sin dato" : vacio; // #2772: antes se mostraba APC por defecto
};
const bocaEstilo = (p) => {
    const f = formaConector(p.conector);
    return { width: f.w + "px", height: f.h + "px", border: `2px solid ${colorConector(p.conector || pulidoDe(p))}` };
};

// Zoom: solo cambia el transform de UNA capa (no se redibujan los puertos en cada paso de la rueda).
const rueda = (e) => {
    if (props.enRack) return; // desplegado: la rueda solo desplaza el panel
    e.preventDefault();
    const r = lienzo.value.getBoundingClientRect();
    vista.value = zoomEnPunto(vista.value, e.deltaY < 0 ? 1.12 : 1 / 1.12, e.clientX - r.left, e.clientY - r.top);
};
const zoomBoton = (f) => {
    const r = lienzo.value.getBoundingClientRect();
    vista.value = zoomEnPunto(vista.value, f, r.width / 2, r.height / 2);
};
let pan = null;
const inicioPan = (e) => {
    if (props.enRack || e.target.closest(".mr-acerca__puerto")) return;
    pan = { x: e.clientX - vista.value.x, y: e.clientY - vista.value.y };
};
const muevePan = (e) => {
    if (pan) vista.value = { ...vista.value, x: e.clientX - pan.x, y: e.clientY - pan.y };
};
const finPan = () => (pan = null);

const teclas = (e) => {
    if (e.key === "Escape") cerrar();
    else if (props.enRack) return;
    else if (e.key === "ArrowLeft") ir(anterior.value);
    else if (e.key === "ArrowRight") ir(siguiente.value);
};

watch(() => props.equipoId, (id) => id !== idActual.value && cargar(id));
watch(
    () => [props.version, props.enRack ? connections.value.length : 0],
    () => props.enRack && datos.value && cargar(idActual.value, seleccionado.value?.id)
);
onMounted(async () => {
    const g = vistaGuardada();
    if (g && g.zoom) vista.value = g;
    await cargar(props.equipoId);
    await nextTick();
    raiz.value?.focus({ preventScroll: true });
});
</script>

<style scoped>
.mr-acerca { position: fixed; inset: 0; z-index: 6000; background: #f3f4f8; display: flex; flex-direction: column; font-family: Inter, sans-serif; outline: none; }
.mr-acerca__barra { display: flex; align-items: center; gap: 8px; padding: 6px 12px; background: #3a76d0; color: #fff; }
.mr-acerca__ruta { font-weight: 600; }
.mr-acerca__pct { min-width: 44px; text-align: center; }
.mr-acerca__cuerpo { flex: 1; display: flex; min-height: 0; }
.mr-acerca__lienzo { flex: 1; position: relative; overflow: hidden; cursor: grab; background: #1f2230; }
.mr-acerca__escena { transform-origin: 0 0; will-change: transform; display: inline-block; }
.mr-acerca__panel { background: #2b2f42; border: 2px solid #4a4f68; border-radius: 6px; padding: 14px 18px; color: #fff; }
.mr-acerca__titulo { font-weight: 700; margin-bottom: 8px; }
.mr-acerca__titulo small { opacity: .6; margin-left: 6px; }
.mr-acerca__rotulo { font-size: 11px; letter-spacing: .08em; color: var(--mn-200); margin: 6px 0 4px; }
.mr-acerca__fila { display: grid; gap: 8px; }
.mr-acerca__puerto { position: relative; display: flex; flex-direction: column; align-items: center; cursor: pointer; padding-bottom: 40px; }
/* #1614: el puerto 0 de cada tarjeta de una OLT lleva una marca distinta. */
.mr-acerca__puerto--cero::before { content: ""; position: absolute; left: 2px; top: 2px; width: 0; height: 0; border-left: 7px solid #ffb300; border-bottom: 7px solid transparent; pointer-events: none; }
.mr-acerca__puerto--sel .mr-acerca__boca { box-shadow: 0 0 0 3px var(--mn-principal); }
.mr-acerca__lampara { position: absolute; top: 0; right: -2px; width: 9px; height: 9px; padding: 0; border-radius: 50%; border: 1px solid #11141f; background: #9e9e9e; cursor: pointer; z-index: 1; }
.mr-acerca__lampara::after { content: ""; position: absolute; inset: -4px; border-radius: 50%; }
.mr-acerca__lampara--on { background: var(--mr-ruta-ambar, #ffb300); box-shadow: 0 0 5px 2px var(--mr-ruta-ambar, #ffb300); }
.mr-acerca__lampara:focus-visible { outline: 2px solid #90caf9; outline-offset: 1px; }
.mr-acerca__led { width: 6px; height: 6px; border-radius: 50%; background: #555; margin-bottom: 3px; }
.mr-acerca__led.on { background: #22e06b; }
.mr-acerca__boca { background: #0e1018; border-radius: 3px; display: block; }
/* #2158: hilo conectado (punto del color de norma sobre la boca) y puerto resaltado. */
.mr-acerca__conectado { position: absolute; top: 14px; left: 50%; transform: translateX(-50%); width: 12px; height: 12px; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px #000a; pointer-events: none; }
.mr-acerca__puerto-abs .mr-acerca__conectado { top: 2px; }
.mr-acerca__puerto--ocupado .mr-acerca__boca { box-shadow: 0 0 0 2px #1e88e5; }
.mr-acerca__puerto--resaltado { outline: 3px solid #1e88e5; border-radius: 4px; }
/* #2054: número grande bajo la boca (la LC es angosta para llevarlo dentro); el cable cuelga debajo de él. */
.mr-acerca__num { font-size: 13px; font-weight: 800; line-height: 1; margin-top: 2px; }
.mr-acerca__cable { position: absolute; top: 49px; width: 4px; height: 25px; border-radius: 2px; }
.mr-acerca__cable b { position: absolute; bottom: -2px; left: 50%; transform: translate(-50%, 100%); background: var(--mn-principal); color: #fff; font-size: 9px; border-radius: 8px; padding: 0 4px; }
.mr-acerca__trasera { position: relative; min-width: 480px; min-height: 120px; background-size: 100% 100%; background-repeat: no-repeat; }
.mr-acerca__puerto-abs { position: absolute; cursor: pointer; }
.mr-acerca__nota { opacity: .7; padding: 20px; }
.mr-acerca__tip { position: absolute; left: 12px; bottom: 12px; background: #000c; color: #fff; padding: 4px 10px; border-radius: 4px; font-size: 12px; }
.mr-acerca__lado { width: 300px; overflow: auto; padding: 10px; background: #fff; border-left: 1px solid #dde; }
.mr-acerca__conex { display: flex; align-items: center; gap: 6px; padding: 2px 0; font-size: 12px; }
.mr-acerca__conex.resaltada { background: var(--mn-50); }
.mr-acerca__punto { width: 10px; height: 10px; border-radius: 50%; display: inline-block; box-shadow: 0 0 0 1px #0006; }
/* #1657: franja del color del hilo bajo el número (no pisa la boca ni la lámpara). */
.mr-acerca__hilo { width: 22px; height: 4px; border-radius: 2px; margin-top: 2px; box-shadow: 0 0 0 1px #0008; }
/* #1663: puerto 1 de un equipo con disposición: marca ámbar «1º». */
.mr-acerca__puerto--primero::after { content: ""; position: absolute; left: 2px; top: 2px; border-left: 8px solid #ffb300; border-bottom: 8px solid transparent; pointer-events: none; }
.mr-acerca__primero { font-size: 9px; font-weight: 700; color: #ffb300; }
/* #2221: desplegado dentro del rack. Posición y escala las pone la configuración del site. */
.mr-acerca--rack { position: absolute; inset: auto; top: 0; left: 0; z-index: 1; max-height: 520px; overflow: auto; transform-origin: 0 0; background: #fff; color: #222; border: 2px solid var(--mn-principal); border-radius: 6px; box-shadow: 0 10px 28px rgba(0, 0, 0, 0.35); cursor: default; text-align: left; }
.mr-acerca--rack .mr-acerca__barra { position: sticky; top: 0; z-index: 3; background: #2b3040; padding: 3px 8px; gap: 6px; flex-wrap: nowrap; }
.mr-acerca--rack .mr-acerca__ruta { min-width: 0; font-size: 13px; }
.mr-acerca__acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; padding: 4px 8px; font-size: 12px; }
.mr-acerca--rack .mr-acerca__cuerpo { flex: none; flex-direction: column; }
.mr-acerca--rack .mr-acerca__lienzo { flex: none; overflow: auto; cursor: default; min-height: 80px; }
.mr-acerca--rack .mr-acerca__escena { will-change: auto; min-width: 100%; }
.mr-acerca--rack .mr-acerca__panel { border: 0; border-radius: 0; padding: 6px 10px; }
.mr-acerca--rack .mr-acerca__tip { position: sticky; display: inline-block; bottom: 4px; left: 8px; }
.mr-acerca--rack .mr-acerca__lado { width: auto; overflow: visible; border-left: 0; padding: 8px; background: transparent; }
.mr-acerca__material { font-size: 12px; padding: 2px 0; }
/* #2263: en oscuro las etiquetas de «Editar puerto» no se leían. */
:global([data-layout-mode="dark"] .mr-editar-puerto) { background: var(--bg-surface); color: var(--text-primary); }
:global([data-layout-mode="dark"] .mr-editar-puerto .q-field__label),
:global([data-layout-mode="dark"] .mr-editar-puerto .q-field__bottom),
:global([data-layout-mode="dark"] .mr-editar-puerto .q-field__marginal) { color: var(--text-secondary); }
:global([data-layout-mode="dark"] .mr-editar-puerto .q-field__native),
:global([data-layout-mode="dark"] .mr-editar-puerto .q-field__input) { color: var(--text-primary); }
:global([data-layout-mode="dark"] .mr-editar-puerto .q-field--outlined .q-field__control::before) { border-color: var(--border-default); }
:global([data-layout-mode="dark"] .mr-acerca--rack) { background: var(--bg-surface); color: var(--text-primary); }
:global([data-layout-mode="dark"] .mr-acerca--rack .q-card) { background: var(--bg-surface); color: var(--text-primary); border-color: var(--border-default); }
:global([data-layout-mode="dark"] .mr-acerca--rack .mr-acerca__conex.resaltada) { background: rgba(255, 255, 255, 0.08); }
</style>
