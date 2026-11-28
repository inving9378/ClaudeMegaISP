<template>
    <q-dialog :model-value="modelValue" @update:model-value="cerrar">
        <q-card style="width: 460px; max-width: 94vw">
            <q-card-section class="text-subtitle1 text-weight-medium q-pb-sm">Agregar cable al {{ titulo }}</q-card-section>
            <q-card-section class="q-py-none">
                <q-input :model-value="busqueda" dense outlined clearable label="Buscar troncal por nombre" maxlength="100" data-test="buscar" @update:model-value="buscar" />
            </q-card-section>
            <q-card-section v-if="cargando" class="mr-agregar__tenue">Buscando troncales…</q-card-section>
            <q-card-section v-else-if="error" class="text-negative">{{ error }}</q-card-section>
            <template v-else>
                <q-card-section v-if="vacio" class="q-pb-none" data-test="estado-vacio">
                    <div>{{ mensajeVacio }}</div>
                    <div v-if="ampliaciones.length" class="row q-gutter-sm q-mt-xs">
                        <q-btn v-for="m in ampliaciones" :key="m" outline no-caps dense color="primary" class="q-px-sm" :label="`Ampliar a ${distancia(m)}`" @click="ampliar(m)" />
                    </div>
                </q-card-section>
                <q-card-section v-if="troncales.length" class="q-px-sm mr-agregar__lista">
                    <q-list dense>
                        <q-item v-for="t in troncales" :key="t.ruta_id" :clickable="!t.en_ducto" :active="elegida === t.ruta_id" :disable="!!t.en_ducto || !t.hilos" @click="elegir(t)">
                            <q-item-section side>
                                <q-radio :model-value="elegida" :val="t.ruta_id" dense :disable="!!t.en_ducto || !t.hilos" @update:model-value="elegir(t)" />
                            </q-item-section>
                            <q-item-section>
                                <q-item-label>{{ t.nombre }}</q-item-label>
                                <q-item-label caption class="mr-agregar__tenue">{{ detalle(t) }}</q-item-label>
                            </q-item-section>
                            <q-item-section v-if="t.en_ducto || t.fuera_de_rango" side>
                                <q-badge v-if="t.en_ducto" color="grey-7" :label="t.en_ducto.este ? 'ya en este ducto' : `ya en ${t.en_ducto.nombre}`" />
                                <q-badge v-else color="orange-9" label="fuera de rango" />
                            </q-item-section>
                        </q-item>
                    </q-list>
                </q-card-section>
            </template>
            <q-card-section v-if="confirmando" class="q-py-none text-warning" data-test="confirmar-fuera">
                «{{ seleccion.nombre }}» está a {{ distancia(seleccion.distancia_m) }}, fuera del rango de {{ distancia(radio) }}. ¿Agregarla de todos modos?
            </q-card-section>
            <q-card-section v-if="errorAgregar" class="q-py-none text-negative">{{ errorAgregar }}</q-card-section>
            <q-card-actions align="right">
                <template v-if="!troncales.length">
                    <q-btn flat no-caps label="Cerrar" @click="cerrar(false)" />
                </template>
                <template v-else>
                    <q-btn flat no-caps label="Cancelar" @click="cerrar(false)" />
                    <q-btn unelevated no-caps color="primary" :label="confirmando ? 'Sí, agregar' : 'Agregar cable'" :loading="ocupado" :disable="!seleccion || cargando" @click="agregar" />
                </template>
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
// #1990, #2060 — «Agregar cable al Ducto N». Contrato: docs/mapared/contrato-ducto-cables.md.
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { agregarCableEntrada, getTroncalesCercanasDucto } from "../../helper/layers-request";

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    siteId: { type: [Number, String], required: true },
    entrada: { type: Object, default: null }, // { id, nombre, numero }
});
const emit = defineEmits(["update:modelValue", "agregado"]);

const SIN_RESPUESTA = "No se pudieron buscar las troncales. Cierra e intenta de nuevo.";
const SIN_TRONCALES = "No hay troncales cerca de este ducto.";

const cargando = ref(false);
const ocupado = ref(false);
const error = ref("");
const errorAgregar = ref("");
const troncales = ref([]);
const vacio = ref(false);
const mensajeVacio = ref("");
const elegida = ref(null);
const confirmando = ref(false);
const busqueda = ref("");
const radio = ref(200);
const radioMax = ref(1000);
let turno = 0; // solo se pinta la respuesta de la última consulta
let espera = null;

const titulo = computed(() => (props.entrada?.numero ? `Ducto ${props.entrada.numero}` : (props.entrada?.nombre ?? "ducto")));
const seleccion = computed(() => troncales.value.find((t) => t.ruta_id === elegida.value) ?? null);
const ampliaciones = computed(() => (busqueda.value.trim() ? [] : [...new Set([500, radioMax.value])].filter((m) => m > radio.value && m <= radioMax.value)));
const distancia = (m) => (m >= 1000 ? `${Math.round(m / 100) / 10} km` : `${Math.round(m)} m`);
const detalle = (t) => [t.tipo, t.hilos ? `${t.hilos} hilos` : "sin hilos registrados", distancia(t.distancia_m)].filter(Boolean).join(" · ");

// El diálogo nunca queda en blanco: siempre muestra «Buscando…», un error, el motivo del vacío o la lista.
const cargar = async () => {
    const yo = ++turno;
    error.value = "";
    errorAgregar.value = "";
    elegida.value = null;
    confirmando.value = false;
    if (!props.entrada?.id) {
        error.value = SIN_RESPUESTA;
        return;
    }
    cargando.value = true;
    let r;
    try {
        r = await getTroncalesCercanasDucto(props.siteId, props.entrada.id, { radio_m: radio.value, q: busqueda.value.trim() });
    } catch (e) {
        r = { ok: false };
    }
    if (yo !== turno) return;
    cargando.value = false;
    if (!r.ok) {
        error.value = r.message || SIN_RESPUESTA;
        troncales.value = [];
        return;
    }
    troncales.value = r.data?.troncales ?? [];
    radioMax.value = r.data?.radio_max_m ?? radioMax.value;
    vacio.value = r.data?.vacio ?? !troncales.value.length;
    mensajeVacio.value = r.data?.mensaje_vacio || SIN_TRONCALES;
};
// immediate: el padre lo crea ya abierto (v-if + v-model en true), así que no hay cambio que observar.
watch(() => props.modelValue, (v) => v && cargar(), { immediate: true });
onBeforeUnmount(() => clearTimeout(espera));

const buscar = (texto) => {
    busqueda.value = texto ?? "";
    // Lo elegido deja de valer mientras cambia la búsqueda.
    elegida.value = null;
    confirmando.value = false;
    clearTimeout(espera);
    espera = setTimeout(cargar, 350);
};
const ampliar = (m) => {
    radio.value = m;
    cargar();
};
const elegir = (t) => {
    if (t.en_ducto || !t.hilos) return;
    elegida.value = t.ruta_id;
    confirmando.value = false;
    errorAgregar.value = "";
};

const cerrar = (v) => emit("update:modelValue", !!v);
const agregar = async () => {
    const t = seleccion.value;
    if (!t) return;
    if (t.fuera_de_rango && !confirmando.value) {
        confirmando.value = true;
        return;
    }
    ocupado.value = true;
    errorAgregar.value = "";
    const r = await agregarCableEntrada(props.siteId, props.entrada.id, t.cable_id ? { cable_id: t.cable_id } : { ruta_id: t.ruta_id });
    ocupado.value = false;
    if (!r.ok) {
        errorAgregar.value = r.message;
        return;
    }
    emit("agregado", r.data);
    cerrar(false);
};
</script>

<style scoped>
.mr-agregar__lista { max-height: 50vh; overflow-y: auto; }
.mr-agregar__tenue { opacity: 0.75; }
</style>
