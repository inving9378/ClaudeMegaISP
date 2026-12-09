<template>
    <!-- #2423: franja de drops (lo que existe físicamente en la caja). Detrás de mapared.franja_drops_enabled. -->
    <div class="mr-fd" :class="{ 'mr-fd--min': minimizado }" :style="{ transform: `translate(${pos.dx}px, ${pos.dy}px)` }" data-bloque-drops>
        <header class="mr-fd__enc">
            <span v-if="hasEdit" class="mr-fd__asa" title="Arrastrar para mover el bloque" @pointerdown.prevent="empezar"><q-icon name="drag_indicator" size="16px" /></span>
            <b class="mr-fd__titulo">Drops · {{ banderitas.length }}</b>
            <span class="mr-fd__flechas">
                <template v-if="hasEdit">
                    <q-btn flat round dense size="7px" icon="arrow_upward" aria-label="Subir el bloque Drops" @click="paso(0, -PASO)"><q-tooltip>Subir</q-tooltip></q-btn>
                    <q-btn flat round dense size="7px" icon="arrow_downward" aria-label="Bajar el bloque Drops" @click="paso(0, PASO)"><q-tooltip>Bajar</q-tooltip></q-btn>
                    <q-btn flat round dense size="7px" icon="arrow_back" aria-label="Mover el bloque Drops a la izquierda" @click="paso(-PASO, 0)"><q-tooltip>Izquierda</q-tooltip></q-btn>
                    <q-btn flat round dense size="7px" icon="arrow_forward" aria-label="Mover el bloque Drops a la derecha" @click="paso(PASO, 0)"><q-tooltip>Derecha</q-tooltip></q-btn>
                </template>
                <q-btn flat round dense size="7px" :icon="minimizado ? 'unfold_more' : 'unfold_less'" :aria-label="minimizado ? 'Expandir Drops' : 'Minimizar Drops'" @click="alternarMin"><q-tooltip>{{ minimizado ? "Expandir" : "Minimizar" }}</q-tooltip></q-btn>
                <q-btn flat round dense size="7px" icon="more_vert" aria-label="Más opciones de Drops">
                    <q-menu><q-list dense style="min-width: 190px"><q-item v-close-popup clickable @click="reubicar"><q-item-section>Volver a su lugar</q-item-section></q-item></q-list></q-menu>
                </q-btn>
                <q-btn flat round dense size="7px" :icon="oculto ? 'visibility_off' : 'visibility'" :aria-label="oculto ? 'Mostrar los drops' : 'Ocultar los drops'" @click="oculto = !oculto"><q-tooltip>{{ oculto ? "Mostrar" : "Ocultar" }}</q-tooltip></q-btn>
            </span>
        </header>
        <div v-if="!minimizado && !oculto" class="mr-fd__cuerpo">
        <div v-if="!banderitas.length" class="mr-fd__vacio">Sin drops todavía</div>
        <div v-else class="mr-fd__fila" role="list" aria-label="Cables drop de la caja">
            <div v-for="b in banderitas" :key="b.clave" class="mr-fd__item" role="listitem">
                <span class="mr-fd__puerto">{{ b.etiqueta }}</span>
                <div
                    class="mr-fd__ban"
                    :class="[`mr-fd__ban--${b.estado}`, tonoDe(b)]"
                    :draggable="ligable(b) ? 'true' : 'false'"
                    :data-drop-cliente="b.clienteId"
                    :data-estado="b.estado"
                    @dragstart="tomar($event, b)"
                    @dragend="clienteArrastrado = null"
                >
                    <q-tooltip class="mr-fd__tip">{{ tooltipBanderita(b) }}</q-tooltip>
                    <span class="mr-fd__hilo" :style="{ background: b.hilo }"></span>
                    <div class="mr-fd__botones">
                        <q-btn v-if="b.estado === 'inactivo' && hasEdit" round dense size="7px" color="grey-7" icon="link_off" aria-label="Desconectar del puerto" @click="emit('desconectar', b.salida)"><q-tooltip>Desconectar del puerto</q-tooltip></q-btn>
                        <q-btn v-else-if="b.estado === 'sin-puerto'" round dense size="7px" color="primary" icon="link" aria-label="Conectar" :disable="!ligable(b)"><q-tooltip>{{ ligable(b) ? "Arrastra la banderita a un puerto libre del splitter" : "Sin tarjeta en la caja: no se puede conectar" }}</q-tooltip></q-btn>
                        <q-btn v-else round dense size="7px" color="primary" icon="route" aria-label="Ruta"><q-tooltip>{{ b.estado === "libre" ? "Sin ruta" : `Splitter ${b.splitter ?? ""} · puerto ${b.puerto ?? ""}` }}</q-tooltip></q-btn>
                        <q-btn round dense size="7px" color="secondary" icon="sticky_note_2" aria-label="Nota">
                            <q-tooltip>Nota</q-tooltip>
                            <q-menu style="max-width: 320px">
                                <q-list dense>
                                    <q-item><q-item-section><q-item-label caption>Domicilio</q-item-label><q-item-label>{{ b.domicilio || "sin dato" }}</q-item-label></q-item-section></q-item>
                                    <q-item v-if="b.port.data?.reason"><q-item-section><q-item-label caption>Motivo</q-item-label><q-item-label>{{ b.port.data.reason }}</q-item-label></q-item-section></q-item>
                                </q-list>
                            </q-menu>
                        </q-btn>
                        <q-btn v-if="hasEdit && b.estado !== 'libre'" round dense size="7px" color="negative" icon="delete" aria-label="Quitar el cable de la caja" @click="porQuitar = b"><q-tooltip>Quitar el cable de la caja</q-tooltip></q-btn>
                    </div>
                    <span class="mr-fd__texto"><q-icon v-if="b.estado === 'sin-puerto' && b.domicilio" name="home" size="12px" />{{ b.texto }}</span>
                </div>
            </div>
        </div>
        <footer class="mr-fd__pie">{{ libres }} {{ libres === 1 ? "puerto libre" : "puertos libres" }}</footer>
        </div>
        <dialog-confirm :show="!!porQuitar" :message="MENSAJE_QUITAR_DROP" @yes="quitar" @no="porQuitar = null" />
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from "vue";
import DialogConfirm from "../others/DialogConfirm.vue";
import { clienteArrastrado } from "../../helper/arrastreCliente";
import { banderitasDrop, tooltipBanderita } from "../../helper/franjaDrops";
import { clientStatusToneClass } from "../../../../../helpers/clientStatus";
import { MENSAJE_QUITAR_DROP } from "../../helper/derivacionCaja";
import { removeClientFromDrop } from "../../helper/connections-request";
import { connections, devices, routes } from "../../../../../composables/useMapConnections";

defineOptions({ name: "FranjaDrops" });

const props = defineProps({ hasEdit: Boolean, layerId: { type: Number, default: null }, libres: { type: Number, default: 0 }, tipicas: { type: Object, default: () => ({}) }, porLigar: { type: Array, default: () => [] } });
const emit = defineEmits(["update", "desconectar"]);

// Solo una cápsula por drop que existe: los puertos sin cliente ni domicilio no se dibujan.
const banderitas = computed(() => banderitasDrop(devices.value, routes.value, connections.value, props.tipicas).filter((b) => b.estado !== "libre"));

// Posición y minimizado: se recuerdan por caja en este navegador (sin tocar la base de datos).
const PASO = 40;
const LIMITE = 3000;
const clave = computed(() => `mapared.bloque_drops.${props.layerId ?? "sin"}`);
const leer = () => {
    try {
        const v = JSON.parse(localStorage.getItem(clave.value) ?? "null");
        return { dx: Number(v?.dx) || 0, dy: Number(v?.dy) || 0, min: !!v?.min };
    } catch (e) {
        return { dx: 0, dy: 0, min: false };
    }
};
const inicial = leer();
const pos = ref({ dx: inicial.dx, dy: inicial.dy });
const minimizado = ref(inicial.min);
const oculto = ref(false);
const guardar = () => {
    try {
        localStorage.setItem(clave.value, JSON.stringify({ ...pos.value, min: minimizado.value }));
    } catch (e) {
        /* sin almacenamiento: la posición vale solo mientras la caja está abierta */
    }
};
watch(clave, () => {
    const v = leer();
    pos.value = { dx: v.dx, dy: v.dy };
    minimizado.value = v.min;
});
const poner = (dx, dy) => {
    pos.value = { dx: Math.max(-LIMITE, Math.min(LIMITE, Math.round(dx))), dy: Math.max(-LIMITE, Math.min(LIMITE, Math.round(dy))) };
};
const paso = (x, y) => {
    poner(pos.value.dx + x, pos.value.dy + y);
    guardar();
};
const alternarMin = () => {
    minimizado.value = !minimizado.value;
    guardar();
};
const reubicar = () => {
    poner(0, 0);
    guardar();
};
let arranque = null;
const mover = (e) => arranque && poner(arranque.dx + e.clientX - arranque.x, arranque.dy + e.clientY - arranque.y);
const soltar = () => {
    arranque = null;
    window.removeEventListener("pointermove", mover);
    window.removeEventListener("pointerup", soltar);
    guardar();
};
const empezar = (e) => {
    arranque = { x: e.clientX, y: e.clientY, dx: pos.value.dx, dy: pos.value.dy };
    window.addEventListener("pointermove", mover);
    window.addEventListener("pointerup", soltar);
};
onBeforeUnmount(() => {
    window.removeEventListener("pointermove", mover);
    window.removeEventListener("pointerup", soltar);
});
// Misma regla que DropOut (#2324): se arrastra el cliente con tarjeta en la caja y sin unión.
// #2453 — color por estado del cliente con el mapeo único del sistema (item #488): verde Activo, rojo Bloqueado,
// ámbar Inactivo, azul Nuevo, gris Cancelado y gris cálido Desinstalado, en claro y en oscuro (tokens de app.scss).
const tonoDe = (b) => {
    const tono = b.estadoCliente ? clientStatusToneClass(b.estadoCliente) : "";
    return tono ? `${tono} mr-fd__ban--tono` : "";
};
const ligable = (b) => props.hasEdit && b.estado === "sin-puerto" && props.porLigar.some((c) => c.clienteId === b.clienteId);
const tomar = (ev, b) => {
    if (!ligable(b)) return;
    ev.dataTransfer.effectAllowed = "link";
    ev.dataTransfer.setData("text/plain", String(b.numero ?? ""));
    clienteArrastrado.value = b.clienteId;
};
onBeforeUnmount(() => (clienteArrastrado.value = null));

const porQuitar = ref(null);
const quitar = async () => {
    const id = porQuitar.value.port.id;
    porQuitar.value = null;
    const r = await removeClientFromDrop(id);
    if (r) emit("update", r);
};
</script>

<style>
/* #2453 — con estado de cliente conocido, la banderita toma fondo, borde y texto del tono del estado (variables
   --estado-* de app.scss, las mismas del listado de clientes). Se conserva el estilo del borde (punteado = sin puerto). */
.mr-fd .mr-fd__ban.mr-fd__ban--tono { background: var(--estado-bg); border-color: var(--estado-border); color: var(--estado-text); box-shadow: inset 0 3px 0 var(--estado-accent); }
.mr-fd { position: relative; margin: 26px auto 0; width: fit-content; max-width: 100%; border: 1px solid #1e88e5; border-radius: 8px; background: #fff; color: #1a1a1a; }
.mr-fd::before { content: ""; position: absolute; left: 50%; top: -26px; height: 26px; border-left: 1px solid #1e88e5; }
.mr-fd__enc { display: flex; align-items: center; gap: 6px; padding: 3px 6px; background: #1e88e5; color: #fff; border-radius: 7px 7px 0 0; }
.mr-fd--min .mr-fd__enc { border-radius: 7px; }
.mr-fd__asa { cursor: grab; display: inline-flex; touch-action: none; }
.mr-fd__titulo { flex: 1; font-size: 13px; white-space: nowrap; }
.mr-fd__flechas { display: inline-flex; align-items: center; }
.mr-fd__cuerpo { padding: 8px; }
.mr-fd__vacio { padding: 6px 12px; font-size: 12px; opacity: 0.75; text-align: center; }
.mr-fd__pie { margin-top: 6px; font-size: 11px; opacity: 0.8; text-align: center; }
.body--dark .mr-fd { background: #1b2733; color: #e8eaed; }
.mr-fd__fila { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; max-width: 100%; }
.mr-fd__item { display: flex; flex-direction: column; align-items: center; gap: 3px; flex: 0 0 auto; }
.mr-fd__puerto { font-size: 11px; opacity: 0.75; }
.mr-fd__ban { position: relative; width: 38px; height: 122px; box-sizing: border-box; border-radius: 8px; border: 0.5px solid #bbdefb; background: #f1f8fe; color: #1a1a1a; display: flex; flex-direction: column; align-items: center; overflow: hidden; }
.mr-fd__hilo { align-self: stretch; height: 3px; flex: 0 0 3px; }
.mr-fd__botones { display: flex; flex-direction: column; gap: 2px; margin-top: 3px; }
.mr-fd__botones .q-btn { width: 20px; height: 20px; min-width: 20px; min-height: 20px; }
.mr-fd__texto { flex: 1; min-height: 0; writing-mode: vertical-rl; transform: rotate(180deg); font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding: 2px 0; }
.mr-fd__ban--inactivo { background: #eceff1; border-color: #cfd8dc; }
.mr-fd__ban--sin-puerto { background: #fff8e1; border: 1px dashed #ffd54f; }
.mr-fd__ban--libre { background: transparent; border: 1px dashed currentColor; opacity: 0.7; }
.body--dark .mr-fd__ban { color: #e8eaed; }
.body--dark .mr-fd__ban--activo { background: #10283a; border-color: #1e88e5; }
.body--dark .mr-fd__ban--inactivo { background: #2b3238; border-color: #455a64; }
.body--dark .mr-fd__ban--sin-puerto { background: #3a3218; border-color: #b8962e; }
.mr-fd__tip { white-space: pre-line; }
</style>
