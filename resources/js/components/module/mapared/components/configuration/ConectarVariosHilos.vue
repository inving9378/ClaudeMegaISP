<template>
    <q-dialog :model-value="show" @update:model-value="(v) => !v && emit('cerrar')">
        <q-card class="mr-cvh" style="width: 560px; max-width: 95vw">
            <q-card-section class="text-h6">Conectar varios hilos</q-card-section>
            <q-card-section class="q-pt-none">
                <div class="row q-col-gutter-sm">
                    <div class="col-6"><q-select v-model="origen" :options="opcionesCable" emit-value map-options outlined dense label="Cable de origen" /></div>
                    <div class="col-6"><q-select v-model="destino" :options="opcionesCable" emit-value map-options outlined dense label="Cable de destino" /></div>
                    <div class="col-6"><q-select v-model="buffer" :options="opcionesBuffer" emit-value map-options outlined dense label="Buffer" /></div>
                    <div class="col-6">
                        <q-btn-toggle v-model="modo" :options="MODOS_VARIOS" dense no-caps unelevated toggle-color="primary" padding="4px 10px" class="mr-cvh__modos" />
                    </div>
                    <template v-if="modo === 'rango'">
                        <div class="col-4"><q-input v-model="desde" type="number" min="1" outlined dense label="Origen: del hilo" /></div>
                        <div class="col-4"><q-input v-model="hasta" type="number" min="1" outlined dense label="Origen: al hilo" /></div>
                        <div class="col-4"><q-input v-model="destinoDesde" type="number" min="1" outlined dense label="Destino: empieza en" /></div>
                    </template>
                </div>

                <div v-if="plan.error" class="mr-cvh__error text-negative q-mt-sm" role="alert">{{ plan.error }}</div>
                <div v-if="plan.omitidos.length" class="mr-cvh__omitidos q-mt-sm" role="status">
                    Se omiten {{ plan.omitidos.length }} (no se pisa ninguna fusión): {{ plan.omitidos.map((o) => `${o.n}→${o.m} ${o.motivo}`).join(", ") }}.
                </div>
                <div v-if="plan.pares.length" class="text-caption q-mt-sm">
                    Vista previa{{ plan.desfase ? ` · desfase de ${plan.desfase}` : " · uno a uno" }}
                </div>
                <ul v-if="plan.pares.length" class="mr-cvh__previa">
                    <li v-for="p in plan.pares" :key="p.n">
                        <i class="mr-cvh__color" :style="{ background: colorPorNumero(p.n).hex }"></i>{{ p.n }}
                        <span class="mr-cvh__flecha">→</span>
                        <i class="mr-cvh__color" :style="{ background: colorPorNumero(p.m).hex }"></i>{{ p.m }}
                    </li>
                </ul>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps color="primary" label="Cancelar" :disable="guardando" @click="emit('cerrar')" />
                <q-btn no-caps color="primary" :label="textoBoton(plan)" :disable="!!plan.error" :loading="guardando" @click="conectar" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
// #2367 — «Conectar varios hilos» dentro de Banderas: buffer completo o rango con desfase, dentro de un buffer. El plan sale de
// helper/conexionMultiple.js; guardar usa el mismo servicio de fusión (connections-multiple) con su Deshacer.
import { computed, ref, watch } from "vue";
import { colorPorNumero } from "../../../../../helpers/coloresFibra";
import { indiceCables } from "../../helper/fusionesCaja";
import { MODOS_VARIOS, planRango, textoBoton } from "../../helper/conexionMultiple";
import { saveConnectionMultiple } from "../../helper/connections-request";
import { getAttributesConnection, isAvaiableConnection, routes } from "../../../../../composables/useMapConnections";

defineOptions({ name: "ConectarVariosHilos" });

const props = defineProps({ show: Boolean, layer: Object });
const emit = defineEmits(["cerrar", "update", "conectado"]);

const origen = ref(null);
const destino = ref(null);
const buffer = ref(1);
const modo = ref("completo");
const desde = ref(1);
const hasta = ref(1);
const destinoDesde = ref(1);
const guardando = ref(false);

const cables = computed(() => indiceCables(routes.value).cables);
const opcionesCable = computed(() => cables.value.map((c) => ({ label: `E${c.input} · ${c.cable.text_node ?? "cable"} (${c.total} hilos)`, value: c.route_id })));
const opcionesBuffer = computed(() => (cables.value.find((c) => c.route_id === origen.value)?.buffers ?? []).map((b) => ({ label: `Buffer ${b.nombre} (${b.hilos.length} hilos)`, value: b.numero })));

watch(
    () => props.show,
    (v) => {
        if (!v) return;
        origen.value = cables.value[0]?.route_id ?? null;
        destino.value = cables.value[1]?.route_id ?? null;
        buffer.value = 1;
        modo.value = "completo";
    }
);
watch([origen, buffer], () => {
    const b = cables.value.find((c) => c.route_id === origen.value)?.buffers.find((x) => x.numero === buffer.value);
    if (!b) buffer.value = cables.value.find((c) => c.route_id === origen.value)?.buffers[0]?.numero ?? 1;
    const total = b?.hilos.length ?? 1;
    desde.value = 1;
    hasta.value = total;
    destinoDesde.value = 1;
});

const plan = computed(() => planRango(routes.value, { origen: origen.value, destino: destino.value, buffer: buffer.value, modo: modo.value, desde: desde.value, hasta: hasta.value, destinoDesde: destinoDesde.value }, isAvaiableConnection));

const conectar = async () => {
    const p = plan.value;
    if (p.error || !p.pares.length) return;
    const data = { type: "fusion", loss_insertion_db: null, loss_reflexion_db: null };
    const nuevas = p.pares.map(({ a, b }) => getAttributesConnection(a, b, props.layer.id, data));
    const nombre = (id) => cables.value.find((c) => c.route_id === id);
    guardando.value = true;
    // #3292 — si el servidor rechaza (422/409) se muestra su motivo.
    let aviso = null;
    const r = await saveConnectionMultiple(props.layer.id, nuevas, (texto) => (aviso = texto), {
        cable_origen: nombre(origen.value)?.input,
        cable_destino: nombre(destino.value)?.input,
        buffer: p.origenBuffer,
        modo: modo.value,
        desde: modo.value === "rango" ? Number(desde.value) : 1,
        hasta: modo.value === "rango" ? Number(hasta.value) : p.pares.length,
        destino_desde: modo.value === "rango" ? Number(destinoDesde.value) : 1,
        desfase: p.desfase,
    });
    guardando.value = false;
    if (!r) return emit("conectado", { error: aviso ?? "No se pudo conectar. No se cambió nada." });
    emit("update", r);
    emit("conectado", { ids: (r.connections ?? []).map((c) => c.id), n: p.pares.length });
    emit("cerrar");
};
</script>

<style>
.mr-cvh__previa { list-style: none; margin: 4px 0 0; padding: 0; max-height: 220px; overflow: auto; display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 2px 10px; }
.mr-cvh__color { display: inline-block; width: 12px; height: 12px; margin-right: 4px; border-radius: 50%; border: 1px solid #0004; vertical-align: -1px; }
.mr-cvh__flecha { margin: 0 6px; color: #1e88e5; }
.mr-cvh__omitidos { padding: 4px 8px; border-radius: 6px; background: #ffb30033; border: 1px solid #ffb300; font-size: 12px; }
.mr-cvh__error { font-size: 13px; }
[data-layout-mode="dark"] .mr-cvh__modos .q-btn:not(.bg-primary) *:not(#_) { color: var(--text-primary) !important; }
</style>
