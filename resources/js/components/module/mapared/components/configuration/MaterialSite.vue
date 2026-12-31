<template>
    <div class="mr-material q-pa-lg">
        <div class="row items-center q-mb-md">
            <div class="text-h6">Material del proyecto</div>
            <q-space />
            <q-btn no-caps outline color="primary" icon="download" label="Excel" class="q-mr-sm" :href="`/mapa-red/api/layers/${siteId}/material/excel`" target="_blank" />
            <q-btn no-caps outline color="primary" icon="picture_as_pdf" label="PDF" class="q-mr-sm" :href="`/mapa-red/api/layers/${siteId}/material/pdf`" target="_blank" />
            <q-btn v-if="hasEdit" no-caps unelevated color="primary" icon="edit" label="Editar precios" @click="abrirPrecios" />
        </div>

        <div v-if="cargando && !m" class="text-grey">Calculando…</div>
        <template v-if="m">
            <div class="row q-col-gutter-md q-mb-md">
                <div v-for="k in kpis" :key="k.t" class="col-6 col-md-3">
                    <q-card flat bordered class="mr-material__kpi">
                        <q-card-section>
                            <div class="text-caption text-grey-7">{{ k.t }}</div>
                            <div class="text-h5">{{ k.v }}</div>
                            <q-badge v-if="k.incompleto" color="warning" text-color="dark" label="Estimado incompleto" class="q-mt-xs" />
                        </q-card-section>
                    </q-card>
                </div>
            </div>

            <q-banner v-if="avisos.length" dense class="mr-material__aviso bg-orange-1 text-orange-10 q-mb-md rounded-borders">
                <div v-for="a in avisos" :key="a">{{ a }}</div>
                <!-- #2706: lleva a «Dispositivos y conexiones», donde cada equipo asigna el tipo a sus puertos -->
                <template v-if="m.estimado_incompleto" #action>
                    <q-btn no-caps unelevated color="orange-9" icon="cable" label="Completar tipos de conector" @click="emit('completar-conectores')" />
                </template>
            </q-banner>

            <!-- #2773: regla documentada de los hilos terminados sin conexión dibujada (#1533) -->
            <div class="text-caption text-grey-7 q-mb-md">
                Los hilos terminados en un puerto de ODF cuentan como 1 pigtail + 1 empalme, aunque no tengan la conexión dibujada en el mapa.
            </div>

            <div class="row q-col-gutter-md">
                <div class="col-12 col-md-8">
                    <q-markup-table flat bordered dense>
                        <thead>
                            <tr>
                                <th class="text-left">Concepto</th>
                                <th class="text-right">Cantidad</th>
                                <th class="text-left">Unidad</th>
                                <th class="text-right">Precio</th>
                                <th class="text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="cat in categorias" :key="cat.clave">
                                <tr class="mr-material__cat">
                                    <td colspan="4" class="text-weight-medium">{{ cat.nombre }}</td>
                                    <td class="text-right text-weight-medium">{{ money(m.por_categoria[cat.clave]) }}</td>
                                </tr>
                                <tr v-for="l in lineasDe(cat.clave)" :key="l.clave">
                                    <td>{{ l.concepto }}</td>
                                    <td class="text-right">{{ l.cantidad }}</td>
                                    <td>{{ l.unidad }}</td>
                                    <td class="text-right">{{ l.sin_precio ? "sin precio" : money(l.precio_unitario) }}</td>
                                    <td class="text-right">{{ l.sin_precio ? "—" : money(l.subtotal) }}</td>
                                </tr>
                            </template>
                            <tr><td colspan="4" class="text-right">Subtotal</td><td class="text-right">{{ money(m.subtotal) }}</td></tr>
                            <tr><td colspan="4" class="text-right">IVA {{ m.ajustes.iva_pct }} %</td><td class="text-right">{{ money(m.iva) }}</td></tr>
                            <tr class="text-weight-bold"><td colspan="4" class="text-right">Total<q-badge v-if="m.estimado_incompleto" color="warning" text-color="dark" label="Estimado incompleto" class="q-ml-sm" /></td><td class="text-right">{{ money(m.total) }}</td></tr>
                        </tbody>
                    </q-markup-table>
                    <div class="text-caption text-grey-7 q-mt-sm">Estimación con los precios capturados</div>
                </div>

                <div class="col-12 col-md-4">
                    <div class="text-subtitle2 q-mb-sm">Conectores por tipo</div>
                    <div v-for="(n, tipo) in m.conectores_por_tipo" :key="tipo" class="q-mb-xs">
                        <div class="row items-center no-wrap">
                            <div style="width: 70px">{{ tipo }}</div>
                            <div class="col">
                                <div class="mr-material__barra" :style="{ width: `${ancho(n)}%`, background: tipo.endsWith('APC') ? '#22a447' : '#2563eb' }"></div>
                            </div>
                            <div class="q-ml-sm" style="width: 30px">{{ n }}</div>
                        </div>
                    </div>
                    <div class="text-subtitle2 q-mt-md q-mb-sm">Costo por rack y comunes</div>
                    <q-markup-table flat bordered dense>
                        <tbody>
                            <tr v-for="r in m.por_rack" :key="r.clave">
                                <td>{{ r.nombre }}</td>
                                <td class="text-right">{{ r.conexiones }} cx</td>
                                <td class="text-right">{{ money(r.costo) }}</td>
                            </tr>
                        </tbody>
                    </q-markup-table>
                </div>
            </div>
        </template>

        <q-dialog v-model="verPrecios">
            <q-card style="width: 760px; max-width: 95vw">
                <q-card-section class="text-h6">Editar precios (MXN)</q-card-section>
                <q-card-section class="q-pt-none">
                    <div class="row q-col-gutter-sm q-mb-md">
                        <div class="col-6"><q-input v-model.number="ajustes.iva_pct" type="number" dense outlined label="IVA %" /></div>
                        <div class="col-6"><q-input v-model.number="ajustes.merma_pct" type="number" dense outlined label="Merma de cable %" /></div>
                    </div>
                    <div v-for="l in borrador" :key="l.clave" class="row q-col-gutter-sm items-center q-mb-xs">
                        <div class="col-6">{{ l.concepto }} <span class="text-grey">({{ l.unidad }})</span></div>
                        <div class="col-4"><q-input v-model="l.precio_unitario" type="number" min="0" step="0.01" dense outlined placeholder="sin precio" /></div>
                        <div class="col-2"><q-checkbox v-model="l.vigente" dense label="Vigente" /></div>
                    </div>
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat no-caps label="Cancelar" v-close-popup />
                    <q-btn unelevated no-caps color="primary" label="Guardar" :loading="guardando" @click="guardarPrecios" />
                </q-card-actions>
            </q-card>
        </q-dialog>
    </div>
</template>

<script setup>
// #1402 (M-S6) — pestaña «Material» del site: cálculo y costo estimado. Todo viene de
// GET/PUT /mapa-red/api/layers/{site}/material; al guardar precios el servidor devuelve el cálculo nuevo.
import { computed, onMounted, ref, watch } from "vue";
import { message } from "../../../../../helpers/toastMsg";

const props = defineProps({
    siteId: { type: Number, required: true },
    hasEdit: { type: Boolean, default: false },
});

const emit = defineEmits(["completar-conectores"]);

const m = ref(null);
const cargando = ref(false);
const verPrecios = ref(false);
const guardando = ref(false);
const borrador = ref([]);
const ajustes = ref({ iva_pct: 16, merma_pct: 5 });

const categorias = [
    { clave: "pigtails_empalmes", nombre: "Pigtails y empalmes" },
    { clave: "latiguillos", nombre: "Latiguillos y cable" },
    { clave: "conectores_transceivers", nombre: "Conectores y transceivers" },
    { clave: "rack_canalizacion", nombre: "Rack y canalización" },
];

const money = (v) => `$${Number(v || 0).toLocaleString("es-MX", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const lineasDe = (cat) => (m.value?.lineas ?? []).filter((l) => l.categoria === cat);
const maxConector = computed(() => Math.max(1, ...Object.values(m.value?.conectores_por_tipo ?? {})));
const ancho = (n) => Math.round((n / maxConector.value) * 100);

const kpis = computed(() => [
    { t: "Conexiones", v: m.value.kpis.conexiones },
    { t: "Metros de cable", v: m.value.kpis.metros },
    { t: "Conectores", v: m.value.kpis.conectores },
    { t: "Total con IVA", v: money(m.value.kpis.total_con_iva), incompleto: !!m.value.estimado_incompleto },
]);

const avisos = computed(() => {
    const a = m.value?.avisos ?? {};
    const r = [];
    if (a.sin_escala_cuarto) r.push("El site no tiene cuarto con escala: los metros de las conexiones cuentan como 0.");
    else if (a.conexiones_sin_largo) r.push(`${a.conexiones_sin_largo} conexión(es) sin largo calculable.`);
    if (a.puertos_sin_tipo_conector) r.push(`${a.puertos_sin_tipo_conector} extremo(s) con puerto sin tipo de conector${a.puertos_tipo_supuesto ? ` (${a.puertos_tipo_supuesto} contados como SC/APC o LC/APC supuesto)` : ''}.`);
    if (a.conceptos_sin_precio) r.push(`${a.conceptos_sin_precio} concepto(s) sin precio: no entran al total.`);
    return r;
});

const cargar = async () => {
    cargando.value = true;
    try {
        m.value = (await axios.get(`/mapa-red/api/layers/${props.siteId}/material`)).data;
    } catch (e) {
        message("No se pudo calcular el material.", "error");
    } finally {
        cargando.value = false;
    }
};

const abrirPrecios = () => {
    borrador.value = m.value.lineas.map((l) => ({ clave: l.clave, concepto: l.concepto, unidad: l.unidad, precio_unitario: l.precio_unitario, vigente: l.vigente }));
    ajustes.value = { ...m.value.ajustes };
    verPrecios.value = true;
};

const guardarPrecios = async () => {
    guardando.value = true;
    try {
        const precios = borrador.value.map((l) => ({
            clave: l.clave,
            precio_unitario: l.precio_unitario === "" || l.precio_unitario === null ? null : Number(l.precio_unitario),
            vigente: !!l.vigente,
        }));
        m.value = (await axios.put(`/mapa-red/api/layers/${props.siteId}/material`, { precios, ajustes: ajustes.value })).data;
        verPrecios.value = false;
    } catch (e) {
        message("No se pudieron guardar los precios.", "error");
    } finally {
        guardando.value = false;
    }
};

onMounted(cargar);
watch(() => props.siteId, cargar);
</script>

<style scoped>
.mr-material { font-family: Inter, sans-serif; }
.mr-material__kpi { border-top: 3px solid var(--mn-principal); }
/* #3385: el texto del aviso usa todo el ancho; el botón queda a la derecha con ancho fijo y baja si no cabe */
.mr-material__aviso :deep(.q-banner__content) { flex: 1 1 18rem; min-width: 0; white-space: normal; word-break: normal; overflow-wrap: break-word; }
.mr-material__aviso :deep(.q-banner__actions) { flex: 0 0 auto; }
.mr-material__aviso { flex-wrap: wrap; }
[data-layout-mode="dark"] .mr-material__aviso:not(#_) { background: #3a2a14; color: #ffcc80; }
[data-layout-mode="dark"] .mr-material:not(#_) { background: var(--bg-surface); color: var(--text-primary); }
.mr-material__cat { background: #eeeeee; }
[data-layout-mode="dark"] .mr-material__cat:not(#_) { background: #2a2a2a; color: var(--text-primary); }
[data-layout-mode="dark"] .mr-material .text-grey-7:not(#_) { color: var(--text-secondary); }
[data-layout-mode="dark"] .mr-material:not(#_) :deep(.q-btn--outline) { color: var(--mn-principal); }
.mr-material__barra { height: 12px; border-radius: 3px; min-width: 2px; }
</style>
