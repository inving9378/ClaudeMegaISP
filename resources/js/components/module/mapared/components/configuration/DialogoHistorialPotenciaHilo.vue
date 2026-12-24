<template>
    <q-dialog :model-value="!!hilo" @update:model-value="(v) => !v && emit('cerrar')">
        <q-card flat bordered class="mr-pothist">
            <q-card-section class="q-pb-sm">
                <div class="text-subtitle1">Historial de potencia del hilo</div>
                <div class="text-caption">{{ hilo?.titulo }}</div>
            </q-card-section>
            <q-card-section class="q-pt-none mr-pothist__lista">
                <q-spinner v-if="cargando" color="primary" size="28px" />
                <div v-else-if="error" class="mr-pothist__error" role="alert">{{ error }}</div>
                <div v-else-if="!lecturas.length">Sin medir: este hilo aún no tiene lecturas.</div>
                <template v-else>
                    <div v-for="l in lecturas" :key="l.id" class="mr-pothist__fila">
                        <div class="mr-pothist__cab">
                            <span>{{ fechaLectura(l.medido_at) }}</span>
                            <strong>{{ formatoDbm(l.dbm) }}</strong>
                        </div>
                        <div class="text-caption">{{ l.medido_por_nombre ? `Midió ${l.medido_por_nombre}` : "Sin dato de quién midió" }}<template v-if="l.orden_id"> · Orden {{ l.orden_id }}</template></div>
                        <div v-if="l.nota" class="text-caption">{{ l.nota }}</div>
                    </div>
                </template>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cerrar" @click="emit('cerrar')" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
// #3300 — lecturas de un hilo en la caja, de la más nueva a la más vieja (así las entrega la API de #3298).
import { ref, watch } from "vue";
import axios from "axios";
import { fechaLectura, formatoDbm } from "../../helper/potenciaHilo";

defineOptions({ name: "DialogoHistorialPotenciaHilo" });
const props = defineProps({
    // { fiber_id, titulo } o null (cerrado).
    hilo: { type: Object, default: null },
    cajaId: { type: Number, default: null },
});
const emit = defineEmits(["cerrar"]);

const lecturas = ref([]);
const cargando = ref(false);
const error = ref("");
let pedido = 0;

watch(() => props.hilo, async (h) => {
    if (!h) return;
    const mio = ++pedido;
    lecturas.value = [];
    error.value = "";
    cargando.value = true;
    try {
        const { data } = await axios.get(`/mapa-red/api/layers/${props.cajaId}/potencia-hilos/${h.fiber_id}/historial`);
        if (mio === pedido) lecturas.value = data.lecturas ?? [];
    } catch {
        if (mio === pedido) error.value = "No se pudo leer el historial de este hilo.";
    } finally {
        if (mio === pedido) cargando.value = false;
    }
});
</script>

<style scoped>
.mr-pothist { width: 380px; max-width: calc(100vw - 16px); }
.mr-pothist__lista { max-height: 60vh; overflow-y: auto; }
.mr-pothist__fila { padding: 8px 0; border-bottom: 1px solid #0002; }
.mr-pothist__cab { display: flex; justify-content: space-between; gap: 8px; }
.mr-pothist__error { color: #d32f2f; }
</style>
