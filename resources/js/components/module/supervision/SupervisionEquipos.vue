<template>
    <div class="supervision-equipos q-pa-md" :class="darkMode ? 'bg-grey-10 text-white' : 'bg-white'">
        <div class="text-h6">Equipos de supervisión</div>
        <div class="text-caption q-mb-md" :class="darkMode ? 'text-grey-4' : 'text-grey-8'">
            Cada colaborador tiene un solo supervisor directo.
        </div>

        <div class="eq-layout">
            <div class="eq-tarjetas">
                <div v-if="puedeAsignar" class="q-mb-md">
                    <q-select v-model="nuevoSup" :options="opcionesNuevoSup" option-value="id" option-label="nombre" emit-value map-options
                        dense outlined use-input label="+ Marcar como supervisor…" style="max-width: 320px" :dark="darkMode"
                        @update:model-value="marcar" />
                </div>
                <div v-if="!equipos.length && !cargando" class="text-grey">Aún no hay supervisores marcados.</div>
                <q-card v-for="e in equipos" :key="e.id" flat bordered class="q-mb-md" :dark="darkMode">
                    <q-card-section class="eq-cabecera">
                        <div class="text-subtitle1">{{ e.nombre }}</div>
                        <q-chip v-for="a in e.areas" :key="a.id" dense color="primary" text-color="white" :label="a.nombre" />
                        <q-space />
                        <q-badge color="teal" :label="`${e.subalternos.length} a su cargo`" />
                    </q-card-section>
                    <q-list separator :dark="darkMode">
                        <q-item v-for="s in e.subalternos" :key="s.id" dense>
                            <q-item-section>{{ s.nombre }}</q-item-section>
                            <q-item-section side class="text-caption">{{ s.puesto }}</q-item-section>
                            <q-item-section v-if="puedeAsignar" side>
                                <q-btn flat dense no-caps color="negative" label="Quitar" @click="quitar(s)" />
                            </q-item-section>
                        </q-item>
                        <q-item v-if="!e.subalternos.length" dense><q-item-section class="text-grey">Sin personas a su cargo.</q-item-section></q-item>
                    </q-list>
                    <q-card-section v-if="puedeAsignar">
                        <q-select :model-value="null" :options="candidatosPara(e)" option-value="id" option-label="etiqueta" emit-value map-options
                            dense outlined use-input label="+ Elegir persona" :dark="darkMode"
                            @update:model-value="(id) => asignar(id, e)" />
                    </q-card-section>
                </q-card>
            </div>

            <q-card flat bordered class="eq-sin" :dark="darkMode">
                <q-card-section class="text-subtitle1">Sin supervisor ({{ sinSupervisor.length }})</q-card-section>
                <q-list separator :dark="darkMode">
                    <q-item v-for="p in sinSupervisor" :key="p.id" dense>
                        <q-item-section>
                            <q-item-label>{{ p.nombre }}</q-item-label>
                            <q-item-label caption>{{ p.puesto }}</q-item-label>
                        </q-item-section>
                        <q-item-section v-if="puedeAsignar && equipos.length" side>
                            <q-select :model-value="null" :options="equipos" option-value="id" option-label="nombre" emit-value map-options
                                dense outlined label="Asignar a…" :dark="darkMode" class="eq-asignar"
                                @update:model-value="(id) => asignar(p.id, equipos.find((x) => x.id === id))" />
                        </q-item-section>
                    </q-item>
                    <q-item v-if="!sinSupervisor.length" dense><q-item-section class="text-grey">Todos tienen supervisor.</q-item-section></q-item>
                </q-list>
            </q-card>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted } from "vue";
import { useQuasar } from "../../../../../public/plugins/quasar/js/quasar.umd.prod";
import { darkMode } from "../../../hook/appConfig";

defineProps({ puedeAsignar: { type: Boolean, default: false } });
const $q = useQuasar();
const base = "/supervision/api";
const cargando = ref(false);
const equipos = ref([]);
const sinSupervisor = ref([]);
const candidatos = ref([]);
const nuevoSup = ref(null);

const opcionesNuevoSup = computed(() => sinSupervisor.value.concat(candidatos.value.filter((c) => c.supervisor_id))
    .filter((v, i, a) => a.findIndex((x) => x.id === v.id) === i));

function candidatosPara(e) {
    return candidatos.value.filter((c) => c.supervisor_id !== e.id).map((c) => ({
        ...c, etiqueta: c.supervisor_nombre ? `${c.nombre} (hoy con ${c.supervisor_nombre} — se moverá)` : `${c.nombre} (sin supervisor)`,
    }));
}

async function cargar() {
    cargando.value = true;
    try {
        const { data } = await axios.get(`${base}/equipos`);
        equipos.value = data.equipos;
        sinSupervisor.value = data.sin_supervisor;
        candidatos.value = data.candidatos;
    } finally { cargando.value = false; }
}

async function llamar(fn) {
    try {
        const { data } = await fn();
        $q.notify({ type: "positive", message: data.mensaje });
    } catch (e) {
        $q.notify({ type: "negative", message: e.response?.data?.mensaje || "No se pudo completar la acción." });
    }
    await cargar();
}

function marcar(id) {
    if (!id) return;
    nuevoSup.value = null;
    llamar(() => axios.post(`${base}/supervisores/${id}/marcar`));
}
function quitar(s) { llamar(() => axios.post(`${base}/subalternos/${s.id}/quitar`)); }
function asignar(id, equipo) {
    if (!id || !equipo) return;
    const c = candidatos.value.find((x) => x.id === id);
    const enviar = (confirmar) => llamar(() => axios.post(`${base}/asignar`, { subalterno_id: id, supervisor_id: equipo.id, confirmar_mover: confirmar }));
    if (c && c.supervisor_id && c.supervisor_id !== equipo.id) {
        $q.dialog({ title: "Mover de equipo", message: `${c.nombre} ya tiene supervisor (${c.supervisor_nombre}). ¿Moverla al equipo de ${equipo.nombre}?`, cancel: true })
            .onOk(() => enviar(true));
    } else enviar(false);
}

onMounted(cargar);
</script>

<style scoped>
.supervision-equipos .eq-layout { display: flex; gap: 16px; align-items: flex-start; flex-wrap: wrap; }
.supervision-equipos .eq-tarjetas { flex: 1 1 520px; min-width: 0; }
.supervision-equipos .eq-sin { flex: 0 0 340px; max-width: 100%; }
.supervision-equipos .eq-cabecera { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
/* Bootstrap (.row > *) estira y recorta las piezas internas de Quasar (chips, selects, botones). */
.supervision-equipos :deep(.row) { --bs-gutter-x: 0; --bs-gutter-y: 0; }
.supervision-equipos :deep(.row > *) { width: auto; max-width: none; }
.supervision-equipos :deep(.q-field__native) { width: 100%; }
.supervision-equipos :deep(.q-btn--dense) { padding: .285em .6em; }
.supervision-equipos .eq-asignar { width: 170px; }
</style>
