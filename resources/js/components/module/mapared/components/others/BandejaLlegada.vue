<template>
    <!-- #2164/#2218: columna fija «Bandeja de llegada» (vista Atrás): hilo por hilo (arrastrar o tocar) o un buffer por fila. -->
    <Teleport to="body">
        <!-- #2218: líneas hilo → puerto. Borde = color del conector (verde APC, azul UPC); centro = color del hilo. -->
        <svg v-if="!plegada && (lineas.length || trazoCable)" class="mr-bll-lineas" :style="{ clipPath: recorte }" aria-hidden="true">
            <!-- #3040: cable que baja del ducto a la bandeja; con ruta encendida lleva hormigas. -->
            <g v-if="trazoCable" data-cable-bandeja :class="{ 'mr-bll-lineas__on': cableEncendido }">
                <path :d="trazoCable.d" class="mr-bll-lineas__cable-borde" />
                <path :d="trazoCable.d" class="mr-bll-lineas__cable" />
                <path v-if="cableEncendido" :d="trazoCable.d" class="mr-bll-lineas__hormigas" />
            </g>
            <g v-for="l in lineas" :key="l.clave" :data-linea-bandeja="l.clave" :class="{ 'mr-bll-lineas__on': l.puertos.some(puertoEncendido) }">
                <path :d="l.d" class="mr-bll-lineas__borde" :style="{ stroke: colorDe(l.puertos[0]) }" />
                <path :d="l.d" class="mr-bll-lineas__hilo" :style="{ stroke: l.hex }" />
                <path v-if="l.puertos.some(puertoEncendido)" :d="l.d" class="mr-bll-lineas__hormigas" />
            </g>
        </svg>
        <!-- #2175: «fila N» a la izquierda de cada fila de doce puertos traseros: coloca el buffer elegido -->
        <template v-if="hasEdit && actual && !plegada && modo === 'b' && !actual.colocados">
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
                <strong class="mr-bll__titulo">Bandeja de llegada</strong>
                <button type="button" class="mr-bll__icono" :title="plegada ? 'Mostrar' : 'Plegar'" :aria-label="plegada ? 'Mostrar la bandeja' : 'Plegar la bandeja'" :aria-expanded="plegada ? 'false' : 'true'" @click="plegada = !plegada">{{ plegada ? "▸" : "▾" }}</button>
            </header>
            <div v-show="!plegada" class="mr-bll__cuerpo">
                <div v-if="cable" class="mr-bll__troncal" :title="cable.nombre">{{ cable.nombre }}{{ totalHilos ? ` · ${totalHilos} hilos` : "" }}</div>
                <select v-if="cables.length > 1" class="mr-bll__cable" aria-label="Cable que llega" :value="cable?.cable_id" @change="cableElegido = Number($event.target.value)">
                    <option v-for="c in cables" :key="c.cable_id" :value="c.cable_id">{{ c.nombre }}</option>
                </select>
                <div v-if="error" class="mr-bll__no">{{ error }}</div>
                <div v-else-if="ducto && !cables.length" class="mr-bll__sub">Ningún cable llega a este site por un ducto.</div>
                <div v-else-if="!buffers" class="mr-bll__sub">Cargando hilos…</div>
                <div v-else-if="!buffers.length" class="mr-bll__sub">Este cable no tiene hilos registrados.</div>
                <template v-else>
                    <!-- #2503: solo dos puntos. B = buffer a una fila; H = hilo a un puerto. -->
                    <div class="mr-bll__modos" role="group" aria-label="Qué llevar al ODF">
                        <button type="button" class="mr-bll__modo" :class="{ 'mr-bll__modo--on': modo === 'b' }" data-modo="b" :aria-pressed="modo === 'b'" title="Llevar un buffer a una fila" aria-label="Buffer" @click="elegirModo('b')">B</button>
                        <button type="button" class="mr-bll__modo" :class="{ 'mr-bll__modo--on': modo === 'h' }" data-modo="h" :aria-pressed="modo === 'h'" title="Llevar un hilo a un puerto" aria-label="Hilo" @click="elegirModo('h')">H</button>
                    </div>
                    <ul class="mr-bll__buffers" aria-label="Buffers">
                        <li v-for="b in buffers" :key="b.tubo">
                            <button type="button" class="mr-bll__buf" :data-tubo="b.tubo" :class="{ 'mr-bll__buf--sel': b.tubo === tubo }" :aria-pressed="b.tubo === tubo" :title="`Buffer ${b.tubo} ${b.nombre} · ${b.hilos.length} hilos${b.colocados ? ` · ${b.colocados} con puerto` : ''}`" @click="elegirBuffer(b.tubo)">
                                <span class="mr-bll__punto" :style="{ background: b.hex }"></span>B{{ b.tubo }}
                            </button>
                        </li>
                    </ul>
                    <div v-if="deshacerUltimo" class="mr-bll__lote" data-deshacer-6s>
                        <span class="mr-bll__estado">{{ deshacerUltimo.texto }}</span>
                        <button type="button" class="mr-bll__liga" :disabled="ocupado" @click="deshacerUltimoAhora">Deshacer</button>
                    </div>
                    <template v-if="actual && modo === 'h'">
                        <div class="mr-bll__rotulo">{{ tituloHilos(actual.tubo) }}</div>
                        <ul class="mr-bll__hilos" :aria-label="tituloHilos(actual.tubo)">
                            <li v-for="h in actual.hilos" :key="h.hilo_id">
                                <button
                                    type="button"
                                    class="mr-bll__hp"
                                    :class="{ 'mr-bll__hp--sel': h.hilo_id === elegidoId, 'mr-bll__hp--puesto': h.colocado, 'mr-bll__hp--ruta': hiloEncendido(h) }"
                                    :style="{ background: h.hex }"
                                    :data-hilo="h.numero"
                                    :data-hilo-id="h.hilo_id"
                                    :disabled="h.colocado || !hasEdit"
                                    :title="`Hilo ${h.numero} · ${h.estado}`"
                                    :aria-label="`Hilo ${h.numero}`"
                                    :aria-pressed="h.hilo_id === elegidoId"
                                    @pointerdown="iniciarArrastre($event, h)"
                                    @click="tocarHilo(h)"
                                ></button>
                            </li>
                        </ul>
                    </template>
                    <template v-if="actual">
                        <!-- Hilos con puerto: una línea cada uno (pérdida de fusión: gris = estimada, negro = medida). -->
                        <ul v-if="puestos.length" class="mr-bll__puestos" aria-label="Hilos conectados">
                            <li v-for="h in puestos" :key="h.hilo_id" class="mr-bll__puesto">
                                <span class="mr-bll__punto" :style="{ background: h.hex }"></span>
                                <span class="mr-bll__num">{{ h.numero }}</span>
                                <span v-if="h.puerto_id && conectorDePuerto(h.puerto_id)" class="mr-bll__conector" :style="{ background: colorDe(h.puerto_id) }">{{ textoConector(conectorDePuerto(h.puerto_id)) }}</span>
                                <input
                                    v-if="h.fusion_db !== null"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    :max="FUSION_MAX_DB"
                                    step="0.01"
                                    class="mr-bll__db"
                                    :class="[`mr-bll__db--${calidad(h.fusion_db)}`, h.estimada ? 'mr-bll__db--est' : 'mr-bll__db--med']"
                                    :value="h.fusion_db.toFixed(2)"
                                    :disabled="!hasEdit || !h.quitable"
                                    :readonly="ocupado"
                                    :aria-label="`Pérdida de fusión del hilo ${h.numero} en dB`"
                                    :title="h.estimada ? 'Estimada (gris). Vacío vuelve al valor estimado' : 'Medida (negro)'"
                                    @change="guardarFusion(h, $event.target)"
                                />
                                <span v-if="h.fusion_db !== null" class="mr-bll__estado">dB</span>
                                <button v-if="hasEdit && h.quitable" type="button" class="mr-bll__liga" :disabled="ocupado" :aria-label="`Deshacer hilo ${h.numero}`" @click="deshacer(h)">✕</button>
                            </li>
                        </ul>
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
import { FUSION_MAX_DB, buffersDeBandeja, cableDeBandeja, filasLibres, lineasDeBandeja, trazoCableABandeja, colocarEnFila, conFusion, colocarEnPuerto, filasDeTraseros, leerFusion, lugaresDeFilas, pendientesDeLote, posicionBandeja, sumaFusiones, textoPuerto, textoSumaFusiones, tituloHilos } from "../../helper/bandejaLlegada";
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
    if (elegido.value) return `Hilo ${elegido.value.numero}: suéltalo en el puerto que brilla.`;
    if (!actual.value) return "Elige un buffer.";
    return modo.value === "h" ? "Elige un hilo y suéltalo en un puerto del ODF." : modo.value === "b" ? "Toca la fila del ODF donde va el buffer." : "Toca B (buffer) o H (hilo).";
});

// #2503: «B» lleva un buffer a una fila; «H» lleva un hilo a un puerto.
const modo = ref(null);
const elegirModo = (m) => {
    modo.value = modo.value === m ? null : m;
    elegidoId.value = null;
    aviso.value = "";
    if (modo.value && !tubo.value && buffers.value?.length) tubo.value = buffers.value[0].tubo;
};
const puestos = computed(() => (actual.value?.hilos ?? []).filter((h) => h.colocado));
const hiloEncendido = (h) => !!h.puerto_id && puertoEncendido(h.puerto_id);
// Deshacer de 6 s de lo último que se colocó (fila o hilo).
const deshacerUltimo = ref(null);
let relojDeshacer = 0;
const recordarUltimo = (ids, texto) => {
    clearTimeout(relojDeshacer);
    deshacerUltimo.value = ids.length ? { ids, texto } : null;
    relojDeshacer = setTimeout(() => (deshacerUltimo.value = null), 6000);
};
const deshacerUltimoAhora = async () => {
    const u = deshacerUltimo.value;
    if (!u || ocupado.value) return;
    clearTimeout(relojDeshacer);
    deshacerUltimo.value = null;
    ocupado.value = true;
    const res = await desasignarHilos(props.siteId, u.ids);
    await releer();
    ocupado.value = false;
    aviso.value = res.error ?? "";
    if (!res.error) emit("cambio", { texto: `Deshecho: ${u.texto}.` });
};
// Puertos traseros libres que brillan cuando hay un hilo elegido (halo azul).
watch([elegido, ducto], () => {
    document.querySelectorAll(".mr-puerto--bll-destino").forEach((n) => n.classList.remove("mr-puerto--bll-destino"));
    if (!elegido.value) return;
    (ducto.value?.traseros ?? []).filter((p) => !p.ocupado).forEach((p) => document.querySelector(`[data-mr-equipo="${props.equipoId}"] .mr-puerto[id$="-${p.id}"]`)?.classList.add("mr-puerto--bll-destino"));
}, { flush: "post" });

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
    if (!res.error) {
        lotes.value.push({ id: Date.now(), tubo: buffer.tubo, fila: n, pares: res.pares ?? [] });
        recordarUltimo((res.pares ?? []).map((p) => p.hilo_id), `B${buffer.tubo} en fila ${n}`);
    }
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
    if (!res.error) {
        elegidoId.value = null;
        recordarUltimo(res.pares?.map((p) => p.hilo_id).filter(Boolean).length ? res.pares.map((p) => p.hilo_id) : [hilo.hilo_id], `hilo ${hilo.numero} del B${hilo.tubo}`);
    }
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
// #2590: mover o acercar la vista no cambia qué tapa a un puerto (todo el lienzo se mueve junto): durante el gesto
// (mr-paneando) un puerto que ya se veía no repite elementsFromPoint, que en Atrás costaba cientos de ms por cuadro.
// #2590 paso 8: se recuerda también el «no se ve» (puerto tapado): antes solo se guardaba el «sí» y cada puerto tapado
// repetía elementsFromPoint en cada cuadro del arrastre (~670 ms por arrastre en Atrás, perfil de CPU).
const puertosVistos = new Map(); // puerto_id → se ve (true/false) en la última medida fuera del gesto
// #2590 paso 5: durante el gesto todo el lienzo se mueve y escala junto, así que la caja de un puerto sale de su
// última medida real y de la caja actual del equipo (una medida por cuadro en lugar de una por puerto). Fuera del
// gesto se mide de verdad y se renueva la foto; al soltar, `despues` vuelve a medir todo.
const fotos = new Map(); // puerto_id → { r, eq } (caja del puerto y del equipo en la misma medida)
const enGesto = (nodo) => !!nodo?.closest(".mr-paneando");
const trasladar = ({ r, eq }, ahora) => {
    const kx = ahora.width / eq.width, ky = ahora.height / eq.height;
    return new DOMRect(ahora.left + (r.left - eq.left) * kx, ahora.top + (r.top - eq.top) * ky, r.width * kx, r.height * ky);
};
/** Caja de un puerto: derivada de su foto durante el gesto, medida (y fotografiada) fuera de él. */
// #2600: también se fotografía el «sin caja» (puerto sin dibujar): antes nunca tenía foto y, en Atrás, obligaba a
// medir todos los puertos en cada cuadro del gesto.
const deFotoDe = (id, eq) => {
    const f = fotos.get(id);
    return f.r ? trasladar(f, eq) : null;
};
const cajaMedida = (nodo, id, equipo, eq) => {
    if (enGesto(equipo) && fotos.has(id) && eq?.width) return deFotoDe(id, eq);
    const r = (nodo ?? equipo.querySelector(`.mr-puerto[id$="-${id}"]`))?.getBoundingClientRect();
    if (eq?.width) fotos.set(id, { r: r?.width ? r : null, eq });
    return r;
};
const cajaDePuerto = (equipo, id, eq = equipo.getBoundingClientRect()) => {
    const r = cajaMedida(null, id, equipo, eq);
    if (!r?.width) return null;
    const cx = r.left + r.width / 2, cy = r.top + r.height / 2;
    // Fuera de la ventana elementsFromPoint no devuelve nada: mismo resultado sin preguntar.
    if (cx < 0 || cy < 0 || cx > window.innerWidth || cy > window.innerHeight) return null;
    if (puertosVistos.has(id) && equipo.closest(".mr-paneando")) return puertosVistos.get(id) ? r : null;
    const visto = cajaVisible(equipo, cx, cy);
    puertosVistos.set(id, visto);
    return visto ? r : null;
};
const cajaVisible = (equipo, x, y) => {
    const encima = document.elementsFromPoint(x, y).find((e) => !e.closest(".mr-bll, .mr-bll-fila"));
    return !!encima && equipo.contains(encima);
};
const ubicarFilas = () => {
    const equipo = document.querySelector(`[data-mr-equipo="${props.equipoId}"]`);
    const eq = equipo?.getBoundingClientRect();
    etiquetas.value = equipo ? lugaresDeFilas(filas.value.map((f) => ({ n: f.n, cajas: f.puertoIds.map((id) => cajaDePuerto(equipo, id, eq)) }))) : [];
    return eq;
};
// ── #2218: líneas hilo → puerto ─────────────────────────────────────────────────────────────
const lineas = shallowRef([]);
const recorte = ref("none");
const trazoCable = shallowRef(null); // #3040
const cableEncendido = computed(() => (buffers.value ?? []).some((b) => b.hilos.some((h) => h.puerto_id && puertoEncendido(h.puerto_id))));
const seccion = ref(null);
const colorDe = (puertoId) => colorRuta(conectorDePuerto(puertoId));
// #2626: `ubicar` pasa la caja del equipo que ya midió en el cuadro (el lugar de la bandeja no la cambia).
const ubicarLineas = (eqDelCuadro = null) => {
    const equipo = document.querySelector(`[data-mr-equipo="${props.equipoId}"]`);
    const lienzo = equipo?.closest(".map-workspace-container");
    const panel = seccion.value;
    if (!lienzo || !panel || !buffers.value || plegada.value) return ((lineas.value = []), (trazoCable.value = null));
    const cajas = (nodos, id) => Object.fromEntries([...nodos].map((n) => [id(n), n.getBoundingClientRect()]).filter(([, c]) => c.width));
    const ids = new Set(buffers.value.flatMap((b) => b.hilos).map((h) => h.puerto_id).filter(Boolean));
    const eq = eqDelCuadro ?? equipo.getBoundingClientRect();
    // #2590: en el gesto, si todos los puertos tienen foto no se recorre el lienzo ni se mide cada uno.
    const deFoto = enGesto(lienzo) && eq.width && [...ids].every((id) => fotos.has(id));
    const puertos = deFoto
        ? Object.fromEntries([...ids].map((id) => [id, deFotoDe(id, eq)]).filter(([, c]) => c?.width))
        : Object.fromEntries([...lienzo.querySelectorAll(".mr-puerto[id]")]
            .map((n) => [Number(n.id.split("-").pop()), n])
            .filter(([id]) => ids.has(id))
            .map(([id, n]) => [id, cajaMedida(n, id, equipo, eq)])
            .filter(([, c]) => c?.width));
    // #2600: un puerto que no está en el lienzo queda con foto vacía (no se vuelve a buscar durante el gesto).
    if (!deFoto && eq.width) ids.forEach((id) => id in puertos || fotos.set(id, { r: null, eq }));
    lineas.value = lineasDeBandeja({
        buffers: buffers.value, tubo: tubo.value, puertos,
        ...cajasDelPanel(panel, enGesto(lienzo), cajas),
        equipo: eq,
    });
    // #3040: línea visible del cable en el ducto (la segunda del grupo; la primera es la zona de toque transparente).
    const lc = cable.value ? [...document.querySelectorAll(`[data-cable="${cable.value.cable_id}"] line`)].find((n) => n.getAttribute("stroke") !== "transparent") : null;
    trazoCable.value = trazoCableABandeja(lc?.getBoundingClientRect(), panel.querySelector(".mr-bll__cab")?.getBoundingClientRect());
    // No se dibuja encima de la cabecera ni de la barra de herramientas del diálogo.
    const arriba = fotoPanel && enGesto(lienzo) ? fotoPanel.arriba
        : (lienzo.closest(".q-layout")?.querySelector(".q-header")?.getBoundingClientRect().bottom ?? 0);
    if (fotoPanel) fotoPanel.arriba = arriba;
    recorte.value = `inset(${Math.max(0, Math.round(arriba))}px 0 0 0)`;
};
// #2626: en Atrás, cada cuadro del arrastre medía cada renglón y cabecera de la bandeja (~811 getBoundingClientRect
// contra ~115 en Frente). Durante el gesto la bandeja solo se traslada completa (su lugar sigue al equipo), así que
// renglones y cabeceras salen de su última medida real más lo que se movió el cuerpo (una medida por cuadro). Fuera
// del gesto, o si cambian los renglones, se mide todo y se renueva la foto. Desplazar la lista la invalida.
let fotoPanel = null; // { claves, cuerpo, renglones, cabeceras, arriba }
const desplazarCaja = (c, dx, dy) => new DOMRect(c.left + dx, c.top + dy, c.width, c.height);
const cajasDelPanel = (panel, gesto, cajas) => {
    const nodosR = panel.querySelectorAll("[data-hilo-id]");
    const nodosC = panel.querySelectorAll("[data-tubo]");
    const claves = [...nodosR].map((n) => n.dataset.hiloId).join() + "|" + [...nodosC].map((n) => n.dataset.tubo).join();
    const cuerpo = panel.querySelector(".mr-bll__cuerpo")?.getBoundingClientRect();
    if (gesto && fotoPanel?.claves === claves && fotoPanel.cuerpo && cuerpo) {
        const dx = cuerpo.left - fotoPanel.cuerpo.left, dy = cuerpo.top - fotoPanel.cuerpo.top;
        const mueve = (o) => Object.fromEntries(Object.entries(o).map(([k, c]) => [k, desplazarCaja(c, dx, dy)]));
        return { renglones: mueve(fotoPanel.renglones), cabeceras: mueve(fotoPanel.cabeceras), cuerpo };
    }
    const renglones = cajas(nodosR, (n) => Number(n.dataset.hiloId));
    const cabeceras = cajas(nodosC, (n) => Number(n.dataset.tubo));
    fotoPanel = cuerpo ? { claves, cuerpo, renglones, cabeceras, arriba: fotoPanel?.arriba ?? 0 } : null;
    return { renglones, cabeceras, cuerpo };
};
const ubicar = () => {
    cuadro = 0;
    const r = ubicarFilas(); // #2626: una sola medida del equipo por cuadro
    const p = posicionBandeja(r, { ancho: window.innerWidth, alto: window.innerHeight }, 6, 190);
    lugar.value = { left: `${p.left}px`, top: `${p.top}px`, maxHeight: `calc(100vh - ${p.top + 12}px)` };
    nextTick(() => ubicarLineas(r?.width ? r : null)); // la bandeja ya está en su lugar
};
let despues = 0;
// #2627: la rueda se escucha en captura, antes que el zoom del lienzo; si pedía su cuadro aquí, medía el equipo sin el
// zoom nuevo y las líneas quedaban un cuadro atrás. Ahora solo deja el aviso y ubica al ver el cambio de estilo que
// aplica el zoom (MutationObserver, mismo cuadro, antes de pintar). Si la rueda no cambió el zoom, no hay nada que mover.
let ruedaPendiente = false;
let enRueda = false; // #4410: hay una rueda en curso (hasta que el temporizador de 350 ms mide y muestra todo)
// #4410: mientras dura la rueda no se miden puertos, renglones ni líneas (en Atrás cada cuadro forzaba un layout extra
// tras el zoom): se oculta lo anclado (líneas y botones de renglón) y solo se sigue el lugar de la bandeja. Al soltar,
// el `setTimeout` de 350 ms de `pedirUbicar` mide todo y lo vuelve a mostrar. Reversa: volver a llamar `ubicar()` aquí.
const anclados = (visible) => document.querySelectorAll(".mr-bll-lineas, .mr-bll-fila").forEach((n) => (n.style.visibility = visible ? "" : "hidden"));
const trasEstilo = () => {
    if (!enRueda) return pedirUbicar();
    ruedaPendiente = false;
    cancelAnimationFrame(cuadro);
    cuadro = 0;
    anclados(false);
    const equipo = document.querySelector(`[data-mr-equipo="${props.equipoId}"]`);
    const r = equipo?.getBoundingClientRect();
    const p = posicionBandeja(r, { ancho: window.innerWidth, alto: window.innerHeight }, 6, 190);
    lugar.value = { left: `${p.left}px`, top: `${p.top}px`, maxHeight: `calc(100vh - ${p.top + 12}px)` };
};
const pedirUbicar = (e) => {
    if (e?.type === "pointermove" && !e.buttons) return;
    if (e?.type === "wheel" && !e.target?.closest?.(".mr-bll")) {
        ruedaPendiente = enRueda = true;
        clearTimeout(despues);
        despues = setTimeout(() => ((ruedaPendiente = enRueda = false), ubicarFilas(), ubicarLineas(), anclados(true)), 350);
        return;
    }
    // Desplazar la lista de la bandeja solo mueve los renglones.
    if (e?.target?.closest?.(".mr-bll")) return void ((fotoPanel = null), requestAnimationFrame(() => ubicarLineas()));
    if (!cuadro) cuadro = requestAnimationFrame(ubicar);
    // #2175: cambiar de cara o acercar vuelve a dibujar los puertos un momento después.
    clearTimeout(despues);
    despues = setTimeout(() => ((enRueda = false), ubicarFilas(), ubicarLineas(), anclados(true)), 350);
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
        observador = new MutationObserver(trasEstilo);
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
    clearTimeout(relojDeshacer);
    document.querySelectorAll(".mr-puerto--bll-destino").forEach((n) => n.classList.remove("mr-puerto--bll-destino"));
});

defineExpose({ tocarPuerto, releer });
</script>

<style>
.mr-bll { --bll-bg: #fff; --bll-fg: #1e1e1e; --bll-sub: #555; --bll-borde: #0003; --bll-sel: #e3f2fd; --bll-no: #b71c1c;
    position: fixed; z-index: 6600; width: 190px; display: flex; flex-direction: column; overflow: hidden;
    background: var(--bll-bg); color: var(--bll-fg); border: 1px solid var(--bll-borde); border-radius: 8px; box-shadow: 0 8px 28px #0006; }
.body--dark .mr-bll, [data-layout-mode="dark"] .mr-bll { --bll-bg: #1e1e1e; --bll-fg: #eee; --bll-sub: #bbb; --bll-borde: #fff3; --bll-sel: #0d3c61; --bll-no: #ef9a9a; }
.mr-bll__cab { display: flex; align-items: center; gap: 6px; padding: 6px 6px 6px 10px; background: #1e88e5; color: #fff; }
.mr-bll__titulo { flex: 1; min-width: 0; font-size: 11px; font-weight: 600; }
.mr-bll__troncal { margin-bottom: 4px; font-size: 11px; color: var(--bll-sub); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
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
.mr-bll-lineas__cable-borde { stroke: #1e88e5; stroke-width: 5; opacity: 0.35; }
.mr-bll-lineas__cable { stroke: #1e88e5; stroke-width: 2.5; }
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
.mr-bll__modos { display: flex; justify-content: center; gap: 14px; margin: 4px 0 6px; }
.mr-bll__modo { width: 22px; height: 22px; padding: 0; border-radius: 50%; border: 1.5px solid #1e88e5; background: var(--bll-bg); color: #1e88e5; font-size: 12px; font-weight: 700; line-height: 1; cursor: pointer; }
.mr-bll__modo--on { border: 2.5px solid #1e88e5; background: #e3f2fd; box-shadow: 0 0 0 3px #1e88e533, 0 0 0 6px #1e88e51f; }
.mr-bll__buffers { display: flex; flex-wrap: wrap; gap: 3px; margin: 0 0 4px; padding: 0; list-style: none; }
.mr-bll__buf { display: flex; align-items: center; gap: 3px; min-height: 24px; padding: 0 5px; background: none; border: 1px solid var(--bll-borde); border-radius: 12px; color: var(--bll-fg); font-size: 11px; cursor: pointer; }
.mr-bll__buf--sel { background: var(--bll-sel); border-color: #1e88e5; }
.mr-bll__hilos { display: grid; grid-template-columns: repeat(6, 1fr); gap: 4px; margin: 2px 0 4px; padding: 0; list-style: none; }
.mr-bll__hp { width: 18px; height: 18px; padding: 0; border-radius: 50%; border: 1px solid #fff; box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.6); cursor: grab; touch-action: none; }
.mr-bll__hp:disabled { cursor: default; }
.mr-bll__hp--puesto { opacity: 0.35; }
.mr-bll__hp--sel { box-shadow: 0 0 0 2.5px #1e88e5, 0 0 0 5px #1e88e533; }
.mr-bll__hp--ruta { box-shadow: 0 0 0 2.5px #1e88e5; }
.mr-bll__puestos { margin: 4px 0 0; padding: 0; list-style: none; }
.mr-bll__puesto { display: flex; align-items: center; gap: 3px; font-size: 11px; min-height: 24px; }
.mr-bll__db { width: 50px; min-height: 20px; padding: 0 2px; background: var(--bll-bg); border: 2px solid var(--bll-borde); border-radius: 4px; font-size: 11px; font-variant-numeric: tabular-nums; }
.mr-bll__db--est { color: #888; }
.mr-bll__db--med { color: #000; }
[data-layout-mode="dark"] .mr-bll__db--med { color: #fff; }
.mr-puerto--bll-destino { outline: 2.5px solid #1e88e5 !important; box-shadow: 0 0 0 4px #1e88e555 !important; }
</style>
