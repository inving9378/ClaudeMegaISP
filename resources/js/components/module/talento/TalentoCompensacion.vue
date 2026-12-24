<template>
  <div class="talento-compensacion tc-wrap" :class="{ 'tc-dark': darkMode }">

    <!-- 17-nov-2026 (decisión de Irving): la regla de pago se crea una vez por puesto en Reglas de
         desempeño. Aquí solo se ve qué regla le toca a cada persona y se le pone una regla propia
         cuando es excepción. Fuera de una ficha se busca a la persona. -->
    <div v-if="!colaboradorId" class="tc-card tc-card-overflow-visible mb-3">
      <div class="p-3">
        <div class="small text-muted mb-3">
          <i class="fa fa-info-circle me-1"></i>
          Las reglas de pago se crean por puesto en
          <a href="/talento/reglas-desempeno">Reglas de desempeño</a> y las recibe todo el puesto.
          Aquí ves qué regla le toca a una persona y le pones una regla propia si es una excepción.
        </div>
        <div class="col-md-5 position-relative">
          <label class="form-label form-label-sm">Colaborador</label>
          <input v-model="busqueda.texto" @input="debounceBuscar" type="text"
                 class="form-control form-control-sm" placeholder="Buscar…">
          <ul v-if="busqueda.sugerencias.length" class="list-group mt-1 position-absolute shadow" style="z-index:9999;max-height:160px;overflow-y:auto">
            <li v-for="c in busqueda.sugerencias" :key="c.id" @click="elegir(c)"
                class="list-group-item list-group-item-action small cursor-pointer">
              {{ fullName(c.user) }}
            </li>
          </ul>
        </div>
      </div>
    </div>

    <!-- REGLA QUE LE TOCA -->
    <div v-if="persona.id" class="tc-card mb-3">
      <div class="p-3">
        <h2 class="tc-h2">Regla de pago<span v-if="!colaboradorId"> — {{ persona.nombre }}</span></h2>
        <div v-if="vigente.cargando" class="text-center py-2"><div class="spinner-border spinner-border-sm text-primary"></div></div>
        <template v-else>
          <div v-if="!vigente.regla" class="alert alert-warning py-2 small mb-2">
            <strong>Sin regla de pago.</strong>
            <span v-if="vigente.puesto"> Su puesto ({{ vigente.puesto }}) todavía no tiene una regla con sueldo.</span>
            <span v-else> No tiene puesto: ponle su rol en Administración → Usuarios.</span>
            La regla se crea una sola vez para todo el puesto en
            <a href="/talento/reglas-desempeno">Reglas de desempeño</a>.
          </div>
          <template v-else>
            <div class="mb-2">
              <span v-if="vigente.regla.origen === 'puesto'" class="tc-status is-ok me-1">La de su puesto</span>
              <span v-else class="tc-status is-warn me-1">Regla propia</span>
              <strong>{{ vigente.regla.nombre }}</strong>
              <span class="text-muted small">
                <template v-if="vigente.regla.origen === 'puesto'"> · {{ vigente.puesto }}</template>
                <template v-if="vigente.regla.desde"> · desde el {{ formatDate(vigente.regla.desde) }}</template>
              </span>
            </div>
            <div class="row g-2 small">
              <div class="col-sm-6 col-lg-3"><span class="text-muted">Sueldo base de la semana</span><div class="fw-semibold">${{ fmt(vigente.regla.data.base_salary) }}</div></div>
              <div class="col-sm-6 col-lg-3"><span class="text-muted">Cuota</span><div class="fw-semibold">{{ cuotaSemana(vigente.regla.data) }} puntos por semana</div></div>
              <div class="col-sm-6 col-lg-3"><span class="text-muted">Cada punto arriba de la cuota</span>
                <div class="fw-semibold">{{ cuotaSemana(vigente.regla.data) > 0 ? '$' + fmt(vigente.regla.data.base_salary / cuotaSemana(vigente.regla.data)) : '—' }}</div>
              </div>
              <template v-if="vigente.detallePuesto">
                <div class="col-sm-6 col-lg-3"><span class="text-muted">Bono</span>
                  <div class="fw-semibold">
                    <template v-if="vigente.detallePuesto.bonus_amount && vigente.detallePuesto.bonus_sales_threshold != null">${{ fmt(vigente.detallePuesto.bonus_amount) }} al llegar a {{ vigente.detallePuesto.bonus_sales_threshold }} puntos</template>
                    <template v-else>—</template>
                  </div>
                </div>
                <div class="col-sm-6 col-lg-3"><span class="text-muted">Si no llega a la cuota</span>
                  <div class="fw-semibold">{{ vigente.detallePuesto.penalizacion ?? 'Sin penalización' }}</div>
                </div>
              </template>
            </div>
          </template>

          <div v-if="vigente.puedeGestionar" class="mt-3 d-flex flex-wrap gap-2">
            <button v-if="!propia.abierta" @click="abrirPropia" class="tc-btn tc-btn-info">
              <i class="fa fa-user-edit me-1"></i>{{ vigente.regla?.origen === 'propia' ? 'Cambiar su regla propia' : 'Ponerle una regla propia' }}
            </button>
            <button v-if="vigente.regla?.origen === 'propia' && !propia.abierta" @click="volverAPuesto" class="tc-btn tc-btn-seg" :disabled="propia.guardando">
              <i class="fa fa-undo me-1"></i>Quitar su regla propia y usar la de su puesto
            </button>
          </div>

          <div v-if="propia.abierta" class="border rounded p-3 mt-3">
            <div class="small text-muted mb-2">
              Solo para {{ persona.nombre || 'esta persona' }}, en lugar de la regla de su puesto.
              El bono y la penalización siguen siendo los de su puesto.
            </div>
            <div class="row g-2">
              <div class="col-sm-4">
                <label class="form-label form-label-sm">Sueldo base de la semana</label>
                <div class="input-group input-group-sm">
                  <span class="input-group-text">$</span>
                  <input v-model="propia.base_salary" type="number" min="0" step="0.01" class="form-control">
                </div>
              </div>
              <div class="col-sm-4">
                <label class="form-label form-label-sm">Cuota de puntos por semana</label>
                <input v-model="propia.weekly_quota_units" type="number" min="0" class="form-control form-control-sm">
              </div>
              <div class="col-sm-4">
                <label class="form-label form-label-sm">Desde</label>
                <input v-model="propia.assigned_at" type="date" class="form-control form-control-sm">
              </div>
            </div>
            <div class="mt-2 d-flex gap-2">
              <button @click="guardarPropia" class="tc-btn tc-btn-ok" :disabled="propia.guardando">
                <span v-if="propia.guardando" class="spinner-border spinner-border-sm me-1"></span>Guardar
              </button>
              <button @click="propia.abierta = false" class="tc-btn tc-btn-seg" :disabled="propia.guardando">Cancelar</button>
            </div>
          </div>
          <div v-if="propia.error" class="mt-2 small text-danger">{{ propia.error }}</div>
          <div v-if="propia.ok" class="mt-2 small text-success">{{ propia.ok }}</div>
        </template>
      </div>
    </div>

    <!-- HISTORIAL -->
    <div v-if="persona.id" class="tc-card mb-3">
      <div class="p-3">
        <h2 class="tc-h2">Historial de reglas propias</h2>
        <div v-if="historial.cargando" class="text-center py-2"><div class="spinner-border spinner-border-sm text-primary"></div></div>
        <div v-else class="table-responsive">
          <table class="table table-sm">
            <thead class="table-light">
              <tr>
                <th>Desde</th>
                <th>Regla</th>
                <th class="text-end">Sueldo base</th>
                <th class="text-center">Cuota</th>
                <th class="text-end">$/punto</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="h in historial.filas" :key="h.id">
                <td class="small">{{ formatDate(h.assigned_at) }}</td>
                <template v-if="h.data">
                  <td>{{ h.data.name }}</td>
                  <td class="text-end">${{ fmt(h.data.base_salary) }}</td>
                  <td class="text-center">{{ cuotaSemana(h.data) }}</td>
                  <td class="text-end">${{ fmt(cuotaSemana(h.data) > 0 ? h.data.base_salary / cuotaSemana(h.data) : 0) }}</td>
                </template>
                <td v-else colspan="4" class="text-muted">Vuelve a la regla de su puesto</td>
              </tr>
              <tr v-if="!historial.filas.length">
                <td colspan="5" class="text-muted small text-center py-2">Nunca ha tenido regla propia: siempre usa la de su puesto.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- METAS VIGENTES: objetivo, resultado y evidencia (UNI-T M3) -->
    <div v-if="persona.id && metas.enabled" class="tc-card mb-3">
      <div class="p-3">
        <h2 class="tc-h2">Metas — {{ persona.nombre }}</h2>
        <div v-if="!metas.lista.length" class="text-muted small">Sin metas vigentes.</div>
        <div v-for="m in metas.lista" :key="m.id" class="border rounded p-2 mb-2">
          <div><strong>{{ m.concepto }}</strong> (v{{ m.version }}) — objetivo: {{ m.valor }} {{ m.unidad }} / {{ m.periodo }}</div>
          <div v-if="m.resultado" class="small">
            Resultado semana {{ m.resultado.semana_inicio }} a {{ m.resultado.semana_fin }}:
            {{ m.resultado.ventas }} ({{ m.resultado.resultado }}), prospectos {{ m.resultado.prospectos }}
          </div>
          <div v-else class="small text-muted">Sin evaluación semanal todavía.</div>
          <ul v-if="m.evidencia && m.evidencia.length" class="small mb-0">
            <li v-for="e in m.evidencia" :key="e.tipo + e.id">
              <a :href="e.url" target="_blank">{{ e.tipo }} #{{ e.id }}</a> — {{ e.puntos }} pts, validada {{ e.validada }}
            </li>
          </ul>
        </div>
      </div>
    </div>

  </div>
</template>

<script>
import { fechaLocal } from "../../../helpers/fechaLocal.js";
import { darkMode } from "../../../hook/appConfig.js";

const hoy = () => fechaLocal();

export default {
  name: 'TalentoCompensacion',
  props: {
    colaboradorId: { type: [Number, String], default: null },
    colaboradorNombre: { type: String, default: '' },
    // Ya no decide nada aquí: el servidor dice si quien mira puede cambiar la regla
    // (puede_gestionar en GET …/regla). Se conserva porque la ficha lo sigue pasando.
    puedeGestionar: { type: Boolean, default: false },
  },
  setup() {
    return { darkMode };
  },
  data() {
    return {
      persona: { id: null, nombre: '' },
      busqueda: { texto: '', sugerencias: [] },
      buscarTimeout: null,
      vigente: { cargando: false, regla: null, puesto: null, detallePuesto: null, puedeGestionar: false },
      propia: { abierta: false, base_salary: '', weekly_quota_units: '', assigned_at: hoy(), guardando: false, error: '', ok: '' },
      historial: { cargando: false, filas: [] },
      metas: { enabled: false, lista: [] },
    };
  },
  mounted() {
    if (this.colaboradorId) {
      this.persona = { id: this.colaboradorId, nombre: this.colaboradorNombre };
      this.cargar();
    }
  },
  methods: {
    cargar() {
      this.cargarVigente();
      this.cargarHistorial();
    },
    async cargarVigente() {
      this.vigente.cargando = true;
      try {
        const { data } = await axios.get(`/talento/api/colaboradores/${this.persona.id}/regla`);
        this.vigente.regla = data?.regla ?? null;
        this.vigente.puesto = data?.puesto ?? null;
        this.vigente.detallePuesto = data?.detalle_puesto ?? null;
        this.vigente.puedeGestionar = !!data?.puede_gestionar;
      } catch {
        this.vigente.regla = null;
      } finally { this.vigente.cargando = false; }
    },
    async cargarHistorial() {
      this.historial.cargando = true;
      try {
        const { data } = await axios.get(`/talento/api/colaboradores/${this.persona.id}/regla/historial`);
        this.historial.filas = data ?? [];
        const r = await axios.get(`/talento/api/colaboradores/${this.persona.id}/metas`);
        this.metas.enabled = !!r.data?.enabled;
        this.metas.lista = r.data?.metas ?? [];
      } catch {
        this.historial.filas = [];
      } finally { this.historial.cargando = false; }
    },
    abrirPropia() {
      const d = this.vigente.regla?.data;
      this.propia = {
        ...this.propia, abierta: true, error: '', ok: '', assigned_at: hoy(),
        base_salary: d ? Number(d.base_salary) : '',
        weekly_quota_units: d ? this.cuotaSemana(d) : '',
      };
    },
    async guardarPropia() {
      this.propia.error = '';
      this.propia.ok = '';
      if (this.propia.base_salary === '' || this.propia.weekly_quota_units === '') {
        this.propia.error = 'Escribe el sueldo y la cuota (0 si no tiene cuota).';
        return;
      }
      this.propia.guardando = true;
      try {
        await axios.post(`/talento/api/colaboradores/${this.persona.id}/regla-propia`, {
          base_salary: parseFloat(this.propia.base_salary),
          weekly_quota_units: parseInt(this.propia.weekly_quota_units),
          assigned_at: this.propia.assigned_at,
        });
        this.propia.abierta = false;
        this.propia.ok = 'Listo: ya tiene su regla propia.';
        this.cargar();
      } catch (e) {
        this.propia.error = e.response?.data?.message ?? 'No se pudo guardar.';
      } finally { this.propia.guardando = false; }
    },
    async volverAPuesto() {
      if (!confirm(`¿Quitarle la regla propia a ${this.persona.nombre || 'esta persona'}? Desde hoy cobra con la regla de su puesto.`)) return;
      this.propia.error = '';
      this.propia.ok = '';
      this.propia.guardando = true;
      try {
        await axios.post(`/talento/api/colaboradores/${this.persona.id}/regla-puesto`);
        this.propia.ok = 'Listo: desde hoy usa la regla de su puesto.';
        this.cargar();
      } catch (e) {
        this.propia.error = e.response?.data?.message ?? 'No se pudo cambiar.';
      } finally { this.propia.guardando = false; }
    },
    debounceBuscar() {
      clearTimeout(this.buscarTimeout);
      this.buscarTimeout = setTimeout(() => this.buscar(), 300);
    },
    async buscar() {
      if (!this.busqueda.texto.trim()) { this.busqueda.sugerencias = []; return; }
      const { data } = await axios.get('/talento/api/colaboradores', { params: { search: this.busqueda.texto, per_page: 10 } });
      this.busqueda.sugerencias = data?.data ?? [];
    },
    // Varios colaboradores comparten nombre de pila (mismo hallazgo que en Órdenes
    // de Trabajo) — nombre completo para diferenciarlos, null-safe.
    fullName(user) {
      return [user?.name, user?.father_last_name, user?.mother_last_name]
        .filter(Boolean).join(' ');
    },
    elegir(c) {
      this.persona = { id: c.id, nombre: this.fullName(c.user) };
      this.busqueda = { texto: this.fullName(c.user), sugerencias: [] };
      this.propia = { ...this.propia, abierta: false, error: '', ok: '' };
      this.cargar();
    },
    // Igual que TalentoCompensationRule::cuotaSemanal(): una cuota diaria cuenta 6 días (lunes a sábado).
    cuotaSemana(r) { const q = parseInt(r?.weekly_quota_units) || 0; return r?.period === 'daily' ? q * 6 : q; },
    fmt(n) { return Number(n ?? 0).toFixed(2); },
    formatDate(d) {
      if (!d) return '—';
      const [y, m, dia] = String(d).substring(0, 10).split('-').map(Number);
      return new Date(y, m - 1, dia).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
    },
  },
};
</script>

<style scoped>
/* .tc-card trae overflow:hidden (_torre-theme.scss) para recortar limpio a su
   border-radius — pero eso también corta el dropdown de sugerencias de
   "Buscar colaborador" (position:absolute), que necesita salirse del card.
   Se levanta SOLO en esta card (no se toca el .tc-card global: otras cards
   sí dependen de ese recorte para esquinas limpias). */
.talento-compensacion .tc-card-overflow-visible {
  overflow: visible;
}
</style>
