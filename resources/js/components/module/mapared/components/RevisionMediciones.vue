<template>
    <q-dialog :model-value="modelValue" @update:model-value="(v) => $emit('update:modelValue', v)">
        <q-card style="width: 1100px; max-width: 96vw">
            <q-card-section class="row items-center q-pb-none">
                <div class="text-h6 col">Revisión de mediciones de potencia</div>
                <q-btn flat dense round icon="close" aria-label="Cerrar" v-close-popup />
            </q-card-section>
            <q-card-section class="row q-col-gutter-sm items-end q-pb-none">
                <div class="col-12 col-sm-3">
                    <q-select v-model="filtros.estado" :options="opcionesEstado" emit-value map-options dense outlined label="Estado" @update:model-value="recargar" />
                </div>
                <div class="col-12 col-sm-3">
                    <q-select v-model="filtros.dudosa" :options="opcionesDudosa" emit-value map-options dense outlined label="Marca" @update:model-value="recargar" />
                </div>
                <div class="col-6 col-sm-3"><q-input v-model="filtros.desde" type="date" dense outlined label="Desde" @update:model-value="recargar" /></div>
                <div class="col-6 col-sm-3"><q-input v-model="filtros.hasta" type="date" dense outlined label="Hasta" @update:model-value="recargar" /></div>
            </q-card-section>
            <q-card-section class="text-caption text-grey-8 q-pb-none">{{ total }} mediciones · página {{ pagina }}</q-card-section>
            <q-card-section style="max-height: 55vh; overflow: auto">
                <q-inner-loading :showing="cargando" />
                <div v-if="error" class="text-negative">{{ error }}</div>
                <q-markup-table v-else flat dense separator="horizontal">
                    <thead>
                        <tr><th class="text-left">Fecha</th><th class="text-left">Caja</th><th class="text-left">Puerto</th><th>dBm</th><th>nm</th><th class="text-left">Estado</th><th class="text-left">Quién</th><th></th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in filas" :key="m.id" :class="{ 'bg-orange-1': m.dudosa }">
                            <td class="text-left">{{ m.medido_at }}</td>
                            <td class="text-left">{{ m.caja || "Caja" }} <span class="text-grey">{{ m.codigo_qr }}</span></td>
                            <td class="text-left">{{ m.puerto || "—" }}</td>
                            <td>{{ m.dbm }}<span v-if="m.esperada_dbm !== null" class="text-grey"> (esp. {{ Number(m.esperada_dbm).toFixed(1) }})</span></td>
                            <td>{{ m.longitud_onda }}</td>
                            <td class="text-left">
                                <q-badge :color="color[m.estado]">{{ rotulo[m.estado] }}</q-badge>
                                <q-badge v-if="m.fuera_de_rango" color="negative" class="q-ml-xs">fuera de rango</q-badge>
                                <q-badge v-if="m.dudosa" color="orange" class="q-ml-xs" :title="m.dudosa_motivo">dudosa</q-badge>
                                <q-badge v-if="m.corregida_at" color="grey" class="q-ml-xs">corregida</q-badge>
                            </td>
                            <td class="text-left">{{ m.usuario }}</td>
                            <td class="text-right">
                                <q-btn flat dense size="sm" icon="place" label="Ver caja" @click="$emit('ver-caja', m.caja_id)" />
                                <q-btn flat dense size="sm" :icon="m.dudosa ? 'undo' : 'flag'" :label="m.dudosa ? 'Quitar marca' : 'Marcar dudosa'" @click="marcar(m)" />
                            </td>
                        </tr>
                        <tr v-if="!filas.length && !cargando"><td colspan="8" class="text-center text-grey">Sin mediciones con estos filtros.</td></tr>
                    </tbody>
                </q-markup-table>
            </q-card-section>
            <q-card-actions align="between">
                <q-btn flat dense icon="chevron_left" label="Anterior" :disable="pagina <= 1" @click="ir(pagina - 1)" />
                <q-btn flat dense icon-right="chevron_right" label="Siguiente" :disable="!hayMas" @click="ir(pagina + 1)" />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script>
// #1661: panel del supervisor — GET /mapa-red/api/mediciones/revision; marca con POST /mapa-red/api/mediciones/{id}/dudosa (#1660).
export default {
    name: "RevisionMediciones",
    props: { modelValue: Boolean },
    emits: ["update:modelValue", "ver-caja"],
    data: () => ({
        filas: [], total: 0, pagina: 1, hayMas: false, cargando: false, error: "",
        filtros: { estado: "", dudosa: "", desde: "", hasta: "" },
        opcionesEstado: [
            { label: "Todos", value: "" }, { label: "Dentro de lo esperado", value: "ok" }, { label: "Desvío", value: "desvio" },
            { label: "Sin esperada", value: "sin_esperada" }, { label: "Fuera de rango", value: "fuera_de_rango" },
        ],
        opcionesDudosa: [{ label: "Todas", value: "" }, { label: "Solo dudosas", value: "1" }, { label: "Sin marca", value: "0" }],
        color: { ok: "positive", desvio: "orange", sin_esperada: "grey" },
        rotulo: { ok: "ok", desvio: "desvío", sin_esperada: "sin esperada" },
    }),
    mounted() {
        this.$watch("modelValue", (v) => v && this.cargar(), { immediate: true });
    },
    methods: {
        recargar() { this.pagina = 1; this.cargar(); },
        ir(p) { this.pagina = p; this.cargar(); },
        async cargar() {
            this.cargando = true;
            this.error = "";
            try {
                const params = { pagina: this.pagina };
                Object.entries(this.filtros).forEach(([k, v]) => { if (v !== "" && v !== null) params[k] = v; });
                const { data } = await window.axios.get("/mapa-red/api/mediciones/revision", { params });
                this.filas = data.datos; this.total = data.total; this.hayMas = data.hay_mas;
            } catch (e) {
                this.error = e?.response?.data?.message || "No se pudo cargar la revisión de mediciones.";
            } finally {
                this.cargando = false;
            }
        },
        async marcar(m) {
            let motivo = null;
            if (!m.dudosa) {
                motivo = window.prompt("Motivo para marcarla como dudosa:");
                if (!motivo) return;
            }
            try {
                await window.axios.post(`/mapa-red/api/mediciones/${m.id}/dudosa`, { dudosa: !m.dudosa, motivo });
                await this.cargar();
            } catch (e) {
                this.error = e?.response?.data?.message || "No se pudo guardar la marca.";
            }
        },
    },
};
</script>
