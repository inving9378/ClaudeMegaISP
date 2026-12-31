<template>
    <div class="wr-view wr-view-finanzas">

        <!-- ── Controles unificados ──────────────────────────────────────────── -->
        <WarroomViewControls
            v-model:from="from"
            v-model:to="to"
            v-model:granularidad="granularidad"
            :loading="loading"
            @refresh="load"
            @update:from="load"
            @update:to="load"
        />

        <!-- ── MRR semanal ───────────────────────────────────────────────────── -->
        <div class="wr-panel mt-3">
            <div class="wr-section-title mb-2">
                <i class="fas fa-chart-line me-1"></i>
                MRR semanal — comparativo 3 meses
            </div>
            <warroom-line-series
                :series="serieSeries"
                :labels="serieLabels"
                :loading="loading"
                v-model:granularidad="granularidad"
                :show-controls="false"
            />
        </div>

        <!-- ── KPIs ──────────────────────────────────────────────────────────── -->
        <div class="wr-kpi-grid wr-kpi-grid-2 mt-3">
            <KpiCard
                label="MRR (Ingresos recurrentes)"
                :value="formatCurrency(kpis?.mrr?.current)"
                :previousValue="formatCurrency(kpis?.mrr?.previous)"
                :delta="deltaStr(kpis?.mrr?.current, kpis?.mrr?.previous)"
                :deltaDirection="deltaDir(kpis?.mrr?.current, kpis?.mrr?.previous)"
                accent="green"
                icon="fa-chart-line"
                size="hero"
                :loading="loading"
            />
            <KpiCard
                label="Por cobrar"
                :value="formatCurrency(kpis?.por_cobrar?.amount)"
                :delta="kpis?.por_cobrar?.count ? `${kpis.por_cobrar.count} facturas` : null"
                delta-direction="neutral"
                accent="orange"
                icon="fa-receipt"
                size="hero"
                :loading="loading"
            />
            <KpiCard
                label="Tasa de cobro"
                :value="kpis?.tasa_cobro != null ? `${kpis.tasa_cobro}%` : null"
                :delta="kpis?.tasa_cobro != null ? (kpis.tasa_cobro >= 80 ? 'Saludable' : 'Bajo objetivo') : null"
                :deltaDirection="kpis?.tasa_cobro != null ? (kpis.tasa_cobro >= 80 ? 'up' : 'down') : 'neutral'"
                accent="green"
                icon="fa-percent"
                :loading="loading"
            />
            <KpiCard
                label="Cartera vencida"
                :value="formatCurrency(kpis?.cartera_vencida?.amount)"
                :delta="kpis?.cartera_vencida?.facturas ? `${kpis.cartera_vencida.facturas} facturas vencidas` : null"
                :deltaDirection="(kpis?.cartera_vencida?.facturas ?? 0) > 0 ? 'down' : 'neutral'"
                accent="orange"
                icon="fa-exclamation-triangle"
                :loading="loading"
            />
        </div>

        <!-- ── Top deudores ──────────────────────────────────────────────────── -->
        <div class="wr-panel mt-3">
            <div class="wr-section-title mb-2">
                <i class="fas fa-exclamation-circle me-1"></i>
                Top deudores
            </div>
            <template v-if="loading">
                <q-skeleton v-for="i in 5" :key="i" type="text" class="mb-2" :width="`${90 - i * 8}%`" />
            </template>
            <div v-else-if="!kpis?.top_deudores?.length" class="wr-empty-muted">Sin deudores registrados.</div>
            <table v-else class="wr-table">
                <thead>
                    <tr><th>Cliente</th><th class="text-end">Deuda</th><th class="text-end">Facturas</th></tr>
                </thead>
                <tbody>
                    <tr v-for="d in kpis.top_deudores.slice(0, 8)" :key="d.name">
                        <td>{{ d.name }}</td>
                        <td class="text-end wr-text-danger">{{ formatCurrency(d.deuda) }}</td>
                        <td class="text-end">{{ d.facturas }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- ── Cash flow próximo ─────────────────────────────────────────────── -->
        <div class="wr-panel mt-3">
            <div class="wr-section-title mb-2">
                <i class="fas fa-calendar-alt me-1"></i>
                Cash flow próximas 4 semanas
            </div>
            <template v-if="loading">
                <q-skeleton v-for="i in 4" :key="i" type="rect" height="24px" class="mb-1" />
            </template>
            <div v-else-if="!kpis?.cashflow_proximo?.length" class="wr-empty-muted">Sin vencimientos próximos.</div>
            <div v-else class="wr-cashflow-list">
                <div v-for="row in kpis.cashflow_proximo" :key="row.due_date" class="wr-cashflow-row">
                    <span class="wr-cashflow-date">{{ formatDate(row.due_date) }}</span>
                    <div class="wr-cashflow-bar-wrap">
                        <div class="wr-cashflow-bar" :style="{ width: cashflowWidth(row.monto) + '%' }"></div>
                    </div>
                    <span class="wr-cashflow-amount">{{ formatCurrency(row.monto) }}</span>
                    <span class="wr-cashflow-count">{{ row.facturas }} fact.</span>
                </div>
            </div>
        </div>

        <!-- ── Insights ──────────────────────────────────────────────────────── -->
        <div class="mt-3">
            <InsightsBlock :insights="insights" :loading="insightsLoading" :source="insightsSource" :status="insightsStatus" />
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import KpiCard from '../shared/KpiCard.vue';
import InsightsBlock from '../shared/InsightsBlock.vue';
import WarroomViewControls from '../shared/WarroomViewControls.vue';
import WarroomLineSeries from './WarroomLineSeries.vue';
import { useKpis } from '../composables/useKpis.js';
import { useInsights } from '../composables/useInsights.js';
import { deltaStr, deltaDir, formatCurrency, transformWeeklySeries } from '../utils.js';

const props = defineProps({
    period: { type: String, required: true },
});

const now  = new Date();
const from = ref(props.period + '-01');
const to   = ref(now.toISOString().slice(0, 10));
const granularidad = ref('semana');

const { kpis, loading, fetchKpis } = useKpis('finanzas');
const { insights, loading: insightsLoading, source: insightsSource, status: insightsStatus, fetchInsights } = useInsights('finanzas');

const serieData   = computed(() => transformWeeklySeries(kpis.value?.weekly_series));
const serieLabels = computed(() => serieData.value.labels);
const serieSeries = computed(() => serieData.value.series);

const maxDeuda = computed(() => {
    if (!kpis.value?.cashflow_proximo?.length) return 1;
    return Math.max(...kpis.value.cashflow_proximo.map(r => parseFloat(r.monto) || 0), 1);
});

function cashflowWidth(monto) {
    return Math.round((parseFloat(monto) / maxDeuda.value) * 100);
}

function formatDate(d) {
    if (!d) return '';
    return new Date(d + 'T00:00:00').toLocaleDateString('es-MX', { day: '2-digit', month: 'short' });
}

async function load() {
    const period = from.value.slice(0, 7);
    await Promise.all([fetchKpis(period), fetchInsights(period)]);
}

watch(() => props.period, (val) => {
    from.value = val + '-01';
    load();
});

onMounted(load);
</script>
