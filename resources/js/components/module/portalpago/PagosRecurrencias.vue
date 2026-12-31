<template>
    <div class="q-pa-md">
        <div class="text-h6 q-mb-md">Recurrencias de pago</div>

        <div class="row q-col-gutter-md q-mb-md">
            <div class="col-6 col-md-3" v-for="k in tarjetas" :key="k.label">
                <q-card flat bordered><q-card-section>
                    <div class="text-caption text-grey">{{ k.label }}</div>
                    <div class="text-h6">{{ k.valor }}</div>
                </q-card-section></q-card>
            </div>
        </div>

        <q-card flat bordered>
            <q-card-section>
                <div class="row items-center q-col-gutter-sm q-mb-sm">
                    <div class="text-subtitle1 col-grow">Cobros recurrentes</div>
                    <q-select v-model="filtroEstado" :options="['activa', 'inactiva']" label="Estado" outlined dense clearable
                              style="min-width:160px" @update:model-value="recargar" />
                </div>
                <q-table :rows="rows" :columns="columns" row-key="id" flat bordered :loading="loading"
                         v-model:pagination="pagination" :rows-per-page-options="[15, 30, 50]"
                         @request="onRequest" no-data-label="Sin recurrencias">
                    <template #body-cell-estado="props">
                        <q-td :props="props"><q-badge :color="props.value === 'activa' ? 'positive' : 'grey'" :label="props.value" /></q-td>
                    </template>
                    <template #body-cell-monto="props">
                        <q-td :props="props">${{ fmt(props.value) }}</q-td>
                    </template>
                </q-table>
            </q-card-section>
        </q-card>
    </div>
</template>

<script>
export default {
    name: 'PagosRecurrencias',
    data() {
        return {
            rows: [], loading: false, filtroEstado: null,
            kpis: { total: 0, activas: 0, inactivas: 0, monto_activas: 0 },
            pagination: { page: 1, rowsPerPage: 15, rowsNumber: 0 },
            columns: [
                { name: 'cliente', label: 'Cliente', field: 'cliente', align: 'left' },
                { name: 'dia_corte', label: 'Día de corte', field: 'dia_corte', align: 'left' },
                { name: 'monto', label: 'Monto', field: 'monto', align: 'left' },
                { name: 'estado', label: 'Estado', field: 'estado', align: 'center' },
                { name: 'ultimo_link', label: 'Última liga enviada', field: 'ultimo_link', align: 'left', format: v => v || '—' },
            ],
        };
    },
    computed: {
        tarjetas() {
            return [
                { label: 'Total', valor: this.kpis.total },
                { label: 'Activas', valor: this.kpis.activas },
                { label: 'Inactivas', valor: this.kpis.inactivas },
                { label: 'Monto mensual activas', valor: '$' + this.fmt(this.kpis.monto_activas) },
            ];
        },
    },
    mounted() { this.onRequest({ pagination: this.pagination }); },
    methods: {
        fmt(n) { return Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        recargar() { this.pagination.page = 1; this.onRequest({ pagination: this.pagination }); },
        async onRequest({ pagination }) {
            this.loading = true;
            try {
                const { data } = await axios.get('/api/pagos/recurrencias', {
                    params: { page: pagination.page, per_page: pagination.rowsPerPage, estado: this.filtroEstado || undefined },
                });
                this.kpis = data.kpis;
                this.rows = data.data.data;
                this.pagination = { ...pagination, rowsNumber: data.data.total };
            } finally { this.loading = false; }
        },
    },
};
</script>
