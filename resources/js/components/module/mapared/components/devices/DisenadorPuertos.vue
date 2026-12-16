<template>
    <!-- #2893 (F3 de #2890) — diseñador de puertos: lienzo arrastrar y soltar + panel del puerto seleccionado. Reemplaza al PanelPuertoSfp (#2846). -->
    <div v-if="puertos.length" class="disenador-puertos q-mt-md">
        <label>Diseñador de puertos</label>

        <div class="row items-center q-gutter-sm q-mb-sm">
            <q-input v-model.number="filas" type="number" min="1" max="6" dense outlined label="Filas" style="width: 90px" />
            <q-input v-model.number="columnas" type="number" min="1" max="48" dense outlined label="Columnas" style="width: 100px" />
            <q-btn-toggle
                v-model="separar"
                :options="OPCIONES_SEPARAR"
                no-caps dense unelevated toggle-color="primary" />
        </div>
        <div class="row items-center q-gutter-sm q-mb-sm">
            <span class="text-caption text-grey-8">Acomodo rápido:</span>
            <q-btn dense no-caps outline color="primary" label="Pares arriba" :disable="guardando" @click="acomodar('pares')" />
            <q-btn dense no-caps outline color="primary" label="Impares arriba" :disable="guardando" @click="acomodar('impares')" />
        </div>

        <div class="disenador-puertos__lienzo">
            <div v-for="f in filasVisibles" :key="f" class="disenador-puertos__fila">
                <template v-for="c in columnasVisibles" :key="c">
                    <span v-if="separar && c > 1 && (c - 1) % separar === 0" class="disenador-puertos__hueco" />
                    <div
                        class="disenador-puertos__celda"
                        :class="{ 'disenador-puertos__celda--sobre': sobre === f + '-' + c }"
                        @dragover.prevent="sobre = f + '-' + c"
                        @dragleave="sobre = null"
                        @drop.prevent="soltar(f, c)"
                    >
                        <button
                            v-if="enCelda(f, c)"
                            type="button"
                            draggable="true"
                            class="disenador-puertos__puerto"
                            :class="[`disenador-puertos__puerto--${enCelda(f, c).tipo}`, { 'disenador-puertos__puerto--activo': enCelda(f, c).id === seleccionId }]"
                            :title="`Puerto ${enCelda(f, c).name}`"
                            @dragstart="arrastrando = enCelda(f, c).id"
                            @dragend="arrastrando = null; sobre = null"
                            @click="seleccionId = enCelda(f, c).id"
                        >
                            <span class="disenador-puertos__etiqueta">{{ enCelda(f, c).etiqueta }}</span>
                            <span v-if="enCelda(f, c).tipo === 'sfp'" class="disenador-puertos__franja" :class="enCelda(f, c).pulido === 'UPC' ? 'bg-upc' : 'bg-apc'" />
                            <span v-if="enCelda(f, c).tipo === 'sfp' && enCelda(f, c).modo === 'dual'" class="disenador-puertos__ab">A/B</span>
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <div class="text-caption text-grey-8 q-mt-xs">{{ resumen }}</div>

        <div v-if="actual" class="disenador-puertos__detalle">
            <div class="text-caption q-mb-xs">Puerto seleccionado: {{ actual.name }}</div>
            <q-input
                :model-value="actual.etiqueta" dense outlined maxlength="60" label="Etiqueta"
                :disable="guardando" debounce="600"
                @update:model-value="cambiar({ etiqueta: $event })" />
            <q-btn-toggle
                class="q-mt-sm"
                :model-value="actual.tipo"
                :options="OPCIONES_TIPO"
                :disable="guardando"
                no-caps dense unelevated toggle-color="primary"
                @update:model-value="cambiar({ tipo_puerto: $event })" />
            <template v-if="actual.tipo === 'sfp'">
                <q-btn-toggle
                    class="q-mt-sm"
                    :model-value="actual.modo"
                    :options="OPCIONES_MODO"
                    :disable="guardando"
                    no-caps dense unelevated toggle-color="primary"
                    @update:model-value="cambiar({ transceiver: $event })" />
                <div v-if="actual.modo !== 'vacio'" class="row q-gutter-md q-mt-xs">
                    <q-btn-toggle
                        :model-value="actual.forma"
                        :options="[{ label: 'LC', value: 'LC' }, { label: 'SC', value: 'SC' }]"
                        :disable="guardando"
                        no-caps dense unelevated toggle-color="primary"
                        @update:model-value="cambiar({ conector_forma: $event })" />
                    <q-btn-toggle
                        :model-value="actual.pulido"
                        :options="[{ label: 'UPC', value: 'UPC' }, { label: 'APC', value: 'APC' }]"
                        :disable="guardando"
                        no-caps dense unelevated toggle-color="primary"
                        @update:model-value="cambiar({ pulido: $event })" />
                </div>
                <q-btn
                    v-if="actual.modo === 'dual' && layerId"
                    class="q-mt-sm q-mr-sm" dense no-caps color="primary"
                    :disable="guardando || !!textoConectado"
                    :label="textoConectado || 'Conectar al ODF'"
                    @click="abrirDialogo" />
                <q-btn
                    v-if="gruposSfp.length > 1"
                    class="q-mt-sm" dense no-caps outline color="primary" :disable="guardando"
                    :label="`Aplicar a todos los SFP+ (${gruposSfp.length} puertos)`"
                    @click="aplicarATodos" />
            </template>
        </div>
        <q-dialog v-model="dialogo">
            <q-card style="min-width: 320px">
                <q-card-section class="text-subtitle1">Conectar el puerto {{ actual?.name }} al ODF</q-card-section>
                <q-card-section>
                    <q-select v-model="odfA" :options="opcionesA" option-value="id" option-label="label" emit-value map-options outlined dense label="Puerto A" />
                    <q-select class="q-mt-sm" v-model="odfB" :options="opcionesB" option-value="id" option-label="label" emit-value map-options outlined dense label="Puerto B" :disable="!odfA" />
                    <div v-if="!opcionesA.length" class="text-caption text-negative q-mt-sm">No hay puertos libres de ODF en este site.</div>
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps label="Cancelar" v-close-popup />
                    <q-btn color="primary" no-caps label="Conectar" :disable="!odfA || !odfB || guardando" @click="conectar" />
                </q-card-actions>
            </q-card>
        </q-dialog>
    </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { savePortDevice } from "../../helper/devices-request";
import { saveConnectionDual } from "../../helper/connections-request";
import { armarPayloadDual, opcionesOdfDual, opcionesParaB, textoConectadoDual } from "../../helper/conexionDual";
import { devices, connections, setDefaultConnections } from "../../../../../composables/useMapConnections";
import { message } from "../../../../../helpers/toastMsg";

defineOptions({ name: "DisenadorPuertos" });

const props = defineProps({
    // Puertos del equipo (device.ports) con fila/columna/etiqueta/tipo *_efectiva de #2892.
    ports: { type: Array, default: () => [] },
    // Capa (site) del equipo; sin ella no se ofrece «Conectar al ODF» (#2908).
    layerId: { type: [Number, String], default: null },
});

// #2908 — conexión dual desde el panel del puerto: puertos A y B libres de los ODF del site.
const dialogo = ref(false);
const odfA = ref(null);
const odfB = ref(null);
const opcionesA = computed(() => opcionesOdfDual(devices.value, connections.value));
const opcionesB = computed(() => opcionesParaB(opcionesA.value, odfA.value));
const textoConectado = computed(() => (actual.value ? textoConectadoDual(actual.value.id, devices.value, connections.value) : null));
const abrirDialogo = () => {
    odfA.value = null;
    odfB.value = null;
    dialogo.value = true;
};
const conectar = async () => {
    const r = armarPayloadDual(props.layerId, actual.value, odfA.value, odfB.value);
    if (!r.ok) return message(r.error, "error");
    guardando.value = true;
    let rechazo = null;
    const res = await saveConnectionDual(r.payload, (m) => (rechazo = m));
    guardando.value = false;
    if (!res) return message(rechazo ?? "Error al tratar de crear la conexión dual", "error");
    setDefaultConnections(res);
    dialogo.value = false;
    message("Conexión dual guardada");
    (res.avisos ?? []).forEach((a) => message(a, "warning"));
};

const OPCIONES_MODO = [
    { label: "Sin transceiver", value: "vacio" },
    { label: "Dual (2 fibras)", value: "dual" },
    { label: "Simple (1 fibra)", value: "simple" },
];
const OPCIONES_TIPO = [
    { label: "SFP+", value: "sfp" },
    { label: "Cobre RJ45", value: "cobre" },
    { label: "Consola", value: "consola" },
];
const OPCIONES_SEPARAR = [
    { label: "Sin separar", value: 0 },
    { label: "Cada 2", value: 2 },
    { label: "Cada 4", value: 4 },
    { label: "Cada 8", value: 8 },
];

const locales = ref({});
const seleccionId = ref(null);
const guardando = ref(false);
const arrastrando = ref(null);
const sobre = ref(null);
const separar = ref(0);
const filas = ref(2);
const columnas = ref(10);

const normalizar = (p) => {
    const m = String(p.transceiver ?? p.transceiver_modo ?? "").toLowerCase();
    return {
        id: p.id,
        name: p.name,
        fila: Number(p.fila ?? p.fila_efectiva ?? 1),
        columna: Number(p.columna ?? p.columna_efectiva ?? 1),
        etiqueta: (p.etiqueta ?? "") !== "" ? p.etiqueta : p.etiqueta_efectiva ?? p.name,
        tipo: p.tipo_puerto ?? p.tipo_puerto_efectivo ?? "sfp",
        transfer: Number(p.transfer),
        modo: m === "vacio" || m === "dual" ? m : "simple",
        forma: p.conector_forma_efectiva ?? p.conector_forma ?? "SC",
        pulido: p.pulido_efectivo ?? p.pulido ?? "APC",
    };
};

const puertos = computed(() => props.ports.map((p) => normalizar({ ...p, ...(locales.value[p.id] || {}) })));
const actual = computed(() => puertos.value.find((p) => p.id === seleccionId.value) || null);

// El lienzo crece solo si algún puerto quedó más allá de las filas/columnas configuradas.
const filasVisibles = computed(() => Math.max(Number(filas.value) || 1, ...puertos.value.map((p) => p.fila)));
const columnasVisibles = computed(() => Math.max(Number(columnas.value) || 1, ...puertos.value.map((p) => p.columna)));
const enCelda = (f, c) => puertos.value.find((p) => p.fila === f && p.columna === c);

const resumen = computed(() => {
    const n = (t) => puertos.value.filter((p) => p.tipo === t).length;
    const partes = [`${n("sfp")} SFP+`, `${n("cobre")} RJ45`];
    if (n("consola")) partes.push(`${n("consola")} consola`);
    return `${partes.join(" y ")}, todos visibles`;
});
const gruposSfp = computed(() => puertos.value.filter((p) => p.tipo === "sfp"));

const guardarPuerto = async (id, cambio) => {
    const res = await savePortDevice({ id, ...cambio });
    if (!res) return false;
    locales.value = {
        ...locales.value,
        [id]: { ...(locales.value[id] || {}), ...cambio, transceiver_modo: res.transceiver_modo, conector_forma_efectiva: res.conector_forma_efectiva, pulido_efectivo: res.pulido_efectivo },
    };
    return true;
};

const cambiar = async (cambio) => {
    if (!actual.value) return;
    guardando.value = true;
    const ok = await guardarPuerto(actual.value.id, cambio);
    guardando.value = false;
    if (!ok) message("No se pudo guardar el puerto", "error");
};

// Mover si la celda está vacía; intercambiar si está ocupada. Solo cambia fila/columna: los ids y nombres no se renumeran.
const soltar = async (f, c) => {
    const origen = puertos.value.find((p) => p.id === arrastrando.value);
    sobre.value = null;
    if (!origen || (origen.fila === f && origen.columna === c)) return;
    const destino = enCelda(f, c);
    guardando.value = true;
    let ok = await guardarPuerto(origen.id, { fila: f, columna: c });
    if (ok && destino) ok = await guardarPuerto(destino.id, { fila: origen.fila, columna: origen.columna });
    guardando.value = false;
    if (!ok) message("No se pudo mover el puerto", "error");
};

// Acomodo rápido: pares arriba = pares en la fila 1 e impares en la 2 (o al revés), por número de puerto.
const acomodar = async (arriba) => {
    if (!window.confirm("Se reacomodarán todos los puertos en el lienzo (no cambian sus nombres ni conexiones). ¿Continuar?")) return;
    guardando.value = true;
    let fallos = 0;
    for (const p of puertos.value) {
        const n = parseInt(p.name, 10);
        if (!n) continue;
        const par = n % 2 === 0;
        const fila = (arriba === "pares") === par ? 1 : 2;
        if (!(await guardarPuerto(p.id, { fila, columna: Math.ceil(n / 2) }))) fallos++;
    }
    guardando.value = false;
    message(fallos ? `${fallos} puerto(s) no se pudieron guardar` : "Puertos acomodados", fallos ? "error" : "success");
};

// Copia transceiver/forma/pulido del puerto seleccionado a todos los SFP+ (con confirmación).
const aplicarATodos = async () => {
    const o = actual.value;
    if (!o || !window.confirm(`Se sobrescribirá la configuración de los ${gruposSfp.value.length} puertos SFP+ con la del puerto ${o.name}. ¿Continuar?`)) return;
    const cambio = { transceiver: o.modo, conector_forma: o.forma, pulido: o.pulido };
    guardando.value = true;
    let fallos = 0;
    for (const p of gruposSfp.value) {
        if (p.id !== o.id && !(await guardarPuerto(p.id, cambio))) fallos++;
    }
    guardando.value = false;
    message(fallos ? `${fallos} puerto(s) no se pudieron guardar` : "SFP+ actualizados", fallos ? "error" : "success");
};
</script>

<style scoped>
.disenador-puertos__lienzo { overflow-x: auto; padding: 6px; background: #f5f7fa; border: 1px solid #e0e0e0; border-radius: 4px; }
.disenador-puertos__fila { display: flex; margin-bottom: 4px; }
.disenador-puertos__hueco { width: 12px; flex: none; }
.disenador-puertos__celda { width: 44px; height: 40px; margin-right: 3px; flex: none; border: 1px dashed #cfd8dc; border-radius: 3px; }
.disenador-puertos__celda--sobre { border-color: #1e88e5; background: rgba(30, 136, 229, 0.15); }
.disenador-puertos__puerto { position: relative; width: 100%; height: 100%; padding: 0; cursor: grab; font-size: 11px; background: #fff; border: 2px solid #1e88e5; border-radius: 3px; }
.disenador-puertos__puerto--cobre { border-color: #9e9e9e; background: #eeeeee; border-top-right-radius: 0; }
.disenador-puertos__puerto--cobre::after { content: ""; position: absolute; top: -2px; right: -2px; width: 0; height: 0; border-top: 9px solid #fb8c00; border-left: 9px solid transparent; }
.disenador-puertos__puerto--consola { border: 2px dashed #9e9e9e; background: #fafafa; }
.disenador-puertos__puerto--activo { box-shadow: 0 0 0 3px rgba(30, 136, 229, 0.45); outline: 2px solid #1e88e5; }
.disenador-puertos__etiqueta { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.disenador-puertos__franja { position: absolute; left: 0; right: 0; bottom: 0; height: 5px; }
.bg-upc { background: #1e88e5; }
.bg-apc { background: #43a047; }
.disenador-puertos__ab { position: absolute; top: 0; right: 1px; font-size: 8px; color: #555; }
.disenador-puertos__detalle { margin-top: 8px; padding: 8px; border: 1px solid #e0e0e0; border-radius: 4px; }
</style>
