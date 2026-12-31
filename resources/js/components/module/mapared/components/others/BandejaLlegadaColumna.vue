<template>
    <!-- #3039: la bandeja va DENTRO de la sección del ODF (a su izquierda, ~140 px). #2767/#2768: arrastrar buffer/hilo a los puertos,
         marcas, desconectar y pérdida de fusión. Cable completo (C), línea B (buffers), línea H (hilos del buffer elegido) y Fusión. -->
    <Teleport v-if="destino" :to="destino">
        <section class="mr-blc" role="region" aria-label="Bandeja de llegada" data-bandeja-columna data-no-arrastre @pointerdown.stop @click.stop>
            <header class="mr-blc__cab">Bandeja de llegada</header>
            <div class="mr-blc__cuerpo">
                <div v-if="error" class="mr-blc__sub mr-blc__sub--no">{{ error }}</div>
                <div v-else-if="ducto && !cable" class="mr-blc__sub" data-blc-sin-cable>Sin cable de llegada. Suelta un cable sobre este ODF.</div>
                <div v-else-if="!buffers" class="mr-blc__sub">Cargando hilos…</div>
                <div v-else-if="!buffers.length" class="mr-blc__sub">Este cable no tiene hilos registrados.</div>
                <template v-else>
                    <div class="mr-blc__cable">
                        <button
                            type="button"
                            class="mr-blc__c"
                            :class="{ 'mr-blc__c--completo': todosColocados }"
                            draggable="true"
                            data-blc-cable
                            :title="`Cable completo · ${totalHilos} hilos · arrástralo al ODF para conectarlos en orden`"
                            @dragstart="empezar($event, { tipo: 'cable' })"
                            @dragend="terminar"
                        >C</button>
                        <span class="mr-blc__cable-rot">Cable completo</span>
                    </div>
                    <div class="mr-blc__lineas">
                        <div class="mr-blc__linea" data-blc-linea-b>
                            <div class="mr-blc__enc" title="Buffers">B</div>
                            <div v-for="b in buffers" :key="b.tubo" class="mr-blc__celda">
                                <button
                                    type="button"
                                    class="mr-blc__buf"
                                    :class="{ 'mr-blc__buf--on': encendido === b.tubo, 'mr-blc__buf--completo': b.hilos.length > 0 && b.colocados === b.hilos.length }"
                                    draggable="true"
                                    @dragstart="empezar($event, { tipo: 'buffer', tubo: b.tubo })"
                                    @dragend="terminar"
                                    @contextmenu.prevent="pedirDesconectar(b.hilos.filter((x) => x.colocado), `buffer ${b.tubo}`)"
                                    :style="{ background: b.hex, '--blc-halo': '#1e88e5' }"
                                    :data-tubo="b.tubo"
                                    :aria-pressed="encendido === b.tubo"
                                    :title="`Buffer ${b.tubo} ${b.nombre} · ${b.hilos.length} hilos${b.colocados ? ` · ${b.colocados} con puerto` : ''} · clic para elegirlo, arrástralo a una fila del ODF`"
                                    @click="encendido = encendido === b.tubo ? null : b.tubo"
                                >{{ b.tubo }}<span v-if="b.hilos.length > 0 && b.colocados === b.hilos.length" class="mr-blc__check" aria-label="totalmente conectado">✓</span></button>
                            </div>
                        </div>
                        <div class="mr-blc__linea" data-blc-linea-h>
                            <div class="mr-blc__enc" title="Hilos">H</div>
                            <template v-if="elegido">
                                <div v-for="h in elegido.hilos" :key="h.hilo_id" class="mr-blc__celda">
                                    <span
                                        class="mr-blc__hilo"
                                        :class="{ 'mr-blc__hilo--puesto': h.colocado }"
                                        :style="{ background: h.hex }"
                                        :draggable="!h.colocado"
                                        :data-hilo="h.numero"
                                        :title="`Hilo ${h.numero} · ${h.estado}${h.colocado ? ' · clic derecho: desconectar' : ' · arrástralo a un puerto libre'}`"
                                        @dragstart="empezar($event, { tipo: 'hilo', hilo_id: h.hilo_id, numero: h.numero, tubo: h.tubo })"
                                        @dragend="terminar"
                                        @contextmenu.prevent="h.colocado && pedirDesconectar([h], `hilo ${h.numero} del buffer ${h.tubo}`)"
                                    >{{ h.numero }}</span>
                                </div>
                            </template>
                            <div v-else class="mr-blc__vacio">Elige un buffer</div>
                        </div>
                        <div class="mr-blc__linea" data-blc-linea-f>
                            <div class="mr-blc__enc" title="Fusión de cada hilo en la bandeja">Fusión</div>
                            <template v-if="elegido">
                                <div v-for="h in elegido.hilos" :key="h.hilo_id" class="mr-blc__celda mr-blc__celda--f">
                                    <span class="mr-blc__fusion" :class="fusionClase(h)" data-blc-fusion :title="fusionTitulo(h)">
                                        <i class="mr-blc__fus-marca" aria-hidden="true"></i>{{ fusionTexto(h) }}
                                    </span>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
            <div v-if="elegido" class="mr-blc__sel" data-blc-seleccion><i class="mr-blc__sel-color" :style="{ background: elegido.hex }"></i><span>Buffer {{ elegido.tubo }} · {{ elegido.nombre || "sin nombre" }}</span></div>
            <div v-if="resumen" class="mr-blc__resumen" data-blc-resumen>{{ resumen }}</div>
            <div v-if="aviso" class="mr-blc__aviso" role="alert" @click="aviso = ''">{{ aviso }}</div>
            <div v-if="deshacer" class="mr-blc__deshacer" role="status" data-blc-deshacer>
                <span>{{ deshacer.texto }}</span>
                <button type="button" @click="deshacerUltimo">Deshacer</button>
            </div>
            <footer class="mr-blc__pie" :class="{ 'mr-blc__pie--ok': conectadoAqui }">
                <template v-if="cable"><span v-if="conectadoAqui" class="mr-blc__ok">Conectado</span><span class="mr-blc__origen" :title="cable.nombre">{{ cable.nombre }}</span></template>
                <span v-else class="mr-blc__origen">Sin cable de entrada</span>
            </footer>
        </section>
    </Teleport>
    <Teleport to="body">
        <div v-if="modal" class="mr-blc-modal" role="dialog" aria-modal="true" @click.self="modal = null">
            <div class="mr-blc-modal__caja">
                <h4>{{ modal.titulo }}</h4>
                <p v-if="modal.texto">{{ modal.texto }}</p>
                <div v-if="modal.error" class="mr-blc__sub mr-blc__sub--no">{{ modal.error }}</div>
                <div class="mr-blc-modal__botones">
                    <button type="button" @click="modal = null">Cancelar</button>
                    <button type="button" class="mr-blc-modal__ok" :disabled="ocupado" data-blc-confirmar @click="confirmar">{{ modal.modo === 'libres' ? 'Conectar solo libres' : 'Desconectar' }}</button>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue";
import { conectarBufferBandeja, conectarHiloBandeja, desconectarBandeja, getHilosCable, getLineasDucto } from "../../helper/layers-request";
import { buffersDeBandeja, cableDeOdf, filasDeTraseros, marcasDePuertos, ocupantesDePuertos, puertoIdDeElemento, sumaFusiones } from "../../helper/bandejaLlegada";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";

const props = defineProps({
    siteId: { type: Number, required: true },
    equipoId: { type: Number, required: true },
    // #3205: hay una columna por ODF. `principal` = el último tocado (o el primero); `cableElegido` = el soltado sobre él.
    principal: { type: Boolean, default: false },
    cableElegido: { type: Number, default: null },
});

// #3039: la columna vive dentro del equipo (ODF): se monta en su contenedor y lo sigue sola (zoom, arrastre, redimensionado).
const destino = ref(null);
const ducto = shallowRef(null);
const hilos = shallowRef(null);
const error = ref("");
const encendido = ref(null); // solo en Vue (q3): no se guarda
// #2983: una sola selección a la vez entre buffer (aquí) e hilo (encabezado de PlacaFrontal).
watch(encendido, (v) => v !== null && window.dispatchEvent(new CustomEvent("mr-seleccion", { detail: { tipo: "buffer", tubo: v, origen: "bandeja" } })));
// #2977: el clic en el rótulo del buffer del ODF también enciende su círculo aquí.
const alSeleccionHilo = (e) => {
    if (e.detail?.tipo === "hilo") encendido.value = null;
    else if (e.detail?.tipo === "buffer" && e.detail.origen === "placa") encendido.value = e.detail.tubo;
};
onMounted(() => window.addEventListener("mr-seleccion", alSeleccionHilo));
onBeforeUnmount(() => window.removeEventListener("mr-seleccion", alSeleccionHilo));

const cable = computed(() => cableDeOdf(ducto.value?.cables ?? [], props.cableElegido, props.equipoId, props.principal));
const conectadoAqui = computed(() => !!cable.value?.conexiones?.some((k) => k.equipo_id === props.equipoId));
const buffers = computed(() => {
    if (!hilos.value || hilos.value.cableId !== cable.value?.cable_id) return null;
    return buffersDeBandeja(hilos.value.buffers, cable.value.conexiones, (n) => colorPorNumero(n).hex).map((b) => ({ ...b, nombre: colorPorNumero(b.tubo).nombre ?? "" }));
});

const PERDIDA_OMISION = 0.1;
const aviso = ref("");
const modal = ref(null);
const ocupado = ref(false);
let arrastre = null;
let avisoReloj = 0;
const avisar = (t) => {
    aviso.value = t;
    clearTimeout(avisoReloj);
    avisoReloj = window.setTimeout(() => (aviso.value = ""), 8000);
};

const conexionDe = (h) => cable.value?.conexiones?.find((k) => k.tubo === h.tubo && k.hilo === h.numero);
const marcas = computed(() => marcasDePuertos(buffers.value ?? [], cable.value?.conexiones ?? []));
const elegido = computed(() => (buffers.value ?? []).find((b) => b.tubo === encendido.value) ?? null);
// #2982: Esc quita la selección del buffer (con el diálogo abierto no, para no perder el hilo de lo que se confirma).
const alTecla = (e) => e.key === "Escape" && !modal.value && (encendido.value = null);
const totalHilos = computed(() => (buffers.value ?? []).reduce((t, b) => t + b.hilos.length, 0));
const todosColocados = computed(() => totalHilos.value > 0 && (buffers.value ?? []).every((b) => b.colocados === b.hilos.length));
// Fusión por hilo: medida = negro y negrita; estimada = gris. Un hilo sin colocar muestra la estimación de omisión.
const fusionClase = (h) => ({ 'mr-blc__fusion--med': h.colocado && h.fusion_db !== null && !h.estimada, 'mr-blc__fusion--est': !(h.colocado && h.fusion_db !== null && !h.estimada) });
const fusionTexto = (h) => `${(h.colocado && h.fusion_db !== null ? h.fusion_db : PERDIDA_OMISION).toFixed(2)} dB`;
const fusionTitulo = (h) => (h.colocado && h.fusion_db !== null ? `Fusión ${h.estimada ? "estimada" : "medida"}: ${h.fusion_db} dB` : `Fusión estimada (${PERDIDA_OMISION} dB) hasta que el hilo se conecte`);
const resumen = computed(() => {
    const todos = (buffers.value ?? []).flatMap((b) => b.hilos);
    if (!todos.length) return "";
    const s = sumaFusiones(buffers.value);
    const puestos = todos.filter((h) => h.colocado).length;
    return `${puestos} de ${todos.length} hilos conectados · pérdida total de fusiones ${s.db.toFixed(2)} dB · ${s.fusiones - s.estimadas} medidas, ${s.estimadas} estimadas`;
});
const ocupantes = computed(() => ocupantesDePuertos(ducto.value?.cables ?? []));

const puertosDelEquipo = () => [...document.querySelectorAll(`[data-mr-equipo="${props.equipoId}"] .mr-puerto`)];
const idsTraseros = () => {
    const traseros = new Set((ducto.value?.traseros ?? []).map((p) => p.id));
    return puertosDelEquipo().map((el) => puertoIdDeElemento(el.id)).filter((id) => id && traseros.has(id));
};
const puertoBajo = (e) => {
    const el = e.target?.closest?.(".mr-puerto");
    if (!el || !el.closest(`[data-mr-equipo="${props.equipoId}"]`)) return null;
    const id = puertoIdDeElemento(el.id);
    return id && (ducto.value?.traseros ?? []).some((p) => p.id === id) ? { el, id } : null;
};
const limpiarResalte = () => document.querySelectorAll(".mr-puerto--blc-destino").forEach((n) => n.classList.remove("mr-puerto--blc-destino"));

const empezar = (e, que) => {
    arrastre = que;
    e.dataTransfer.effectAllowed = "copy";
    e.dataTransfer.setData("text/plain", que.tipo === "cable" ? "cable completo" : que.tipo === "buffer" ? `buffer ${que.tubo}` : `hilo ${que.hilo_id}`);
};
const terminar = () => {
    arrastre = null;
    limpiarResalte();
};
// filas de doce del ODF (en el orden del equipo) y la fila que contiene un puerto
const filasODF = () => filasDeTraseros(idsTraseros());
const filaDe = (puertoId) => {
    const filas = filasODF();
    const i = filas.findIndex((f) => f.puertoIds.includes(puertoId));
    return { filas, i };
};
const idsDestino = (que, puertoId) => {
    if (que.tipo === "hilo") return [puertoId];
    const { filas, i } = filaDe(puertoId);
    if (i < 0) return [];
    const n = que.tipo === "buffer" ? 1 : (buffers.value ?? []).length;
    return filas.slice(i, i + n).flatMap((f) => f.puertoIds);
};
const alPasar = (e) => {
    if (!arrastre) return;
    const p = puertoBajo(e);
    limpiarResalte();
    if (!p) return;
    e.preventDefault();
    e.dataTransfer.dropEffect = "copy";
    for (const id of idsDestino(arrastre, p.id)) document.querySelector(`[data-mr-equipo="${props.equipoId}"] .mr-puerto[id$="-${id}"]`)?.classList.add("mr-puerto--blc-destino");
};
const alSoltar = (e) => {
    if (!arrastre) return;
    const p = puertoBajo(e);
    const que = arrastre;
    terminar();
    if (!p) return;
    e.preventDefault();
    soltar(que, p.id);
};
const nombrar = (ids) => ids.map((id) => ocupantes.value.get(id)).filter(Boolean);
const estaOcupado = (id) => ocupantes.value.has(id) || !!(ducto.value?.traseros ?? []).find((t) => t.id === id)?.ocupado;

// Un gesto = una lista de pares hilo → puerto, en orden. Si todo está libre se conecta directo (con Deshacer de 6 s);
// si algún puerto ya tiene cable no se pisa nada: se avisa y se ofrece conectar solo los libres.
const soltar = (que, puertoId) => {
    const bufs = buffers.value ?? [];
    let grupos = []; // [{ tubo, hilos, puertos }]
    if (que.tipo === "hilo") {
        const b = bufs.find((x) => x.tubo === que.tubo);
        const h = b?.hilos.find((x) => x.hilo_id === que.hilo_id);
        if (!h) return;
        grupos = [{ tubo: b.tubo, hilos: [h], puertos: [puertoId], unico: true }];
    } else {
        const { filas, i } = filaDe(puertoId);
        if (i < 0) return avisar("Suelta sobre una fila de puertos del ODF.");
        const lista = que.tipo === "buffer" ? bufs.filter((b) => b.tubo === que.tubo) : bufs;
        if (i + lista.length > filas.length) return avisar(`No hay filas suficientes en el ODF: faltan ${i + lista.length - filas.length}.`);
        grupos = lista.map((b, k) => ({ tubo: b.tubo, hilos: b.hilos, puertos: filas[i + k].puertoIds, fila: filas[i + k] }));
    }
    const pares = grupos.flatMap((g) => g.hilos.map((h, k) => ({ g, h, puerto: g.puertos[k] })));
    const ya = pares.filter((x) => x.h.colocado);
    const ocup = pares.filter((x) => !x.h.colocado && (x.puerto === undefined || estaOcupado(x.puerto)));
    if (!ocup.length && !ya.length) return conectar(grupos);
    const libres = pares.filter((x) => !x.h.colocado && x.puerto !== undefined && !estaOcupado(x.puerto));
    const quien = nombrar(ocup.map((x) => x.puerto));
    const msg = `${ocup.length ? `${ocup.length} puerto(s) ya tienen cable${quien.length ? ` (${quien.slice(0, 3).join(", ")}${quien.length > 3 ? "…" : ""})` : ""}` : ""}${ocup.length && ya.length ? "; " : ""}${ya.length ? `${ya.length} hilo(s) ya están conectados` : ""}. No se pisa nada.`;
    if (!libres.length) return avisar(msg);
    modal.value = { modo: "libres", titulo: "Hay puertos ocupados", texto: `${msg} ¿Conectar solo los ${libres.length} libres?`, libres, error: "" };
};

const undoMs = 6000;
const deshacer = ref(null);
let deshacerReloj = 0;
const ofrecerDeshacer = (ids, texto) => {
    clearTimeout(deshacerReloj);
    deshacer.value = { ids, texto };
    deshacerReloj = window.setTimeout(() => (deshacer.value = null), undoMs);
};
const deshacerUltimo = async () => {
    const d = deshacer.value;
    if (!d || ocupado.value) return;
    clearTimeout(deshacerReloj);
    deshacer.value = null;
    ocupado.value = true;
    try {
        const r = await desconectarBandeja(props.siteId, d.ids);
        if (r.error) return avisar(r.error);
        avisar("Se deshizo la conexión.");
        await recargar();
    } finally {
        ocupado.value = false;
    }
};
const cuerpoBase = () => ({ equipo_id: props.equipoId, entrada_id: cable.value?.entrada_id ?? null, cable_id: cable.value?.cable_id ?? null, perdida_db: null });
const conectar = async (grupos) => {
    if (ocupado.value) return;
    ocupado.value = true;
    try {
        const ids = [];
        for (const g of grupos) {
            const r = g.unico
                ? await conectarHiloBandeja(props.siteId, { ...cuerpoBase(), hilo_id: g.hilos[0].hilo_id, puerto_id: g.puertos[0] })
                : await conectarBufferBandeja(props.siteId, { ...cuerpoBase(), tubo: g.tubo, puerto_inicial_id: g.puertos[0] });
            if (r.error) {
                avisar(r.error);
                break;
            }
            ids.push(...g.hilos.map((h) => h.hilo_id));
        }
        if (ids.length) ofrecerDeshacer(ids, `Se conectaron ${ids.length} hilo(s).`);
        await recargar();
    } finally {
        ocupado.value = false;
    }
};
const pedirDesconectar = (hilos, nombre) => {
    if (!hilos.length) return;
    modal.value = { modo: "desconectar", titulo: `Desconectar ${nombre}`, texto: `Se liberan ${hilos.length} puerto(s) y su fusión. Los hilos no se borran.`, hilos, error: "" };
};

const confirmar = async () => {
    const m = modal.value;
    if (!m || ocupado.value) return;
    if (m.modo === "libres") {
        modal.value = null;
        return conectar(m.libres.map((x) => ({ tubo: x.g.tubo, hilos: [x.h], puertos: [x.puerto], unico: true })));
    }
    ocupado.value = true;
    try {
        const r = await desconectarBandeja(props.siteId, m.hilos.map((h) => h.hilo_id));
        if (r.error) return (m.error = r.error);
        modal.value = null;
        avisar(r.desconectados ? `Se desconectaron ${r.desconectados} hilo(s).` : "No había nada que desconectar desde aquí (las conexiones del mapa viejo se quitan en su pantalla).");
        await recargar();
    } finally {
        ocupado.value = false;
    }
};
const recargar = async () => {
    await cargar();
    pintar();
    window.dispatchEvent(new CustomEvent("mr-bandeja-cambio", { detail: { equipoId: props.equipoId } }));
};
// #3205: lo que cambia en la bandeja de un ODF lo releen las demás (puertos ocupados, hilos ya colocados).
const alCambioBandeja = async (e) => {
    if (e.detail?.equipoId === props.equipoId) return;
    await cargar();
    pintar();
};
watch(() => [props.cableElegido, props.principal], () => cargar());

const limpiarMarcas = () =>
    puertosDelEquipo().forEach((n) => {
        n.classList.remove("mr-puerto--blc-fila", "mr-puerto--blc-unico");
        n.removeAttribute("data-blc-db");
        n.style.removeProperty("--blc-punto");
    });
// Marcas sobre los puertos del lienzo: fondo verde (fila), borde ámbar (hilo único) y punto del color del hilo.
const pintar = () => {
    limpiarMarcas();
    for (const el of puertosDelEquipo()) {
        const m = marcas.value.get(puertoIdDeElemento(el.id));
        if (!m) continue;
        el.classList.add(m.tipo === "fila" ? "mr-puerto--blc-fila" : "mr-puerto--blc-unico");
        el.style.setProperty("--blc-punto", m.hex);
        el.setAttribute("data-blc-db", m.sinMedir && m.tipo === "unico" ? "sin medir" : m.db === null ? "" : `${m.db}`);
        el.title = m.texto;
    }
};
// clic derecho sobre un puerto conectado = desconectar su hilo
const alMenu = (e) => {
    const el = e.target?.closest?.(".mr-puerto--blc-fila, .mr-puerto--blc-unico");
    if (!el || !el.closest(`[data-mr-equipo="${props.equipoId}"]`)) return;
    const m = marcas.value.get(puertoIdDeElemento(el.id));
    if (!m) return;
    e.preventDefault();
    pedirDesconectar([{ hilo_id: m.hiloId }], m.texto.split(" · ").slice(0, 2).join(" del ").toLowerCase());
};

const cargar = async () => {
    const d = await getLineasDucto(props.siteId);
    if (!d) return (error.value = "No se pudo leer el cable que llega.");
    ducto.value = d;
    const id = cable.value?.cable_id;
    if (!id) return (hilos.value = { cableId: null, buffers: {} });
    const h = await getHilosCable(id);
    if (!h) return (error.value = "No se pudieron cargar los hilos del cable.");
    hilos.value = { ...h, cableId: id };
};

let reloj = 0;
onMounted(() => {
    reloj = window.setInterval(() => {
        pintar();
    }, 250);
    document.addEventListener("dragover", alPasar);
    document.addEventListener("drop", alSoltar);
    document.addEventListener("contextmenu", alMenu);
    document.addEventListener("keydown", alTecla);
    window.addEventListener("mr-bandeja-cambio", alCambioBandeja);
    const el = document.querySelector(`[data-mr-equipo="${props.equipoId}"]`);
    if (el) {
        el.setAttribute("data-blc", "1");
        destino.value = el;
    }
    cargar();
});
onBeforeUnmount(() => {
    clearInterval(reloj);
    clearTimeout(avisoReloj);
    document.removeEventListener("dragover", alPasar);
    document.removeEventListener("drop", alSoltar);
    document.removeEventListener("contextmenu", alMenu);
    document.removeEventListener("keydown", alTecla);
    limpiarResalte();
    marcas.value.clear?.();
    limpiarMarcas();
    window.removeEventListener("mr-bandeja-cambio", alCambioBandeja);
    clearTimeout(deshacerReloj);
    destino.value?.removeAttribute("data-blc");
});
</script>

<style>
/* #3039: columna dentro del ODF. El equipo deja 140 px a la izquierda; los puertos se reducen solos al ancho restante. */
.mr-equipo[data-blc] { padding-left: 146px; }
.mr-blc { --blc-fg: #1e1e1e; --blc-sub: #555; --blc-borde: #0003; --blc-ok: #2e7d32; --blc-azul: #1e88e5;
    position: absolute; z-index: 3; left: 0; top: 0; bottom: 0; width: 140px; box-sizing: border-box; display: flex; flex-direction: column; overflow: auto;
    padding: 2px 4px; background: transparent; color: var(--blc-fg); border-right: 1px solid var(--blc-borde); font-size: 10px; }
.body--dark .mr-blc, [data-layout-mode="dark"] .mr-blc { --blc-fg: #eee; --blc-sub: #bbb; --blc-borde: #fff3; --blc-ok: #66bb6a; }
.mr-blc__cab { padding: 0 0 2px; color: var(--blc-azul); font-size: 11px; font-weight: 600; border-bottom: 2px solid var(--blc-azul); }
.mr-blc__cuerpo { padding: 4px 0; flex: 1 1 auto; }
.mr-blc__sub { font-size: 11px; color: var(--blc-sub); }
.mr-blc__sub--no { color: #b71c1c; }
.mr-blc__cable { display: flex; align-items: center; gap: 4px; margin-bottom: 4px; }
.mr-blc__c { width: 24px; height: 24px; flex: none; border: 2px solid var(--blc-azul); border-radius: 50%; background: transparent; color: var(--blc-azul); font-weight: 700; font-size: 11px; cursor: grab; padding: 0; }
.mr-blc__c--completo { background: var(--blc-ok); border-color: var(--blc-ok); color: #fff; }
.mr-blc__cable-rot { font-size: 10px; color: var(--blc-sub); }
.mr-blc__lineas { display: flex; gap: 4px; align-items: flex-start; }
.mr-blc__linea { display: flex; flex-direction: column; align-items: center; gap: 2px; }
.mr-blc__linea[data-blc-linea-f] { flex: 1 1 auto; align-items: flex-start; min-width: 0; }
.mr-blc__enc { font-size: 10px; font-weight: 600; color: var(--blc-sub); height: 14px; line-height: 14px; }
.mr-blc__celda { height: 20px; display: flex; align-items: center; justify-content: center; }
.mr-blc__vacio { font-size: 9px; color: var(--blc-sub); writing-mode: vertical-rl; }
.mr-blc__buf { position: relative; width: 20px; height: 20px; padding: 0; border: 2px solid transparent; border-radius: 50%; color: #000; font-weight: 700; font-size: 9px; cursor: grab; text-shadow: 0 0 2px #fff8; }
.mr-blc__buf--on { box-shadow: 0 0 0 2px #1e88e555, 0 0 0 4px #1e88e533; border-color: var(--blc-azul); }
.mr-blc__buf--completo { outline: 2px solid var(--blc-ok); outline-offset: 1px; }
.mr-blc__check { position: absolute; top: -5px; right: -5px; background: var(--blc-ok); color: #fff; border-radius: 50%; width: 11px; height: 11px; line-height: 11px; font-size: 8px; text-shadow: none; }
.mr-blc__hilo { display: inline-block; width: 18px; height: 18px; line-height: 16px; text-align: center; font-size: 8px; color: #000; border: 1px solid var(--blc-borde); border-radius: 50%; cursor: grab; }
.mr-blc__hilo--puesto { cursor: default; box-shadow: inset 0 0 0 2px #fff; }
.mr-blc__fusion { display: inline-flex; align-items: center; gap: 2px; font-size: 9px; white-space: nowrap; }
.mr-blc__fus-marca { width: 6px; height: 2px; background: currentColor; display: inline-block; }
.mr-blc__fusion--est { color: #8a8a8a; font-weight: 400; }
.mr-blc__fusion--med { color: #000; font-weight: 700; }
.body--dark .mr-blc__fusion--med, [data-layout-mode="dark"] .mr-blc__fusion--med { color: #fff; }
.mr-blc__pie { display: flex; flex-direction: column; gap: 2px; padding: 4px 0 0; border-top: 1px solid var(--blc-borde); font-size: 10px; color: var(--blc-sub); }
.mr-blc__pie--ok { border-top: 3px solid var(--blc-ok); }
.mr-blc__ok { color: var(--blc-ok); font-weight: 700; }
.mr-blc__origen { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mr-blc__sel { display: flex; align-items: center; gap: 4px; padding: 3px 0; font-size: 10px; font-weight: 600; border-top: 1px solid var(--blc-borde); }
.mr-blc__sel-color { width: 10px; height: 10px; flex: none; border: 1px solid var(--blc-borde); border-radius: 50%; }
.mr-blc__resumen { padding: 4px 0; font-size: 10px; color: var(--blc-sub); border-top: 1px solid var(--blc-borde); }
.mr-blc__aviso { padding: 4px 6px; font-size: 10px; background: #fff3cd; color: #5c4400; cursor: pointer; }
.body--dark .mr-blc__aviso, [data-layout-mode="dark"] .mr-blc__aviso { background: #4a3b00; color: #ffe08a; }
.mr-blc__deshacer { display: flex; justify-content: space-between; align-items: center; gap: 4px; padding: 4px 6px; font-size: 10px; background: #e3f2fd; color: #0d47a1; }
.mr-blc__deshacer button { border: 0; background: var(--blc-azul); color: #fff; border-radius: 3px; padding: 1px 6px; cursor: pointer; }
.mr-puerto--blc-destino { outline: 2px solid #1e88e5; outline-offset: 1px; }
.mr-puerto--blc-fila, .mr-puerto--blc-unico { position: relative; }
.mr-puerto--blc-fila { background-color: #c8e6c9 !important; }
.body--dark .mr-puerto--blc-fila, [data-layout-mode="dark"] .mr-puerto--blc-fila { background-color: #1b5e20 !important; }
.mr-puerto--blc-unico { box-shadow: inset 0 0 0 2px #ffb300; }
.mr-puerto--blc-fila::after, .mr-puerto--blc-unico::after { content: ""; position: absolute; top: 1px; right: 1px; width: 6px; height: 6px; border-radius: 50%; background: var(--blc-punto, #1e88e5); border: 1px solid #0006; }
.mr-puerto--blc-fila[data-blc-db]:not([data-blc-db=""])::before, .mr-puerto--blc-unico[data-blc-db]:not([data-blc-db=""])::before { content: attr(data-blc-db); position: absolute; left: 0; right: 0; bottom: -1px; text-align: center; font-size: 7px; line-height: 8px; color: inherit; pointer-events: none; }
.mr-blc-modal { position: fixed; inset: 0; z-index: 6700; background: #0007; display: flex; align-items: center; justify-content: center; }
.mr-blc-modal__caja { background: #fff; color: #1e1e1e; border-radius: 8px; padding: 14px 16px; min-width: 280px; max-width: 420px; font-size: 13px; box-shadow: 0 8px 28px #0008; }
.body--dark .mr-blc-modal__caja, [data-layout-mode="dark"] .mr-blc-modal__caja { background: #1e1e1e; color: #eee; }
.mr-blc-modal__caja h4 { margin: 0 0 6px; font-size: 14px; }
.mr-blc-modal__fila { display: flex; gap: 8px; align-items: center; margin: 6px 0; }
.mr-blc-modal__fila input[type="number"], .mr-blc-modal__hilos input { width: 70px; }
.mr-blc-modal__hilos { display: grid; grid-template-columns: repeat(4, 1fr); gap: 4px; margin: 6px 0; }
.mr-blc-modal__botones { display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px; }
.mr-blc-modal__ok { background: #1e88e5; color: #fff; border: 0; border-radius: 4px; padding: 4px 12px; }
</style>
