<template>
    <div class="mr-evid">
        <div class="mr-evid__barra">
            <template v-if="puedeEditar">
                <q-btn no-caps unelevated icon="upload" label="Subir fotos" class="mr-evid__primario" :loading="subiendo" @click="$refs.archivos.click()" />
                <q-btn no-caps outline icon="photo_camera" label="Tomar foto" class="mr-evid__sec" :disable="subiendo" @click="$refs.camara.click()" />
                <input ref="archivos" type="file" multiple accept="image/jpeg,image/png,image/webp" hidden @change="onArchivos" />
                <input ref="camara" type="file" accept="image/*" capture="environment" hidden @change="onArchivos" />
            </template>
            <q-space />
            <q-btn-toggle v-model="filtro" no-caps dense unelevated rounded toggle-color="primary" :options="opcionesFiltro" />
        </div>

        <div
            v-if="puedeEditar"
            class="mr-evid__zona"
            :class="{ 'mr-evid__zona--sobre': sobre }"
            @dragover.prevent="sobre = true"
            @dragleave.prevent="sobre = false"
            @drop.prevent="onDrop"
        >
            Arrastra fotos aquí
        </div>

        <div v-if="cargando" class="text-caption mr-evid__vacio">Cargando…</div>
        <div v-else-if="!visibles.length && !lecturasVisibles.length" class="mr-evid__vacio">
            <q-icon name="photo_camera" size="32px" />
            <div>{{ items.length ? "No hay fotos de este tipo." : `Sube la primera foto de ${etiquetaObjeto}.` }}</div>
        </div>
        <div v-else class="mr-evid__grid">
            <div v-for="l in lecturasVisibles" :key="'l' + l.id" class="mr-evid__card mr-evid__lectura">
                <div class="mr-evid__lectura-cab">
                    <span class="mr-evid__chip" :class="l.tipo_evidencia === 'antes' ? 'mr-evid__chip--antes' : 'mr-evid__chip--despues'">{{ etiquetaTipo(l.tipo_evidencia) }}</span>
                    <span class="mr-evid__meta">Lectura de potencia</span>
                </div>
                <div class="mr-evid__lectura-dbm">{{ l.salida_dbm != null ? `${l.salida_dbm.toFixed(1)} dBm` : "Sin datos" }}</div>
                <div class="mr-evid__meta">Salida del splitter</div>
                <div v-if="l.diferencia_db != null" class="mr-evid__meta">
                    Diferencia vs teórico: <b>{{ l.diferencia_db > 0 ? "+" : "" }}{{ l.diferencia_db.toFixed(1) }} dB</b>
                    · <span :class="'mr-evid__sem--' + l.semaforo">{{ etiquetaSemaforo[l.semaforo] || "—" }}</span>
                </div>
                <div v-if="l.cambio_vs_antes_db != null" class="mr-evid__meta" :class="l.cambio_vs_antes_db >= 0 ? 'mr-evid__mejoro' : 'mr-evid__empeoro'">
                    {{ l.cambio_vs_antes_db >= 0 ? "Mejoró" : "Empeoró" }} {{ Math.abs(l.cambio_vs_antes_db).toFixed(1) }} dB vs el antes
                </div>
                <div class="mr-evid__meta">{{ fecha(l.fecha) }} · {{ l.autor || "—" }}</div>
            </div>
            <div v-for="e in visibles" :key="e.id" class="mr-evid__card" @click="abrir(e)">
                <img :src="e.url_thumb" :alt="e.nota || 'Evidencia'" loading="lazy" />
                <div class="mr-evid__titulo">{{ e.nota || "Sin nota" }}</div>
                <div class="mr-evid__meta">{{ etiquetaTipo(e.tipo_evidencia) }} · {{ fecha(e.fecha) }} · {{ e.autor || "—" }}</div>
            </div>
        </div>

        <fotos-ordenes-caja v-if="tipo !== 'site'" :key="`${tipo}-${objetoId}`" :layer-id="objetoId" />

        <q-dialog v-model="visor">
            <q-card v-if="sel" class="mr-evid__visor">
                <img :src="sel.url" :alt="sel.nota || 'Evidencia'" />
                <q-card-section>
                    <q-select v-model="sel.tipo_evidencia" dense outlined emit-value map-options :options="opcionesTipo" label="Tipo" :disable="!puedeEditar" />
                    <q-input v-model="sel.nota" dense outlined label="Nota" maxlength="255" class="q-mt-sm" :readonly="!puedeEditar" />
                    <div class="text-caption q-mt-sm">{{ fecha(sel.fecha) }} · {{ sel.autor || "—" }}</div>
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps icon="download" label="Descargar" :href="sel.url" :download="`evidencia-${sel.id}.jpg`" />
                    <q-btn v-if="puedeEditar" flat no-caps color="primary" label="Guardar" @click="guardar" />
                    <q-btn v-if="puedeEditar" flat no-caps color="negative" icon="delete" label="Eliminar" @click="confirmando = true" />
                    <q-btn flat no-caps label="Cerrar" v-close-popup />
                </q-card-actions>
            </q-card>
        </q-dialog>

        <q-dialog v-model="confirmando">
            <q-card>
                <q-card-section>¿Eliminar esta foto? Queda recuperable por el equipo técnico.</q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps label="Cancelar" v-close-popup />
                    <q-btn flat no-caps color="negative" label="Eliminar" @click="eliminar" />
                </q-card-actions>
            </q-card>
        </q-dialog>
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from "vue";
import axios from "axios";
import { message } from "../../../../../helpers/toastMsg";
import FotosOrdenesCaja from "./FotosOrdenesCaja.vue";

/** Item #2360 — pestaña «Evidencias»: un solo componente para caja de empalme, caja de servicio y site. */
const props = defineProps({
    tipo: { type: String, required: true }, // caja_empalme | caja_servicio | site
    objetoId: { type: [Number, String], required: true },
    puedeEditar: { type: Boolean, default: false },
});
const emit = defineEmits(["contador"]);

const base = "/mapa-red/api/evidencias";
const items = ref([]);
const cargando = ref(false);
const subiendo = ref(false);
const sobre = ref(false);
const filtro = ref("todas");
const visor = ref(false);
const confirmando = ref(false);
const sel = ref(null);

const opcionesTipo = [
    { label: "Antes", value: "antes" },
    { label: "Después", value: "despues" },
    { label: "Incidencia", value: "incidencia" },
];
const opcionesFiltro = [{ label: "Todas", value: "todas" }, ...opcionesTipo.map((o) => ({ label: o.label, value: o.value }))];
const etiquetaObjeto = computed(() => ({ caja_empalme: "esta caja", caja_servicio: "esta caja", site: "este site" }[props.tipo]));
const etiquetaTipo = (v) => opcionesTipo.find((o) => o.value === v)?.label || v;
const fecha = (f) => (f ? f.slice(0, 16).replace("T", " ") : "");
const lecturas = ref([]);
const etiquetaSemaforo = { verde: "En rango", ambar: "Atención", rojo: "Fuera de rango" };
const lecturasVisibles = computed(() => (filtro.value === "todas" ? lecturas.value : lecturas.value.filter((l) => l.tipo_evidencia === filtro.value)));
const visibles = computed(() => (filtro.value === "todas" ? items.value : items.value.filter((e) => e.tipo_evidencia === filtro.value)));

async function cargar() {
    cargando.value = true;
    try {
        items.value = (await axios.get(`${base}/${props.tipo}/${props.objetoId}`)).data;
        // #3073 — lecturas «Guardar antes/después» de la caja de servicio, junto a las fotos.
        lecturas.value = props.tipo === "caja_servicio"
            ? (await axios.get(`${base}/caja_servicio/${props.objetoId}/lecturas`).catch(() => ({ data: [] }))).data
            : [];
        emit("contador", items.value.length + lecturas.value.length);
    } catch (e) {
        message("No se pudieron cargar las evidencias.", "negative");
    } finally {
        cargando.value = false;
    }
}

async function subir(files) {
    files = Array.from(files).slice(0, 10);
    if (!files.length) return;
    const fd = new FormData();
    files.forEach((f) => fd.append("fotos[]", f));
    fd.append("tipo_evidencia", filtro.value === "todas" ? "antes" : filtro.value);
    subiendo.value = true;
    try {
        const { data } = await axios.post(`${base}/${props.tipo}/${props.objetoId}`, fd);
        if (data.rechazadas?.length) message(`No se aceptaron: ${data.rechazadas.join(", ")}`, "warning");
    } catch (e) {
        message(e.response?.data?.message || "No se pudieron subir las fotos.", "negative");
    } finally {
        subiendo.value = false;
        await cargar();
    }
}
const onArchivos = (ev) => { subir(ev.target.files); ev.target.value = ""; };
const onDrop = (ev) => { sobre.value = false; subir(ev.dataTransfer.files); };
const abrir = (e) => { sel.value = { ...e }; visor.value = true; };

async function guardar() {
    try {
        await axios.put(`${base}/${sel.value.id}`, { nota: sel.value.nota, tipo_evidencia: sel.value.tipo_evidencia });
        visor.value = false;
        await cargar();
    } catch (e) {
        message("No se pudo guardar.", "negative");
    }
}
async function eliminar() {
    try {
        await axios.delete(`${base}/${sel.value.id}`);
        confirmando.value = false;
        visor.value = false;
        await cargar();
    } catch (e) {
        message("No se pudo eliminar.", "negative");
    }
}

onMounted(cargar);
watch(() => [props.tipo, props.objetoId], cargar);
</script>

<style scoped>
.mr-evid { padding: 12px; color: var(--text-primary); }
.mr-evid__barra { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; }
.mr-evid__primario { background: #1E88E5; color: #fff; }
.mr-evid__sec { color: #1E88E5; }
.mr-evid__zona { border: 2px dashed #1E88E5; border-radius: 8px; padding: 14px; text-align: center; color: var(--text-secondary); margin-bottom: 12px; }
.mr-evid__zona--sobre { background: var(--bg-hover); }
.mr-evid__vacio { text-align: center; padding: 28px; color: var(--text-secondary); }
.mr-evid__grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
.mr-evid__card { cursor: pointer; border: 1px solid var(--border-color, rgba(128,128,128,.3)); border-radius: 8px; overflow: hidden; background: var(--bg-card, transparent); }
.mr-evid__card img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; display: block; }
.mr-evid__titulo { padding: 4px 8px 0; font-weight: 600; font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.mr-evid__lectura { cursor: default; padding: 8px; background: #E1F2FB; border-color: #4FB3E8; color: #1b2a35; }
.mr-evid__lectura .mr-evid__meta { padding: 0; color: #3d5566; }
.mr-evid__lectura-cab { display: flex; gap: 6px; align-items: center; margin-bottom: 4px; }
.mr-evid__lectura-dbm { font-size: 20px; font-weight: 700; }
.mr-evid__chip { font-size: 11px; font-weight: 700; color: #fff; padding: 1px 8px; border-radius: 10px; }
.mr-evid__chip--antes { background: #E65100; }
.mr-evid__chip--despues { background: #2E7D32; }
.mr-evid__sem--verde, .mr-evid__mejoro { color: #2E7D32; font-weight: 600; }
.mr-evid__sem--ambar { color: #B26A00; font-weight: 600; }
.mr-evid__sem--rojo, .mr-evid__empeoro { color: #C62828; font-weight: 600; }
[data-layout-mode="dark"] .mr-evid .mr-evid__lectura { background: #12303f; border-color: #3a8fbf; color: #e6f3fa; }
[data-layout-mode="dark"] .mr-evid .mr-evid__lectura .mr-evid__meta { color: #b9d4e3; }
.mr-evid__meta { padding: 0 8px 6px; font-size: 11px; color: var(--text-secondary); }
/* #2635: en oscuro el panel quedaba blanco (q-layout bg-white del site) con texto claro encima.
   Solo reglas bajo [data-layout-mode="dark"]: el modo claro no cambia. */
[data-layout-mode="dark"] .mr-evid { background: var(--bg-surface); color: var(--text-primary); min-height: 100%; }
[data-layout-mode="dark"] .mr-evid .mr-evid__sec,
[data-layout-mode="dark"] .mr-evid :deep(.mr-evid__sec .q-btn__content) { color: #64B5F6 !important; }
[data-layout-mode="dark"] .mr-evid :deep(.q-btn-toggle .q-btn:not(.bg-primary)) { background: var(--bg-hover) !important; color: var(--text-primary) !important; }
[data-layout-mode="dark"] .mr-evid .mr-evid__zona,
[data-layout-mode="dark"] .mr-evid .mr-evid__vacio { color: var(--text-primary); }
.mr-evid__visor { width: 640px; max-width: 95vw; }
.mr-evid__visor img { width: 100%; max-height: 55vh; object-fit: contain; display: block; background: #000; }
</style>
