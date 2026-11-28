<template>
    <div class="caja-tab-charola">
        <!-- Barra superior: capacidad, fusiones, pérdidas y acciones -->
        <div class="barra row items-center q-gutter-sm q-pa-sm">
            <q-chip dense color="blue-grey-1" text-color="blue-grey-9">Capacidad {{ charola.capacidad }}</q-chip>
            <q-chip dense :color="r.llena ? 'orange-2' : 'green-1'" text-color="grey-9">{{ r.texto }}</q-chip>
            <q-chip dense color="grey-2" text-color="grey-9">Pérdida total {{ r.perdidaTotal.toFixed(2) }} dB</q-chip>
            <q-chip dense color="grey-2" text-color="grey-9">Media {{ r.perdidaMedia.toFixed(2) }} dB</q-chip>
            <q-chip v-if="r.cortes" dense color="red-1" text-color="negative">{{ r.cortes }} corte(s)</q-chip>
            <q-space />
            <q-btn v-if="puede('charola.editar')" dense no-caps color="primary" icon="add" label="Asignar hilos" @click="dlgAsignar = true" />
            <q-btn v-if="puede('splitter.crear')" dense no-caps outline color="primary" icon="add" label="Splitter" @click="$emit('crear-splitter', charola)" />
        </div>
        <div v-if="aviso" class="q-px-md text-negative text-caption">{{ aviso }}</div>

        <div v-if="!modelo.entradas.length" class="q-pa-md text-grey-7">Esta charola aún no tiene hilos asignados.</div>
        <div class="lienzo-scroll">
            <div class="lienzo" :style="{ width: lienzo.ancho + 'px', height: lienzo.alto + 'px' }">
                <svg class="cables" :width="lienzo.ancho" :height="lienzo.alto">
                    <g v-for="c in lienzo.cables" :key="c.id">
                        <path :d="c.d" fill="none" :stroke="c.hilo.hex" stroke-width="2.5" :opacity="c.hilo.estado === 'corte' ? 0.35 : 1" :stroke-dasharray="c.hilo.estado === 'corte' ? '4 4' : null" />
                        <path v-if="hormigas(c.hilo)" :d="c.d" fill="none" stroke="#fff" stroke-width="1.5" stroke-dasharray="3 9" class="hormiga" />
                        <g v-if="c.burbuja" :transform="`translate(${c.burbuja.x},${c.burbuja.y})`">
                            <rect x="-22" y="-9" width="44" height="18" rx="9" fill="#fff" stroke="#90a4ae" />
                            <text text-anchor="middle" y="4" font-size="10" fill="#37474f">{{ c.hilo.perdidaDb.toFixed(2) }} dB</text>
                        </g>
                        <g v-if="c.corteEn" :transform="`translate(${c.corteEn.x},${c.corteEn.y})`" stroke="#d32f2f" stroke-width="3" stroke-linecap="round">
                            <line x1="-7" y1="-7" x2="7" y2="7" /><line x1="-7" y1="7" x2="7" y2="-7" />
                        </g>
                    </g>
                </svg>
                <tarjeta-entrada v-for="t in lienzo.tarjetas" :key="t.entrada.id" :t="t" :puede="puede"
                    @fusionar="abrirFusion({})" @corte="(h) => accion('corte', () => marcarCorte(layerId, charola.id, { hilo_id: h.id }))"
                    @corte-buffer="(b) => accion('corte', () => marcarCorte(layerId, charola.id, { buffer_id: b.id }))"
                    @corte-entrada="(e) => accion('corte', () => marcarCorte(layerId, charola.id, { entrada_id: e.id }))"
                    @quitar-corte="(h) => accion('quitar-corte', () => quitarCorte(layerId, charola.id, h.id))"
                    @quitar="(e) => accion('quitar', () => quitarEntrada(layerId, charola.id, e.id))" />

                <!-- Columna 2: lugar de las tarjetas de splitter (S5: TarjetaSplitter.vue).
                     Props: vista, splitter, charola, puede. Eventos: actualizado (recarga la vista). -->
                <div v-for="s in lienzo.splitters" :key="s.splitter.id" class="hueco-splitter" :style="{ left: s.x + 'px', top: s.y + 'px', width: s.w + 'px', height: s.h + 'px' }">
                    <slot name="splitter" :splitter="s.splitter" :vista="vista" :charola="charola" :puede="puede">
                        <div class="text-weight-medium">PLC {{ s.splitter.relacion }}</div>
                        <div class="text-caption text-grey-7">Entrada · {{ s.splitter.perdida_db }} dB</div>
                    </slot>
                </div>

                <!-- Columna 3: clientes (S5: TarjetaClienteCaja.vue). Props: vista, salida, cliente. -->
                <div v-for="c in lienzo.clientes" :key="c.salida.id" class="hueco-cliente" :style="{ left: c.x + 'px', top: c.y + 'px', height: c.h + 'px' }">
                    <slot name="cliente" :salida="c.salida" :cliente="c.cliente" :vista="vista">
                        <div class="text-weight-medium ellipsis">{{ c.cliente?.nombre ?? "Libre" }}</div>
                        <div class="text-caption text-grey-7">{{ nombreSalida(c.salida) }}</div>
                    </slot>
                </div>
            </div>
        </div>

        <popover-fusionar v-model="dlgFusion" :modelo="modelo" :vista="vista" :inicial="inicialFusion" :guardando="guardando" :error="error" @confirmar="confirmarFusion" />
        <dialogo-asignar v-model="dlgAsignar" :vista="vista" :charola="charola" :hilos-actuales="modelo.hilos.length" :guardando="guardando" :error="error" @confirmar="confirmarAsignar" />
    </div>
</template>

<script setup>
// #1699 (S4) — pestaña Charola. La lógica vive en helper/charolaCaja.js (probada con la fixture);
// aquí solo se pinta y se llama a UNA función de servidor por acción. Tras cada acción se emite
// `actualizado` para que CajaServicio recargue el modelo (el servidor valida capacidad y buffers).
import { computed, ref } from "vue";
import { animarCable, asignarHilos, disposicionLienzo, fusionar, marcarCorte, mensajeError, modeloCharola, quitarCorte, quitarEntrada } from "../../helper/charolaCaja";
import { nomenclatura } from "../../helper/cajaServicio";
import TarjetaEntrada from "./charola/TarjetaEntrada.vue";
import PopoverFusionar from "./charola/PopoverFusionar.vue";
import DialogoAsignar from "./charola/DialogoAsignar.vue";

defineOptions({ name: "CajaTabCharola" });
const props = defineProps({
    vista: { type: Object, required: true },
    charola: { type: Object, required: true },
    // puede('fusion.crear') → ¿tiene mapa_red.caja.fusion.crear? CajaServicio lo pasa; por omisión todo visible.
    puede: { type: Function, default: () => true },
});
const emits = defineEmits(["actualizado", "crear-splitter"]);

const modelo = computed(() => modeloCharola(props.vista, props.charola));
const lienzo = computed(() => disposicionLienzo(modelo.value));
const r = computed(() => modelo.value.resumen);
const layerId = computed(() => props.vista.caja.id);
const reducir = typeof window !== "undefined" && window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;
const hormigas = (h) => animarCable(h, reducir);
const nombreSalida = (s) => nomenclatura({ ...props.vista.caja, salidas: s.cascada });

const dlgFusion = ref(false);
const dlgAsignar = ref(false);
const inicialFusion = ref({});
const guardando = ref(false);
const error = ref("");
const aviso = ref("");

const abrirFusion = (ini) => { error.value = ""; inicialFusion.value = ini; dlgFusion.value = true; };
const ejecutar = async (fn, cerrar) => {
    guardando.value = true; error.value = ""; aviso.value = "";
    try {
        await fn();
        if (cerrar) cerrar.value = false;
        emits("actualizado");
    } catch (e) {
        error.value = mensajeError(e);
        if (!cerrar) aviso.value = error.value; // acciones sin diálogo: el error va bajo la barra
    } finally { guardando.value = false; }
};
const accion = (_n, fn) => ejecutar(fn, null);
const confirmarFusion = (f) => ejecutar(() => fusionar(layerId.value, props.charola.id, {
    alcance: f.alcance, hilo_id: f.hiloId, buffer_id: f.bufferId, destino: f.destino, entrada_id: f.entradaId,
    buffer_numero: f.bufferNumero, hilo_inicial: f.hiloInicial, splitter_id: f.splitterId, perdida_db: f.perdidaDb,
}), dlgFusion);
const confirmarAsignar = (f) => ejecutar(() => asignarHilos(layerId.value, props.charola.id, {
    entrada_id: f.entradaId, buffer: f.bufferNumero, desde: f.desde, hasta: f.hasta,
}), dlgAsignar);
</script>

<style>
.caja-tab-charola .lienzo-scroll { overflow: auto; max-width: 100%; }
.caja-tab-charola .lienzo { position: relative; background-image: radial-gradient(#cfd8dc 1px, transparent 1px); background-size: 16px 16px; }
.caja-tab-charola .cables { position: absolute; left: 0; top: 0; pointer-events: none; }
.caja-tab-charola .hormiga { animation: hormiga-caja 1.2s linear infinite; }
@keyframes hormiga-caja { to { stroke-dashoffset: -24; } }
@media (prefers-reduced-motion: reduce) { .caja-tab-charola .hormiga { animation: none; } }
.caja-tab-charola .hueco-splitter, .caja-tab-charola .hueco-cliente { position: absolute; background: #fff; border: 1px dashed #90a4ae; border-radius: 6px; padding: 8px; width: 200px; }
</style>
