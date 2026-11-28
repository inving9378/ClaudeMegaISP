<template>
    <div class="mr-fus">
        <div class="mr-fus__barra">
            <template v-if="hasEdit">
                <span class="mr-fus__sub">Fusionar:</span>
                <q-btn-toggle v-model="modo" :options="MODOS" dense no-caps unelevated toggle-color="primary" padding="2px 10px" />
                <span class="mr-fus__sub">{{ AYUDA[modo] }}</span>
            </template>
            <span class="mr-fus__leyenda">
                <i class="mr-fus__muestra" style="height: 12px"></i>cable
                <i class="mr-fus__muestra" style="height: 7px"></i>buffer
                <i class="mr-fus__muestra" style="height: 2px"></i>hilo
                <i class="mr-fus__muestra mr-fus__muestra--libre"></i>sin fusionar
            </span>
        </div>

        <div v-if="!routes.length" class="mr-fus__vacio">Esta caja aún no tiene cables. Asígnalos en las entradas de la izquierda y de la derecha.</div>

        <div class="mr-fus__rejilla">
            <template v-for="r in renglones" :key="r.clave">
                <!-- Tarjeta del cable y barra del buffer: solo en el lado que empieza un grupo. -->
                <div v-if="r.tipo === 'cable' || r.tipo === 'grupo'" class="mr-fus__renglon" :class="`mr-fus__renglon--${r.tipo}`">
                    <template v-for="lado in LADOS" :key="lado">
                        <div class="mr-fus__celda" :class="[`mr-fus__celda--${lado}`, { 'mr-fus__celda--vacia': !r[lado] }]">
                            <div
                                v-if="r[lado] && r.tipo === 'cable'"
                                class="mr-fus__cable"
                                :data-route="r[lado].route_id"
                            >
                                <span class="mr-fus__nombre" :title="r[lado].titulo">{{ r[lado].titulo }}</span>
                                <span class="mr-fus__acciones">
                                    <cut-fiber v-if="hasEdit" :ports="r[lado].cable.fibers" :layer="layer" :route="r[lado].cable" size="7px" @update="(d) => emit('update', d)" />
                                    <change-connections-state :ports="r[lado].cable.fibers" size="7px" />
                                    <q-btn v-if="hasEdit" round dense size="7px" color="negative" icon="delete" aria-label="Quitar el cable de la caja" @click="acciones.quitar(r[lado])"><q-tooltip>Quitar el cable de la caja</q-tooltip></q-btn>
                                </span>
                                <span v-if="puedeJalar('cable', r[lado])" class="mr-fus__punta mr-fus__punta--cable" title="Jalar: lleva el cable completo" @pointerdown.stop.prevent="acciones.empezar($event, r[lado], GRIS)"></span>
                            </div>
                            <div
                                v-else-if="r[lado]"
                                class="mr-fus__grupo"
                                :style="estiloBarra(r[lado].hex)"
                                :data-route="r[lado].route_id"
                                :data-buffer="r[lado].buffer"
                                role="button"
                                tabindex="0"
                                :aria-expanded="r[lado].abierto"
                                @click="alternar(r[lado])"
                                @keydown.enter="alternar(r[lado])"
                            >
                                <q-icon :name="r[lado].abierto ? 'expand_more' : 'chevron_right'" size="16px" />
                                <span class="mr-fus__nombre">Buffer {{ r[lado].bufferNombre }}</span>
                                <span class="mr-fus__nota">{{ r[lado].libres }} sin fusionar</span>
                                <span class="mr-fus__acciones" @click.stop>
                                    <cut-fiber v-if="hasEdit" :ports="r[lado].fibras" :layer="layer" :route="r[lado].cable" size="6px" @update="(d) => emit('update', d)" />
                                    <change-connections-state :ports="r[lado].fibras" size="6px" />
                                </span>
                                <span v-if="puedeJalar('grupo', r[lado])" class="mr-fus__punta" title="Jalar: lleva el buffer" @click.stop @pointerdown.stop.prevent="acciones.empezar($event, r[lado], r[lado].hex)"></span>
                            </div>
                        </div>
                        <div v-if="lado === 'izq'" class="mr-fus__centro"></div>
                    </template>
                </div>

                <!-- Renglón de una línea: barra izquierda, línea recta, barra derecha. -->
                <div v-else class="mr-fus__renglon" :class="`mr-fus__renglon--${r.fila.nivel}`" :data-nivel="r.fila.nivel">
                    <template v-for="lado in LADOS" :key="lado">
                        <div class="mr-fus__celda" :class="[`mr-fus__celda--${lado}`, { 'mr-fus__celda--vacia': !r[lado] }]">
                            <div
                                v-if="r[lado]"
                                class="mr-fus__hilo"
                                :class="`mr-fus__hilo--${r[lado].nivel}`"
                                :style="estiloBarra(r[lado].hex)"
                                :data-route="r[lado].route_id"
                                :data-buffer="r[lado].buffer"
                                :data-n="r[lado].n"
                                @click="r[lado].nivel === 'buffer' && alternar(r[lado])"
                            >
                                <q-icon v-if="r[lado].nivel === 'buffer'" name="chevron_right" size="16px" />
                                <span class="mr-fus__nombre">{{ r[lado].titulo }}</span>
                                <q-icon v-if="r[lado].cortado" name="content_cut" size="12px" title="Hilo cortado" />
                                <span v-if="r[lado].nivel !== 'cable'" class="mr-fus__acciones mr-fus__acciones--hover" @click.stop>
                                    <cut-fiber v-if="hasEdit" :ports="r[lado].fibras" :layer="layer" :route="r[lado].cable" size="6px" @update="(d) => emit('update', d)" />
                                    <change-connections-state :ports="r[lado].fibras" size="6px" />
                                </span>
                                <span v-if="puedeJalar(r.fila.nivel, r[lado])" class="mr-fus__punta" title="Jalar para fusionar" @click.stop @pointerdown.stop.prevent="acciones.empezar($event, r[lado], r[lado].hex)"></span>
                            </div>
                        </div>
                        <div v-if="lado === 'izq'" class="mr-fus__centro">
                            <template v-if="r.fila.nivel === 'libre' || r.fila.nivel === 'equipo'">
                                <span v-if="r.fila.izq" class="mr-fus__corta mr-fus__corta--izq" :class="{ 'mr-fus__corta--equipo': r.fila.nivel === 'equipo' }"></span>
                                <span class="mr-fus__texto mr-fus__texto--centro">{{ textoEmpalme(r.fila) }}</span>
                                <span v-if="r.fila.der" class="mr-fus__corta mr-fus__corta--der" :class="{ 'mr-fus__corta--equipo': r.fila.nivel === 'equipo' }"></span>
                            </template>
                            <span v-else-if="!r.fila.visible" class="mr-fus__texto mr-fus__texto--centro">conexión oculta</span>
                            <template v-else>
                                <span class="mr-fus__linea" :class="[`mr-fus__linea--${r.fila.nivel}`, { 'mr-fus__linea--paso': r.fila.paso }]" :style="{ background: r.color }"></span>
                                <span class="mr-fus__texto">{{ [r.fila.uniones.length > 1 ? `${r.fila.uniones.length} hilos` : null, textoEmpalme(r.fila)].filter(Boolean).join(" · ") }}</span>
                                <button
                                    v-if="!r.fila.paso"
                                    type="button"
                                    class="mr-fus__rombo"
                                    :aria-label="`Empalme: ${textoEmpalme(r.fila) || 'sin datos'}`"
                                    :disabled="!hasEdit || !r.fila.ids.length"
                                >
                                    <q-menu v-if="hasEdit && r.fila.ids.length">
                                        <q-list dense style="min-width: 190px">
                                            <q-item v-close-popup clickable @click="acciones.editar(r.fila)">
                                                <q-item-section avatar><q-icon name="edit" /></q-item-section>
                                                <q-item-section>Editar empalme</q-item-section>
                                            </q-item>
                                            <q-item v-close-popup clickable class="text-negative" @click="acciones.eliminar(r.fila)">
                                                <q-item-section avatar><q-icon name="delete" /></q-item-section>
                                                <q-item-section>Eliminar {{ r.fila.ids.length > 1 ? `${r.fila.ids.length} fusiones` : "fusión" }}</q-item-section>
                                            </q-item>
                                        </q-list>
                                    </q-menu>
                                </button>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
        </div>

        <acciones-fusion ref="acciones" :layer="layer" :modo="modo" destinos=".mr-fus [data-route]" @update="(d) => emit('update', d)" />
    </div>
</template>

<script setup>
// #2063 — fusiones de la caja de empalme con la dinámica del site: tarjetas de cable, buffers › hilos como barras
// de color, líneas rectas con rombo, tres modos con punta arrastrable. El cálculo vive en helper/fusionesCaja.js.
import { computed, ref } from "vue";
import CutFiber from "../others/CutFiber.vue";
import ChangeConnectionsState from "../others/ChangeConnectionsState.vue";
import AccionesFusion from "./AccionesFusion.vue";
import { colors } from "../../helper/mapUtils";
import { AYUDA_MODO as AYUDA, MODOS, filasDiagrama, resumenCables, textoEmpalme, empalmesComoConexiones } from "../../helper/fusionesCaja";
import { connections, routes, isAvaiableConnection } from "../../../../../composables/useMapConnections";

defineOptions({ name: "CharolaFusiones" });

const props = defineProps({
    layer: Object,
    hasEdit: Boolean,
    // Lectura `completa` de la caja (empalmes del modelo #2011/#2013), o null.
    completa: { type: Object, default: null },
});
const emit = defineEmits(["update"]);

const LADOS = ["izq", "der"];
const GRIS = "#78909c";
const modo = ref("buffer");
const abiertos = ref(new Set());
const alternar = (b) => {
    const n = new Set(abiertos.value);
    const k = `${b.route_id}|${b.buffer}`;
    n.has(k) ? n.delete(k) : n.add(k);
    abiertos.value = n;
};

const todas = computed(() => [...connections.value, ...empalmesComoConexiones(props.completa, routes.value)]);
const filas = computed(() => filasDiagrama(routes.value, todas.value, abiertos.value));
const resumen = computed(() => resumenCables(routes.value, todas.value));

const hex = (n) => colors[(Number(n) - 1) % colors.length]?.hex ?? GRIS;
const textoClaro = (fondo) => {
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(String(fondo).slice(i, i + 2), 16));
    return r * 0.299 + g * 0.587 + b * 0.114 < 140;
};
const estiloBarra = (fondo) => ({ background: fondo, color: textoClaro(fondo) ? "#fff" : "#111" });

const tituloCable = (c) => `E${c.input} · ${c.cable.text_node ?? "cable"} · ${c.total} hilos`;

/** Datos de pantalla de la barra de un lado de una fila. */
const barraVista = (b) => {
    if (!b) return null;
    const c = resumen.value.get(b.route_id);
    const buffer = b.buffer === null ? null : c.buffers.get(b.buffer);
    const base = { ...b, cable: c.cable, libres: buffer ? buffer.libres : c.libres };
    if (b.nivel === "cable") return { ...base, hex: GRIS, titulo: `E${b.input} · cable completo` };
    if (b.nivel === "buffer") return { ...base, hex: hex(b.bufferNumero), titulo: `Buffer ${b.bufferNombre}` };
    return { ...base, hex: hex(b.n), titulo: `Hilo ${b.n}`, cortado: !!b.fibras[0]?.current_cut };
};

// Los renglones: antes de la primera línea de cada cable (por lado) va su tarjeta y, si se ven hilos, la barra del buffer.
const renglones = computed(() => {
    const salida = [];
    const ultimo = { izq: {}, der: {} };
    filas.value.forEach((f) => {
        const cab = { tipo: "cable", clave: `c|${f.clave}` };
        const grupo = { tipo: "grupo", clave: `g|${f.clave}` };
        LADOS.forEach((lado) => {
            const b = f[lado];
            if (!b) return;
            const c = resumen.value.get(b.route_id);
            if (ultimo[lado].cable !== b.route_id) {
                cab[lado] = { route_id: b.route_id, nivel: "cable", buffer: null, n: null, cable: c.cable, titulo: tituloCable(c), libres: c.libres };
                ultimo[lado] = { cable: b.route_id };
            }
            if (b.nivel !== "hilo") {
                ultimo[lado].buffer = null;
            } else if (ultimo[lado].buffer !== b.buffer) {
                const r = c.buffers.get(b.buffer);
                grupo[lado] = { route_id: b.route_id, nivel: "buffer", buffer: b.buffer, n: null, bufferNombre: b.bufferNombre, cable: c.cable, fibras: r.fibras, libres: r.libres, hex: hex(b.bufferNumero), abierto: abiertos.value.has(`${b.route_id}|${b.buffer}`) };
                ultimo[lado].buffer = b.buffer;
            }
        });
        if (cab.izq || cab.der) salida.push(cab);
        if (grupo.izq || grupo.der) salida.push(grupo);
        const izq = barraVista(f.izq);
        const color = f.nivel === "cable" ? GRIS : izq?.hex;
        salida.push({ tipo: "linea", clave: f.clave, fila: f, izq, der: barraVista(f.der), color });
    });
    return salida;
});

/** La punta sale solo donde el modo elegido puede llevar algo libre. */
const puedeJalar = (nivel, b) => {
    if (!props.hasEdit || !b.libres) return false;
    if (modo.value === "cable") return true;
    if (modo.value === "buffer") return b.nivel !== "cable";
    return b.nivel === "hilo" && (nivel === "libre" || nivel === "equipo") && isAvaiableConnection(b.fibras[0]);
};

// Arrastre, vista previa, Deshacer y edición viven en AccionesFusion (compartido con «Banderas», #2169).
const acciones = ref(null);
</script>

<style>
.mr-fus { --fus-bg: #fff; --fus-fg: #1e1e1e; --fus-sub: #5f6368; --fus-borde: #0000002b; --fus-tarjeta: #eceff1;
    min-height: 100%; padding: 0 12px 70px; background: var(--fus-bg); color: var(--fus-fg); }
[data-layout-mode="dark"] .mr-fus { --fus-bg: var(--bg-surface); --fus-fg: var(--text-primary); --fus-sub: var(--text-secondary); --fus-borde: var(--border-default); --fus-tarjeta: var(--bg-hover); }
.mr-fus__barra { position: sticky; top: 0; z-index: 3; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 8px 0; background: var(--fus-bg); border-bottom: 1px solid var(--fus-borde); }
.mr-fus__sub { color: var(--fus-sub); font-size: 12px; }
.mr-fus__leyenda { margin-left: auto; display: flex; align-items: center; gap: 6px; font-size: 11px; color: var(--fus-sub); }
.mr-fus__muestra { display: inline-block; width: 22px; margin-left: 8px; background: #78909c; }
.mr-fus__muestra--libre { height: 0; background: none; border-top: 2px dashed #78909c; }
.mr-fus__vacio { padding: 24px; text-align: center; color: var(--fus-sub); }
.mr-fus__rejilla { max-width: 1500px; margin: 0 auto; }
.mr-fus__renglon { display: grid; grid-template-columns: minmax(230px, 340px) minmax(220px, 1fr) minmax(230px, 340px); align-items: stretch; }
.mr-fus__celda { display: flex; align-items: center; min-width: 0; padding: 2px 8px; background: var(--fus-tarjeta); border-left: 1px solid var(--fus-borde); border-right: 1px solid var(--fus-borde); }
.mr-fus__celda--vacia { background: none; border-color: transparent; }
.mr-fus__renglon--cable { margin-top: 10px; }
.mr-fus__renglon--cable .mr-fus__celda:not(.mr-fus__celda--vacia) { border-top: 1px solid var(--fus-borde); border-radius: 8px 8px 0 0; padding-top: 6px; }
.mr-fus__cable, .mr-fus__grupo, .mr-fus__hilo { position: relative; display: flex; align-items: center; gap: 6px; width: 100%; min-width: 0; box-sizing: border-box; }
.mr-fus__cable { font-weight: 600; font-size: 13px; min-height: 28px; }
.mr-fus__grupo, .mr-fus__hilo { border: 1px solid #0006; border-radius: 4px; padding: 0 8px; font-size: 12px; }
.mr-fus__grupo { min-height: 26px; cursor: pointer; font-weight: 600; }
.mr-fus__hilo { min-height: 20px; }
/* #2194 — en oscuro la regla global de span pisaba el color por luminancia de la barra (estiloBarra); los botones conservan el suyo. */
[data-layout-mode="dark"] :is(.mr-fus__grupo, .mr-fus__hilo) > *:not(.mr-fus__acciones):not(#_) { color: inherit !important; }
.mr-fus__hilo--hilo { width: calc(100% - 22px); }
.mr-fus__celda--izq .mr-fus__hilo--hilo { margin-left: auto; }
.mr-fus__hilo--buffer { min-height: 26px; font-weight: 600; cursor: pointer; }
.mr-fus__hilo--cable { min-height: 32px; font-weight: 600; }
.mr-fus__nombre { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mr-fus__nota { flex: none; font-weight: 400; font-size: 11px; }
.mr-fus__acciones { flex: none; display: flex; gap: 3px; }
.mr-fus__acciones--hover { visibility: hidden; }
.mr-fus__hilo:hover .mr-fus__acciones--hover, .mr-fus__hilo:focus-within .mr-fus__acciones--hover { visibility: visible; }
.mr-fus__acciones .q-btn { min-height: 1.8em; min-width: 1.8em; }
/* El `.row` de Bootstrap ensancha el contenido y el icono a 30 px en un botón de 11 px: el «ver» tapaba el clic de «cortar». */
.mr-fus__acciones .q-btn .q-btn__content { margin: 0; }
.mr-fus__acciones .q-btn .q-btn__content > .q-icon { padding: 0; margin: 0; }
/* La punta asoma hacia el centro: derecha en las barras izquierdas, izquierda en las derechas. */
.mr-fus__punta { position: absolute; z-index: 2; top: 50%; right: -15px; width: 14px; height: 14px; transform: translateY(-50%); border-radius: 50%; background: var(--mn-principal); border: 2px solid #fff; box-shadow: 0 0 0 1px #0006; cursor: grab; touch-action: none; }
.mr-fus__punta--cable { width: 18px; height: 18px; right: -17px; }
.mr-fus__celda--der .mr-fus__punta { right: auto; left: -15px; }
.mr-fus__celda--der .mr-fus__punta--cable { left: -17px; }
.mr-fus__centro { position: relative; min-width: 0; min-height: 24px; }
.mr-fus__renglon--buffer .mr-fus__centro, .mr-fus__renglon--cable .mr-fus__centro { min-height: 34px; }
.mr-fus__linea { position: absolute; left: 0; right: 0; top: 50%; transform: translateY(-50%); box-shadow: 0 0 0 1px #00000059; }
[data-layout-mode="dark"] .mr-fus__linea { box-shadow: 0 0 0 1px #ffffff66; }
.mr-fus__linea--hilo { height: 2px; }
.mr-fus__linea--buffer { height: 7px; }
.mr-fus__linea--cable { height: 14px; }
.mr-fus__linea--paso { opacity: 0.45; }
.mr-fus__rombo { position: absolute; z-index: 1; left: 50%; top: 50%; width: 14px; height: 14px; padding: 0; transform: translate(-50%, -50%) rotate(45deg); background: #263238; border: 2px solid #fff; box-shadow: 0 0 0 1px #0008; cursor: pointer; }
.mr-fus__rombo:disabled { cursor: default; }
.mr-fus__renglon--hilo .mr-fus__rombo { width: 11px; height: 11px; }
.mr-fus__texto { position: absolute; z-index: 1; left: calc(50% + 18px); top: 50%; transform: translateY(-50%); padding: 0 6px; font-size: 11px; line-height: 15px; white-space: nowrap; background: var(--fus-bg); color: var(--fus-sub); border-radius: 3px; }
.mr-fus__texto:empty { display: none; }
.mr-fus__texto--centro { left: 50%; transform: translate(-50%, -50%); }
.mr-fus__corta { position: absolute; top: 50%; width: 22%; max-width: 90px; border-top: 2px dashed #78909c; }
.mr-fus__corta--izq { left: 0; }
.mr-fus__corta--der { right: 0; }
.mr-fus__corta--equipo { border-top-style: solid; }
</style>
