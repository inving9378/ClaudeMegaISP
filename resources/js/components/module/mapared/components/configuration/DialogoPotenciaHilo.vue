<template>
    <q-dialog :model-value="!!hilo" @update:model-value="(v) => !v && emit('cerrar')">
        <q-card flat bordered class="mr-pot">
            <q-card-section class="q-pb-sm">
                <div class="text-subtitle1">Registrar potencia</div>
                <div class="text-caption">{{ hilo?.titulo }}</div>
            </q-card-section>
            <q-form @submit="guardar">
                <q-card-section class="q-gutter-sm q-pt-none">
                    <q-input v-model="dbm" dense outlined autofocus inputmode="text" label="Potencia (dBm)" hint="Positiva o negativa, por ejemplo -18.50" :error="!!error" :error-message="error" />
                    <q-input v-model="fecha" dense outlined type="date" label="Fecha de medición" :max="hoy()" />
                    <q-select v-model="medidoPor" dense outlined emit-value map-options use-input input-debounce="0" label="Quién midió" option-value="id" option-label="nombre" :options="opciones" @filter="filtrar" />
                    <q-input v-model="nota" dense outlined maxlength="255" label="Nota (opcional)" />
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps label="Cancelar" @click="emit('cerrar')" />
                    <q-btn unelevated no-caps color="primary" type="submit" label="Guardar" :loading="guardando" />
                </q-card-actions>
            </q-form>
        </q-card>
    </q-dialog>
</template>

<script setup>
// #3299 — captura de una lectura de potencia de un hilo (API de #3298, con un solo hilo).
import { ref, watch } from "vue";
import axios from "axios";
import { hoy, leerDbm, medidoAt } from "../../helper/potenciaHilo";
import { message } from "../../../../../helpers/toastMsg";

defineOptions({ name: "DialogoPotenciaHilo" });
const props = defineProps({
    // { fiber_id, titulo } o null (cerrado).
    hilo: { type: Object, default: null },
    cajaId: { type: Number, default: null },
    medidores: { type: Array, default: () => [] },
});
const emit = defineEmits(["cerrar", "guardado"]);

const usuarioActual = Number(document.querySelector('meta[name="user-id"]')?.content) || null;
const dbm = ref("");
const fecha = ref("");
const medidoPor = ref(null);
const nota = ref("");
const error = ref("");
const guardando = ref(false);
const opciones = ref([]);

watch(() => props.hilo, (h) => {
    if (!h) return;
    dbm.value = "";
    nota.value = "";
    error.value = "";
    fecha.value = hoy();
    medidoPor.value = usuarioActual;
    opciones.value = props.medidores;
});

const filtrar = (texto, actualizar) =>
    actualizar(() => (opciones.value = props.medidores.filter((m) => m.nombre.toLowerCase().includes(texto.toLowerCase()))));

const guardar = async () => {
    const leido = leerDbm(dbm.value);
    error.value = leido.error ?? "";
    if (leido.error || guardando.value) return;
    guardando.value = true;
    const cuando = medidoAt(fecha.value || hoy());
    try {
        const { data } = await axios.post(`/mapa-red/api/layers/${props.cajaId}/potencia-hilos`, {
            entrada_id: props.hilo.entrada_id,
            hilos: [{ fiber_id: props.hilo.fiber_id, dbm: leido.valor }],
            ...(cuando ? { medido_at: cuando } : {}),
            medido_por: medidoPor.value,
            nota: nota.value.trim() || null,
        });
        emit("guardado", data.lecturas);
        emit("cerrar");
        message("Potencia registrada.", "success");
    } catch (e) {
        error.value = Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? e.response?.data?.message ?? "No se pudo guardar la potencia.";
    } finally {
        guardando.value = false;
    }
};
</script>

<style scoped>
.mr-pot { width: 360px; max-width: calc(100vw - 16px); }
</style>
