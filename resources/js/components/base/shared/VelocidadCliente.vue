<template>
    <!-- 16-dic-2026 (pedido de Irving): velocidad del cliente. La del plan siempre; «Medir ahora» lee su MikroTik. -->
    <div class="velocidad-cliente">
        <div v-if="cargando" class="text-grey-7 text-caption">Cargando velocidad…</div>
        <template v-else>
            <div v-if="!resumen?.tiene_linea" class="text-grey-7 text-caption">
                {{ error || "Sin servicio de internet con router: no hay velocidad que mostrar." }}
            </div>
            <template v-else>
                <div class="velocidad-cliente__plan">
                    <span class="text-weight-medium">Plan:</span>
                    {{ resumen.plan?.nombre || "sin nombre" }}
                    <span v-if="resumen.plan?.bajada_mbps != null" class="text-no-wrap">
                        · ↓ {{ formato(resumen.plan.bajada_mbps) }} / ↑ {{ formato(resumen.plan.subida_mbps) }} Mbps
                    </span>
                </div>
                <div class="q-mt-xs">
                    <q-btn
                        dense
                        no-caps
                        size="sm"
                        color="primary"
                        icon="speed"
                        :loading="midiendo"
                        label="Medir ahora"
                        @click.stop="medir"
                    >
                        <q-tooltip>Lee en su MikroTik, durante unos 8 segundos, lo que está usando el cliente</q-tooltip>
                    </q-btn>
                </div>
                <div v-if="error" class="text-negative text-caption q-mt-xs">{{ error }}</div>
                <div v-else-if="medicion" class="q-mt-xs text-caption">
                    <template v-if="medicion.en_linea">
                        <div>
                            <b>Ahora</b> ↓ {{ formato(medicion.bajada.mbps) }} Mbps
                            <span class="text-grey-7">(pico {{ formato(medicion.bajada.pico_mbps) }})</span>
                            · ↑ {{ formato(medicion.subida.mbps) }} Mbps
                            <span class="text-grey-7">(pico {{ formato(medicion.subida.pico_mbps) }})</span>
                        </div>
                        <div class="text-grey-7">
                            Es lo que el cliente usa en este momento ({{ hora(medicion.medida_at) }}), no una prueba de
                            velocidad.
                        </div>
                    </template>
                    <div v-else class="text-warning">{{ medicion.message }}</div>
                </div>
            </template>
        </template>
    </div>
</template>

<script setup>
import axios from "axios";
import { onMounted, ref } from "vue";

defineOptions({ name: "VelocidadCliente" });

const props = defineProps({
    // GET: { tiene_linea, estado, plan: { nombre, bajada_mbps, subida_mbps } }
    urlResumen: { type: String, required: true },
    // POST: { en_linea, plan, bajada: { mbps, pico_mbps }, subida: {...}, medida_at } o { message }
    urlMedir: { type: String, required: true },
});

const cargando = ref(true);
const midiendo = ref(false);
const resumen = ref(null);
const medicion = ref(null);
const error = ref(null);

const formato = (n) => (n == null ? "?" : Number(n).toLocaleString("es-MX", { maximumFractionDigits: 1 }));
const hora = (iso) => (iso ? new Date(iso).toLocaleTimeString("es-MX", { hour: "2-digit", minute: "2-digit", second: "2-digit" }) : "");
const mensaje = (e, porDefecto) => e?.response?.data?.message || porDefecto;

onMounted(async () => {
    try {
        resumen.value = (await axios.get(props.urlResumen)).data;
    } catch (e) {
        resumen.value = null;
        error.value = mensaje(e, "No se pudo leer la velocidad del plan.");
    } finally {
        cargando.value = false;
    }
});

const medir = async () => {
    midiendo.value = true;
    error.value = null;
    try {
        medicion.value = (await axios.post(props.urlMedir)).data;
    } catch (e) {
        medicion.value = null;
        error.value = mensaje(e, "No se pudo medir. Intenta en un momento.");
    } finally {
        midiendo.value = false;
    }
};
</script>

<style scoped>
.velocidad-cliente { font-size: 13px; line-height: 1.35; }
</style>
