<template>
    <q-dialog v-model="abierto" persistent @before-show="cargar">
        <q-card style="width: 760px; max-width: 95vw">
            <q-card-section class="row items-center q-pb-none">
                <div class="text-h6">Agregar equipo al rack {{ rack.name }}</div>
                <q-space />
                <q-btn icon="close" flat round dense @click="abierto = false" />
            </q-card-section>

            <q-stepper v-model="paso" flat animated header-nav>
                <!-- Paso 1: catálogo -->
                <q-step :name="1" title="Catálogo" icon="dns" :done="paso > 1">
                    <div class="row q-col-gutter-sm q-mb-sm">
                        <div class="col-7">
                            <q-input v-model="busqueda" dense outlined clearable label="Buscar equipo" />
                        </div>
                        <div class="col-5">
                            <q-select v-model="marcaId" :options="opcionesMarca" emit-value map-options dense outlined clearable label="Marca" />
                        </div>
                    </div>
                    <div class="q-mb-sm">
                        <q-chip
                            v-for="t in tiposDisponibles" :key="t" clickable
                            :color="tipo === t ? 'primary' : 'grey-3'"
                            :text-color="tipo === t ? 'white' : 'black'"
                            @click="tipo = tipo === t ? null : t"
                        >{{ t }}</q-chip>
                    </div>
                    <div v-if="cargando" class="text-grey q-pa-md">Cargando catálogo…</div>
                    <div v-else-if="!filtrados.length" class="text-grey q-pa-md">Sin equipos que coincidan.</div>
                    <div class="row q-col-gutter-sm" style="max-height: 320px; overflow: auto">
                        <div v-for="m in filtrados" :key="m.id" class="col-6 col-sm-4">
                            <q-card
                                flat bordered class="cursor-pointer"
                                :class="modelo && modelo.id === m.id ? 'bg-blue-1' : ''"
                                @click="elegir(m)"
                            >
                                <q-card-section class="q-pa-sm">
                                    <div class="text-weight-medium">{{ m.nombre }}</div>
                                    <div class="text-caption text-grey">{{ nombreMarca(m.marca_id) }} · {{ m.tipo }}</div>
                                    <div class="text-caption">{{ m.alto_u }} U · {{ m.total_puertos }} puertos</div>
                                </q-card-section>
                            </q-card>
                        </div>
                    </div>
                </q-step>

                <!-- Paso 2: configuración -->
                <q-step :name="2" title="Configuración" icon="tune" :done="paso > 2">
                    <template v-if="modelo">
                        <div class="row q-col-gutter-sm q-mb-sm">
                            <div class="col-6"><q-input v-model="nombre" dense outlined label="Nombre" /></div>
                            <div class="col-3"><q-input v-model.number="altoU" type="number" min="1" max="42" dense outlined label="Alto (U)" @update:model-value="buscarHueco" /></div>
                            <div class="col-3"><q-input v-model.number="rackU" type="number" min="1" dense outlined label="U inicial" /></div>
                            <div class="col-6">
                                <q-select v-model="conector" :options="opcionesConector" emit-value map-options dense outlined label="Tipo de conector (APC o UPC)" />
                            </div>
                            <div class="col-3"><q-input v-model.number="puertosUsados" type="number" min="0" dense outlined label="Puertos en uso" /></div>
                            <div class="col-3"><q-input v-model="transceiver" dense outlined label="Transceptor" /></div>
                        </div>
                        <q-banner v-if="sinHueco" class="bg-orange-2 q-mb-sm" dense>
                            No cabe en este rack.
                            <span v-if="sugeridos.length">
                                Racks con espacio: {{ sugeridos.map((r) => r.name).join(", ") }}.
                            </span>
                        </q-banner>
                        <div class="row q-col-gutter-sm">
                            <div v-for="v in ['frente', 'atras']" :key="v" class="col-6">
                                <div class="text-caption text-grey">{{ v === "frente" ? "Frente" : "Atrás" }}</div>
                                <div class="bordered-prev">
                                    <img v-if="imagen(v)" :src="imagen(v)" style="max-width: 100%" />
                                    <svg v-else :viewBox="`0 0 ${anchoSvg} ${altoSvg}`" width="100%">
                                        <rect x="1" y="1" :width="anchoSvg - 2" :height="altoSvg - 2" fill="#f3f4f6" stroke="#9ca3af" />
                                        <rect
                                            v-for="(p, i) in puertosVista(v)" :key="i"
                                            :x="p.x" :y="p.y" width="10" height="10" rx="1"
                                            :fill="colorConector"
                                        />
                                    </svg>
                                </div>
                            </div>
                        </div>
                    </template>
                </q-step>

                <!-- Paso 3: confirmar -->
                <q-step :name="3" title="Confirmar" icon="check">
                    <div v-if="modelo">
                        <div class="text-subtitle1">{{ nombre }}</div>
                        <div>Modelo: {{ modelo.nombre }} ({{ nombreMarca(modelo.marca_id) }})</div>
                        <div>Posición: U{{ rackU }} a U{{ rackU + altoU - 1 }} ({{ altoU }} U)</div>
                        <div>Puertos: {{ modelo.total_puertos }} ({{ puertosUsados || 0 }} en uso) · conector {{ etiquetaConector(conector) }}</div>
                        <div class="text-grey q-mt-sm">Precio estimado: sin precio</div>
                        <q-banner v-if="error" class="bg-red-2 q-mt-sm" dense>{{ error }}</q-banner>
                    </div>
                </q-step>
            </q-stepper>

            <q-card-actions align="right">
                <q-btn v-if="paso > 1" flat no-caps label="Atrás" @click="paso--" />
                <q-btn v-if="paso === 1" color="primary" no-caps label="Siguiente" :disable="!modelo" @click="irPaso2" />
                <q-btn v-else-if="paso === 2" color="primary" no-caps label="Siguiente" :disable="!rackU || sinHueco" @click="paso = 3" />
                <q-btn v-else color="positive" no-caps label="Agregar al rack" :loading="guardando" @click="guardar" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { computed, ref } from "vue";

const props = defineProps({ rack: { type: Object, required: true } });
const emit = defineEmits(["created"]);

const abierto = ref(false);
const paso = ref(1);
const cargando = ref(false);
const guardando = ref(false);
const error = ref("");
const catalogo = ref({ tipos: [], conectores: [], marcas: [], modelos: [] });
const busqueda = ref("");
const marcaId = ref(null);
const tipo = ref(null);
const modelo = ref(null);
const nombre = ref("");
const altoU = ref(1);
const rackU = ref(null);
const conector = ref(null);
const puertosUsados = ref(0);
const transceiver = ref("");
const sinHueco = ref(false);
const sugeridos = ref([]);

const ETIQUETAS = { sc_apc: "SC/APC", sc_upc: "SC/UPC", lc_apc: "LC/APC", lc_upc: "LC/UPC", sc_apc_dual: "SC/APC Dual", sc_upc_dual: "SC/UPC Dual", lc_apc_dual: "LC/APC Dual", lc_upc_dual: "LC/UPC Dual" };
const etiquetaConector = (c) => ETIQUETAS[c] || c || "—";
const anchoSvg = 300;
const altoSvg = 40;

const opcionesMarca = computed(() => catalogo.value.marcas.map((m) => ({ label: m.nombre, value: m.id })));
const opcionesConector = computed(() =>
    Object.keys(ETIQUETAS).map((k) => ({ label: ETIQUETAS[k], value: k }))
);
const tiposDisponibles = computed(() => [...new Set(catalogo.value.modelos.map((m) => m.tipo))]);
const colorConector = computed(
    () => (catalogo.value.conectores.find((c) => c.clave === conector.value) || {}).color || "#9ca3af"
);
const nombreMarca = (id) => (catalogo.value.marcas.find((m) => m.id === id) || {}).nombre || "Genérico";

const filtrados = computed(() => {
    const q = (busqueda.value || "").toLowerCase();
    return catalogo.value.modelos.filter(
        (m) =>
            (!tipo.value || m.tipo === tipo.value) &&
            (!marcaId.value || m.marca_id === marcaId.value) &&
            (!q || `${m.nombre} ${nombreMarca(m.marca_id)}`.toLowerCase().includes(q))
    );
});

const imagen = (v) => (modelo.value ? (v === "frente" ? modelo.value.imagen_frontal : modelo.value.imagen_trasera) : null);

// Ilustración esquemática: puertos de la plantilla repartidos sobre el panel.
const puertosVista = (v) => {
    const out = [];
    (modelo.value?.plantillas || [])
        .filter((p) => (p.vista || "frente") === v)
        .forEach((p) => {
            for (let i = 0; i < p.cantidad; i++) {
                out.push({
                    x: Math.min(anchoSvg - 12, 6 + (Number(p.pos_x) || 0) + i * (Number(p.separacion) || 12)),
                    y: Math.min(altoSvg - 12, 6 + ((Number(p.fila) || 1) - 1) * 14),
                });
            }
        });
    return out;
};

const cargar = async () => {
    paso.value = 1;
    error.value = "";
    modelo.value = null;
    cargando.value = true;
    try {
        const { data } = await axios.get("/mapa-red/api/equipos-catalogo");
        catalogo.value = data;
    } catch (e) {
        error.value = "No se pudo cargar el catálogo.";
    }
    cargando.value = false;
};

const elegir = (m) => {
    modelo.value = m;
    nombre.value = m.nombre;
    altoU.value = m.alto_u;
    conector.value = m.plantillas?.[0]?.conector_defecto || "sc_apc";
    puertosUsados.value = 0;
    transceiver.value = "";
};

const buscarHueco = async () => {
    sinHueco.value = false;
    sugeridos.value = [];
    try {
        const { data } = await axios.get(`/mapa-red/api/racks/${props.rack.id}/hueco`, { params: { alto: altoU.value || 1 } });
        rackU.value = data.rack_u;
        sinHueco.value = data.rack_u === null;
        sugeridos.value = data.sugeridos || [];
    } catch (e) {
        error.value = "No se pudo consultar el espacio del rack.";
    }
};

const irPaso2 = async () => {
    await buscarHueco();
    paso.value = 2;
};

const guardar = async () => {
    guardando.value = true;
    error.value = "";
    try {
        const { data } = await axios.post(`/mapa-red/api/racks/${props.rack.id}/equipos-catalogo`, {
            modelo_id: modelo.value.id,
            nombre: nombre.value,
            rack_u: rackU.value,
            alto_u: altoU.value,
            conector: conector.value,
            puertos_usados: puertosUsados.value || 0,
            transceiver: transceiver.value || null,
        });
        emit("created", data);
        abierto.value = false;
    } catch (e) {
        error.value = e.response?.data?.message || "No se pudo agregar el equipo.";
        sugeridos.value = e.response?.data?.sugeridos || [];
    }
    guardando.value = false;
};

defineExpose({ abrir: () => (abierto.value = true) });
</script>

<style scoped>
.bordered-prev {
    border: 1px solid #e5e7eb;
    border-radius: 4px;
    padding: 4px;
    min-height: 48px;
}
</style>
