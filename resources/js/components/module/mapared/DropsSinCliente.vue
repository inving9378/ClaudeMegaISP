<template>
    <div class="card">
        <div class="card-body">
            <h4 class="card-title">Drops instalados sin cliente</h4>
            <div v-if="error" class="alert alert-warning">{{ error }}</div>
            <div v-else-if="cargando" class="text-muted">Cargando…</div>
            <template v-else>
                <div class="mb-3" style="max-width: 220px">
                    <label class="form-label" for="drops-zona">Zona</label>
                    <select id="drops-zona" v-model="zona" class="form-select">
                        <option value="">Todas</option>
                        <option v-for="z in zonas" :key="z" :value="z">{{ z }}</option>
                    </select>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-striped">
                        <thead>
                            <tr><th>Zona</th><th>Caja</th><th class="text-end">Drops sin cliente</th><th class="text-end">Metros estimados</th><th class="text-end">Sin medida</th><th>Folios</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="f in visibles" :key="f.caja_id || 'sin-caja'">
                                <td>{{ f.zona }}</td><td>{{ f.caja }}</td><td class="text-end">{{ f.drops }}</td><td class="text-end">{{ f.metros }}</td><td class="text-end">{{ f.sin_medida }}</td><td>{{ f.folios.join(", ") }}</td>
                            </tr>
                            <tr v-if="!visibles.length"><td colspan="6" class="text-muted">No hay drops instalados sin cliente.</td></tr>
                        </tbody>
                        <tfoot v-if="visibles.length">
                            <tr class="fw-bold"><td colspan="2">Total</td><td class="text-end">{{ total("drops") }}</td><td class="text-end">{{ total("metros") }}</td><td class="text-end">{{ total("sin_medida") }}</td><td></td></tr>
                        </tfoot>
                    </table>
                </div>
            </template>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from "vue";
import axios from "axios";

defineOptions({ name: "DropsSinCliente" });

const filas = ref([]);
const zona = ref("");
const cargando = ref(true);
const error = ref("");
const zonas = computed(() => [...new Set(filas.value.map((f) => f.zona))].sort());
const visibles = computed(() => filas.value.filter((f) => !zona.value || f.zona === zona.value));
const total = (campo) => Math.round(visibles.value.reduce((s, f) => s + Number(f[campo] || 0), 0) * 100) / 100;

onMounted(async () => {
    try {
        filas.value = (await axios.get("/mapa-red/api/drops/sin-cliente")).data.filas;
    } catch (e) {
        error.value = "No se pudo cargar el reporte.";
    }
    cargando.value = false;
});
</script>
