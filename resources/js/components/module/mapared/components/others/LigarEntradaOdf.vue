<template>
    <!-- #1901 (F2 de #1892): acción «Ligar troncal» de la vista trasera del ODF. Elige entrada del site, hilos y desfase
         (primer puerto), avisa rojo/ámbar antes de guardar y guarda el plan completo con PUT (409 choque / 422 datos).
         Diseño: docs/mapared/entradas-site-odf.md §1 y §5b. Solo toca data.entradas_odf del ODF. -->
    <div class="leo" data-no-arrastre @pointerdown.stop>
        <q-btn v-if="!abierto" dense flat no-caps size="sm" icon="add_link" label="Ligar troncal" :disable="!libres.length" @click="abrir" />
        <div v-else class="leo__form">
            <div class="leo__fila">
                <label>Entrada
                    <select v-model.number="f.entrada_id" @change="alElegir">
                        <option :value="null" disabled>— elegir —</option>
                        <option v-for="e in libres" :key="e.id" :value="e.id">{{ e.nombre || "Entrada " + e.id }}{{ e.cable ? " · " + e.cable : "" }}</option>
                    </select>
                </label>
                <label>Hilos <input v-model.number="f.hilos" type="number" min="1" :max="maxHilos || undefined" /></label>
                <label>Desfase <input v-model.number="f.desfase" type="number" min="0" :step="columnas" /></label>
            </div>
            <!-- #1904 (F2 de #1893): propuesta de troncales cercanas a este site para una entrada sin troncal. «Elegir» solo
                 muestra la vista previa (mini-plano + trazo en el mapa); nada se guarda hasta pulsar Guardar. -->
            <div v-if="entrada && !entrada.cable_id" class="leo__prop">
                <div class="leo__tit">Troncales cercanas (≤ {{ radio }} m)</div>
                <div v-if="cargandoProp" class="leo__rango">Buscando…</div>
                <div v-else-if="!propuesta.length" class="leo__rango">No hay troncales cercanas.</div>
                <ul v-else class="leo__lista">
                    <li v-for="t in propuesta" :key="t.id" :class="{ 'leo__li--sel': t.id === troncalElegida?.id }">
                        <span>{{ t.nombre }} · {{ t.distancia_m }} m · {{ t.hilos_libres }}/{{ t.hilos_total }} hilos libres</span>
                        <q-btn dense flat no-caps size="sm" :label="t.id === troncalElegida?.id ? 'Elegida' : 'Elegir'" @click="elegirTroncal(t)" />
                    </li>
                </ul>
                <svg v-if="vistaPrevia" class="leo__svg" viewBox="0 0 200 100" data-testid="vista-previa-troncal">
                    <polyline :points="vistaPrevia.linea" fill="none" stroke="#1976d2" stroke-width="2" />
                    <circle :cx="vistaPrevia.sx" :cy="vistaPrevia.sy" r="4" fill="#e53935" />
                </svg>
                <div v-if="troncalElegida" class="leo__rango">Vista previa: {{ troncalElegida.nombre }}. Se liga al pulsar Guardar.</div>
            </div>
            <div v-if="rango" class="leo__rango">Puertos {{ rango.primero }}–{{ rango.ultimo }} · filas {{ rango.filaDesde }}–{{ rango.filaHasta }}</div>
            <div v-for="(a, i) in avisosEntrada" :key="'e' + i" class="leo__aviso" :class="'leo__aviso--' + a.nivel" data-testid="aviso-entrada">{{ a.texto }}</div>
            <div v-for="(a, i) in avisosLocales" :key="'a' + i" class="leo__aviso" :class="'leo__aviso--' + a.nivel">{{ a.texto }}</div>
            <label v-if="pideConfirmar" class="leo__conf"><input v-model="confirmado" type="checkbox" /> Confirmo que el primer puerto no empieza en fila nueva</label>
            <div v-if="error" class="leo__aviso" :class="estado === 409 ? 'leo__aviso--rojo' : 'leo__aviso--rojo'">{{ error }}</div>
            <div class="leo__acc">
                <q-btn dense unelevated color="primary" no-caps size="sm" label="Guardar" :loading="guardando" :disable="!valido" @click="guardar" />
                <q-btn dense flat no-caps size="sm" label="Cancelar" @click="cerrar" />
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from "vue";
import axios from "axios";
import { avisosDeEntrada, avisosDePlan, desfaseNecesitaConfirmacion, rangoDeTroncal } from "../../helper/entradasOdf.js";

const props = defineProps({
    siteId: { type: Number, required: true },
    device: { type: Object, required: true },
    entradas: { type: Array, default: () => [] },
    columnas: { type: Number, default: 12 },
    filas: { type: Number, default: 1 },
});
const emit = defineEmits(["guardado"]);

const abierto = ref(false);
const guardando = ref(false);
const error = ref("");
const estado = ref(0);
const confirmado = ref(false);
const f = reactive({ entrada_id: null, hilos: null, desfase: 0 });

const plan = computed(() => (Array.isArray(props.device.data?.entradas_odf) ? props.device.data.entradas_odf : []));
const libres = computed(() => props.entradas.filter((e) => !plan.value.some((t) => Number(t.entrada_id) === Number(e.id))));
const entrada = computed(() => props.entradas.find((e) => e.id === f.entrada_id) ?? null);
const maxHilos = computed(() => (entrada.value?.tubos ?? []).reduce((s, t) => s + (t.hilos || 0), 0));
const hilosOk = computed(() => Number.isInteger(f.hilos) && f.hilos >= 1);
const desfaseOk = computed(() => Number.isInteger(f.desfase) && f.desfase >= 0);
const rango = computed(() => (hilosOk.value && desfaseOk.value ? rangoDeTroncal({ hilos: f.hilos, desfase: f.desfase }, props.columnas) : null));
const pideConfirmar = computed(() => desfaseOk.value && desfaseNecesitaConfirmacion(f.desfase, props.columnas));
// #1894: buffers incompletos (ámbar) o troncal sin hilos (rojo, no se liga).
const avisosEntrada = computed(() => avisosDeEntrada(entrada.value, props.columnas));
const avisosLocales = computed(() => {
    if (!rango.value || !entrada.value) return [];
    const otras = plan.value.map((t) => ({ id: String(t.entrada_id), etiqueta: t.etiqueta || "Troncal", hilos: t.hilos, desfase: t.desfase ?? 0 }));
    const nueva = { id: "nueva", etiqueta: entrada.value.nombre || "Esta troncal", hilos: f.hilos, desfase: f.desfase };
    return avisosDePlan([...otras, nueva], { columnas: props.columnas, filas: props.filas }).filter((a) => a.ids.includes("nueva"));
});
const hayRojo = computed(() => avisosLocales.value.some((a) => a.nivel === "rojo") || avisosEntrada.value.some((a) => a.nivel === "rojo"));
const valido = computed(() => !!entrada.value && hilosOk.value && desfaseOk.value && !hayRojo.value && (!pideConfirmar.value || confirmado.value));

// #1904: propuesta = GET troncales-cercanas (#1903), sin heurísticas nuevas.
const propuesta = ref([]);
const radio = ref(200);
const cargandoProp = ref(false);
const troncalElegida = ref(null);
const sitio = ref(null);
const emitirVista = (t) => window.dispatchEvent(new CustomEvent("mapared:vista-previa-troncal", { detail: t ? { trazo: t.trazo, nombre: t.nombre } : null }));
const elegirTroncal = (t) => {
    troncalElegida.value = t;
    emitirVista(t);
};
const vistaPrevia = computed(() => {
    const t = troncalElegida.value;
    if (!t?.trazo?.length) return null;
    const pts = [...t.trazo, ...(sitio.value ? [sitio.value] : [])];
    const lats = pts.map((p) => p[0]), lngs = pts.map((p) => p[1]);
    const [a, b, c, d] = [Math.min(...lats), Math.max(...lats), Math.min(...lngs), Math.max(...lngs)];
    const k = Math.max(b - a, d - c, 1e-9);
    const xy = (p) => [10 + ((p[1] - c) / k) * 180, 90 - ((p[0] - a) / k) * 80];
    const s = sitio.value ? xy(sitio.value) : [-10, -10];
    return { linea: t.trazo.map((p) => xy(p).join(",")).join(" "), sx: s[0], sy: s[1] };
});
watch(() => f.entrada_id, async () => {
    troncalElegida.value = null;
    emitirVista(null);
    propuesta.value = [];
    if (!entrada.value || entrada.value.cable_id) return;
    cargandoProp.value = true;
    try {
        const r = await axios.get(`/mapa-red/api/layers/${props.siteId}/troncales-cercanas`);
        propuesta.value = r.data.troncales ?? [];
        radio.value = r.data.radio_m ?? 200;
        sitio.value = r.data.sitio ?? null;
    } catch (e) {
        propuesta.value = [];
    } finally {
        cargandoProp.value = false;
    }
});
onBeforeUnmount(() => emitirVista(null));

const abrir = () => {
    Object.assign(f, { entrada_id: null, hilos: null, desfase: siguienteDesfase() });
    error.value = "";
    confirmado.value = false;
    abierto.value = true;
};
const cerrar = () => {
    abierto.value = false;
    troncalElegida.value = null;
    emitirVista(null);
};
/** Primer puerto libre alineado a fila nueva (por defecto solo múltiplos de las columnas). */
const siguienteDesfase = () => {
    const fin = Math.max(0, ...plan.value.map((t) => Number(t.desfase ?? 0) + Number(t.hilos ?? 0)));
    return Math.ceil(fin / props.columnas) * props.columnas;
};
const alElegir = () => {
    if (!f.hilos && maxHilos.value) f.hilos = maxHilos.value;
    error.value = "";
};

const guardar = async () => {
    guardando.value = true;
    error.value = "";
    estado.value = 0;
    const nuevo = { entrada_id: f.entrada_id, troncal_layer_id: entrada.value.cable_id ?? troncalElegida.value?.id ?? null, etiqueta: entrada.value.nombre || "", hilos: f.hilos, desfase: f.desfase };
    const entradas = [...plan.value.map((t) => ({ entrada_id: t.entrada_id, troncal_layer_id: t.troncal_layer_id ?? null, etiqueta: t.etiqueta ?? "", hilos: t.hilos, desfase: t.desfase ?? 0 })), nuevo];
    try {
        const r = await axios.put(`/mapa-red/api/layers/${props.siteId}/equipos/${props.device.id}/entradas-odf`, { entradas });
        emit("guardado", r.data);
        cerrar();
    } catch (e) {
        estado.value = e.response?.status ?? 0;
        const errs = e.response?.data?.errors;
        error.value = e.response?.data?.message || (errs ? Object.values(errs).flat().join(" ") : "No se pudo guardar.");
    } finally {
        guardando.value = false;
    }
};
</script>

<style scoped>
.leo { background: #fff; color: #222; font-size: 12px; padding: 4px 6px; border-top: 1px solid #ddd; }
.leo__fila { display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; }
.leo__fila label { display: flex; flex-direction: column; gap: 2px; }
.leo__fila input[type="number"] { width: 80px; }
.leo__rango { margin-top: 3px; color: #555; }
.leo__aviso { margin: 3px 0; padding: 3px 8px; border-radius: 4px; }
.leo__aviso--rojo { background: #fdecea; color: #b71c1c; }
.leo__aviso--ambar { background: #fff4e0; color: #8a5a00; }
.leo__tit { font-weight: 600; margin: 4px 0 2px; }
.leo__lista { list-style: none; margin: 0; padding: 0; }
.leo__lista li { display: flex; justify-content: space-between; align-items: center; gap: 8px; border-bottom: 1px solid #eee; }
.leo__li--sel { background: #e3f2fd; }
.leo__svg { width: 200px; height: 100px; border: 1px solid #ccc; background: #f7f7f7; margin-top: 3px; }
.leo__conf { display: block; margin: 3px 0; }
.leo__acc { margin-top: 4px; display: flex; gap: 6px; }
</style>
