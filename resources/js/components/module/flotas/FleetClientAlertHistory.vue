<template>
    <div class="fcah-wrap">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <h4 class="mb-0"><i class="bi bi-bell me-2 text-primary"></i>Historial de alertas
                <span v-if="nuevas" class="badge bg-danger ms-2">{{ nuevas }} nuevas</span></h4>
            <button class="btn btn-outline-primary" :disabled="!nuevas || marcando" @click="marcar()">
                <i class="bi bi-check2-all me-1"></i>Marcar todas como vistas
            </button>
        </div>
        <div class="row g-2 mb-3">
            <div class="col-md-3"><label class="form-label small">Unidad</label>
                <select class="form-select" v-model="f.vehicle_id" @change="cargar">
                    <option value="">Todas</option>
                    <option v-for="u in unidades" :key="u.id" :value="u.id">{{ u.nombre }}</option>
                </select></div>
            <div class="col-md-3"><label class="form-label small">Desde</label>
                <input type="date" class="form-control" v-model="f.desde" @change="cargar"></div>
            <div class="col-md-3"><label class="form-label small">Hasta</label>
                <input type="date" class="form-control" v-model="f.hasta" @change="cargar"></div>
            <div class="col-md-3"><label class="form-label small">Estado</label>
                <select class="form-select" v-model="f.estado" @change="cargar">
                    <option value="">Todas</option><option value="nueva">Nuevas</option><option value="vista">Vistas</option>
                </select></div>
        </div>
        <div v-if="error" class="alert alert-danger py-2">{{ error }}</div>
        <div v-if="loading" class="text-center text-muted py-4"><div class="spinner-border text-primary"></div></div>
        <div v-else-if="!alertas.length" class="text-muted py-3">No hay alertas con esos filtros.</div>
        <div v-else class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Fecha</th><th>Unidad</th><th>Evento</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="a in alertas" :key="a.id">
                        <td>{{ fecha(a.fecha) }}</td>
                        <td>{{ a.unidad }}</td>
                        <td>{{ a.tipo }} <strong>{{ a.geocerca }}</strong></td>
                        <td><span class="badge" :class="a.vista ? 'bg-secondary' : 'bg-primary'">{{ a.vista ? 'Vista' : 'Nueva' }}</span></td>
                        <td class="text-end"><button v-if="!a.vista" class="btn btn-sm btn-outline-secondary" @click="marcar(a)">Marcar vista</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script setup>
import axios from "axios";
import { ref, onMounted } from "vue";

const props = defineProps({ baseUrl: { type: String, required: true } });
const cfg = { headers: { Accept: "application/json" } };
const f = ref({ vehicle_id: "", desde: "", hasta: "", estado: "" });
const alertas = ref([]); const nuevas = ref(0); const unidades = ref([]);
const loading = ref(true); const error = ref(""); const marcando = ref(false);

const cargar = async () => {
    const params = Object.fromEntries(Object.entries(f.value).filter(([, v]) => v !== ""));
    try {
        const { data } = await axios.get(`${props.baseUrl}/alertas`, { ...cfg, params });
        alertas.value = data.alertas; nuevas.value = data.nuevas; error.value = "";
        // las opciones de unidad se acumulan de lo ya visto, para no perderlas al filtrar
        for (const a of data.alertas) {
            if (a.vehicle_id && !unidades.value.some((u) => u.id === a.vehicle_id)) {
                unidades.value.push({ id: a.vehicle_id, nombre: a.unidad || `Unidad ${a.vehicle_id}` });
            }
        }
    } catch (e) { error.value = e.response?.data?.message || "No se pudo cargar."; }
    loading.value = false;
};
const marcar = async (a) => {
    marcando.value = true;
    try {
        await axios.post(a ? `${props.baseUrl}/alertas/${a.id}/vista` : `${props.baseUrl}/alertas/vista`, {}, cfg);
        await cargar();
    } catch (e) { error.value = e.response?.data?.message || "No se pudo marcar."; }
    marcando.value = false;
};
const fecha = (iso) => iso ? new Date(iso).toLocaleString("es-MX") : "";
onMounted(cargar);
</script>
