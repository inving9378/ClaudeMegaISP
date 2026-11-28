<template>
    <div class="mr-acc">
        <div v-if="aviso" class="mr-acc__aviso" role="status" aria-live="polite">
            <span>{{ aviso.texto }}</span>
            <q-btn v-if="aviso.deshacer" flat dense no-caps color="amber" label="Deshacer" @click="deshacer(aviso)" />
            <q-btn flat dense round size="sm" icon="close" aria-label="Cerrar aviso" @click="aviso = null" />
        </div>

        <Teleport to="body">
            <svg v-if="arrastre" class="mr-acc__arrastre" width="100%" height="100%">
                <line :x1="arrastre.x0" :y1="arrastre.y0" :x2="arrastre.x" :y2="arrastre.y" :stroke="arrastre.color" :stroke-width="GROSOR[modo]" stroke-dasharray="9 5" />
                <circle :cx="arrastre.x" :cy="arrastre.y" r="6" :fill="arrastre.color" />
            </svg>
        </Teleport>

        <!-- Vista previa antes de guardar (igual que el cable completo del site). -->
        <q-dialog :model-value="!!previa" persistent>
            <q-card v-if="previa" style="width: 460px; max-width: 95vw">
                <q-card-section class="text-h6">{{ previa.plan.detalle ? "Vas a conectar el splitter" : `Vas a fusionar ${elegidos.length} hilo${elegidos.length === 1 ? "" : "s"}` }}</q-card-section>
                <q-card-section class="q-pt-none">
                    <div class="text-weight-medium">{{ previa.titulo }}</div>
                    <ul class="mr-acc__previa">
                        <li v-for="b in previa.plan.porBuffer" :key="b.origen">
                            Buffer {{ b.origen }} → buffer {{ b.destino }} · {{ b.hilos.length === 1 ? `hilo ${b.hilos[0]}` : `${b.hilos.length} hilos` }}
                        </li>
                    </ul>
                    <div v-if="previa.plan.omitidos" class="text-negative q-mb-sm">{{ previa.plan.omitidos }} hilos no se fusionan: su pareja no existe o ya está ocupada.</div>
                    <q-checkbox v-if="ofreceSoloCompletos" v-model="previa.completos" dense label="Solo los buffers que entran completos" />
                    <div class="row q-col-gutter-sm q-mt-xs">
                        <div class="col-6"><q-select v-model="previa.type" :options="TIPOS" emit-value map-options outlined dense label="Tipo de empalme" /></div>
                        <div class="col-6"><q-input v-model="previa.perdida" type="number" step="0.01" min="0" outlined dense label="Pérdida (dB), opcional" /></div>
                    </div>
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps color="primary" label="Cancelar" :disable="guardando" @click="previa = null" />
                    <q-btn no-caps color="primary" label="Fusionar" :loading="guardando" @click="confirmar" />
                </q-card-actions>
            </q-card>
        </q-dialog>

        <form-junction :show="!!porEditar" :object="porEditar?.uniones[0]?.data ?? null" @hide="porEditar = null" @save="guardarEmpalme" />
        <dialog-confirm
            :show="!!porEliminar"
            :message="porEliminar?.ids.length > 1 ? `¿Eliminar estas ${porEliminar.ids.length} fusiones?` : '¿Eliminar esta fusión?'"
            @yes="eliminar"
            @no="porEliminar = null"
        />
        <dialog-confirm :show="!!porQuitar" :message="`¿Quitar ${porQuitar?.titulo ?? 'el cable'} de la caja?`" @yes="quitarCable" @no="porQuitar = null" />
    </div>
</template>

<script setup>
// #2169 — escrituras de fusiones de la caja de empalme, compartidas por «Fusiones» y «Banderas»: punta arrastrable,
// vista previa, guardar, Deshacer, editar/eliminar el empalme y quitar un cable (salió de CharolaFusiones, #2063).
import { computed, onBeforeUnmount, ref } from "vue";
import DialogConfirm from "../others/DialogConfirm.vue";
import FormJunction from "../devices/FormJunction.vue";
import { esJalon } from "../../helper/cascadaEntradas";
import { planFusion, soloCompletos } from "../../helper/fusionesCaja";
import { planPuerto } from "../../helper/splitterBanderas";
import { quitarConexiones, restaurarConexiones, saveConnection, saveConnectionMultiple } from "../../helper/connections-request";
import { unassignRoute } from "../../helper/layers-request";
import { devices, routes, getAttributesConnection, isAvaiableConnection } from "../../../../../composables/useMapConnections";

defineOptions({ name: "AccionesFusion" });

const props = defineProps({
    layer: Object,
    // 'cable' | 'buffer' | 'hilo'
    modo: String,
    // Selector de dónde se puede soltar la punta (elementos con data-route y, en su caso, data-buffer y data-n; o
    // data-puerto si es un puerto de splitter).
    destinos: String,
});
const emit = defineEmits(["update"]);

const GROSOR = { cable: 10, buffer: 6, hilo: 2 };
const TIPOS = [
    { label: "Fusión", value: "fusion" },
    { label: "Conectorizado", value: "conectorizado" },
    { label: "Mecánico", value: "mecanico" },
    { label: "Línea", value: "linea" },
];

// ── Punta arrastrable ────────────────────────────────────────────────────────
const arrastre = ref(null);
const mover = (e) => arrastre.value && (arrastre.value = { ...arrastre.value, x: e.clientX, y: e.clientY });
const detener = () => {
    window.removeEventListener("pointermove", mover);
    window.removeEventListener("pointerup", soltar);
    window.removeEventListener("keydown", cancelar);
    const a = arrastre.value;
    arrastre.value = null;
    return a;
};
const cancelar = (e) => e.key === "Escape" && detener();
const empezar = (e, origen, color) => {
    const r = e.currentTarget.getBoundingClientRect();
    arrastre.value = { origen, color, x0: r.left + r.width / 2, y0: r.top + r.height / 2, x: e.clientX, y: e.clientY };
    window.addEventListener("pointermove", mover);
    window.addEventListener("pointerup", soltar);
    window.addEventListener("keydown", cancelar);
};
const soltar = (e) => {
    const a = detener();
    if (!a || !esJalon({ x: a.x0, y: a.y0 }, { x: e.clientX, y: e.clientY })) return;
    const el = document.elementFromPoint(e.clientX, e.clientY)?.closest(props.destinos);
    if (!el) return; // soltó fuera de todo: se cancela
    const destino = el.dataset.puerto
        ? { puerto: Number(el.dataset.puerto) }
        : {
              route_id: Number(el.dataset.route),
              buffer: el.dataset.buffer ?? null,
              n: el.dataset.n === undefined ? null : Number(el.dataset.n),
          };
    const conPuerto = a.origen.puerto || destino.puerto;
    const plan = conPuerto
        ? planPuerto(routes.value, devices.value, a.origen, destino, props.modo, isAvaiableConnection)
        : planFusion(routes.value, a.origen, destino, props.modo, isAvaiableConnection);
    if (plan.error) return avisar(plan.error);
    const nombre = (id) => {
        const c = routes.value.find((r) => r.route_id === id);
        return `E${c.current_input} · ${c.text_node ?? "cable"}`;
    };
    previa.value = { plan, completos: false, type: "fusion", perdida: "", titulo: plan.detalle ?? `${nombre(a.origen.route_id)} → ${nombre(destino.route_id)}` };
};
onBeforeUnmount(detener);

// ── Guardar, editar, eliminar ────────────────────────────────────────────────
const previa = ref(null);
const guardando = ref(false);
const ofreceSoloCompletos = computed(() => {
    const p = previa.value?.plan;
    return !!p && props.modo === "cable" && p.porBuffer.some((b) => b.completo) && p.porBuffer.some((b) => !b.completo);
});
const elegidos = computed(() => (!previa.value ? [] : previa.value.completos ? soloCompletos(previa.value.plan) : previa.value.plan.pares));

const aviso = ref(null);
let avisoTimer = null;
const avisar = (texto, deshacerIds = null, accion = null) => {
    clearTimeout(avisoTimer);
    aviso.value = { texto, deshacer: accion, ids: deshacerIds };
    avisoTimer = setTimeout(() => (aviso.value = null), accion ? 30000 : 6000);
};
onBeforeUnmount(() => clearTimeout(avisoTimer));

const confirmar = async () => {
    const p = previa.value;
    const data = { type: p.type, loss_insertion_db: p.perdida === "" || p.perdida === null ? null : Number(p.perdida), loss_reflexion_db: null };
    const nuevas = elegidos.value.map(({ a, b }) => getAttributesConnection(a, b, props.layer.id, data));
    guardando.value = true;
    const r = await saveConnectionMultiple(props.layer.id, nuevas);
    guardando.value = false;
    if (!r) return avisar("No se pudo guardar la fusión. No se cambió nada.");
    previa.value = null;
    const ids = (r.connections ?? []).map((c) => c.id);
    emit("update", r);
    avisar(p.plan.detalle ? "Splitter conectado." : `${ids.length} hilo${ids.length === 1 ? "" : "s"} fusionado${ids.length === 1 ? "" : "s"}.`, ids, "quitar");
};

const deshacer = async ({ deshacer: accion, ids }) => {
    aviso.value = null;
    // #2231: quien avisa puede traer su propio «Deshacer».
    if (typeof accion === "function") return accion();
    const r = await (accion === "quitar" ? quitarConexiones : restaurarConexiones)(props.layer.id, ids);
    if (!r) return avisar("Ya no se pudo deshacer.");
    emit("update", r);
    avisar(accion === "quitar" ? "Fusión deshecha." : "Fusiones restauradas.");
};

const porEliminar = ref(null);
const eliminar = async () => {
    const ids = porEliminar.value.ids;
    porEliminar.value = null;
    const r = await quitarConexiones(props.layer.id, ids);
    if (!r) return avisar("No se pudo eliminar.");
    emit("update", r);
    avisar(`${ids.length} fusi${ids.length === 1 ? "ón eliminada" : "ones eliminadas"}.`, ids, "restaurar");
};

const porEditar = ref(null);
const guardarEmpalme = async (data) => {
    const uniones = porEditar.value.uniones.filter((u) => u.id !== null);
    porEditar.value = null;
    let fallas = 0;
    for (const u of uniones) {
        const r = await saveConnection({ id: u.id, data });
        if (r) u.conexion.data = r.data;
        else fallas++;
    }
    avisar(fallas ? `No se pudo guardar el empalme en ${fallas} de ${uniones.length} hilos.` : "Empalme guardado.");
};

const porQuitar = ref(null);
const quitarCable = async () => {
    const id = porQuitar.value.route_id;
    porQuitar.value = null;
    const r = await unassignRoute(id);
    if (!r) return avisar("No se pudo quitar el cable.");
    emit("update", r);
};

defineExpose({
    empezar,
    avisar,
    editar: (fila) => (porEditar.value = fila),
    eliminar: (fila) => (porEliminar.value = fila),
    // `cable` = { route_id, titulo }
    quitar: (cable) => (porQuitar.value = cable),
});
</script>

<style>
/* #2231: en la esquina, no al centro, donde está el splitter: el aviso ya no tapa sus puertos. */
.mr-acc__aviso { position: fixed; z-index: 6500; left: 40px; bottom: 24px; display: flex; align-items: center; gap: 10px; padding: 6px 12px; border-radius: 6px; background: #263238; color: #fff; font-size: 13px; box-shadow: 0 4px 14px #0005; }
.mr-acc__previa { margin: 6px 0 10px; padding-left: 18px; max-height: 200px; overflow: auto; }
.mr-acc__arrastre { position: fixed; inset: 0; z-index: 6600; pointer-events: none; }
</style>
