<template>
    <!-- #2154: bandera de un cable en tres columnas (Datos · Buffer · Hilos). Solo pantalla; quien la usa la coloca. -->
    <section class="mr-band" :class="`mr-band--${modo}`" :aria-label="`Cable ${titulo}`">
        <header class="mr-band__cab">
            <strong class="mr-band__nombre" :title="titulo">{{ titulo }}</strong>
            <button type="button" class="mr-band__cerrar" title="Cerrar" aria-label="Cerrar" @click="emit('cerrar')">✕</button>
        </header>
        <div class="mr-band__cuerpo">
            <div class="mr-band__col mr-band__col--datos">
                <div v-if="destino" class="mr-band__bloque mr-band__destino">
                    <span class="mr-band__sub">Conectada a</span>
                    <strong>{{ destino.nombre }}</strong>
                    <span v-for="l in destino.conteo" :key="l" class="mr-band__sub">{{ l }}</span>
                </div>
                <div class="mr-band__bloque mr-band__resumen">
                    <span v-for="l in resumen" :key="l">{{ l }}</span>
                </div>
                <button
                    v-if="modo === 'site' && puedeConectar"
                    type="button"
                    class="mr-band__todo"
                    :disabled="!hayLibres"
                    :title="hayLibres ? 'Conectar cable completo: todos sus hilos libres a un equipo' : 'El cable no tiene hilos libres'"
                    aria-label="Conectar cable completo"
                    @click="emit('conectar-completo')"
                >Conectar cable completo</button>
            </div>
            <div class="mr-band__col mr-band__col--buffers">
                <div class="mr-band__titulo">Buffer</div>
                <div class="mr-band__lista">
                    <div
                        v-for="b in buffers"
                        :key="b.clave"
                        class="mr-band__fila mr-band__fila--buffer"
                        :class="{ 'mr-band__fila--sel': bufferSel === b.clave, [`mr-band__fila--cerrado-${ESTILO_BUFFERS_CERRADOS}`]: !!bufferSel && bufferSel !== b.clave, 'mr-band__fila--arrastre': b.arrastrando }"
                        :aria-current="bufferSel === b.clave"
                        v-bind="b.atributos"
                        @click="emit('elegir-buffer', b.clave)"
                    >
                        <span
                            class="mr-band__punto"
                            :class="{ 'mr-band__punto--off': !b.jalable, 'mr-band__punto--sel': puntoSel === `b:${b.clave}` }"
                            :style="{ '--punto': b.color }"
                            :title="b.jalable ? `Jalar: lleva los hilos libres del buffer ${b.nombre}` : b.motivo || 'Sin hilos libres'"
                            :aria-label="`Conector del buffer ${b.nombre}`"
                            @pointerdown.stop.prevent="tomar($event, `b:${b.clave}`, b.jalable, { nivel: 'buffer', clave: b.clave, n: null, color: b.color })"
                        ></span>
                        <span class="mr-band__etiqueta">{{ b.nombre }}</span>
                        <slot name="accion-buffer" :buffer="b" />
                        <span class="mr-band__sub mr-band__fin">{{ b.total }}</span>
                    </div>
                </div>
            </div>
            <div class="mr-band__col mr-band__col--hilos">
                <div class="mr-band__titulo">{{ nombreSel === "" ? "Hilos · elige un buffer" : `Hilos · Buffer ${nombreSel}` }}<slot name="fin-titulo-hilos" /></div>
                <div class="mr-band__lista">
                    <div
                        v-for="h in hilos"
                        :key="`${bufferSel}:${h.n}`"
                        class="mr-band__fila mr-band__fila--hilo"
                        :class="{ 'mr-band__fila--atenuada': h.atenuado, 'mr-band__fila--arrastre': h.arrastrando }"
                        :title="h.detalle"
                        v-bind="h.atributos"
                    >
                        <span
                            class="mr-band__punto"
                            :class="{ 'mr-band__punto--off': !h.jalable, 'mr-band__punto--sel': puntoSel === `h:${bufferSel}:${h.n}` }"
                            :style="{ '--punto': h.color }"
                            :title="h.jalable ? 'Jalar: lleva este hilo' : h.motivo || h.detalle || 'Ya conectado'"
                            :aria-label="`Conector del hilo ${h.n}`"
                            @pointerdown.stop.prevent="tomar($event, `h:${bufferSel}:${h.n}`, h.jalable, { nivel: 'hilo', clave: bufferSel, n: h.n, color: h.color })"
                        ></span>
                        <span class="mr-band__etiqueta">{{ h.n }}</span>
                        <slot name="dato-hilo" :hilo="h" />
                        <slot name="accion-hilo" :hilo="h" />
                        <span class="mr-band__sub mr-band__fin">{{ h.estado }}</span>
                        <slot name="fin-hilo" :hilo="h" />
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
// #2154 — compartida entre el site («Dispositivos y conexiones») y la caja de empalme (#2150). No conecta nada:
// emite «punto» (pointerdown sobre el círculo de color de una fibra o buffer libre) y el dueño hace el arrastre.
import { computed, ref } from "vue";
import { ESTILO_BUFFERS_CERRADOS } from "../helper/banderasCaja";

const props = defineProps({
    modo: { type: String, default: "site", validator: (v) => ["site", "caja"].includes(v) },
    titulo: { type: String, default: "" },
    // { nombre, conteo: [texto…] } o null si el cable no está conectado a un organizador.
    destino: { type: Object, default: null },
    // Líneas de datos del cable.
    resumen: { type: Array, default: () => [] },
    puedeConectar: { type: Boolean, default: false },
    hayLibres: { type: Boolean, default: false },
    // [{ clave, nombre, color, total, jalable, arrastrando, motivo?, atributos? }]
    buffers: { type: Array, default: () => [] },
    bufferSel: { type: String, default: null },
    // Hilos del buffer elegido: [{ n, color, estado, detalle, atenuado, jalable, arrastrando, motivo?, atributos? }]
    hilos: { type: Array, default: () => [] },
});
const emit = defineEmits(["cerrar", "conectar-completo", "elegir-buffer", "punto"]);

const nombreSel = computed(() => props.buffers.find((b) => b.clave === props.bufferSel)?.nombre ?? "");
const puntoSel = ref(null);
const tomar = (evento, id, jalable, dato) => {
    if (!jalable) return;
    puntoSel.value = id;
    emit("punto", { evento, ...dato });
};
</script>

<style>
.mr-band { --band-bg: #fff; --band-fg: #1e1e1e; --band-sub: #5f6368; --band-borde: #0002; --band-sel: #e3f2fd; --band-azul: #1e88e5;
    width: 640px; max-width: calc(100vw - 8px); max-height: calc(100vh - 56px); display: flex; flex-direction: column; box-sizing: border-box;
    background: var(--band-bg); color: var(--band-fg); border: 1px solid var(--band-borde); border-radius: 8px; box-shadow: 0 6px 22px #0004; overflow: hidden; }
[data-layout-mode="dark"] .mr-band { --band-bg: var(--bg-surface); --band-fg: var(--text-primary); --band-sub: var(--text-secondary); --band-borde: var(--border-default); --band-sel: #1e88e547; }
.mr-band__cab { display: flex; align-items: center; gap: 8px; padding: 6px 8px 6px 12px; background: var(--band-azul); color: #fff; flex: none; }
.mr-band__nombre { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 14px; }
.mr-band__cerrar { background: none; border: 0; color: #fff; cursor: pointer; font-size: 15px; line-height: 1; padding: 4px 6px; border-radius: 4px; }
.mr-band__cerrar:hover { background: #fff3; }
.mr-band__cuerpo { display: flex; min-height: 0; }
.mr-band__col { display: flex; flex-direction: column; min-width: 0; min-height: 0; }
.mr-band__col + .mr-band__col { border-left: 1px solid var(--band-borde); }
.mr-band__col--datos { width: 190px; flex: none; gap: 8px; padding: 8px 10px; overflow-y: auto; font-size: 12px; line-height: 1.35; box-sizing: border-box; }
.mr-band__col--buffers { width: 150px; flex: none; }
.mr-band__col--hilos { flex: 1; }
.mr-band__bloque { display: flex; flex-direction: column; gap: 2px; overflow-wrap: anywhere; }
.mr-band__destino { padding-bottom: 8px; border-bottom: 1px solid var(--band-borde); }
.mr-band__destino strong { font-size: 13px; }
.mr-band__todo { background: var(--band-azul); color: #fff; border: 0; border-radius: 4px; padding: 7px 6px; font-size: 12px; font-weight: 600; cursor: pointer; flex: none; }
.mr-band__todo:disabled { opacity: 0.45; cursor: default; }
.mr-band__titulo { padding: 5px 10px; font-size: 12px; font-weight: 600; border-bottom: 1px solid var(--band-borde); flex: none; white-space: nowrap; }
/* Doce renglones de 26 px a la vista; con más, la barra es solo de esa columna. */
.mr-band__lista { overflow-x: hidden; overflow-y: auto; max-height: 312px; min-height: 0; }
.mr-band__fila { display: flex; align-items: center; gap: 6px; height: 26px; padding: 0 10px 0 6px; font-size: 13px; box-sizing: border-box; border-left: 3px solid transparent; }
.mr-band__fila--buffer { cursor: pointer; }
.mr-band__fila:hover { background: var(--band-sel); }
.mr-band__fila--sel { background: var(--band-sel); border-left-color: var(--band-azul); font-weight: 600; }
.mr-band__fila--sel.mr-band__fila--buffer { border: 1px solid #1E88E5; border-left-width: 3px; } /* #2404: borde del buffer abierto */
/* #2404: buffers cerrados con otro abierto — 'atenuar' al 20 % / 'ocultar' los colapsa a solo la etiqueta. */
.mr-band__fila--cerrado-atenuar { opacity: 0.2; }
.mr-band__fila--cerrado-ocultar > :not(.mr-band__etiqueta) { display: none; }
.mr-band__fila--arrastre { background: var(--band-sel); outline: 1px solid var(--band-azul); outline-offset: -1px; }
.mr-band__fila--atenuada > .mr-band__etiqueta, .mr-band__fila--atenuada > .mr-band__sub, .mr-band__fila--atenuada > .mr-band__punto { opacity: 0.4; }
.mr-band__etiqueta { min-width: 24px; white-space: nowrap; }
.mr-band__sub { color: var(--band-sub); }
.mr-band__fin { margin-left: auto; font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
/* El punto es el conector: 22 px de zona activa y el círculo de la fibra (14 px) al centro. */
.mr-band__punto { width: 22px; height: 22px; flex: none; position: relative; border-radius: 50%; cursor: grab; touch-action: none; }
.mr-band__punto::after { content: ""; position: absolute; inset: 4px; border-radius: 50%; background: var(--punto); box-shadow: 0 0 0 1px #0007, inset 0 0 0 1px #fff6; transition: transform 0.12s; }
.mr-band__punto:not(.mr-band__punto--off):hover { background: #1e88e533; }
.mr-band__punto:not(.mr-band__punto--off):hover::after { transform: scale(1.2); }
.mr-band__punto--sel { box-shadow: 0 0 0 2px var(--band-azul); background: #1e88e533; }
.mr-band__punto--off { cursor: not-allowed; }
@media (max-width: 1365px) {
    .mr-band { width: 320px; overflow-y: auto; }
    .mr-band__cuerpo { flex-direction: column; min-height: auto; }
    .mr-band__col--datos, .mr-band__col--buffers { width: auto; overflow: visible; }
    .mr-band__col { min-height: auto; flex: none; }
    .mr-band__col + .mr-band__col { border-left: 0; border-top: 1px solid var(--band-borde); }
}
</style>
