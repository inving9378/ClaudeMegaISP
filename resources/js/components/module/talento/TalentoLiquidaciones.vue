<template>
  <div class="talento-liquidaciones tc-wrap" :class="{ 'tc-dark': darkMode }">

    <div class="tc-card">
      <div class="tc-cardhead d-flex flex-wrap align-items-center justify-content-between gap-2 p-3">
        <h5 class="tc-h1"><i class="fa fa-file-invoice-dollar me-2"></i>Liquidaciones Semanales</h5>
        <button v-if="(!colaboradorId || puedeGestionar) && soloTotales === false && puedeCalcular" @click="openCalc" class="tc-btn tc-btn-ok">
          <i class="fa fa-calculator me-1"></i> Calcular
        </button>
      </div>

      <div class="p-3">
        <!-- Filtros -->
        <div class="row g-2 mb-3">
          <!-- El Mostrador no busca uno por uno: ve la lista completa con lo que cobra cada quien. -->
          <div class="col-md-3" v-if="(!colaboradorId || puedeGestionar) && soloTotales === false">
            <input v-model="filters.search" @input="debounceLoad" type="text"
                   class="form-control form-control-sm" placeholder="Buscar colaborador…">
          </div>
          <!-- Mostrador: una semana a la vez (por omisión la que toca pagar). -->
          <div class="col-md-4" v-if="soloTotales">
            <select v-model="filters.semana" @change="load()" class="form-select form-select-sm tc-select" title="Semana">
              <option v-for="w in semanas" :key="w.period_start" :value="w.period_start">
                {{ formatDate(w.period_start + 'T12:00:00') }} – {{ formatDate(w.period_end + 'T12:00:00') }}{{ w.en_curso ? ' (en curso)' : '' }}
              </option>
            </select>
          </div>
          <template v-else>
            <div class="col-md-2">
              <select v-model="filters.status" @change="load" class="form-select form-select-sm tc-select">
                <option value="">Todos</option>
                <option value="draft">Borrador</option>
                <option value="closed">Cerrada</option>
                <option value="paid">Pagada</option>
              </select>
            </div>
            <div class="col-md-2">
              <input v-model="filters.from" @change="load" type="date" class="form-control form-control-sm" title="Desde">
            </div>
            <div class="col-md-2">
              <input v-model="filters.to" @change="load" type="date" class="form-control form-control-sm" title="Hasta">
            </div>
          </template>
        </div>
        <p v-if="soloTotales" class="small text-muted mb-2">
          Monto calculado al momento con lo validado hasta ahora; cuando un administrador cierra la liquidación queda fijo.
        </p>

        <!-- Tabla -->
        <div v-if="loading" class="text-center py-5"><div class="spinner-border text-primary"></div></div>
        <div v-else class="table-responsive">
          <table class="table table-hover table-sm align-middle">
            <thead class="table-light">
              <tr>
                <th>Colaborador</th>
                <th v-if="!soloTotales">Período</th>
                <template v-if="!soloTotales">
                  <th class="text-center">Unidades</th>
                  <th class="text-end">Base</th>
                  <th class="text-end">Sobreprod.</th>
                </template>
                <th class="text-end">{{ soloTotales ? 'A pagar' : 'Gross' }}</th>
                <th v-if="soloTotales && puedeComprobante"></th>
                <template v-if="!soloTotales">
                  <th>Estado</th>
                  <th></th>
                </template>
              </tr>
            </thead>
            <tbody>
              <tr v-for="liq in liquidaciones" :key="liq.id ?? 'c' + liq.colaborador_id">
                <td class="fw-semibold small">{{ fullName(liq.colaborador?.user) }}</td>
                <td v-if="!soloTotales" class="small">{{ formatDate(liq.period_start) }} – {{ formatDate(liq.period_end) }}</td>
                <template v-if="!soloTotales">
                  <td class="text-center">{{ liq.total_units }}</td>
                  <td class="text-end">{{ money(liq.base_paid) }}</td>
                  <td class="text-end text-success">{{ money(liq.overproduction_paid) }}</td>
                </template>
                <td class="text-end fw-bold">
                  {{ money(liq.gross_pay) }}
                  <div v-if="soloTotales && liq.status === 'closed'" class="small fw-normal text-muted">cerrada</div>
                  <div v-if="liq.sin_regla" class="small fw-normal text-muted">sin regla de pago</div>
                </td>
                <!-- Sin sueldo dado de alta no hay nada que pagarle: no se imprime un comprobante en cero. -->
                <td v-if="soloTotales && puedeComprobante" class="text-end">
                  <button v-if="!liq.sin_regla" @click="abrirComprobante(liq, filters.semana)" class="tc-btn tc-btn-info">
                    <i class="fa fa-print me-1"></i>Comprobante
                  </button>
                </td>
                <template v-if="!soloTotales">
                  <td><span class="tc-status" :class="estado(liq.status).clase">{{ estado(liq.status).texto }}</span></td>
                  <td class="text-end">
                    <button @click="viewLiq(liq)" class="tc-btn tc-btn-info me-1">Ver</button>
                    <button v-if="puedeComprobante" @click="abrirComprobante(liq, String(liq.period_start).slice(0, 10))" class="tc-btn tc-btn-info me-1">
                      <i class="fa fa-print me-1"></i>Comprobante
                    </button>
                    <button v-if="liq.status === 'draft' && (!colaboradorId || puedeGestionar) && liq.puede_cerrar === true" @click="openCerrar(liq)" class="tc-btn tc-btn-bad-solid">Cerrar</button>
                  </td>
                </template>
              </tr>
              <tr v-if="!liquidaciones.length">
                <td :colspan="soloTotales ? 3 : 8" class="text-center text-muted py-4">
                  <template v-if="(!colaboradorId || puedeGestionar) && !soloTotales">No hay liquidaciones. Usa "Calcular" para generar la primera.</template>
                  <template v-else-if="soloTotales">No hay colaboradores activos.</template>
                  <template v-else>Todavía no se ha calculado ninguna liquidación.</template>
                </td>
              </tr>
            </tbody>
          </table>
          <div v-if="pagination.last_page > 1" class="d-flex justify-content-end">
            <nav><ul class="pagination pagination-sm mb-0">
              <li class="page-item" :class="{disabled: pagination.current_page<=1}">
                <button class="page-link" @click="goPage(pagination.current_page-1)">‹</button>
              </li>
              <li v-for="p in pagination.last_page" :key="p" class="page-item" :class="{active: p===pagination.current_page}">
                <button class="page-link" @click="goPage(p)">{{ p }}</button>
              </li>
              <li class="page-item" :class="{disabled: pagination.current_page>=pagination.last_page}">
                <button class="page-link" @click="goPage(pagination.current_page+1)">›</button>
              </li>
            </ul></nav>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal calcular -->
    <div v-if="calcModal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:9999">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Calcular liquidación</h5>
            <button @click="calcModal.show=false" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body">
            <div class="row g-3">
              <div class="col-12">
                <label class="form-label">Colaborador <span class="text-danger">*</span></label>
                <input v-model="calcModal.colSearch" @input="debounceCalcSearch" type="text"
                       class="form-control" placeholder="Buscar colaborador…">
                <ul v-if="calcModal.suggestions.length" class="list-group mt-1 position-absolute shadow" style="z-index:10001;max-height:160px;overflow-y:auto">
                  <li v-for="c in calcModal.suggestions" :key="c.id" @click="selectCalcCol(c)"
                      class="list-group-item list-group-item-action small cursor-pointer">
                    {{ fullName(c.user) }}
                  </li>
                </ul>
                <div v-if="calcModal.colaborador_id" class="mt-1 small text-success">
                  <i class="fa fa-check-circle me-1"></i>{{ calcModal.colaborador_name }}
                </div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Período inicio <span class="text-danger">*</span></label>
                <input v-model="calcModal.period_start" type="date" class="form-control">
              </div>
              <div class="col-md-6">
                <label class="form-label">Período fin <span class="text-danger">*</span></label>
                <input v-model="calcModal.period_end" type="date" class="form-control">
              </div>
              <div class="col-12">
                <button @click="fillLastWeek" class="btn btn-sm btn-outline-secondary">
                  <i class="fa fa-clock me-1"></i>Última semana completa
                </button>
              </div>
              <div v-if="calcModal.error" class="col-12">
                <div class="alert alert-danger py-2 small mb-0">{{ calcModal.error }}</div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button @click="calcModal.show=false" class="btn btn-secondary" :disabled="calcModal.saving">Cancelar</button>
            <button @click="calcular" class="btn btn-primary" :disabled="calcModal.saving">
              <span v-if="calcModal.saving"><span class="spinner-border spinner-border-sm me-1"></span>Calculando…</span>
              <span v-else><i class="fa fa-calculator me-1"></i>Calcular</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal detalle -->
    <div v-if="detail.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.55);z-index:9999">
      <div class="modal-dialog modal-xl">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">{{ fullName(detail.liq?.colaborador?.user) }} — {{ formatDate(detail.liq?.period_start) }} al {{ formatDate(detail.liq?.period_end) }}</h5>
            <button @click="detail.show=false" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body" v-if="detail.liq">
            <div class="row g-3 mb-3">
              <div class="col-md-3">
                <div class="card bg-light border-0 text-center p-3">
                  <div class="fs-4 fw-bold">{{ detail.liq.total_units }}</div>
                  <div class="text-muted small">Unidades validadas</div>
                </div>
              </div>
              <div class="col-md-3">
                <div class="card bg-light border-0 text-center p-3">
                  <div class="fs-5 fw-bold">{{ money(detail.liq.base_paid) }}</div>
                  <div class="text-muted small">Sueldo base</div>
                </div>
              </div>
              <div class="col-md-3">
                <div class="card bg-success-subtle border-0 text-center p-3">
                  <div class="fs-5 fw-bold text-success">{{ money(detail.liq.overproduction_paid) }}</div>
                  <div class="text-muted small">Sobreproducción</div>
                </div>
              </div>
              <div class="col-md-3">
                <div class="card bg-primary-subtle border-0 text-center p-3">
                  <div class="fs-4 fw-bold text-primary">{{ money(detail.liq.gross_pay) }}</div>
                  <div class="text-muted small">GROSS</div>
                </div>
              </div>
            </div>

            <div class="row g-3">
              <!-- Órdenes del período -->
              <div class="col-md-7">
                <h6 class="mb-2">Órdenes validadas del período ({{ detail.liq.orders?.length ?? 0 }} órdenes)</h6>
                <div v-if="!detail.liq.orders?.length" class="text-muted small fst-italic">Sin órdenes validadas.</div>
                <div v-else class="table-responsive" style="max-height:280px;overflow-y:auto">
                  <table class="table table-sm">
                    <thead class="table-light sticky-top">
                      <tr><th>Tipo</th><th class="text-center">Pts</th><th>Validada</th></tr>
                    </thead>
                    <tbody>
                      <tr v-for="o in detail.liq.orders" :key="o.id">
                        <td>{{ o.type?.name }}</td>
                        <td class="text-center fw-bold">{{ o.points }}</td>
                        <td class="small">{{ formatDatetime(o.validated_at) }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
              <!-- Ledger -->
              <div class="col-md-5">
                <h6 class="mb-2">Ledger del período</h6>
                <div v-if="!detail.liq.ledger?.length" class="text-muted small fst-italic">Sin asientos.</div>
                <ul v-else class="list-group list-group-flush" style="max-height:280px;overflow-y:auto">
                  <li v-for="e in detail.liq.ledger" :key="e.id" class="list-group-item px-0 py-1 d-flex justify-content-between small">
                    <span>
                      <span class="badge me-1" :class="e.type==='credit'?'bg-success':'bg-danger'">{{ e.type === 'credit' ? '+' : '−' }}</span>
                      {{ conceptLabel(e.concept) }}
                      <span v-if="e.notes" class="text-muted ms-1">{{ e.notes }}</span>
                    </span>
                    <span class="fw-semibold" :class="e.type==='credit'?'text-success':'text-danger'">
                      {{ money(e.amount) }}
                    </span>
                  </li>
                </ul>
              </div>
            </div>

            <div v-if="detail.liq.other_credits > 0 || detail.liq.other_debits > 0" class="mt-2 small text-muted">
              Otros créditos: {{ money(detail.liq.other_credits) }} · Otros débitos: {{ money(detail.liq.other_debits) }}
            </div>

            <!-- UNI-T J4 F2b: estado e historial (solo llega con el interruptor encendido) -->
            <div v-if="detail.liq.eventos" class="mt-3">
              <h6 class="mb-2">Estado: <span class="tc-status" :class="estado(detail.liq.status).clase">{{ estado(detail.liq.status).texto }}</span></h6>
              <div v-if="detail.liq.status === 'paid'" class="small text-muted mb-1">
                Pagada el {{ formatDatetime(detail.liq.paid_at) }}<span v-if="detail.liq.payment_reference"> · Ref. {{ detail.liq.payment_reference }}</span>
              </div>
              <div v-if="!detail.liq.eventos.length" class="text-muted small fst-italic">Sin eventos registrados.</div>
              <ul v-else class="list-group list-group-flush">
                <li v-for="ev in detail.liq.eventos" :key="ev.id" class="list-group-item px-0 py-1 small">
                  {{ formatDatetime(ev.created_at) }} · {{ ev.tipo === 'pago' ? 'Pago confirmado' : ev.tipo === 'cierre' ? 'Cierre' : ev.tipo }}
                  <span v-if="ev.referencia" class="text-muted">· Ref. {{ ev.referencia }}</span>
                </li>
              </ul>
              <div v-if="detail.liq.puede_pagar" class="input-group input-group-sm mt-2">
                <input v-model="pagarModal.referencia" type="text" maxlength="191" class="form-control" placeholder="Referencia del pago (opcional)">
                <button @click="confirmPagar" class="btn btn-success" :disabled="pagarModal.saving">
                  <i class="fa fa-check me-1"></i>Confirmar pago
                </button>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button @click="detail.show=false" class="btn btn-secondary">Cerrar</button>
            <button v-if="detail.liq?.status === 'draft' && (!colaboradorId || puedeGestionar) && detail.liq.puede_cerrar !== false" @click="openCerrar(detail.liq)" class="tc-btn tc-btn-bad-solid">
              <i class="fa fa-lock me-1"></i>Cerrar liquidación
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Comprobante de pago: vista previa e imprimir (ticket de 80 mm, como el de caja) -->
    <div v-if="comprobante.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.55);z-index:9999">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title"><i class="fa fa-receipt me-2"></i>Comprobante de pago — {{ comprobante.nombre }}</h5>
            <button @click="comprobante.show=false" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body">
            <iframe ref="marcoComprobante" :src="comprobante.url" class="tc-comprobante-marco" :title="`Comprobante de pago de ${comprobante.nombre}`"></iframe>
          </div>
          <div class="modal-footer">
            <a :href="comprobante.url" :download="comprobante.archivo" class="btn btn-outline-secondary">
              <i class="fa fa-download me-1"></i>Descargar
            </a>
            <button @click="comprobante.show=false" class="btn btn-secondary">Cerrar</button>
            <button @click="imprimirComprobante" class="btn btn-primary"><i class="fa fa-print me-1"></i>Imprimir</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal confirmar cierre -->
    <div v-if="cerrarModal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.55);z-index:10001">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header tc-modal-header-danger">
            <h5 class="modal-title"><i class="fa fa-lock me-2"></i>Cerrar liquidación</h5>
            <button @click="cerrarModal.show=false" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body">
            <p>Esta acción es <strong>irreversible</strong>. ¿Cerrar la liquidación de <strong>{{ fullName(cerrarModal.liq?.colaborador?.user) }}</strong> por <strong>{{ money(cerrarModal.liq?.gross_pay) }}</strong>?</p>
          </div>
          <div class="modal-footer">
            <button @click="cerrarModal.show=false" class="btn btn-secondary" :disabled="cerrarModal.saving">Cancelar</button>
            <button @click="confirmCerrar" class="tc-btn tc-btn-bad-solid" :disabled="cerrarModal.saving">
              <span v-if="cerrarModal.saving"><span class="spinner-border spinner-border-sm me-1"></span></span>
              Sí, cerrar
            </button>
          </div>
        </div>
      </div>
    </div>

  </div>
</template>

<script>
import { darkMode } from "../../../hook/appConfig.js";

export default {
  name: 'TalentoLiquidaciones',
  props: {
    colaboradorId: { type: [Number, String], default: null },
    // Mismo criterio que TalentoCompensacion.vue: en la pantalla admin
    // standalone (sin colaboradorId) siempre se gestiona; embebido en la
    // ficha propia de alguien, solo si puedeGestionar (staff con
    // talento.liquidation.manage o su supervisor directo) — un técnico
    // viendo su propia liquidación NUNCA se auto-calcula/auto-cierra su pago.
    puedeGestionar: { type: Boolean, default: false },
  },
  setup() {
    return { darkMode };
  },
  data() {
    return {
      liquidaciones: [],
      // Quien solo ve cuánto cobra cada quien (Mostrador): sin desglose, sin Calcular ni Ver.
      // null hasta la primera carga, para que el botón Calcular no aparezca y desaparezca.
      soloTotales: null,
      // N2.3: el servidor dice si quien mira puede calcular (true por omisión = como antes).
      puedeCalcular: true,
      loading: true,
      pagination: { current_page: 1, last_page: 1 },
      filters: { search: '', status: '', from: '', to: '', semana: '' },
      semanas: [],
      searchTimeout: null,
      calcModal: {
        show: false, colSearch: '', suggestions: [], colaborador_id: null, colaborador_name: '',
        period_start: '', period_end: '', saving: false, error: '',
      },
      calcSearchTimeout: null,
      detail: { show: false, liq: null },
      cerrarModal: { show: false, liq: null, saving: false },
      pagarModal: { referencia: '', saving: false },
      puedeComprobante: false,
      comprobante: { show: false, url: '', nombre: '', archivo: '' },
    };
  },
  mounted() { this.load(); },
  methods: {
    debounceLoad() {
      clearTimeout(this.searchTimeout);
      this.searchTimeout = setTimeout(() => this.load(), 350);
    },
    async load(page = 1) {
      this.loading = true;
      try {
        const params = { ...this.filters, page };
        if (this.colaboradorId) params.colaborador_id = this.colaboradorId;
        const { data } = await axios.get('/talento/api/liquidaciones', { params });
        this.liquidaciones = data?.data ?? [];
        this.soloTotales = data?.solo_totales === true;
        this.puedeCalcular = data?.puede_calcular !== false;
        this.puedeComprobante = data?.puede_comprobante === true;
        if (this.soloTotales) {
          this.semanas = data?.semanas ?? [];
          this.filters.semana = data?.semana?.period_start ?? '';
        }
        this.pagination = { current_page: data?.current_page ?? 1, last_page: data?.last_page ?? 1 };
      } finally { this.loading = false; }
    },
    goPage(p) { if (p >= 1 && p <= this.pagination.last_page) this.load(p); },
    openCalc() {
      this.calcModal = { show: true, colSearch: '', suggestions: [], colaborador_id: null, colaborador_name: '',
                         period_start: '', period_end: '', saving: false, error: '' };
    },
    // Misma semana que PayWeek::lastCompleted() (sábado 18:00 → sábado 18:00): el cierre es
    // el sábado de corte más reciente que ya pasó. Antes contaba Sáb–Vie desde "hoy" y, entre
    // semana, llenaba la semana en curso. Fechas en hora local (toISOString las corría a UTC).
    fillLastWeek() {
      const CORTE_HORA = 18; // config/talento.php → pay_week.cutoff_hour
      const now = new Date();
      const cierre = new Date(now);
      cierre.setDate(now.getDate() - ((now.getDay() + 1) % 7)); // sábado de esta semana (hoy si es sábado)
      cierre.setHours(CORTE_HORA, 0, 0, 0);
      if (cierre > now) cierre.setDate(cierre.getDate() - 7);   // sábado antes del corte: aún no cierra
      const apertura = new Date(cierre); apertura.setDate(cierre.getDate() - 7);
      const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
      this.calcModal.period_start = ymd(apertura);
      this.calcModal.period_end   = ymd(cierre);
    },
    debounceCalcSearch() {
      clearTimeout(this.calcSearchTimeout);
      this.calcSearchTimeout = setTimeout(() => this.searchCalcCols(), 300);
    },
    async searchCalcCols() {
      if (!this.calcModal.colSearch.trim()) { this.calcModal.suggestions = []; return; }
      const { data } = await axios.get('/talento/api/colaboradores', { params: { search: this.calcModal.colSearch, per_page: 10 } });
      this.calcModal.suggestions = data?.data ?? [];
    },
    // Mismo hallazgo que Órdenes/Compensación: colaboradores que comparten
    // nombre de pila se ven como duplicados si solo se muestra el primer
    // nombre. Null-safe.
    fullName(user) {
      return [user?.name, user?.father_last_name, user?.mother_last_name]
        .filter(Boolean).join(' ');
    },
    selectCalcCol(c) {
      this.calcModal.colaborador_id   = c.id;
      this.calcModal.colaborador_name = this.fullName(c.user);
      this.calcModal.colSearch        = this.fullName(c.user);
      this.calcModal.suggestions      = [];
    },
    async calcular() {
      this.calcModal.error = '';
      if (!this.calcModal.colaborador_id) { this.calcModal.error = 'Selecciona un colaborador.'; return; }
      if (!this.calcModal.period_start || !this.calcModal.period_end) { this.calcModal.error = 'Define el período.'; return; }
      this.calcModal.saving = true;
      try {
        const { data } = await axios.post('/talento/api/liquidaciones/calcular', {
          colaborador_id: this.calcModal.colaborador_id,
          period_start:   this.calcModal.period_start,
          period_end:     this.calcModal.period_end,
        });
        this.calcModal.show = false;
        this.load();
        // Open detail immediately
        this.viewLiqById(data.id);
      } catch (e) {
        this.calcModal.error = e.response?.data?.error ?? 'Error al calcular.';
      } finally { this.calcModal.saving = false; }
    },
    async viewLiq(liq) { this.viewLiqById(liq.id); },
    async viewLiqById(id) {
      const { data } = await axios.get(`/talento/api/liquidaciones/${id}`);
      this.detail = { show: true, liq: data };
    },
    // semana = sábado en que empieza la semana de pago (YYYY-MM-DD).
    abrirComprobante(liq, semana) {
      const nombre = this.fullName(liq.colaborador?.user);
      const params = new URLSearchParams({ colaborador_id: liq.colaborador_id, semana });
      this.comprobante = {
        show: true,
        url: `/talento/liquidaciones/comprobante?${params}`,
        nombre,
        archivo: `Comprobante de pago ${nombre} ${semana}.pdf`,
      };
    },
    // Igual que el ticket de caja: imprime el PDF que se ve en el recuadro.
    imprimirComprobante() {
      try {
        this.$refs.marcoComprobante.contentWindow.focus();
        this.$refs.marcoComprobante.contentWindow.print();
      } catch {
        window.open(this.comprobante.url, '_blank', 'noopener');
      }
    },
    openCerrar(liq) { this.cerrarModal = { show: true, liq, saving: false }; },
    async confirmCerrar() {
      this.cerrarModal.saving = true;
      try {
        await axios.post(`/talento/api/liquidaciones/${this.cerrarModal.liq.id}/cerrar`);
        this.cerrarModal.show = false;
        this.detail.show = false;
        this.load();
      } catch (e) {
        alert(e.response?.data?.error ?? 'Error al cerrar.');
      } finally { this.cerrarModal.saving = false; }
    },
    async confirmPagar() {
      this.pagarModal.saving = true;
      try {
        const id = this.detail.liq.id;
        await axios.post(`/talento/api/liquidaciones/${id}/pagar`, { referencia: this.pagarModal.referencia || null });
        this.pagarModal.referencia = '';
        await this.viewLiqById(id);
        this.load();
      } catch (e) {
        alert(e.response?.data?.error ?? 'Error al confirmar el pago.');
      } finally { this.pagarModal.saving = false; }
    },
    conceptLabel(c) {
      return { salary_base: 'Sueldo base', overproduction: 'Sobreproducción', bonus: 'Bono',
               penalty: 'Penalización', advance: 'Adelanto', fund: 'Fondo', adjustment: 'Ajuste',
               embajador: 'Embajador' }[c] ?? c;
    },
    // Signo antes del peso: "-$200.00", no "$-200.00" (un total queda negativo cuando los
    // descuentos superan el sueldo de la semana).
    money(n) {
      const v = Number(n ?? 0);
      return (v < 0 ? '-$' : '$') + Math.abs(v).toFixed(2);
    },
    // closed/draft vienen de la tabla; por_cerrar/en_curso, del monto calculado para el Mostrador.
    estado(status) {
      return {
        closed:     { texto: 'Cerrada',    clase: 'is-ok' },
        paid:       { texto: 'Pagada',     clase: 'is-ok' },
        draft:      { texto: 'Borrador',   clase: 'is-warn' },
        por_cerrar: { texto: 'Por cerrar', clase: 'is-warn' },
        en_curso:   { texto: 'En curso',   clase: 'is-info' },
      }[status] ?? { texto: status, clase: 'is-warn' };
    },
    formatDate(d) {
      if (!d) return '—';
      return new Date(d).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
    },
    formatDatetime(d) {
      if (!d) return '—';
      return new Date(d).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });
    },
  },
};
</script>

<style scoped>
/* El modal de confirmar cierre usaba bg-warning-subtle (Bootstrap) para el
   header — en oscuro queda transparente (sin tratamiento verificado, mismo
   hallazgo que .bg-light en otras pantallas), perdiendo el aviso visual de
   "acción de peso". Recoloreado con --tc-bad (ya es danger, coherente con
   el botón "Cerrar" de la fila) en vez de --tc-warn, con transparencia para
   que funcione igual de bien en claro y en oscuro. */
.talento-liquidaciones .tc-comprobante-marco {
  width: 100%;
  height: 560px;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  background: #f8fafc;
}
.talento-liquidaciones.tc-dark .tc-comprobante-marco { border-color: #2c2c34; }
.talento-liquidaciones .tc-modal-header-danger {
  background: rgba(220, 38, 38, 0.12);
  border-bottom-color: rgba(220, 38, 38, 0.25);
}
</style>
