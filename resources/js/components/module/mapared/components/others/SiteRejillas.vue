<template>
    <!-- #1398 (M-S2) / #1989: capa de ductos y cables sobre el lienzo (las rejillas se retiraron de la pantalla en #2088). -->
    <div class="mr-rej">
        <svg class="mr-rej__capa" :width="ancho" :height="alto">
            <!-- #1989: el ducto en el lienzo = tubo pegado a la pared + etiqueta + una línea de color por cable (reemplaza barras, puntito y tarjetas) -->
            <g v-for="d in ductosVista" :key="`ducto-${d.e.id}`" class="mr-ducto" :class="{ 'mr-ducto--sel': ductoSel === d.e.id }" :data-ducto="d.e.id">
                <rect
                    :x="d.g.tubo.x"
                    :y="d.g.tubo.y"
                    :width="d.g.tubo.ancho"
                    :height="d.g.tubo.alto"
                    rx="5"
                    class="mr-ducto__tubo"
                    role="button"
                    :aria-label="d.etiqueta"
                    @click.stop="seleccionarDucto(d.e.id)"
                />
                <text
                    :x="d.g.pared.x + d.g.dentro * 4"
                    :y="d.g.tubo.y - 6"
                    :text-anchor="d.g.dentro === 1 ? 'start' : 'end'"
                    class="mr-ducto__etiqueta"
                    @click.stop="seleccionarDucto(d.e.id)"
                >{{ d.etiqueta }}</text>
                <g v-for="l in d.g.lineas" :key="`lin-${d.e.id}-${l.cable_id}`" :data-cable="l.cable_id">
                    <line :x1="l.x1" :y1="l.y1" :x2="l.x2" :y2="l.y2" stroke="transparent" stroke-width="12" class="mr-ducto__toque" @click.stop="seleccionarCable(d.e.id, l.cable_id)" @pointerdown="(e) => jalarDesdeLinea(e, l.cable_id)" />
                    <line
                        :x1="l.x1"
                        :y1="l.y1"
                        :x2="l.x2"
                        :y2="l.y2"
                        :stroke="l.color"
                        :stroke-width="cableSel && cableSel.cable_id === l.cable_id ? 5 : 3"
                        stroke-linecap="round"
                        :class="{ 'mr-ducto__linea--sel': cableSel && cableSel.cable_id === l.cable_id }"
                        pointer-events="none"
                    />
                    <!-- #2037: troncal ya conectada a un organizador (con puerto / sin puerto / libres) -->
                    <text v-if="l.org" :x="l.x2 + d.g.dentro * 5" :y="l.y2 + 3" :text-anchor="d.g.dentro === 1 ? 'start' : 'end'" class="mr-ducto__org" @click.stop="seleccionarCable(d.e.id, l.cable_id)">
                        {{ l.org.corto }}<title>{{ `${l.org.titulo} · ${l.org.conteo}` }}</title>
                    </text>
                </g>
            </g>
        </svg>

        <!-- #2067: tramo ducto → puerto trasero; arrastre de la punta «sin ligar» (misma punta de #1953, sin abrir la cascada). -->
        <ducto-puertos
            :site-id="siteId"
            :ancho="ancho"
            :alto="alto"
            :cara="cara"
            :ductos="ductosVista"
            :metros-por-px="cuarto?.metros_por_px ? Number(cuarto.metros_por_px) : null"
            :version="relecturasCables"
            :cable-sel="cableSel?.cable_id ?? null"
            :editable="hasEdit"
            @jalar="jalarSuelta"
        />
        <div v-show="false">
            <cascada-entradas ref="arrastradorRef" :pista="pista" @sobre="(d) => emit('sobre', d)" @fin="emit('fin')" @soltar="(d) => emit('soltar', d)" />
        </div>
        <!-- #1989: ducto / cable en la barra superior del site (sin sidebars); los paneles se cierran al tocar fuera. -->
        <Teleport to="#mr-barra-ducto" :disabled="!integrado">
            <span class="mr-grupo mr-grupo--ducto" role="group" aria-label="Ducto">
                <q-btn v-if="hasEdit" class="mr-btn34" unelevated color="positive" icon="add_circle" title="Agregar entrada (ducto)" aria-label="Agregar entrada">
                    <q-menu class="mr-menu-flotante" anchor="bottom left" self="top left">
                        <div class="q-pa-sm" style="width: 230px">
                            <div class="text-subtitle2 q-mb-xs">Agregar entrada</div>
                            <q-select v-model="nueva.lado" dense outlined emit-value map-options label="Lado" :options="lados" />
                            <q-input v-model.number="nueva.posicion" dense outlined type="number" class="q-mt-sm" label="Posición (px)" />
                            <div class="row justify-end q-mt-sm">
                                <q-btn dense no-caps unelevated color="positive" label="Agregar" v-close-popup @click="guardarEntrada({ lado: nueva.lado, posicion: Number(nueva.posicion) || 0 })" />
                            </div>
                        </div>
                    </q-menu>
                </q-btn>
                <q-btn v-if="hasEdit" class="mr-btn34" unelevated color="blue-grey-6" icon="edit" title="Editar ducto (lado y posición)" aria-label="Editar ducto" :disable="!ductoActivo" @click="editarEntrada(ductoActivo)" />
                <q-btn v-if="hasEdit" class="mr-btn34" unelevated color="negative" icon="remove_circle" title="Quitar entrada (ducto seleccionado)" aria-label="Quitar entrada" :disable="!ductoActivo" @click="quitarEntrada(ductoActivo)" />
            </span>
            <span v-if="hasEdit" class="mr-grupo mr-grupo--cable" role="group" aria-label="Cable">
                <q-btn class="mr-btn34" unelevated color="primary" icon="cable" title="Agregar cable (ducto seleccionado)" aria-label="Agregar cable" :disable="!ductoActivo" @click="abrirAgregarCable(ductoActivo)" />
                <q-btn class="mr-btn34" unelevated color="negative" icon="link_off" title="Quitar cable (cable seleccionado)" aria-label="Quitar cable" :disable="!cableSel" @click="quitarCable(cableSel)" />
            </span>
            <span v-if="aviso" class="text-caption text-orange-9 mr-aviso-ducto">{{ aviso }}</span>
            <!-- #2037: empates ambiguos de la regla del nombre (no se marcan) -->
            <q-icon v-if="avisosOrg.length" name="warning" color="orange-9" size="22px" :title="avisosOrg.join('\n')" :aria-label="avisosOrg.join('. ')" />
        </Teleport>
        <q-dialog v-model="edicion.abierto">
            <q-card style="min-width: 300px">
                <q-card-section class="text-subtitle1 text-weight-medium">Editar entrada</q-card-section>
                <q-card-section class="q-pt-none">
                    <q-input v-model="edicion.nombre" dense outlined label="Nombre" maxlength="40" />
                    <q-select v-model="edicion.lado" dense outlined emit-value map-options class="q-mt-sm" label="Lado" :options="lados" />
                    <q-input v-model.number="edicion.posicion" dense outlined type="number" class="q-mt-sm" label="Posición (px)" />
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps label="Cancelar" v-close-popup />
                    <q-btn unelevated no-caps color="primary" label="Guardar" :disable="!edicion.nombre.trim()" @click="guardarEdicion" />
                </q-card-actions>
            </q-card>
        </q-dialog>
        <!-- #1992: diálogos del tramo C conectados a los botones de la barra. -->
        <dialogo-agregar-cable v-if="dlg.agregar" v-model="dlg.agregar" :site-id="siteId" :entrada="dlg.entrada" @agregado="trasCambio('Cable agregado.')" />
        <confirmar-quitar-cable v-if="dlg.quitarCable" v-model="dlg.quitarCable" :site-id="siteId" :entrada-id="dlg.cable?.entrada_id" :cable="dlg.cable" @quitado="(d) => trasCambio(`Cable quitado; ${d?.desconectados ?? 0} hilo(s) desconectados.`)" />
        <confirmar-quitar-entrada v-if="dlg.quitarEntrada" v-model="dlg.quitarEntrada" :site-id="siteId" :entrada="dlg.entrada" @quitada="trasCambio('Entrada quitada.')" />
        <!-- #1992 / #2154: bandera del cable (Datos · Buffer · Hilos) anclada al ducto, abierta hacia el interior del cuarto. -->
        <cascada-entradas
            v-if="cascadaAnclada"
            ref="cascadaRef"
            :anclada="cascadaAnclada"
            :pista="pista"
            :puede-conectar="hasEdit"
            @conectar-completo="(t) => emit('conectar-completo', t)"
            @cerrar="cableSel = null"
            @sobre="(d) => emit('sobre', d)"
            @fin="emit('fin')"
            @soltar="(d) => emit('soltar', d)"
        />
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import CascadaEntradas from "../configuration/CascadaEntradas.vue";
import DialogoAgregarCable from "./DialogoAgregarCable.vue";
import ConfirmarQuitarCable from "./ConfirmarQuitarCable.vue";
import ConfirmarQuitarEntrada from "./ConfirmarQuitarEntrada.vue";
import { aperturaDeDucto, rotuloOrganizador, COLOR_LINEA_DUCTO } from "../../helper/cascadaEntradas";
import DuctoPuertos from "./DuctoPuertos.vue";
import { message } from "../../../../../helpers/toastMsg";
import { getEntradasCables, getRejillas, saveEntradaSite } from "../../helper/layers-request";
import { puntoEspejo } from "../../helper/troncalesSite";
import { avisoSinDucto, etiquetaDucto, geometriaDucto, puntoDeEntrada } from "../../helper/rejillasSite";

const props = defineProps({
    siteId: { type: Number, required: true },
    hasEdit: { type: Boolean, default: false },
    cuarto: { type: Object, default: null },
    ancho: { type: Number, default: 2000 },
    alto: { type: Number, default: 1200 },
    integrado: { type: Boolean, default: false },
    // #1418: en la vista trasera la capa se refleja (solo vista).
    cara: { type: String, default: "frente" },
    // #1983: troncales del lienzo (cascada Buffers › Hilos) para los cables de cada entrada.
    troncales: { type: Array, default: () => [] },
    // #1992: etiqueta «Suelta aquí…» que sigue al cursor durante el arrastre (la calcula el dueño del lienzo).
    pista: { type: Object, default: null },
});
const emit = defineEmits(["cambio", "cables", "sobre", "fin", "soltar", "seleccion", "conectar-completo"]);

const entradas = ref([]);
const lados = [
    { label: "Izquierda", value: "izquierda" },
    { label: "Derecha", value: "derecha" },
];

// #2050: tras un cambio se releen aquí los cables (conCables) y se entregan con «cables»; el dueño ya no los pide aparte.
const aplicar = (r, aviso, conCables = true) => {
    if (!r.ok) return message(r.message, "error");
    entradas.value = r.data.entradas ?? entradas.value;
    emit("cambio", { entradas: entradas.value });
    if (aviso) message(aviso, "success");
    if (conCables) cargarCables();
};

// #1975: cables por entrada (tabla puente del #1976) y los que no están en ninguna.
const entradasCables = ref([]);
const avisosOrg = ref([]);
const cablesDe = (id) => entradasCables.value.find((x) => x.id === id)?.cables ?? [];
// #2167: los tramos ducto → puerto ya se piden al montar y al cambiar de site; solo una RELECTURA los repite.
const relecturasCables = ref(0);
let sitePedido = null;
const cargarCables = async () => {
    const relectura = sitePedido === props.siteId;
    sitePedido = props.siteId;
    const r = await getEntradasCables(props.siteId);
    if (!r.ok) return;
    if (relectura) relecturasCables.value++;
    entradasCables.value = r.data.entradas ?? [];
    avisosOrg.value = r.data.avisos ?? [];
    emit("cables", entradasCables.value);
};
const cargar = async () => {
    aplicar(await getRejillas(props.siteId), undefined, false);
    await cargarCables();
};
onMounted(cargar);
watch(() => props.siteId, cargar);

const limites = computed(() => (props.cuarto ? { ancho: props.cuarto.ancho_px, alto: props.cuarto.alto_px } : { ancho: props.ancho, alto: props.alto }));

const espejo = computed(() => props.cara === "atras" && !!props.cuarto?.ancho_px);
// Una entrada con un lado viejo (arriba/abajo) cuenta como izquierda, igual que la migración.
const ladoDe = (e) => (e.lado === "derecha" ? "derecha" : "izquierda");
const norm = (t) => String(t ?? "").trim().toLowerCase();

const puntoVista = (e) => {
    const p = puntoDeEntrada(e, limites.value);
    return espejo.value ? puntoEspejo(p, props.cuarto.ancho_px) : p;
};

// #1989: ducto en el lienzo. Estado de selección (contrato: docs/mapared/contrato-ducto-lienzo.md).
const ductoSel = ref(null); // entrada_id
const cableSel = ref(null); // { entrada_id, cable_id, nombre }
const nueva = ref({ lado: "izquierda", posicion: 100 });
const ladoVista = (e) => (espejo.value ? (ladoDe(e) === "derecha" ? "izquierda" : "derecha") : ladoDe(e));
const ductosVista = computed(() =>
    entradas.value.map((e, i) => {
        const cables = cablesDe(e.id);
        const g = geometriaDucto({ ...e, lado: ladoVista(e), cables }, limites.value);
        g.lineas = g.lineas.map((l) => ({ ...l, org: rotuloOrganizador(cables.find((c) => c.cable_id === l.cable_id)) }));
        return { e, n: i + 1, cables, etiqueta: etiquetaDucto(i + 1, cables.length), g };
    })
);
const ductoActivo = computed(() => entradas.value.find((e) => e.id === (ductoSel.value ?? (entradas.value.length === 1 ? entradas.value[0].id : null))) ?? null);
const aviso = computed(() => avisoSinDucto(entradas.value.length, ductoSel.value));
const seleccionarDucto = (id) => {
    ductoSel.value = ductoSel.value === id && !cableSel.value ? null : id;
    cableSel.value = null;
};
const seleccionarCable = (entradaId, cableId) => {
    if (cableSel.value?.cable_id === cableId) return (cableSel.value = null);
    ductoSel.value = entradaId;
    cableSel.value = { entrada_id: entradaId, cable_id: cableId, nombre: cablesDe(entradaId).find((c) => c.cable_id === cableId)?.nombre ?? `Cable ${cableId}` };
};
/** Datos del cable seleccionado para el título de la cascada (tramo B): nombre, tipo FOn y usados/total. */
const cableSelDatos = computed(() => {
    const s = cableSel.value;
    const c = s ? cablesDe(s.entrada_id).find((x) => x.cable_id === s.cable_id) : null;
    return c ? { nombre: c.nombre, tipo: `FO${c.hilos}`, usados: c.conectados, total: c.hilos, organizador: c.organizador, con_puerto: c.con_puerto, sin_puerto: c.sin_puerto, libres: c.libres } : null;
});
watch(entradas, () => {
    if (ductoSel.value != null && !entradas.value.some((e) => e.id === ductoSel.value)) ductoSel.value = null;
    if (cableSel.value && !cablesDe(cableSel.value.entrada_id).some((c) => c.cable_id === cableSel.value.cable_id)) cableSel.value = null;
});
watch(entradasCables, () => {
    if (cableSel.value && !cablesDe(cableSel.value.entrada_id).some((c) => c.cable_id === cableSel.value.cable_id)) cableSel.value = null;
});
watch([ductoSel, cableSel, cableSelDatos], () => emit("seleccion", { ducto: ductoSel.value, cable: cableSel.value, datos: cableSelDatos.value }));

// Métodos de enganche (contrato #1989): conectados a los diálogos del tramo C (#1990).
const dlg = ref({ agregar: false, quitarCable: false, quitarEntrada: false, entrada: null, cable: null });
const abrirAgregarCable = (ducto) => {
    if (!ducto) return;
    const n = ductosVista.value.find((d) => d.e.id === ducto.id)?.n ?? "";
    dlg.value = { agregar: true, quitarCable: false, quitarEntrada: false, entrada: { id: ducto.id, nombre: ducto.nombre, numero: n }, cable: null };
};
const quitarCable = (cable) => {
    if (!cable) return;
    dlg.value = { agregar: false, quitarCable: true, quitarEntrada: false, entrada: null, cable: { entrada_id: cable.entrada_id, cable_id: cable.cable_id, nombre: cable.nombre } };
};
const quitarEntrada = (ducto) => {
    if (!ducto) return;
    dlg.value = { agregar: false, quitarCable: false, quitarEntrada: true, entrada: { id: ducto.id, nombre: ducto.nombre }, cable: null };
};
const trasCambio = async (texto) => {
    message(texto, "success");
    cableSel.value = null;
    await cargar();
};

// #1992: cascada anclada al tubo del ducto seleccionado (px de ventana; se recalcula con pan/zoom).
const cascadaRef = ref(null);
const ancla = ref(null);
const troncalDeCable = computed(() => {
    const s = cableSel.value;
    if (!s) return null;
    const nombre = cablesDe(s.entrada_id).find((c) => c.cable_id === s.cable_id)?.nombre;
    const t = props.troncales.find((x) => norm(x.text_node ?? x.name) === norm(nombre)) ?? { route_id: `cable-${s.cable_id}`, text_node: nombre, fibers: [] };
    return { ...t, cable_id: s.cable_id, entrada_id: s.entrada_id }; // #2020: cable por su id del puente

});
const cascadaAnclada = computed(() => {
    const s = cableSel.value;
    const d = s ? ductosVista.value.find((x) => x.e.id === s.entrada_id) : null;
    if (!s || !d || !ancla.value || !cableSelDatos.value) return null;
    return { troncal: troncalDeCable.value, ancla: ancla.value, hacia: aperturaDeDucto(d.g.dentro === 1 ? "izquierda" : "derecha"), titulo: cableSelDatos.value };
});
const calcularAncla = () => {
    const s = cableSel.value;
    const d = s ? ductosVista.value.find((x) => x.e.id === s.entrada_id) : null;
    const tubo = d ? document.querySelector(`.mr-ducto[data-ducto="${d.e.id}"] .mr-ducto__tubo`) : null;
    if (!tubo) return (ancla.value = null);
    const r = tubo.getBoundingClientRect();
    const x = d.g.dentro === 1 ? r.right : r.left; // borde interior del tubo
    const a = ancla.value;
    if (!a || Math.abs(a.x - x) > 0.5 || Math.abs(a.y - r.top) > 0.5) ancla.value = { x, y: r.top };
};
let rafAncla = 0;
const seguirAncla = () => {
    calcularAncla();
    rafAncla = cableSel.value ? requestAnimationFrame(seguirAncla) : 0;
};
watch(cableSel, async (v) => {
    if (!v) return (ancla.value = null);
    await nextTick();
    if (!rafAncla) seguirAncla();
});
onBeforeUnmount(() => cancelAnimationFrame(rafAncla));
/** #2067: jalar la punta «sin ligar»: lleva los hilos libres del cable (al soltar sale la previsualización de #2036). */
const arrastradorRef = ref(null);
const jalarSuelta = (e, s) => {
    const nombre = cablesDe(s.entrada_id).find((c) => c.cable_id === s.cable_id)?.nombre ?? s.nombre;
    const t = props.troncales.find((x) => norm(x.text_node ?? x.name) === norm(nombre));
    // Sin troncal del lienzo no se conocen sus hilos libres: basta uno simbólico, el servidor decide cuáles entran.
    const troncal = t?.fibers?.some((f) => !f.connected) ? t : { route_id: `cable-${s.cable_id}`, text_node: nombre, fibers: [{ buffer: 1, number: 1 }] };
    arrastradorRef.value?.empezar(e, { ...troncal, cable_id: s.cable_id, entrada_id: s.entrada_id }, "troncal", null, null, COLOR_LINEA_DUCTO);
};
/** Jalar desde la línea del cable en el tubo (solo con el cable elegido): mismo arrastre que las puntas de la cascada. */
const jalarDesdeLinea = (e, cableId) => {
    if (cableSel.value?.cable_id !== cableId || !cascadaRef.value || !troncalDeCable.value) return;
    e.preventDefault();
    cascadaRef.value.empezar(e, troncalDeCable.value, "troncal", null, null, "#c62828");
};

const edicion = ref({ abierto: false, id: null, nombre: "", lado: "izquierda", posicion: 0 });
const editarEntrada = (e) => (edicion.value = { abierto: true, id: e.id, nombre: e.nombre, lado: ladoDe(e), posicion: e.posicion ?? 0 });
const guardarEdicion = async () => {
    const d = edicion.value;
    edicion.value.abierto = false;
    await guardarEntrada({ nombre: d.nombre.trim(), lado: d.lado, posicion: Number(d.posicion) || 0 }, d.id);
};
const guardarEntrada = async (p, id = null) => aplicar(await saveEntradaSite(props.siteId, p, id));
defineExpose({ cascadaAnclada, recargar: cargar, puntoDeEntrada: (e) => puntoVista(e), ductoSel, cableSel, cableSelDatos, ductosVista, abrirAgregarCable, quitarCable, quitarEntrada });
</script>

<style scoped>
.mr-rej__capa {
    position: absolute;
    left: 0;
    top: 0;
    pointer-events: none;
    z-index: 6; /* #1986: ductos y cables por encima de los racks */
}
.mr-ducto__tubo {
    fill: #9aa0ad;
    stroke: #6b7280;
    stroke-width: 2;
    cursor: pointer;
    pointer-events: auto;
}
.mr-ducto--sel .mr-ducto__tubo {
    fill: var(--mn-200);
    stroke: var(--mn-principal);
    stroke-width: 3;
}
.mr-ducto__etiqueta {
    font-size: 12px;
    font-weight: 600;
    fill: #374151;
    font-family: Inter, sans-serif;
    cursor: pointer;
    pointer-events: auto;
}
.mr-ducto--sel .mr-ducto__etiqueta {
    fill: var(--mn-principal);
}
.mr-ducto__toque {
    cursor: pointer;
    pointer-events: stroke;
}
.mr-ducto__linea--sel {
    filter: drop-shadow(0 0 3px var(--mn-principal));
}
.mr-ducto__org { font-size: 9px; fill: #1f2937; paint-order: stroke; stroke: #ffffff; stroke-width: 3px; cursor: pointer; }
[data-layout-mode="dark"] .mr-ducto__org { fill: #e5e7eb; stroke: #111827; }
[data-layout-mode="dark"] .mr-ducto__tubo { fill: #4b5563; stroke: #9ca3af; }
[data-layout-mode="dark"] .mr-ducto--sel .mr-ducto__tubo { fill: var(--mn-principal); stroke: var(--mn-100); }
[data-layout-mode="dark"] .mr-ducto__etiqueta { fill: #e5e7eb; }
[data-layout-mode="dark"] .mr-ducto--sel .mr-ducto__etiqueta { fill: var(--mn-100); }
.mr-aviso-ducto { max-width: 220px; line-height: 1.1; }
</style>
