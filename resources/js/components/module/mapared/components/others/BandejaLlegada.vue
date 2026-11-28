<template>
    <!-- #2164/#2218: columna fija «Bandeja de llegada» (vista Atrás): hilo por hilo (arrastrar o tocar) o un buffer por fila. -->
    <Teleport to="body">
        <!-- #2218: líneas hilo → puerto. Borde = color del conector (verde APC, azul UPC); centro = color del hilo. -->
        <svg v-if="!plegada && lineas.length" class="mr-bll-lineas" :style="{ clipPath: recorte }" aria-hidden="true">
            <g v-for="l in lineas" :key="l.clave" :data-linea-bandeja="l.clave" :class="{ 'mr-bll-lineas__on': l.puertos.some(puertoEncendido) }">
                <path :d="l.d" class="mr-bll-lineas__borde" :style="{ stroke: colorDe(l.puertos[0]) }" />
                <path :d="l.d" class="mr-bll-lineas__hilo" :style="{ stroke: l.hex }" />
                <path v-if="l.puertos.some(puertoEncendido)" :d="l.d" class="mr-bll-lineas__hormigas" />
            </g>
        </svg>
        <!-- #2175: «fila N» a la izquierda de cada fila de doce puertos traseros: coloca el buffer elegido -->
        <template v-if="hasEdit && actual && !plegada">
            <button
                v-for="f in etiquetas"
                :key="f.n"
                type="button"
                class="mr-bll-fila"
                :style="{ left: `${f.left}px`, top: `${f.top}px` }"
                :data-fila="f.n"
                :disabled="ocupado"
                :title="`Colocar el buffer ${actual.tubo} en la fila ${f.n}`"
                :aria-label="`Colocar el buffer ${actual.tubo} en la fila ${f.n}`"
                @click="colocarFila(f.n)"
            >
                fila {{ f.n }}
            </button>
        </template>
        <!-- #2178: `focusin.stop`: la bandeja vive fuera del diálogo y su trampa de foco (oye en body) sacaba el cursor del campo. -->
        <section ref="seccion" class="mr-bll" :style="lugar" role="dialog" aria-label="Bandeja de llegada" @focusin.stop>
            <header class="mr-bll__cab">
                <div class="mr-bll__titulo">
                    <strong>Bandeja de llegada</strong>
                    <span v-if="cable" class="mr-bll__troncal" :title="cable.nombre">{{ cable.nombre }}{{ totalHilos ? ` · ${totalHilos} hilos` : "" }}</span>
                </div>
                <button type="button" class="mr-bll__icono" :title="plegada ? 'Mostrar' : 'Plegar'" :aria-label="plegada ? 'Mostrar la bandeja' : 'Plegar la bandeja'" :aria-expanded="plegada ? 'false' : 'true'" @click="plegada = !plegada">{{ plegada ? "▸" : "▾" }}</button>
            </header>
            <div v-show="!plegada" class="mr-bll__cuerpo">
                <select v-if="cables.length > 1" class="mr-bll__cable" aria-label="Cable que llega" :value="cable?.cable_id" @change="cableElegido = Number($event.target.value)">
                    <option v-for="c in cables" :key="c.cable_id" :value="c.cable_id">{{ c.nombre }}</option>
                </select>
                <div v-if="error" class="mr-bll__no">{{ error }}</div>
                <div v-else-if="ducto && !cables.length" class="mr-bll__sub">Ningún cable llega a este site por un ducto.</div>
                <div v-else-if="!buffers" class="mr-bll__sub">Cargando hilos…</div>
                <div v-else-if="!buffers.length" class="mr-bll__sub">Este cable no tiene hilos registrados.</div>
                <template v-else>
                    <ul class="mr-bll__lista" aria-label="Buffers">
                        <li v-for="b in buffers" :key="b.tubo">
                            <button type="button" class="mr-bll__fila mr-bll__buffer" :data-tubo="b.tubo" :class="{ 'mr-bll__fila--sel': b.tubo === tubo }" :aria-pressed="b.tubo === tubo" @click="elegirBuffer(b.tubo)">
                                <span class="mr-bll__punto" :style="{ background: b.hex }"></span>
                                <span class="mr-bll__num">Buffer {{ b.tubo }} {{ b.nombre }}</span>
                                <span class="mr-bll__estado">{{ b.hilos.length }} hilos{{ b.colocados ? ` · ${b.colocados} con puerto` : "" }}</span>
                            </button>
                        </li>
                    </ul>
                    <div v-for="l in lotesVivos" :key="l.id" class="mr-bll__lote">
                        <span class="mr-bll__estado">Buffer {{ l.tubo }} en fila {{ l.fila }} ({{ l.ids.length }} hilos)</span>
                        <button type="button" class="mr-bll__liga" :disabled="ocupado" :aria-label="`Deshacer fila ${l.fila}`" @click="deshacerLote(l)">Deshacer fila</button>
                    </div>
                    <template v-if="actual">
                        <div class="mr-bll__rotulo">{{ tituloHilos(actual.tubo) }}</div>
                        <ul class="mr-bll__lista" :aria-label="tituloHilos(actual.tubo)">
                            <li v-for="h in actual.hilos" :key="h.hilo_id" class="mr-bll__renglon">
                                <button
                                    type="button"
                                    class="mr-bll__fila mr-bll__hilo"
                                    :class="{ 'mr-bll__fila--sel': h.hilo_id === elegidoId, 'mr-bll__hilo--puesto': h.colocado }"
                                    :data-hilo="h.numero"
                                    :data-hilo-id="h.hilo_id"
                                    :disabled="h.colocado || !hasEdit"
                                    :aria-pressed="h.hilo_id === elegidoId"
                                    @pointerdown="iniciarArrastre($event, h)"
                                    @click="tocarHilo(h)"
                                >
                                    <span class="mr-bll__punto" :style="{ background: h.hex }"></span>
                                    <span class="mr-bll__num">{{ h.numero }}</span>
                                    <span class="mr-bll__estado">{{ h.estado }}</span>
                                    <span v-if="h.puerto_id && conectorDePuerto(h.puerto_id)" class="mr-bll__conector" :style="{ background: colorDe(h.puerto_id) }">{{ textoConector(conectorDePuerto(h.puerto_id)) }}</span>
                                </button>
                                <button v-if="hasEdit && h.quitable" type="button" class="mr-bll__liga" :disabled="ocupado" :aria-label="`Deshacer hilo ${h.numero}`" @click="deshacer(h)">Deshacer</button>
                                <!-- #2178: pérdida de la fusión del pigtail; «estimada» hasta que alguien la capture -->
                                <label v-if="h.fusion_db !== null" class="mr-bll__fusion">
                                    Fusión
                                    <input
                                        type="number"
                                        inputmode="decimal"
                                        min="0"
                                        :max="FUSION_MAX_DB"
                                        step="0.01"
                                        class="mr-bll__db"
                                        :class="`mr-bll__db--${calidad(h.fusion_db)}`"
                                        :value="h.fusion_db.toFixed(2)"
                                        :disabled="!hasEdit || !h.quitable"
                                        :readonly="ocupado"
                                        :aria-label="`Pérdida de fusión del hilo ${h.numero} en dB`"
                                        :title="h.quitable ? 'Vacío vuelve al valor estimado' : 'Conexión del mapa anterior: no se captura desde aquí'"
                                        @change="guardarFusion(h, $event.target)"
                                    />
                                    dB
                                    <span v-if="h.estimada" class="mr-bll__est">estimada</span>
                                </label>
                            </li>
                        </ul>
                        <div v-if="hasEdit && !actual.colocados" class="mr-bll__colocar">
                            <button type="button" class="mr-bll__btn mr-bll__colocar-btn" :disabled="ocupado || !filaElegida" @click="colocarFila(filaElegida)">Colocar buffer</button>
                            <select v-if="libresDeFila.length" v-model.number="filaPedida" class="mr-bll__cable" aria-label="Fila donde colocar el buffer">
                                <option v-for="n in libresDeFila" :key="n" :value="n">en fila {{ n }}</option>
                            </select>
                            <span v-else class="mr-bll__sub">Sin fila de doce libre.</span>
                        </div>
                    </template>
                </template>
            </div>
            <footer v-show="!plegada" class="mr-bll__pie">
                <div v-if="suma" class="mr-bll__suma">{{ textoSumaFusiones(suma) }}</div>
                <div class="mr-bll__guia" :class="{ 'mr-bll__no': !!aviso }" role="status" aria-live="polite">{{ aviso || guia }}</div>
                <button v-if="hasEdit && cable" type="button" class="mr-bll__btn" @click="emit('completo', { cableId: cable.cable_id, entradaId: cable.entrada_id, nombre: cable.nombre, equipoId })">Conectar cable completo</button>
            </footer>
        </section>
        <div v-if="arrastre" class="mr-bll-fantasma" :style="{ left: `${arrastre.x + 10}px`, top: `${arrastre.y + 10}px` }">
            <span class="mr-bll__punto" :style="{ background: arrastre.hilo.hex }"></span> Hilo {{ arrastre.hilo.numero }} · buffer {{ arrastre.hilo.tubo }}
        </div>
    </Teleport>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue";
import { conectarTrasero, desasignarHilos, getHilosCable, getLineasDucto, guardarFusionHilo } from "../../helper/layers-request";
import { FUSION_MAX_DB, buffersDeBandeja, cableDeBandeja, filasLibres, lineasDeBandeja, colocarEnFila, conFusion, colocarEnPuerto, filasDeTraseros, leerFusion, lugaresDeFilas, pendientesDeLote, posicionBandeja, sumaFusiones, textoPuerto, textoSumaFusiones, tituloHilos } from "../../helper/bandejaLlegada";
import { calidadEmpalme } from "../../helper/banderasCaja";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";
import { conectorDePuerto, puertoEncendido } from "../../../../../composables/useRutasFijas";
import { colorRuta, textoConector } from "../../helper/trazoSite";
import { publicarHilos } from "../../../../../composables/useHilosPuerto";

const props = defineProps({
    siteId: { type: Number, required: true },
    // #2218: equipo junto al que va la columna.
    equipoId: { type: Number, required: true },
    // Último cable soltado sobre un equipo ({ cableId, tubo }); preselecciona.
    llegada: { type: Object, default: null },
    // #2175: ids de los puertos traseros de ese equipo.
    puertosTraseros: { type: Array, default: () => [] },
    hasEdit: { type: Boolean, default: false },
});
// «cambio» = se escribió (conectar o quitar): el lienzo relee lo suyo.
const emit = defineEmits(["completo", "cambio"]);

const hilosCable = shallowRef(null);
const ducto = shallowRef(null);
const error = ref("");
const aviso = ref("");
const tubo = ref(null);
const elegidoId = ref(null);
const ocupado = ref(false);

const plegada = ref(false);
const cableElegido = ref(props.llegada?.cableId ?? null);
const cables = computed(() => ducto.value?.cables ?? []);
const cable = computed(() => cableDeBandeja(cables.value, cableElegido.value, props.equipoId));
const buffers = computed(() => {
    if (!hilosCable.value || hilosCable.value.cableId !== cable.value?.cable_id) return null;
    return buffersDeBandeja(hilosCable.value.buffers, cable.value.conexiones, (n) => colorPorNumero(n).hex)
        .map((b) => ({ ...b, nombre: colorPorNumero(b.tubo).nombre ?? "" }));
});
const totalHilos = computed(() => (buffers.value ?? []).reduce((n, b) => n + b.hilos.length, 0));
const actual = computed(() => buffers.value?.find((b) => b.tubo === tubo.value) ?? null);
const elegido = computed(() => actual.value?.hilos.find((h) => h.hilo_id === elegidoId.value && !h.colocado) ?? null);
const guia = computed(() => {
    if (!props.hasEdit) return "Solo lectura: no tienes permiso para colocar hilos.";
    if (elegido.value) return `Hilo ${elegido.value.numero}: toca un puerto trasero del organizador.`;
    return actual.value ? "Arrastra un hilo a su puerto (o elígelo y toca el puerto), o usa «Colocar buffer»." : "Elige un buffer.";
});

const elegirBuffer = (n) => {
    tubo.value = n;
    elegidoId.value = null;
    aviso.value = "";
};
watch(elegidoId, () => (aviso.value = ""));

// ── #2178: pérdida de fusión por hilo ───────────────────────────────────────────────────────
const suma = computed(() => (buffers.value?.length ? sumaFusiones(buffers.value) : null));
const calidad = (db) => calidadEmpalme(db, ducto.value?.calidad_empalme_db);
// El campo no se deshabilita ni se redibuja al guardar: perdería el foco y la ventana se lo daría a «cerrar».
const guardarFusion = async (hilo, campo) => {
    if (ocupado.value) return;
    // Un número a medias («-», «1e») llega vacío: no se toma como «volver a estimada».
    const r = campo.validity.badInput ? leerFusion("x") : leerFusion(campo.value);
    const mostrar = (db) => (campo.value = db.toFixed(2));
    elegidoId.value = null;
    await nextTick();
    if (r.aviso) {
        mostrar(hilo.fusion_db);
        return (aviso.value = r.aviso);
    }
    if (r.db === null && hilo.estimada) return mostrar(hilo.fusion_db);
    ocupado.value = true;
    // #2179: lo capturado se ve ya en el campo y en el puerto. Volver a «estimada» espera la lectura (el valor lo calcula el servidor).
    const antes = ducto.value;
    if (r.db !== null) {
        turno++; // una lectura pedida antes ya no puede pisar lo capturado
        ponerDucto(conFusion(antes, hilo.hilo_id, r.db));
    }
    const res = await guardarFusionHilo(props.siteId, hilo.hilo_id, r.db);
    if (res.error) ponerDucto(antes);
    await releer();
    ocupado.value = false;
    mostrar(actual.value?.hilos.find((h) => h.hilo_id === hilo.hilo_id)?.fusion_db ?? hilo.fusion_db);
    aviso.value = res.error ?? "";
    if (!res.error) emit("cambio", { texto: r.db === null ? `Fusión del hilo ${hilo.numero} de vuelta a estimada.` : `Fusión del hilo ${hilo.numero}: ${r.db.toFixed(2)} dB.` });
};

// ── #2175: buffer completo en una fila, con un «Deshacer» por lote ──────────────────────────
const filas = computed(() => filasDeTraseros(props.puertosTraseros));
const lotes = ref([]); // { id, tubo, fila, pares }
const lotesVivos = computed(() =>
    lotes.value.map((l) => ({ ...l, ids: pendientesDeLote(l, buffers.value) })).filter((l) => l.ids.length)
);
const colocarFila = async (n) => {
    if (ocupado.value || !ducto.value) return;
    const buffer = actual.value;
    const r = colocarEnFila({ buffer, fila: filas.value[n - 1], traseros: ducto.value.traseros, cableId: cable.value.cable_id, entradaId: cable.value.entrada_id, equipoId: props.equipoId });
    elegidoId.value = null;
    await nextTick(); // el cambio de hilo elegido limpia el aviso: va antes de escribirlo
    if (r.aviso) return (aviso.value = r.aviso);
    ocupado.value = true;
    const res = await conectarTrasero(props.siteId, r.cuerpo);
    if (!res.error) lotes.value.push({ id: Date.now(), tubo: buffer.tubo, fila: n, pares: res.pares ?? [] });
    await releer();
    ocupado.value = false;
    if (res.error) return (aviso.value = res.error);
    aviso.value = "";
    emit("cambio", { texto: `Buffer ${buffer.tubo} colocado en la fila ${n} (${res.conectados} hilos).` });
};
const deshacerLote = async (lote) => {
    ocupado.value = true;
    const res = await desasignarHilos(props.siteId, lote.ids);
    await releer();
    ocupado.value = false;
    aviso.value = res.error ?? "";
    if (!res.error) emit("cambio", { texto: `Fila ${lote.fila} deshecha: buffer ${lote.tubo} fuera de sus puertos.` });
};

const libresDeFila = computed(() => filasLibres(filas.value, ducto.value?.traseros));
const filaPedida = ref(null);
const filaElegida = computed(() => (libresDeFila.value.includes(filaPedida.value) ? filaPedida.value : libresDeFila.value[0] ?? null));
watch(filaElegida, (n) => (filaPedida.value = n), { immediate: true });

// ── #2218: arrastrar un hilo hasta su puerto trasero ────────────────────────────────────────
const arrastre = ref(null);
let soltarOyentes = null;
let recienArrastrado = false;
const tocarHilo = (h) => {
    if (!recienArrastrado) elegidoId.value = h.hilo_id === elegidoId.value ? null : h.hilo_id;
};
const iniciarArrastre = (ev, hilo) => {
    if (!props.hasEdit || hilo.colocado || ocupado.value || ev.button !== 0) return;
    const x0 = ev.clientX, y0 = ev.clientY;
    soltarOyentes?.();
    const mover = (e) => {
        if (!arrastre.value && Math.hypot(e.clientX - x0, e.clientY - y0) < 6) return;
        arrastre.value = { hilo, x: e.clientX, y: e.clientY };
    };
    const fin = (e) => {
        const iba = !!arrastre.value;
        soltarOyentes();
        if (!iba || e.type !== "pointerup") return;
        recienArrastrado = true;
        setTimeout(() => (recienArrastrado = false), 0);
        const bajo = document.elementFromPoint(e.clientX, e.clientY);
        const puerto = bajo?.closest(".mr-puerto[id]");
        const equipo = puerto?.closest("[data-mr-equipo]");
        if (!equipo) return (aviso.value = "Suelta el hilo sobre un puerto trasero.");
        elegidoId.value = null;
        colocar(hilo, Number(puerto.id.split("-").pop()), Number(equipo.dataset.mrEquipo));
    };
    soltarOyentes = () => {
        window.removeEventListener("pointermove", mover, true);
        window.removeEventListener("pointerup", fin, true);
        window.removeEventListener("pointercancel", fin, true);
        arrastre.value = null;
    };
    window.addEventListener("pointermove", mover, true);
    window.addEventListener("pointerup", fin, true);
    window.addEventListener("pointercancel", fin, true);
};

let turno = 0;
let vivo = true;
// #2179: la bandeja (campo) y las placas (borde del puerto) salen de la misma lectura, en el mismo instante.
const ponerDucto = (d) => {
    if (!vivo || !d) return;
    ducto.value = d;
    publicarHilos(d.cables, d.calidad_empalme_db);
};
const releer = async () => {
    const mio = ++turno;
    const r = await getLineasDucto(props.siteId);
    if (mio !== turno) return;
    if (r) ponerDucto(r);
    else error.value = "No se pudo leer qué puertos están ocupados.";
};
const cargarHilos = async (id) => {
    hilosCable.value = null;
    error.value = aviso.value = "";
    elegidoId.value = null;
    lotes.value = [];
    tubo.value = props.llegada?.cableId === id ? props.llegada.tubo ?? null : null;
    if (!id) return;
    const h = await getHilosCable(id);
    if (id !== cable.value?.cable_id) return;
    if (!h) error.value = "No se pudieron cargar los hilos del cable.";
    hilosCable.value = h && { ...h, cableId: id };
};
watch(() => cable.value?.cable_id, cargarHilos);

/**
 * Toque en un puerto del lienzo. Devuelve true si la bandeja se lo queda (hay un hilo elegido): se coloca o se avisa.
 * `equipoId` = organizador dueño del puerto.
 */
const tocarPuerto = (puertoId, equipoId) => {
    if (!props.hasEdit || !elegido.value) return false;
    if (!ocupado.value) colocar(elegido.value, puertoId, equipoId);
    return true;
};
const colocar = async (hilo, puertoId, equipoId) => {
    if (ocupado.value || !ducto.value) return;
    const r = colocarEnPuerto({ hilo, puertoId, equipoId, traseros: ducto.value.traseros, cableId: cable.value.cable_id, entradaId: cable.value.entrada_id });
    await nextTick();
    if (r.aviso) return (aviso.value = r.aviso);
    ocupado.value = true;
    const res = await conectarTrasero(props.siteId, r.cuerpo);
    if (!res.error) elegidoId.value = null;
    await releer();
    ocupado.value = false;
    if (res.error) return (aviso.value = res.error);
    aviso.value = "";
    emit("cambio", { texto: `Hilo ${hilo.numero} del buffer ${hilo.tubo} colocado en ${textoPuerto(res.pares?.[0]?.puerto ?? "")}.` });
};
const deshacer = async (hilo) => {
    ocupado.value = true;
    const res = await desasignarHilos(props.siteId, [hilo.hilo_id]);
    await releer();
    ocupado.value = false;
    aviso.value = res.error ?? "";
    if (!res.error) emit("cambio", { texto: `Hilo ${hilo.numero} del buffer ${hilo.tubo} quitado de su puerto.` });
};

// Pegada a un lado del organizador; se reacomoda al mover o acercar el lienzo.
const lugar = ref({});
let cuadro = 0;
const etiquetas = ref([]);
/** #2175: caja del puerto si se ve en el lienzo (dibujado y sin nada encima fuera de su equipo). */
const cajaDePuerto = (equipo, id) => {
    const r = equipo.querySelector(`.mr-puerto[id$="-${id}"]`)?.getBoundingClientRect();
    if (!r?.width) return null;
    const encima = document.elementsFromPoint(r.left + r.width / 2, r.top + r.height / 2).find((e) => !e.closest(".mr-bll, .mr-bll-fila"));
    return encima && equipo.contains(encima) ? r : null;
};
const ubicarFilas = () => {
    const equipo = document.querySelector(`[data-mr-equipo="${props.equipoId}"]`);
    etiquetas.value = equipo ? lugaresDeFilas(filas.value.map((f) => ({ n: f.n, cajas: f.puertoIds.map((id) => cajaDePuerto(equipo, id)) }))) : [];
};
// ── #2218: líneas hilo → puerto ─────────────────────────────────────────────────────────────
const lineas = shallowRef([]);
const recorte = ref("none");
const seccion = ref(null);
const colorDe = (puertoId) => colorRuta(conectorDePuerto(puertoId));
const ubicarLineas = () => {
    const equipo = document.querySelector(`[data-mr-equipo="${props.equipoId}"]`);
    const lienzo = equipo?.closest(".map-workspace-container");
    const panel = seccion.value;
    if (!lienzo || !panel || !buffers.value || plegada.value) return (lineas.value = []);
    const cajas = (nodos, id) => Object.fromEntries([...nodos].map((n) => [id(n), n.getBoundingClientRect()]).filter(([, c]) => c.width));
    const ids = new Set(buffers.value.flatMap((b) => b.hilos).map((h) => h.puerto_id).filter(Boolean));
    const puertos = cajas([...lienzo.querySelectorAll(".mr-puerto[id]")].filter((n) => ids.has(Number(n.id.split("-").pop()))), (n) => Number(n.id.split("-").pop()));
    lineas.value = lineasDeBandeja({
        buffers: buffers.value, tubo: tubo.value, puertos,
        renglones: cajas(panel.querySelectorAll("[data-hilo-id]"), (n) => Number(n.dataset.hiloId)),
        cabeceras: cajas(panel.querySelectorAll("[data-tubo]"), (n) => Number(n.dataset.tubo)),
        cuerpo: panel.querySelector(".mr-bll__cuerpo")?.getBoundingClientRect(),
        equipo: equipo.getBoundingClientRect(),
    });
    // No se dibuja encima de la cabecera ni de la barra de herramientas del diálogo.
    const arriba = lienzo.closest(".q-layout")?.querySelector(".q-header")?.getBoundingClientRect().bottom ?? 0;
    recorte.value = `inset(${Math.max(0, Math.round(arriba))}px 0 0 0)`;
};
const ubicar = () => {
    cuadro = 0;
    ubicarFilas();
    const r = document.querySelector(`[data-mr-equipo="${props.equipoId}"]`)?.getBoundingClientRect();
    const p = posicionBandeja(r, { ancho: window.innerWidth, alto: window.innerHeight });
    lugar.value = { left: `${p.left}px`, top: `${p.top}px`, maxHeight: `calc(100vh - ${p.top + 12}px)` };
    nextTick(ubicarLineas); // la bandeja ya está en su lugar
};
let despues = 0;
const pedirUbicar = (e) => {
    if (e?.type === "pointermove" && !e.buttons) return;
    // Desplazar la lista de la bandeja solo mueve los renglones.
    if (e?.target?.closest?.(".mr-bll")) return void requestAnimationFrame(ubicarLineas);
    if (!cuadro) cuadro = requestAnimationFrame(ubicar);
    // #2175: cambiar de cara o acercar vuelve a dibujar los puertos un momento después.
    clearTimeout(despues);
    despues = setTimeout(() => (ubicarFilas(), ubicarLineas()), 350);
};
const EVENTOS = ["resize", "wheel", "pointerup", "pointermove", "scroll"];
// El zoom y el desplazamiento por botones o minimapa solo cambian el estilo del lienzo.
let observador = null;

watch([filas, buffers, plegada, tubo, () => props.equipoId], () => pedirUbicar(), { flush: "post" });
watch(
    () => props.llegada,
    (l) => {
        if (!l) return;
        plegada.value = false;
        cableElegido.value = l.cableId;
        if (hilosCable.value?.cableId === l.cableId && l.tubo) elegirBuffer(l.tubo);
        releer();
    }
);
onMounted(() => {
    EVENTOS.forEach((e) => window.addEventListener(e, pedirUbicar, { capture: true, passive: true }));
    const lienzo = document.querySelector(".map-workspace-container");
    if (lienzo) {
        observador = new MutationObserver(() => pedirUbicar());
        observador.observe(lienzo, { attributes: true, attributeFilter: ["style"] });
    }
    ubicar();
    releer();
});
onBeforeUnmount(() => {
    soltarOyentes?.();
    observador?.disconnect();
    vivo = false;
    EVENTOS.forEach((e) => window.removeEventListener(e, pedirUbicar, { capture: true }));
    cancelAnimationFrame(cuadro);
    clearTimeout(despues);
});

defineExpose({ tocarPuerto, releer });
</script>

<style>
.mr-bll { --bll-bg: #fff; --bll-fg: #1e1e1e; --bll-sub: #555; --bll-borde: #0003; --bll-sel: #e3f2fd; --bll-no: #b71c1c;
    position: fixed; z-index: 6600; width: 250px; display: flex; flex-direction: column; overflow: hidden;
    background: var(--bll-bg); color: var(--bll-fg); border: 1px solid var(--bll-borde); border-radius: 8px; box-shadow: 0 8px 28px #0006; }
.body--dark .mr-bll, [data-layout-mode="dark"] .mr-bll { --bll-bg: #1e1e1e; --bll-fg: #eee; --bll-sub: #bbb; --bll-borde: #fff3; --bll-sel: #0d3c61; --bll-no: #ef9a9a; }
.mr-bll__cab { display: flex; align-items: center; gap: 6px; padding: 6px 6px 6px 10px; background: #1e88e5; color: #fff; }
.mr-bll__titulo { flex: 1; min-width: 0; display: flex; flex-direction: column; font-size: 13px; }
.mr-bll__troncal { font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mr-bll__cable { width: 100%; min-height: 28px; margin-bottom: 4px; background: var(--bll-bg); color: var(--bll-fg); border: 1px solid var(--bll-borde); border-radius: 4px; font-size: 12px; }
.mr-bll__colocar { display: flex; align-items: center; gap: 6px; margin-top: 6px; }
.mr-bll__colocar .mr-bll__cable { margin: 0; flex: 1; }
.mr-bll__colocar-btn { flex: none; padding: 0 10px; font-weight: 600; }
.mr-bll__colocar-btn:disabled { opacity: 0.5; cursor: default; }
.mr-bll__hilo:not(:disabled) { cursor: grab; touch-action: none; }
.mr-bll-lineas { position: fixed; inset: 0; width: 100vw; height: 100vh; z-index: 6580; pointer-events: none; }
.mr-bll-lineas path { fill: none; stroke-linejoin: round; }
.mr-bll-lineas__borde { stroke-width: 4; opacity: 0.75; }
.mr-bll-lineas__hilo { stroke-width: 1.8; }
.mr-bll-lineas__on .mr-bll-lineas__borde { stroke-width: 7; opacity: 1; }
.mr-bll-lineas__hormigas { stroke: #111; stroke-width: 2; stroke-dasharray: 6 10; animation: mr-hormigas 0.8s linear infinite; }
[data-layout-mode="dark"] .mr-bll-lineas__hormigas { stroke: #fff; }
@media (prefers-reduced-motion: reduce) { .mr-bll-lineas__hormigas { animation: none; } }
.mr-bll__conector { flex: none; padding: 0 4px; border-radius: 3px; color: #fff; font-size: 10px; font-weight: 700; }
.mr-bll-fantasma { position: fixed; z-index: 6700; pointer-events: none; display: flex; align-items: center; gap: 6px; padding: 4px 8px; background: #1e88e5; color: #fff; border-radius: 4px; font-size: 12px; font-weight: 600; box-shadow: 0 4px 12px #0006; }
.mr-bll__icono { background: none; border: 0; color: #fff; cursor: pointer; font-size: 15px; min-width: 28px; min-height: 28px; }
.mr-bll__cuerpo { overflow-y: auto; padding: 6px; font-size: 13px; min-height: 0; }
.mr-bll__lista { margin: 0; padding: 0; list-style: none; }
.mr-bll__rotulo { margin: 8px 4px 2px; font-weight: 600; font-size: 12px; color: var(--bll-sub); }
.mr-bll__renglon { display: flex; flex-wrap: wrap; align-items: center; column-gap: 4px; }
.mr-bll__fusion { display: flex; align-items: center; gap: 4px; width: 100%; margin: 0; padding: 0 6px 4px 26px; font-size: 12px; font-weight: 400; color: var(--bll-sub); }
.mr-bll__db { width: 62px; min-height: 24px; padding: 1px 4px; background: var(--bll-bg); color: var(--bll-fg); border: 2px solid var(--bll-borde); border-radius: 4px; font-size: 12px; font-variant-numeric: tabular-nums; }
.mr-bll__db--buena { border-color: #2e7d32; }
.mr-bll__db--regular { border-color: #f9a825; }
.mr-bll__db--mala { border-color: #c62828; }
.mr-bll__est { font-style: italic; }
.mr-bll__suma { font-size: 12px; font-weight: 600; }
.mr-bll__fila { flex: 1; display: flex; align-items: center; gap: 8px; width: 100%; min-height: 28px; padding: 2px 6px; background: none; border: 1px solid transparent; border-radius: 4px; color: var(--bll-fg); font-size: 13px; text-align: left; cursor: pointer; }
.mr-bll__fila:hover:not(:disabled) { border-color: var(--bll-borde); }
.mr-bll__fila--sel { background: var(--bll-sel); border-color: #1e88e5 !important; }
.mr-bll__fila:disabled { cursor: default; }
.mr-bll__hilo--puesto { opacity: 0.5; }
.mr-bll__punto { flex: none; width: 12px; height: 12px; border-radius: 50%; border: 1px solid #fff; box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.6); }
.mr-bll__num { min-width: 18px; font-weight: 600; font-variant-numeric: tabular-nums; }
.mr-bll__estado { color: var(--bll-sub); font-size: 12px; }
.mr-bll__liga { flex: none; min-height: 24px; background: none; border: 0; padding: 2px 4px; color: #1e88e5; font-size: 12px; font-weight: 600; text-decoration: underline; cursor: pointer; }
.mr-bll__pie { display: flex; flex-direction: column; gap: 6px; padding: 6px 10px 8px; border-top: 1px solid var(--bll-borde); }
.mr-bll__guia, .mr-bll__sub { font-size: 12px; color: var(--bll-sub); }
.mr-bll .mr-bll__no { color: var(--bll-no); font-weight: 600; }
.mr-bll__lote { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 4px 6px 0; }
.mr-bll-fila { position: fixed; z-index: 6590; width: 42px; height: 20px; padding: 0; background: #1565c0; color: #fff; border: 1px solid #fff; border-radius: 4px; font-size: 11px; font-weight: 600; line-height: 18px; white-space: nowrap; cursor: pointer; box-shadow: 0 1px 4px #0006; }
.mr-bll-fila:hover:not(:disabled) { background: #0d47a1; }
.mr-bll-fila:disabled { cursor: default; opacity: 0.6; }
.mr-bll__btn { background: none; color: var(--bll-fg); border: 1px solid var(--bll-borde); border-radius: 4px; min-height: 28px; font-size: 13px; cursor: pointer; }
</style>
