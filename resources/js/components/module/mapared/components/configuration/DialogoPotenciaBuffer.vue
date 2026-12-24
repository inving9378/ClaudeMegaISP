<template>
    <q-dialog :model-value="!!buffer" @update:model-value="(v) => !v && emit('cerrar')">
        <q-card flat bordered class="mr-potbuf">
            <q-card-section class="q-pb-sm">
                <div class="text-subtitle1">Registrar potencia del buffer</div>
                <div class="text-caption">{{ buffer?.titulo }} · los hilos vacíos se omiten</div>
            </q-card-section>
            <q-form @submit="guardar">
                <q-card-section class="q-pt-none">
                    <div class="mr-potbuf__comunes">
                        <q-input v-model="fecha" dense outlined type="date" label="Fecha de medición" :max="hoy()" />
                        <q-select v-model="medidoPor" dense outlined emit-value map-options use-input input-debounce="0" label="Quién midió" option-value="id" option-label="nombre" :options="opciones" @filter="filtrar" />
                    </div>
                    <div ref="lista" class="mr-potbuf__lista">
                        <div v-for="(f, i) in filas" :key="f.fiber_id" class="mr-potbuf__fila">
                            <i class="mr-potbuf__punto" :style="{ background: f.color }" aria-hidden="true"></i>
                            <span class="mr-potbuf__hilo">Hilo {{ f.n }}</span>
                            <button type="button" class="mr-potbuf__signo" tabindex="-1" :aria-label="`Cambiar el signo del hilo ${f.n}`" @click="f.texto = alternarSigno(f.texto)">±</button>
                            <input v-model="f.texto" class="mr-potbuf__campo" :class="{ 'mr-potbuf__campo--error': errores[f.fiber_id] }" type="text" inputmode="decimal" autocomplete="off" enterkeyhint="next" :aria-label="`Potencia del hilo ${f.n} en dBm`" :aria-invalid="!!errores[f.fiber_id]" @keydown.enter.prevent="siguiente(i)" />
                            <span class="mr-potbuf__unidad">dBm</span>
                        </div>
                    </div>
                    <div v-if="error" class="mr-potbuf__error" role="alert">{{ error }}</div>
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps label="Cancelar" @click="emit('cerrar')" />
                    <q-btn unelevated no-caps color="primary" type="submit" label="Guardar potencias" class="mr-potbuf__guardar" :loading="guardando" />
                </q-card-actions>
            </q-form>
        </q-card>
    </q-dialog>
</template>

<script setup>
// #3300 — captura de todos los hilos de un buffer en una sola petición (API de #3298: todo o nada).
import { ref, watch } from "vue";
import axios from "axios";
import { alternarSigno, armarLote, hoy, medidoAt } from "../../helper/potenciaHilo";
import { message } from "../../../../../helpers/toastMsg";

defineOptions({ name: "DialogoPotenciaBuffer" });
const props = defineProps({
    // { titulo, hilos: [{ fiber_id, n, color }] } o null (cerrado).
    buffer: { type: Object, default: null },
    cajaId: { type: Number, default: null },
    medidores: { type: Array, default: () => [] },
});
const emit = defineEmits(["cerrar", "guardado"]);

const usuarioActual = Number(document.querySelector('meta[name="user-id"]')?.content) || null;
const filas = ref([]);
const fecha = ref("");
const medidoPor = ref(null);
const errores = ref({});
const error = ref("");
const guardando = ref(false);
const opciones = ref([]);
const lista = ref(null);

watch(() => props.buffer, (b) => {
    if (!b) return;
    filas.value = b.hilos.map((h) => ({ ...h, texto: "" }));
    errores.value = {};
    error.value = "";
    fecha.value = hoy();
    medidoPor.value = usuarioActual;
    opciones.value = props.medidores;
});

const filtrar = (texto, actualizar) =>
    actualizar(() => (opciones.value = props.medidores.filter((m) => m.nombre.toLowerCase().includes(texto.toLowerCase()))));

/** Enter pasa al siguiente hilo; en el último, al botón de guardar. */
const siguiente = (i) => {
    const campos = lista.value.querySelectorAll(".mr-potbuf__campo");
    (campos[i + 1] ?? lista.value.closest("form").querySelector(".mr-potbuf__guardar")).focus();
};

const guardar = async () => {
    const lote = armarLote(filas.value);
    errores.value = lote.errores;
    const malos = filas.value.filter((f) => lote.errores[f.fiber_id]);
    error.value = malos.length
        ? `${malos.map((f) => `Hilo ${f.n}`).join(", ")}: ${lote.errores[malos[0].fiber_id]}`
        : lote.hilos.length ? "" : "Captura al menos una potencia.";
    if (error.value || guardando.value) return;
    guardando.value = true;
    const cuando = medidoAt(fecha.value || hoy());
    try {
        const { data } = await axios.post(`/mapa-red/api/layers/${props.cajaId}/potencia-hilos`, {
            entrada_id: props.buffer.entrada_id,
            hilos: lote.hilos,
            ...(cuando ? { medido_at: cuando } : {}),
            medido_por: medidoPor.value,
        });
        emit("guardado", data.lecturas);
        emit("cerrar");
        message(data.guardadas === 1 ? "Potencia registrada." : `${data.guardadas} potencias registradas.`, "success");
    } catch (e) {
        error.value = Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? e.response?.data?.message ?? "No se pudieron guardar las potencias.";
    } finally {
        guardando.value = false;
    }
};
</script>

<style scoped>
.mr-potbuf { width: 420px; max-width: calc(100vw - 16px); }
.mr-potbuf__comunes { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 8px; margin-bottom: 8px; }
.mr-potbuf__lista { max-height: 50vh; overflow-y: auto; }
.mr-potbuf__fila { display: flex; align-items: center; gap: 8px; padding: 4px 2px; }
.mr-potbuf__punto { flex: none; width: 14px; height: 14px; border-radius: 50%; box-shadow: 0 0 0 1px #0007; }
.mr-potbuf__hilo { flex: none; min-width: 52px; }
.mr-potbuf__signo { flex: none; width: 44px; height: 44px; border: 1px solid #0003; border-radius: 6px; background: none; color: inherit; font-size: 18px; cursor: pointer; }
.mr-potbuf__campo { flex: 1 1 0; min-width: 0; height: 44px; padding: 0 10px; border: 1px solid #0003; border-radius: 6px; background: transparent; color: inherit; font-size: 18px; }
.mr-potbuf__campo:focus { outline: 2px solid #1e88e5; outline-offset: -1px; }
.mr-potbuf__campo--error { border-color: #d32f2f; }
.mr-potbuf__unidad { flex: none; font-size: 12px; }
.mr-potbuf__error { padding-top: 8px; color: #d32f2f; font-size: 13px; }
</style>
