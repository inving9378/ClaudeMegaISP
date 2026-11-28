<template>
    <!-- #1674 (S8 de #1666): «Reconfigurar disposición» (solo redibujar). Con `equipoId` muestra la vista previa de ESE equipo;
         con `siteId` es el diálogo en lote del site. Nunca aplica solo: pide confirmación explícita. Los números de puerto
         no cambian y las U tampoco: si no alcanzan, solo avisa. -->
    <span>
        <q-btn :dense="!!siteId" no-caps :unelevated="!!siteId" :outline="!siteId" color="primary" icon="auto_fix_high" :label="siteId ? undefined : etiqueta" :class="{ 'mr-btn34': !!siteId }" :style="siteId ? { width: '34px', minWidth: '34px', flex: '0 0 34px' } : undefined" title="Reconfigurar disposición" aria-label="Reconfigurar disposición" @click="abrir" />
        <q-dialog v-model="abierto" persistent>
            <q-card style="min-width: 640px; max-width: 92vw">
                <q-card-section class="row items-center q-pb-none">
                    <div class="text-h6">Reconfigurar disposición</div>
                    <q-space />
                    <q-btn flat round dense icon="close" :disable="trabajando" @click="cerrar" />
                </q-card-section>
                <q-card-section class="text-caption">
                    Solo cambia cómo se dibuja el equipo (filas, columnas, colores). El número de cada puerto, las conexiones y las U no cambian; lo de abajo es una sugerencia.
                </q-card-section>
                <q-card-section style="max-height: 55vh; overflow: auto">
                    <q-inner-loading :showing="cargando" />
                    <div v-if="!cargando && !equipos.length" class="text-grey-7">No hay equipos de este tipo en el site.</div>
                    <div v-for="e in equipos" :key="e.id" class="q-mb-sm q-pa-sm" style="border: 1px solid #ddd; border-radius: 4px">
                        <div class="row items-center no-wrap">
                            <q-checkbox v-if="siteId" v-model="marcados" :val="e.id" dense :disable="e.estado !== 'cambia' || !!resultado" />
                            <div class="q-ml-sm">
                                <b>{{ e.nombre || "Equipo" }}</b> <span class="text-grey-7">({{ TIPOS[e.tipo] || e.tipo }})</span>
                            </div>
                            <q-space />
                            <q-badge :color="COLOR[e.estado]" :label="ESTADO[e.estado]" />
                        </div>
                        <div v-if="e.motivo" class="text-caption text-grey-8">{{ e.motivo }}</div>
                        <div v-if="e.info" class="text-caption text-grey-8">{{ e.info }}</div>
                        <div v-for="(f, k) in frasesDeCambios(e.cambios)" :key="k" class="text-caption">• <b>{{ f }}</b></div>
                        <div v-if="e.u_necesarias !== null" class="text-caption">U necesarias {{ e.u_necesarias }} / actuales {{ e.u_actuales }}</div>
                        <div v-if="e.aviso_u" class="text-caption text-orange-9">⚠ {{ e.aviso_u }}</div>
                        <div v-if="resultado && resultado[e.id]" class="text-caption text-primary">Resultado: {{ resultado[e.id] }}</div>
                    </div>
                </q-card-section>
                <q-card-section v-if="resultado" class="text-body2">
                    Resumen: {{ nAplicados }} aplicado(s) de {{ marcadosAplicados.length }} confirmado(s).
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps label="Cerrar" :disable="trabajando" @click="cerrar" />
                    <q-btn v-if="resultado && respaldo" color="negative" outline no-caps :loading="trabajando" :label="siteId ? 'Deshacer este lote' : 'Deshacer'" @click="deshacer" />
                    <q-btn v-if="!resultado" color="primary" unelevated no-caps :disable="!seleccion.length" :loading="trabajando" :label="`Aplicar a ${seleccion.length} equipo(s)`" @click="confirmando = true" />
                </q-card-actions>
            </q-card>
        </q-dialog>
        <q-dialog v-model="confirmando">
            <q-card>
                <q-card-section>¿Aplicar la disposición sugerida a {{ seleccion.length }} equipo(s)? Se guarda un respaldo y se puede deshacer.</q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps label="Cancelar" v-close-popup />
                    <q-btn color="primary" unelevated no-caps label="Sí, aplicar" v-close-popup @click="aplicar" />
                </q-card-actions>
            </q-card>
        </q-dialog>
    </span>
</template>

<script setup>
import { ref, computed } from "vue";
import { frasesDeCambios } from "../helper/reconfigurarTexto";

const props = defineProps({
    equipoId: { type: Number, default: null },
    siteId: { type: Number, default: null },
});
const emit = defineEmits(["cambio"]);

const TIPOS = { organizer: "ODF", router: "Router", switch: "Switch", olt: "OLT" };
const ESTADO = { cambia: "Cambiaría", sin_cambio: "Sin cambio", omitido: "Omitido", informativo: "Informativo" };
const COLOR = { cambia: "primary", sin_cambio: "grey-6", omitido: "orange-8", informativo: "blue-grey-5" };

const abierto = ref(false);
const confirmando = ref(false);
const cargando = ref(false);
const trabajando = ref(false);
const equipos = ref([]);
const marcados = ref([]);
const resultado = ref(null);
const respaldo = ref(null);
const aplicadosIds = ref([]);

const etiqueta = computed(() => (props.siteId ? "Reconfigurar disposición" : "Reconfigurar disposición"));
// En un equipo suelto la sugerencia se aplica sin casilla; en lote, solo lo marcado (todas arrancan sin marcar).
const seleccion = computed(() => (props.siteId ? marcados.value : equipos.value.filter((e) => e.estado === "cambia").map((e) => e.id)));
const marcadosAplicados = computed(() => aplicadosIds.value);
const nAplicados = computed(() => Object.values(resultado.value || {}).filter((m) => m === "aplicado").length);

async function abrir() {
    abierto.value = true;
    resultado.value = null;
    respaldo.value = null;
    marcados.value = [];
    equipos.value = [];
    cargando.value = true;
    try {
        if (props.siteId) {
            const { data } = await axios.get(`/mapa-red/api/layers/${props.siteId}/reconfigurar-disposicion`);
            equipos.value = data.equipos;
        } else {
            const { data } = await axios.get(`/mapa-red/api/devices/${props.equipoId}/reconfigurar-disposicion`);
            equipos.value = [data.equipo];
        }
    } catch (e) {
        Quasar.Notify.create({ type: "negative", message: e.response?.data?.message || "No se pudo calcular la vista previa" });
    } finally {
        cargando.value = false;
    }
}

function cerrar() {
    abierto.value = false;
}

async function aplicar() {
    trabajando.value = true;
    aplicadosIds.value = [...seleccion.value];
    try {
        const { data } = await axios.post("/mapa-red/api/reconfigurar-disposicion/aplicar", { ids: aplicadosIds.value, site: props.siteId || undefined });
        resultado.value = data.equipos;
        respaldo.value = data.respaldo;
        emit("cambio", data.claves);
    } catch (e) {
        Quasar.Notify.create({ type: "negative", message: e.response?.data?.message || "No se pudo aplicar" });
    } finally {
        trabajando.value = false;
    }
}

async function deshacer() {
    trabajando.value = true;
    try {
        const { data } = await axios.post("/mapa-red/api/reconfigurar-disposicion/deshacer", { respaldo: respaldo.value });
        resultado.value = data.equipos;
        respaldo.value = null;
        emit("cambio", data.claves);
        Quasar.Notify.create({ type: "positive", message: "Disposición restaurada" });
    } catch (e) {
        Quasar.Notify.create({ type: "negative", message: e.response?.data?.message || "No se pudo deshacer" });
    } finally {
        trabajando.value = false;
    }
}
</script>
