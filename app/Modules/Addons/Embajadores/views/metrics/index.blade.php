@extends('core-layout::master')

@section('title')
    Embajadores Meganet · Métricas de funcionamiento
@endsection

@section('content')
<Breadcrumb :list='[{"title":"Inicio"},{"title":"Embajadores Meganet"},{"title":"Métricas","active":"active"}]'></Breadcrumb>
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="fas fa-chart-line me-2"></i>Métricas de funcionamiento — Embajadores Meganet</h4>
        <div>
            <select id="days-select" class="form-control form-control-sm d-inline-block w-auto me-2">
                <option value="7">Últimos 7 días</option>
                <option value="30" selected>Últimos 30 días</option>
                <option value="90">Últimos 90 días</option>
            </select>
            <button class="btn btn-sm btn-outline-secondary" onclick="loadMetrics()">
                <i class="fas fa-sync-alt"></i> Actualizar
            </button>
        </div>
    </div>

    {{-- Infraestructura --}}
    <div class="row mb-4" id="infra-cards">
        <div class="col-md-3">
            <div class="card shadow-sm border-0">
                <div class="card-body text-center">
                    <div class="text-muted small">Relaciones de red</div>
                    <div class="h3 mb-0 text-primary" id="infra-closures">—</div>
                    <div class="text-muted small">filas en referral_closures</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0">
                <div class="card-body text-center">
                    <div class="text-muted small">Resúmenes diarios</div>
                    <div class="h3 mb-0 text-success" id="infra-stats">—</div>
                    <div class="text-muted small">días con snapshot</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0">
                <div class="card-body text-center">
                    <div class="text-muted small">Período analizado</div>
                    <div class="h3 mb-0 text-info" id="infra-period">—</div>
                    <div class="text-muted small">días</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0">
                <div class="card-body text-center">
                    <div class="text-muted small">Errores en el periodo</div>
                    <div class="h3 mb-0 text-warning" id="infra-errors">—</div>
                    <div class="text-muted small">fallos de tareas</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Jobs --}}
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white fw-bold">Tareas programadas</div>
        <div class="card-body p-0">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr>
                        <th>Tarea</th>
                        <th class="text-center">Ejecuciones</th>
                        <th class="text-center">Promedio (ms)</th>
                        <th class="text-center">Máximo (ms)</th>
                        <th class="text-center">Registros</th>
                        <th class="text-center">Errores</th>
                    </tr>
                </thead>
                <tbody id="jobs-tbody">
                    <tr><td colspan="6" class="text-center text-muted py-3">Cargando...</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Daily stats trend --}}
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white fw-bold">Tendencia diaria</div>
        <div class="card-body p-0">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th class="text-center">Embajadores</th>
                        <th class="text-center">Activos</th>
                        <th class="text-center">Nuevos referidos</th>
                        <th class="text-end">Comisiones gen.</th>
                        <th class="text-end">Comisiones aplic.</th>
                    </tr>
                </thead>
                <tbody id="stats-tbody">
                    <tr><td colspan="6" class="text-center text-muted py-3">Cargando...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

@push('scripts-spa')
<script>
function loadMetrics() {
    const days = document.getElementById('days-select').value;
    fetch(`/embajadores/metrics/data?days=${days}`)
        .then(r => { if (!r.ok) throw new Error('http'); return r.json(); })
        .then(data => {
            // Infra cards
            document.getElementById('infra-closures').textContent = data.infra.closure_rows.toLocaleString();
            document.getElementById('infra-stats').textContent    = data.infra.stats_rows.toLocaleString();
            document.getElementById('infra-period').textContent   = data.infra.period_days;
            document.getElementById('infra-errors').textContent   = (data.job_summary || []).reduce((a, j) => a + (Number(j.failures) || 0), 0).toLocaleString();

            // Jobs table
            const jobsTbody = document.getElementById('jobs-tbody');
            if (!data.job_summary.length) {
                jobsTbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Sin datos de telemetría aún</td></tr>';
            } else {
                jobsTbody.innerHTML = data.job_summary.map(j => {
                    const errClass = j.failures > 0 ? 'text-danger fw-bold' : 'text-success';
                    return `<tr>
                        <td><code>${j.job_class}</code></td>
                        <td class="text-center">${j.total_runs}</td>
                        <td class="text-center">${Math.round(j.avg_ms)}</td>
                        <td class="text-center">${j.max_ms}</td>
                        <td class="text-center">${(j.total_records||0).toLocaleString()}</td>
                        <td class="text-center ${errClass}">${j.failures}</td>
                    </tr>`;
                }).join('');
            }

            // Daily stats table
            const statsTbody = document.getElementById('stats-tbody');
            if (!data.daily_stats.length) {
                statsTbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">Sin snapshots diarios aún (se generan a las 02:30)</td></tr>';
            } else {
                statsTbody.innerHTML = [...data.daily_stats].reverse().map(s => `<tr>
                    <td>${s.stat_date}</td>
                    <td class="text-center">${s.total_embajadores}</td>
                    <td class="text-center">${s.active_embajadores}</td>
                    <td class="text-center">${s.new_referrals}</td>
                    <td class="text-end">$${parseFloat(s.commissions_generated).toLocaleString('es-MX',{minimumFractionDigits:2})}</td>
                    <td class="text-end">$${parseFloat(s.commissions_applied).toLocaleString('es-MX',{minimumFractionDigits:2})}</td>
                </tr>`).join('');
            }
        })
        .catch(() => {
            const fallo = '<tr><td colspan="6" class="text-danger text-center">No se pudo cargar la información.</td></tr>';
            document.getElementById('jobs-tbody').innerHTML = fallo;
            document.getElementById('stats-tbody').innerHTML = fallo;
        });
}

document.getElementById('days-select').addEventListener('change', loadMetrics);
loadMetrics();
</script>
@endpush
@endsection
