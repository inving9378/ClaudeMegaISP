<template>
    <div class="q-pa-md caja-tab-zona">
        <q-banner v-if="zona" dense rounded :class="`bg-${aviso.color} text-white q-mb-sm`" data-test="aviso-caida">
            {{ aviso.texto }}
            <template #action>
                <span class="text-caption">Última lectura: {{ hora }}</span>
            </template>
        </q-banner>
        <q-banner v-else-if="error" dense rounded class="bg-grey-3 text-grey-9 q-mb-sm">{{ error }}</q-banner>
        <q-inner-loading :showing="cargando" />
        <template v-if="zona">
            <zona-tarjetas :resumen="zona.resumen" class="q-mb-md" />
            <zona-tabla
                :clientes="zona.clientes"
                :cliente-resaltado="clienteResaltado"
                :puede-encender="puedeEncender"
                @encender="encender"
                @ver-charola="$emit('ver-charola', $event)"
            />
        </template>
        <div v-else-if="vista?.clientes?.length" class="q-mt-sm">
            <!-- Respaldo mientras el backend de la zona no responde: lo que trae el contrato de vista. -->
            <div
                v-for="c in vista.clientes"
                :key="c.id"
                :class="['q-py-xs', { 'caja-cliente-resaltado': String(c.id) === String(clienteResaltado) }]"
            >
                {{ c.nombre }} <span class="text-grey-7">· {{ lectura(c.id) }}</span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, getCurrentInstance, onMounted, ref, watch } from "vue";
import ZonaTarjetas from "./zona/ZonaTarjetas.vue";
import ZonaTabla from "./zona/ZonaTabla.vue";
import { avisoCaida, cargarZona, encenderCliente, horaLectura } from "./zona/zonaCaja";

defineOptions({ name: "CajaTabZona" });
const props = defineProps({
    vista: { type: Object, required: true },
    clienteResaltado: { type: [Number, String], default: null },
    layerId: { type: [Number, String], default: null },
});
defineEmits(["ver-charola"]);

const $q = window.Quasar;
const zona = ref(null);
const error = ref(null);
const cargando = ref(false);

const id = computed(() => props.layerId ?? props.vista?.caja?.id ?? null);
const aviso = computed(() => avisoCaida(zona.value?.caida));
const hora = computed(() => horaLectura(zona.value?.leida_at));
// El botón sigue el permiso de la tabla de S0; el servidor lo vuelve a exigir.
const store = getCurrentInstance()?.proxy?.$store;
const puedeEncender = computed(() => !!store?.getters?.hasPermission?.("mapa_red.caja.encender.crear"));

const lectura = (cid) => {
    const l = props.vista.lecturas?.find((x) => String(x.cliente_id) === String(cid));
    return l ? `${l.rx_dbm} dBm · ${l.leida_at}` : "sin lectura";
};

const cargar = async () => {
    if (!id.value) return;
    cargando.value = true;
    try {
        zona.value = await cargarZona(id.value);
        error.value = null;
    } catch (e) {
        zona.value = null;
        error.value = "Zona no disponible por ahora; no se declara caída.";
    } finally {
        cargando.value = false;
    }
};

const encender = async (c) => {
    try {
        const r = await encenderCliente(id.value, c.cliente_id);
        $q.Notify.create({ type: r.registrada ? (r.solo_lectura ? "warning" : "positive") : "negative", message: r.mensaje });
    } catch (e) {
        $q.Notify.create({ type: "negative", message: e?.response?.data?.message ?? "No se pudo registrar la orden." });
    }
};

onMounted(cargar);
watch(id, cargar);
</script>

<style>
.caja-cliente-resaltado { background: #fff8c5; border-left: 3px solid #f9a825; padding-left: 6px; }
</style>
