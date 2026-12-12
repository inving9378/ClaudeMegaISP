<template>
    <!-- #2767 (F2) columna «Bandeja de llegada»; #2768 (F3): arrastrar buffer/hilo a los puertos, marcas, desconectar y pérdida de fusión. -->
    <Teleport to="body">
        <section class="mr-blc" :style="lugar" role="region" aria-label="Bandeja de llegada" data-bandeja-columna>
            <header class="mr-blc__cab">Bandeja de llegada</header>
            <div class="mr-blc__cuerpo">
                <div v-if="error" class="mr-blc__sub mr-blc__sub--no">{{ error }}</div>
                <div v-else-if="!buffers" class="mr-blc__sub">Cargando hilos…</div>
                <div v-else-if="!buffers.length" class="mr-blc__sub">Este cable no tiene hilos registrados.</div>
                <table v-else class="mr-blc__tabla">
                    <thead>
                        <tr><th scope="col">Buffer</th><th scope="col">Hilo</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="b in buffers" :key="b.tubo">
                            <td>
                                <button
                                    type="button"
                                    class="mr-blc__buf"
                                    :class="{ 'mr-blc__buf--on': encendido === b.tubo, 'mr-blc__buf--completo': b.hilos.length > 0 && b.colocados === b.hilos.length }"
                                    :draggable="encendido === b.tubo && !b.colocados"
                                    @dragstart="empezar($event, { tipo: 'buffer', tubo: b.tubo })"
                                    @dragend="terminar"
                                    @contextmenu.prevent="pedirDesconectar(b.hilos.filter((x) => x.colocado), `buffer ${b.tubo}`)"
                                    :style="{ background: b.hex, '--blc-halo': b.hex }"
                                    :data-tubo="b.tubo"
                                    :aria-pressed="encendido === b.tubo"
                                    :title="`Buffer ${b.tubo} ${b.nombre} · ${b.hilos.length} hilos${b.colocados ? ` · ${b.colocados} con puerto` : ''}${b.hilos.length > 0 && b.colocados === b.hilos.length ? ' · totalmente conectado' : encendido === b.tubo ? ' · arrástralo a una fila del ODF' : ' · clic para encenderlo'}`"
                                    @click="encendido = encendido === b.tubo ? null : b.tubo"
                                >B{{ b.tubo }}<span v-if="b.hilos.length > 0 && b.colocados === b.hilos.length" class="mr-blc__check" aria-label="totalmente conectado">✓</span></button>
                                <button v-if="b.colocados" type="button" class="mr-blc__des" :title="`Desconectar buffer ${b.tubo}`" @click="pedirDesconectar(b.hilos.filter((x) => x.colocado), `buffer ${b.tubo}`)">✕</button>
                            </td>
                            <td>
                                <ul class="mr-blc__hilos" :class="{ 'mr-blc__hilos--on': encendido === b.tubo }" :aria-label="`Hilos del buffer ${b.tubo}`">
                                    <li
                                        v-for="h in b.hilos"
                                        :key="h.hilo_id"
                                        class="mr-blc__hilo"
                                        :class="{ 'mr-blc__hilo--puesto': h.colocado }"
                                        :style="{ background: h.hex }"
                                        :draggable="!h.colocado"
                                        :title="`Hilo ${h.numero} · ${h.estado}${tituloPerdida(h)}${h.colocado ? ' · clic derecho: desconectar' : ' · arrástralo a un puerto libre'}`"
                                        @dragstart="empezar($event, { tipo: 'hilo', hilo_id: h.hilo_id, numero: h.numero, tubo: h.tubo })"
                                        @dragend="terminar"
                                        @contextmenu.prevent="h.colocado && pedirDesconectar([h], `hilo ${h.numero} del buffer ${h.tubo}`)"
                                    ></li>
                                </ul>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="resumen" class="mr-blc__resumen" data-blc-resumen>{{ resumen }}</div>
            <div v-if="aviso" class="mr-blc__aviso" role="alert" @click="aviso = ''">{{ aviso }}</div>
            <footer class="mr-blc__pie" :class="{ 'mr-blc__pie--ok': !!cable }">
                <template v-if="cable"><span class="mr-blc__ok">Conectado</span><span class="mr-blc__origen" :title="cable.nombre">{{ cable.nombre }}</span></template>
                <span v-else class="mr-blc__origen">Sin cable de entrada</span>
            </footer>
        </section>
        <div v-if="modal" class="mr-blc-modal" role="dialog" aria-modal="true" @click.self="modal = null">
            <div class="mr-blc-modal__caja">
                <h4>{{ modal.titulo }}</h4>
                <p v-if="modal.texto">{{ modal.texto }}</p>
                <template v-if="modal.modo === 'conectar'">
                    <label class="mr-blc-modal__fila">Pérdida de fusión (dB)
                        <input v-model.number="modal.db" type="number" step="0.01" min="0" max="5" data-blc-db />
                    </label>
                    <label v-if="modal.hilos.length > 1" class="mr-blc-modal__fila">
                        <input v-model="modal.porHilo" type="checkbox" /> Editar por hilo (si no, se aplica a los {{ modal.hilos.length }})
                    </label>
                    <div v-if="modal.porHilo" class="mr-blc-modal__hilos">
                        <label v-for="h in modal.hilos" :key="h.hilo_id">{{ h.numero }}
                            <input v-model.number="modal.dbs[h.hilo_id]" type="number" step="0.01" min="0" max="5" />
                        </label>
                    </div>
                </template>
                <div v-if="modal.error" class="mr-blc__sub mr-blc__sub--no">{{ modal.error }}</div>
                <div class="mr-blc-modal__botones">
                    <button type="button" @click="modal = null">Cancelar</button>
                    <button type="button" class="mr-blc-modal__ok" :disabled="ocupado" data-blc-confirmar @click="confirmar">{{ modal.modo === 'conectar' ? 'Conectar' : 'Desconectar' }}</button>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from "vue";
import { conectarBufferBandeja, conectarHiloBandeja, desconectarBandeja, getHilosCable, getLineasDucto, perdidaBandeja } from "../../helper/layers-request";
import { buffersDeBandeja, cableDeBandeja, filaDePuerto, marcasDePuertos, ocupantesDePuertos, posicionBandeja, puertoIdDeElemento } from "../../helper/bandejaLlegada";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";

const props = defineProps({
    siteId: { type: Number, required: true },
    equipoId: { type: Number, required: true },
});

const ANCHO = 190;
const ducto = shallowRef(null);
const hilos = shallowRef(null);
const error = ref("");
const encendido = ref(null); // solo en Vue (q3): no se guarda
const lugar = ref({});

const cable = computed(() => cableDeBandeja(ducto.value?.cables ?? [], null, props.equipoId));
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
const tituloPerdida = (h) => {
    const c = h.colocado ? conexionDe(h) : null;
    return c ? ` · pérdida ${c.fusion_db ?? "sin medir"}${c.fusion_db != null ? " dB" : ""}${c.fusion_estimada ? " (estimada)" : ""}` : "";
};
const marcas = computed(() => marcasDePuertos(buffers.value ?? [], cable.value?.conexiones ?? []));
const resumen = computed(() => {
    const todos = (buffers.value ?? []).flatMap((b) => b.hilos);
    if (!todos.length) return "";
    const puestos = todos.filter((h) => h.colocado);
    const dbs = puestos.map((h) => conexionDe(h)?.fusion_db).filter((v) => v != null);
    const media = dbs.length ? ` · pérdida media ${(dbs.reduce((a, b) => a + b, 0) / dbs.length).toFixed(2)} dB` : "";
    return `${puestos.length} de ${todos.length} hilos conectados${media}`;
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
    e.dataTransfer.setData("text/plain", que.tipo === "buffer" ? `buffer ${que.tubo}` : `hilo ${que.hilo_id}`);
};
const terminar = () => {
    arrastre = null;
    limpiarResalte();
};
const alPasar = (e) => {
    if (!arrastre) return;
    const p = puertoBajo(e);
    limpiarResalte();
    if (!p) return;
    e.preventDefault();
    e.dataTransfer.dropEffect = "copy";
    const ids = arrastre.tipo === "buffer" ? (filaDePuerto(idsTraseros(), p.id)?.ids ?? []) : [p.id];
    for (const id of ids) document.querySelector(`[data-mr-equipo="${props.equipoId}"] .mr-puerto[id$="-${id}"]`)?.classList.add("mr-puerto--blc-destino");
};
const alSoltar = (e) => {
    if (!arrastre) return;
    const p = puertoBajo(e);
    const que = arrastre;
    terminar();
    if (!p) return;
    e.preventDefault();
    if (que.tipo === "buffer") return soltarBuffer(que, p.id);
    soltarHilo(que, p.id);
};
const nombrar = (ids) => ids.map((id) => ocupantes.value.get(id)).filter(Boolean);

const soltarBuffer = (que, puertoId) => {
    const b = (buffers.value ?? []).find((x) => x.tubo === que.tubo);
    if (!b) return;
    if (b.colocados) return avisar(`El buffer ${b.tubo} ya tiene hilos conectados (${b.colocados}). Desconéctalos antes de moverlo.`);
    const fila = filaDePuerto(idsTraseros(), puertoId);
    if (!fila) return avisar("Suelta el buffer sobre una fila completa de doce puertos del ODF.");
    const ocup = fila.ids.filter((id) => ocupantes.value.has(id) || (ducto.value?.traseros ?? []).find((t) => t.id === id)?.ocupado);
    if (ocup.length) {
        const quien = nombrar(ocup);
        return avisar(`La fila tiene ${ocup.length} puerto(s) ocupado(s)${quien.length ? `: ${quien.slice(0, 3).join(", ")}${quien.length > 3 ? "…" : ""}` : ""}. No se conectó nada.`);
    }
    modal.value = {
        modo: "conectar", tipo: "buffer", titulo: `Conectar buffer ${b.tubo}`, texto: `Los ${b.hilos.length} hilos caen en orden sobre la fila.`,
        db: PERDIDA_OMISION, porHilo: false, hilos: b.hilos, dbs: Object.fromEntries(b.hilos.map((h) => [h.hilo_id, PERDIDA_OMISION])),
        tubo: b.tubo, inicio: fila.inicio, error: "",
    };
};
const soltarHilo = (que, puertoId) => {
    const quien = nombrar([puertoId]);
    if (quien.length || (ducto.value?.traseros ?? []).find((t) => t.id === puertoId)?.ocupado) {
        return avisar(`Ese puerto ya está ocupado${quien.length ? ` por el ${quien[0]}` : ""}.`);
    }
    modal.value = {
        modo: "conectar", tipo: "hilo", titulo: `Conectar hilo ${que.numero} del buffer ${que.tubo}`, texto: "",
        db: PERDIDA_OMISION, porHilo: false, hilos: [{ hilo_id: que.hilo_id, numero: que.numero }], dbs: { [que.hilo_id]: PERDIDA_OMISION },
        puertoId, error: "",
    };
};
const pedirDesconectar = (hilos, nombre) => {
    if (!hilos.length) return;
    modal.value = { modo: "desconectar", titulo: `Desconectar ${nombre}`, texto: `Se liberan ${hilos.length} puerto(s) y su fusión. Los hilos no se borran.`, hilos, error: "" };
};

const valida = (v) => v === null || v === "" || (Number.isFinite(v) && v >= 0 && v <= 5);
const confirmar = async () => {
    const m = modal.value;
    if (!m || ocupado.value) return;
    ocupado.value = true;
    try {
        if (m.modo === "desconectar") {
            const r = await desconectarBandeja(props.siteId, m.hilos.map((h) => h.hilo_id));
            if (r.error) return (m.error = r.error);
            modal.value = null;
            avisar(r.desconectados ? `Se desconectaron ${r.desconectados} hilo(s).` : "No había nada que desconectar desde aquí (las conexiones del mapa viejo se quitan en su pantalla).");
            return await recargar();
        }
        if (!valida(m.db) || m.hilos.some((h) => !valida(m.dbs[h.hilo_id]))) return (m.error = "La pérdida debe estar entre 0 y 5 dB.");
        const base = m.db === "" ? null : m.db;
        const cuerpo = { equipo_id: props.equipoId, entrada_id: cable.value?.entrada_id ?? null, cable_id: cable.value?.cable_id ?? null, perdida_db: base };
        const r = m.tipo === "buffer"
            ? await conectarBufferBandeja(props.siteId, { ...cuerpo, tubo: m.tubo, puerto_inicial_id: m.inicio })
            : await conectarHiloBandeja(props.siteId, { ...cuerpo, hilo_id: m.hilos[0].hilo_id, puerto_id: m.puertoId });
        if (r.error) {
            const quien = nombrar(r.ocupados ?? []);
            return (m.error = r.error + (quien.length ? ` Ocupa: ${quien.slice(0, 3).join(", ")}.` : ""));
        }
        if (m.porHilo) {
            for (const h of m.hilos) if (m.dbs[h.hilo_id] !== base) await perdidaBandeja(props.siteId, [h.hilo_id], m.dbs[h.hilo_id] === "" ? null : m.dbs[h.hilo_id]);
        }
        modal.value = null;
        await recargar();
    } finally {
        ocupado.value = false;
    }
};
const recargar = async () => {
    await cargar();
    pintar();
};

// Marcas sobre los puertos del lienzo: fondo verde (fila), borde ámbar (hilo único) y punto del color del hilo.
const pintar = () => {
    document.querySelectorAll(".mr-puerto--blc-fila, .mr-puerto--blc-unico").forEach((n) => {
        n.classList.remove("mr-puerto--blc-fila", "mr-puerto--blc-unico");
        n.removeAttribute("data-blc-db");
        n.style.removeProperty("--blc-punto");
    });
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

// La columna se pega a la izquierda del ODF y lo sigue (zoom, arrastre, redimensionado).
const ubicar = () => {
    const r = document.querySelector(`[data-mr-equipo="${props.equipoId}"]`)?.getBoundingClientRect();
    const p = posicionBandeja(r?.width ? r : null, { ancho: window.innerWidth, alto: window.innerHeight }, 6, ANCHO);
    const nuevo = { left: `${p.left}px`, top: `${p.top}px`, maxHeight: `calc(100vh - ${p.top + 12}px)` };
    if (nuevo.left !== lugar.value.left || nuevo.top !== lugar.value.top) lugar.value = nuevo;
};
let reloj = 0;
onMounted(() => {
    ubicar();
    reloj = window.setInterval(() => {
        ubicar();
        pintar();
    }, 250);
    document.addEventListener("dragover", alPasar);
    document.addEventListener("drop", alSoltar);
    document.addEventListener("contextmenu", alMenu);
    window.addEventListener("resize", ubicar);
    cargar();
});
onBeforeUnmount(() => {
    clearInterval(reloj);
    clearTimeout(avisoReloj);
    document.removeEventListener("dragover", alPasar);
    document.removeEventListener("drop", alSoltar);
    document.removeEventListener("contextmenu", alMenu);
    limpiarResalte();
    marcas.value.clear?.();
    document.querySelectorAll(".mr-puerto--blc-fila, .mr-puerto--blc-unico").forEach((n) => {
        n.classList.remove("mr-puerto--blc-fila", "mr-puerto--blc-unico");
        n.removeAttribute("data-blc-db");
    });
    window.removeEventListener("resize", ubicar);
});
</script>

<style>
.mr-blc { --blc-bg: #fff; --blc-fg: #1e1e1e; --blc-sub: #555; --blc-borde: #0003; --blc-ok: #2e7d32;
    position: fixed; z-index: 6600; width: 190px; display: flex; flex-direction: column; overflow: auto;
    background: var(--blc-bg); color: var(--blc-fg); border: 1px solid var(--blc-borde); border-radius: 8px; box-shadow: 0 8px 28px #0006; }
.body--dark .mr-blc, [data-layout-mode="dark"] .mr-blc { --blc-bg: #1e1e1e; --blc-fg: #eee; --blc-sub: #bbb; --blc-borde: #fff3; --blc-ok: #66bb6a; }
.mr-blc__cab { padding: 6px 10px; background: #1e88e5; color: #fff; font-size: 11px; font-weight: 600; }
.mr-blc__cuerpo { padding: 6px; }
.mr-blc__sub { font-size: 12px; color: var(--blc-sub); }
.mr-blc__sub--no { color: #b71c1c; }
.mr-blc__tabla { width: 100%; border-collapse: collapse; font-size: 11px; }
.mr-blc__tabla th { text-align: left; font-weight: 600; color: var(--blc-sub); padding: 0 2px 4px; }
.mr-blc__tabla td { padding: 2px; vertical-align: middle; }
.mr-blc__buf { width: 34px; height: 26px; border: 2px solid transparent; border-radius: 4px; color: #000; font-weight: 700; font-size: 11px; cursor: pointer; text-shadow: 0 0 2px #fff8; }
.mr-blc__buf--on { border-color: var(--blc-fg); box-shadow: 0 0 0 3px var(--blc-halo), 0 0 12px 4px var(--blc-halo); }
.mr-blc__hilos { display: grid; grid-template-columns: repeat(12, 1fr); gap: 2px; margin: 0; padding: 0; list-style: none; opacity: 0.45; }
.mr-blc__hilos--on { opacity: 1; }
.mr-blc__hilo { aspect-ratio: 1; min-width: 8px; border: 1px solid var(--blc-borde); border-radius: 2px; }
.mr-blc__hilo--puesto { box-shadow: inset 0 0 0 2px var(--blc-bg); }
.mr-blc__pie { display: flex; flex-direction: column; gap: 2px; padding: 6px 10px; border-top: 1px solid var(--blc-borde); font-size: 11px; color: var(--blc-sub); }
.mr-blc__pie--ok { border-top: 3px solid var(--blc-ok); }
.mr-blc__ok { color: var(--blc-ok); font-weight: 700; }
.mr-blc__origen { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mr-blc__buf { position: relative; }
.mr-blc__buf[draggable="true"] { cursor: grab; }
.mr-blc__buf--completo { outline: 2px solid var(--blc-ok); outline-offset: 1px; }
.mr-blc__check { position: absolute; top: -6px; right: -6px; background: var(--blc-ok); color: #fff; border-radius: 50%; width: 14px; height: 14px; line-height: 14px; font-size: 10px; text-shadow: none; }
.mr-blc__des { margin-left: 2px; border: 0; background: transparent; color: #b71c1c; cursor: pointer; font-size: 11px; }
.mr-blc__hilo[draggable="true"] { cursor: grab; }
.mr-blc__resumen { padding: 4px 10px; font-size: 11px; color: var(--blc-sub); border-top: 1px solid var(--blc-borde); }
.mr-blc__aviso { padding: 6px 10px; font-size: 11px; background: #fff3cd; color: #5c4400; cursor: pointer; }
.body--dark .mr-blc__aviso, [data-layout-mode="dark"] .mr-blc__aviso { background: #4a3b00; color: #ffe08a; }
.mr-puerto--blc-destino { outline: 2px dashed #1e88e5; outline-offset: 1px; }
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
