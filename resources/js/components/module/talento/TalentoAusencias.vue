<template>
  <!-- 18-nov-2026 (F2 de la regla por puesto): un día sin marcar no siempre es falta. En la ficha se
       registran vacaciones, permisos e incapacidades de la persona y se ve cómo le fue cada semana; en la
       pantalla general, los días no laborables de la empresa (valen para todos). -->
  <div class="talento-ausencias">
    <div class="tc-card mt-3">
      <div class="p-3">
        <h2 class="tc-h2">{{ colaboradorId ? 'Ausencias justificadas' : 'Días no laborables de la empresa' }}</h2>
        <p class="small text-muted mb-2">
          <template v-if="colaboradorId">
            Un día justificado no le quita los bonos de asistencia ni de puntualidad. Sin goce de sueldo, el día se
            descuenta del sueldo como una falta.
          </template>
          <template v-else>
            Feriados o días que la empresa no trabaja: valen para todos y nadie pierde bonos ni sueldo.
          </template>
        </p>

        <div v-hasPermission="'talento.attendance.manage'" class="row g-2 align-items-end mb-3">
          <div v-if="colaboradorId" class="col-sm-3">
            <label class="form-label form-label-sm mb-1">Tipo</label>
            <select v-model="nueva.tipo" class="form-select form-select-sm tc-select">
              <option value="vacaciones">Vacaciones</option>
              <option value="permiso">Permiso</option>
              <option value="incapacidad">Incapacidad</option>
            </select>
          </div>
          <div class="col-sm-2">
            <label class="form-label form-label-sm mb-1">Desde</label>
            <input v-model="nueva.desde" type="date" class="form-control form-control-sm">
          </div>
          <div class="col-sm-2">
            <label class="form-label form-label-sm mb-1">Hasta</label>
            <input v-model="nueva.hasta" type="date" class="form-control form-control-sm">
          </div>
          <div v-if="colaboradorId" class="col-sm-2">
            <div class="form-check mb-1">
              <input v-model="nueva.con_goce" type="checkbox" class="form-check-input" id="aus-goce">
              <label for="aus-goce" class="form-check-label small">Con goce de sueldo</label>
            </div>
          </div>
          <div :class="colaboradorId ? 'col-sm-3' : 'col-sm-6'">
            <label class="form-label form-label-sm mb-1">Notas</label>
            <div class="d-flex gap-2">
              <input v-model="nueva.notas" type="text" class="form-control form-control-sm" maxlength="500">
              <button @click="guardar" class="tc-btn tc-btn-ok" :disabled="guardando">
                <span v-if="guardando" class="spinner-border spinner-border-sm"></span><span v-else>Agregar</span>
              </button>
            </div>
          </div>
          <div v-if="error" class="col-12 small text-danger">{{ error }}</div>
        </div>

        <div v-if="cargando" class="text-center py-2"><div class="spinner-border spinner-border-sm text-primary"></div></div>
        <div v-else class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th v-if="colaboradorId">Tipo</th>
                <th>Desde</th>
                <th>Hasta</th>
                <th v-if="colaboradorId">Sueldo</th>
                <th>Notas</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="a in ausencias" :key="a.id">
                <td v-if="colaboradorId">{{ tipoLabel(a.tipo) }}</td>
                <td class="small">{{ fecha(a.desde) }}</td>
                <td class="small">{{ fecha(a.hasta) }}</td>
                <td v-if="colaboradorId">
                  <span class="tc-status" :class="a.con_goce ? 'is-ok' : 'is-warn'">{{ a.con_goce ? 'Con goce' : 'Sin goce' }}</span>
                </td>
                <td class="small text-muted">{{ a.notas || '—' }}</td>
                <td class="text-end">
                  <button v-hasPermission="'talento.attendance.manage'" @click="borrar(a)" class="tc-btn tc-btn-seg" title="Quitar">
                    <i class="fa fa-trash"></i>
                  </button>
                </td>
              </tr>
              <tr v-if="!ausencias.length">
                <td :colspan="colaboradorId ? 6 : 4" class="text-muted small text-center py-2">Nada registrado.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div v-if="colaboradorId" class="tc-card mt-3">
      <div class="p-3">
        <h2 class="tc-h2">Asistencia y puntualidad por semana</h2>
        <p class="small text-muted mb-2">Se calcula con la liquidación de cada semana, según la regla de su puesto.</p>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Semana</th>
                <th class="text-center">Trabajó</th>
                <th class="text-center">Justificados</th>
                <th class="text-center">Sin justificar</th>
                <th class="text-center">Faltas</th>
                <th class="text-center">Retardos</th>
                <th class="text-end">Bonos</th>
                <th>Descuento por retardos</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="s in semanas" :key="s.id">
                <td class="small">{{ fecha(s.week_start) }} – {{ fecha(s.week_end) }}</td>
                <td class="text-center">{{ s.trabajados }} de {{ s.dias_laborales }}</td>
                <td class="text-center">{{ s.justificados }}</td>
                <td class="text-center" :class="{ 'text-danger fw-semibold': s.sin_justificar > 0 }">{{ s.sin_justificar }}</td>
                <td class="text-center" :class="{ 'text-danger fw-semibold': s.faltas > 0 }">{{ s.faltas }}</td>
                <td class="text-center">{{ s.retardos }}</td>
                <td class="text-end">${{ dinero(Number(s.bono_asistencia || 0) + Number(s.bono_puntualidad || 0)) }}</td>
                <td class="small">
                  <template v-if="s.descuento_estado === 'no_aplica'">—</template>
                  <template v-else>${{ dinero(s.descuento_retardos) }} · {{ estadoDescuento(s.descuento_estado) }}</template>
                </td>
              </tr>
              <tr v-if="!semanas.length">
                <td colspan="8" class="text-muted small text-center py-2">Todavía no hay semanas calculadas.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { fechaLocal } from "../../../helpers/fechaLocal.js";
const hoy = () => fechaLocal();
const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

export default {
  name: 'TalentoAusencias',
  props: {
    // Sin persona = días no laborables de la empresa.
    colaboradorId: { type: [Number, String], default: null },
  },
  data() {
    return {
      ausencias: [], semanas: [], cargando: false, guardando: false, error: '',
      nueva: this.vacia(),
    };
  },
  mounted() {
    this.cargar();
  },
  methods: {
    vacia() {
      return { tipo: this.colaboradorId ? 'vacaciones' : 'no_laborable', desde: hoy(), hasta: hoy(), con_goce: true, notas: '' };
    },
    async cargar() {
      this.cargando = true;
      const params = this.colaboradorId ? { colaborador_id: this.colaboradorId } : { empresa: 1 };
      try {
        const { data } = await axios.get('/talento/api/asistencia/ausencias', { params });
        this.ausencias = data ?? [];
        if (this.colaboradorId) {
          const r = await axios.get('/talento/api/asistencia/semanas', { params });
          this.semanas = r.data ?? [];
        }
      } catch {
        this.ausencias = [];
      } finally { this.cargando = false; }
    },
    async guardar() {
      this.error = '';
      this.guardando = true;
      try {
        await axios.post('/talento/api/asistencia/ausencias', {
          ...this.nueva,
          tipo: this.colaboradorId ? this.nueva.tipo : 'no_laborable',
          colaborador_id: this.colaboradorId || null,
        });
        this.nueva = this.vacia();
        this.cargar();
      } catch (e) {
        const errores = e.response?.data?.errors;
        this.error = (errores && Object.values(errores)[0]?.[0]) || e.response?.data?.message || 'No se pudo guardar.';
      } finally { this.guardando = false; }
    },
    async borrar(a) {
      if (!confirm(`¿Quitar ${this.tipoLabel(a.tipo).toLowerCase()} del ${this.fecha(a.desde)} al ${this.fecha(a.hasta)}?`)) return;
      try {
        await axios.delete(`/talento/api/asistencia/ausencias/${a.id}`);
        this.cargar();
      } catch (e) {
        alert(e.response?.data?.message ?? 'No se pudo quitar.');
      }
    },
    tipoLabel(t) {
      return { vacaciones: 'Vacaciones', permiso: 'Permiso', incapacidad: 'Incapacidad', no_laborable: 'No laborable' }[t] ?? t;
    },
    estadoDescuento(e) {
      return { pendiente: 'por confirmar', aplicado: 'aplicado', descartado: 'descartado' }[e] ?? e;
    },
    fecha(d) {
      const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(d ?? ''));
      return m ? `${Number(m[3])} ${MESES[Number(m[2]) - 1]} ${m[1]}` : '—';
    },
    dinero(n) { return Number(n ?? 0).toFixed(2); },
  },
};
</script>
