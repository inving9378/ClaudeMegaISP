<template>
    <div class="mr-ban">
        <div class="mr-ban__barra">
            <template v-if="hasEdit">
                <span class="mr-ban__sub">Fusionar:</span>
                <q-btn-toggle v-model="modo" class="mr-ban__modos" :options="MODOS" dense no-caps unelevated toggle-color="primary" padding="2px 10px" />
                <span class="mr-ban__sub">{{ AYUDA_MODO[modo] }}</span>
            </template>
            <span v-else class="mr-ban__sub">Clic en un cable para ver sus buffers y en un buffer para ver sus hilos.</span>
            <span class="mr-ban__leyenda">
                <i class="mr-ban__muestra"></i>hilo fusionado
                <template v-for="c in leyenda" :key="c.calidad"><i class="mr-ban__rombo" :class="`mr-ban__rombo--${c.calidad}`"></i>{{ c.texto }}</template>
            </span>
            <template v-if="hasEdit">
                <menu-route class="mr-ban__agregar" :layer="layer" :current-input="nueva" :inputs="inputs" :selected-routes="routes" label="Agregar cable" elegir-lado dense @update="(d) => emit('update', d)" />
                <q-btn flat dense no-caps color="primary" class="mr-ban__capacidad" :label="capacidadEntradas ? `Capacidad: ${capacidadEntradas}` : 'Capacidad'">
                    <q-tooltip>Capacidad de entradas de la caja (opcional, solo avisa)</q-tooltip>
                    <q-popup-edit :model-value="capacidadEntradas" buttons label-set="Guardar" label-cancel="Cancelar" v-slot="scope" @save="guardarCapacidad">
                        <q-input v-model.number="scope.value" type="number" min="1" max="999" label="Capacidad de entradas (vacío = sin aviso)" dense outlined autofocus />
                    </q-popup-edit>
                </q-btn>
            </template>
            <span v-if="excedida" class="mr-ban__aviso" role="status"><q-icon name="warning" /> {{ routes.length }} entradas en una caja de capacidad {{ capacidadEntradas }}</span>
            <q-btn flat dense no-caps color="primary" label="Cerrar todo" :disable="!abiertas.length" @click="emit('update:abiertas', [])" />
        </div>

        <div v-if="!routes.length && !splitters.length" class="mr-ban__vacio">Esta caja aún no tiene cables. Usa «Agregar cable» o las entradas de la izquierda y de la derecha.</div>

        <!-- #2231: el lienzo crece hasta lo dibujado (un splitter movido abajo y sus líneas no se recortan). -->
        <div v-else ref="lienzo" class="mr-ban__columnas" :class="{ 'mr-ban__columnas--splitter': splitters.length }" :style="altoLienzo ? { minHeight: `${altoLienzo}px` } : null">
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
                <div v-for="(e, i) in vista[lado]" :key="e.route_id" class="mr-ban__entrada" :class="`mr-ban__entrada--${lado}`" :data-route="e.route_id">
                    <div class="mr-ban__cable" :class="{ 'mr-ban__cable--abierto': e.abierto }" :data-ancla="e.route_id" data-suelta :data-route="e.route_id">
                        <span v-if="puedeJalar('cable', e)" class="mr-ban__punta mr-ban__punta--cable" title="Jalar: lleva el cable completo" @pointerdown.stop.prevent="jalar($event, { route_id: e.route_id, buffer: null, n: null }, GRIS)"></span>
                        <button type="button" class="mr-ban__tarjeta" :aria-expanded="e.abierto" :title="distancia(e.cable)" @click="emit('update:abiertas', alternarCable(abiertas, e.route_id))">
                            <span class="mr-ban__entradaNum">Entrada {{ e.input }}</span>
                            <span class="mr-ban__nombre" :title="e.nombre">{{ e.nombre }}</span>
                            <span class="mr-ban__sub">{{ e.total }} hilos</span>
                        </button>
                        <div v-if="hasEdit" class="mr-ban__acciones mr-ban__colocar">
                            <span class="mr-ban__asa" draggable="true" title="Arrastrar para cambiar de lugar o de lado" @dragstart="tomarEntrada($event, e.route_id)" @dragend="arrastrada = null"><q-icon name="drag_indicator" size="16px" /></span>
                            <q-btn flat round dense size="7px" color="primary" icon="arrow_upward" :aria-label="`Subir la entrada ${e.input}`" :disable="guardando || i === 0" @click="colocar(paso(cols, e.route_id, -1))"><q-tooltip>Subir</q-tooltip></q-btn>
                            <q-btn flat round dense size="7px" color="primary" icon="arrow_downward" :aria-label="`Bajar la entrada ${e.input}`" :disable="guardando || i === vista[lado].length - 1" @click="colocar(paso(cols, e.route_id, 1))"><q-tooltip>Bajar</q-tooltip></q-btn>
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
                    @mover="(l) => (movidos = { ...movidos, [s.id]: l })"
                    @soltar="(l) => guardarLugar(s.id, l)"
                    @cancelar="olvidarLugar(s.id)"
                    @punto="(p) => jalar(p.evento, { puerto: p.puerto }, p.color)"
                    @editar="(f) => acciones.editar(f)"
                    @eliminar="(f) => acciones.eliminar(f)"
                >
                    <template #acciones>
                        <span class="mr-ban__acciones"><change-connections-state :ports="s.puertos" size="6px" /></span>
                    </template>
                    <!-- #2320: la misma bandera de cliente de la caja de servicio, con sus mismos botones. -->
                    <template #cliente="{ salida, lado }">
                        <client-component :device="salida.cliente.device" :potencia="salida.cliente.port.potencia" :has-edit="hasEdit" :bandera="lado" @update="(d) => emit('update', d)" />
                    </template>
                </splitter-bandera>
            </div>
        </div>

        <acciones-fusion ref="acciones" :layer="layer" :modo="modo" destinos=".mr-ban [data-suelta]" @update="(d) => emit('update', d)" />
    </div>
</template>

<script setup>
// #2151 / #2169 (etapas 1 y 2 de #2150) — cables como tarjeta, banderas desplegables y fusión por arrastre. El cálculo
// vive en helper/banderasCaja.js; las líneas en LineasBanderas y las escrituras en AccionesFusion.
import { computed, nextTick, ref, watch } from "vue";
import axios from "axios";
import CutFiber from "../others/CutFiber.vue";
import ChangeConnectionsState from "../others/ChangeConnectionsState.vue";
import AccionesFusion from "./AccionesFusion.vue";
import LineasBanderas from "./LineasBanderas.vue";
import BanderaCable from "../BanderaCable.vue";
import MenuRoute from "../others/MenuRoute.vue";
import SplitterBandera from "./SplitterBandera.vue";
import ClientComponent from "../devices/ClientComponent.vue";
import { hilosASplitter, lineasSplitter, tarjetasSplitter } from "../../helper/splitterBanderas";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";
import { UMBRALES_DB, alternarCable, banderas, conLuz, elegirBuffer, lineas } from "../../helper/banderasCaja";
import { AYUDA_MODO, MODOS, empalmesComoConexiones, resumenCables } from "../../helper/fusionesCaja";
import { capacidadEntradas, connections, devices, inputs, routes, isAvaiableConnection } from "../../../../../composables/useMapConnections";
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
});
const emit = defineEmits(["update", "update:abiertas"]);

const LADOS = ["izq", "der"];

const todas = computed(() => [...connections.value, ...empalmesComoConexiones(props.completa, routes.value)]);
const umbrales = computed(() => props.completa?.calidad_empalme_db ?? UMBRALES_DB);
const splitters = computed(() => tarjetasSplitter(devices.value, routes.value, todas.value, props.charolaId, props.completa?.perdida_splitter_db));
const aSplitter = computed(() => hilosASplitter(devices.value, routes.value, todas.value));
// #2176 — sentido de la luz (solo si la ruta llega a una OLT). Se pide al abrir y cuando cambian uniones o cortes.
const pasos = ref([]);
const firma = computed(() => {
    const cortes = routes.value.flatMap((r) => (r.fibers ?? []).filter((f) => f.current_cut).map((f) => f.id));
    return `${props.layer?.id}|${connections.value.map((c) => c.id).join()}|${cortes.join()}`;
});
let pedido = 0;
watch(
    firma,
    async () => {
        const mio = ++pedido;
        let nuevos = [];
        if (props.layer?.id && connections.value.length) {
            try {
                nuevos = (await axios.get(`/mapa-red/api/rutas-encendidas/caja/${props.layer.id}/pasos`)).data?.pasos ?? [];
            } catch (e) {
                nuevos = []; // sin respuesta las líneas quedan fijas
            }
        }
        if (mio === pedido) pasos.value = nuevos;
    },
    { immediate: true }
);
const trazos = computed(() =>
    conLuz(
        [
            ...lineas(routes.value, todas.value, props.abiertas, umbrales.value),
            ...lineasSplitter(splitters.value, routes.value, todas.value, props.abiertas, umbrales.value),
        ],
        routes.value,
        pasos.value
    )
);
const resumen = computed(() => resumenCables(routes.value, todas.value));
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

// ── Fusionar por arrastre ────────────────────────────────────────────────────
const GRIS = "#78909c";
const modo = ref("buffer");
const acciones = ref(null);
const jalar = (e, origen, color) => acciones.value.empezar(e, origen, color);
/** La punta sale solo donde el modo elegido puede llevar algo libre. */
const puedeJalar = (nivel, e, b = null, h = null) => {
    if (!props.hasEdit || modo.value !== nivel) return false;
    if (nivel === "hilo") return (h.estado === "libre" || h.estado === "equipo") && isAvaiableConnection(h.fibra);
    const c = resumen.value.get(e.route_id);
    return !!(nivel === "cable" ? c?.libres : c?.buffers.get(b.clave)?.libres);
};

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
    e.buffers.map((b) => ({
        clave: b.clave,
        nombre: b.nombre,
        color: colorPorNumero(b.color).hex,
        total: b.fusionados ? `${b.fusionados}/${b.total}` : b.total,
        jalable: puedeJalar("buffer", e, b),
        motivo: OTRO_MODO("buffer"),
        fibras: b.fibras,
        atributos: { ...atributos(e, b.clave), class: "mr-ban__buffer" },
    }));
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

const distancia = (c) => `Distancia total: ${c.distance ?? "—"} m · calculada: ${c.calculate_distance ?? "—"} m · real: ${c.real_distance ?? "—"} m`;
</script>

<style>
.mr-ban { --ban-bg: #fff; --ban-fg: #1e1e1e; --ban-sub: #5f6368; --ban-borde: #0000002b; --ban-tarjeta: #eceff1; --ban-azul: var(--mn-principal, #1e88e5); --ban-fusion: #1e88e533;
    min-height: 100%; padding: 0 12px 70px; background: var(--ban-bg); color: var(--ban-fg); }
[data-layout-mode="dark"] .mr-ban { --ban-bg: var(--bg-surface); --ban-fg: var(--text-primary); --ban-sub: var(--text-secondary); --ban-borde: var(--border-default); --ban-tarjeta: var(--bg-hover); --ban-fusion: #1e88e55c; }
.mr-ban__barra { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--ban-borde); }
.mr-ban__sub { color: var(--ban-sub); font-size: 12px; }
.mr-ban__leyenda { margin-left: auto; display: flex; align-items: center; gap: 6px; font-size: 11px; color: var(--ban-sub); }
.mr-ban__muestra { width: 22px; height: 12px; background: var(--ban-fusion); border-left: 4px solid var(--ban-azul); }
.mr-ban__vacio { padding: 24px; text-align: center; color: var(--ban-sub); }
/* El centro queda libre para las líneas y sus rombos. */
.mr-ban__columnas { position: relative; container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: clamp(150px, 14vw, 260px); align-items: start; }
.mr-ban__columna { display: flex; flex-direction: column; gap: 10px; min-width: 0; padding-top: 10px; grid-row: 1; }
.mr-ban__columna--izq { grid-column: 1; }
.mr-ban__columna--der { grid-column: -2; }
/* #2231: 156 px = bloque izquierdo (relación, típica, IN) + dB y número de cada puerto (SplitterBandera usa la mitad, MEDIO).
   #2320: a eso se suman 380 px para las banderas de cliente (ANCHO_LADO en SplitterBandera). */
.mr-ban__columnas--splitter { grid-template-columns: minmax(128px, 1fr) 536px minmax(128px, 1fr); gap: clamp(24px, 3vw, 110px); }
.mr-ban__splitters > .mr-spl { width: 156px; align-self: flex-start; margin-right: 380px; }
.mr-ban__splitters > .mr-spl--left { align-self: flex-end; margin-right: 0; margin-left: 380px; }
.mr-ban__columnas--splitter .mr-ban__cable { flex-basis: 160px; }
.mr-ban__splitters { grid-column: 2; grid-row: 1; display: flex; flex-direction: column; gap: 14px; min-width: 0; padding-top: 10px; }
.mr-ban__entrada { display: flex; align-items: flex-start; gap: 8px; min-width: 0; }
.mr-ban__entrada--der { flex-direction: row-reverse; }
.mr-ban__colocar { justify-content: flex-end; padding: 0 6px; }
.mr-ban__asa { margin-right: auto; display: inline-flex; color: var(--ban-sub); cursor: grab; }
.mr-ban__columna--destino { outline: 1px dashed var(--ban-azul); outline-offset: 2px; min-height: 120px; align-self: stretch; }
.mr-ban__aviso { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 6px; background: #ffb30033; border: 1px solid #ffb300; font-size: 12px; }
.mr-ban__cable { position: relative; flex: 0 1 220px; min-width: 0; background: var(--ban-tarjeta); border: 1px solid var(--ban-borde); border-radius: 8px; }
.mr-ban__cable--abierto { border-color: var(--ban-azul); box-shadow: 0 0 0 1px var(--ban-azul); }
.mr-ban__tarjeta { display: flex; flex-direction: column; width: 100%; min-width: 0; padding: 6px 10px 2px; border: 0; background: none; color: inherit; text-align: left; cursor: pointer; }
.mr-ban__entradaNum { font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--ban-azul); }
.mr-ban__tarjeta .mr-ban__nombre { flex: none; font-weight: 600; font-size: 13px; }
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
.mr-ban__entrada--der .mr-band__cuerpo { flex-direction: row-reverse; }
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
