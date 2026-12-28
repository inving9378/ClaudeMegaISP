<template>
  <div class="talento-encuestas tc-wrap" :class="{ 'tc-dark': darkMode }">

    <ul class="nav nav-tabs mb-3">
      <li class="nav-item">
        <a class="nav-link" :class="{ active: tab === 'llamar' }" href="#" @click.prevent="tab = 'llamar'">
          <i class="fa fa-phone me-1"></i>Por llamar
          <span v-if="porLlamar.length" class="tc-status is-warn ms-1">{{ porLlamar.length }}</span>
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link" :class="{ active: tab === 'contestadas' }" href="#" @click.prevent="tab = 'contestadas'">
          <i class="fa fa-check-circle me-1"></i>Contestadas
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link" :class="{ active: tab === 'semana' }" href="#" @click.prevent="tab = 'semana'">
          <i class="fa fa-star me-1"></i>Promedio de la semana
        </a>
      </li>
    </ul>

    <p class="small text-muted mb-3">
      Al día siguiente de cada ticket que levanta alguien de Mostrador, el cliente recibe tres preguntas: cómo lo
      atendieron (1 a 5), si se resolvió lo que necesitaba y un comentario. Le llegan por correo si lo tiene; si no,
      o si en dos días no contestó, aparecen aquí para llamarle. Al tercer intento sin respuesta se cierra sola.
      Además, a quien habló por teléfono con Mostrador le llama sola la campaña «Calificación de atención» de
      Campañas/Blaster, y su nota sale aquí en «Contestadas».
    </p>

    <div v-if="cargando" class="text-center py-4"><i class="fa fa-spinner fa-spin"></i></div>
    <div v-else-if="error" class="alert alert-danger">{{ error }}</div>

    <!-- ── POR LLAMAR ── -->
    <div v-else-if="tab === 'llamar'">
      <div v-if="porLlamar.length === 0" class="text-center text-muted py-4">No hay encuestas por llamar.</div>
      <div v-else class="table-responsive">
        <table class="table tc-table align-middle tabla-listado">
          <thead>
            <tr>
              <th>Cliente</th>
              <th>Teléfono</th>
              <th>Ticket</th>
              <th>Lo atendió</th>
              <th>Fecha</th>
              <th>Intentos</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="e in porLlamar" :key="e.id">
              <td>
                <a v-if="e.cliente_id" :href="`/cliente/editar/${e.cliente_id}`" target="_blank">{{ e.cliente || ('Cliente #' + e.cliente_id) }}</a>
                <span v-else>—</span>
              </td>
              <td><a v-if="e.telefono" :href="`tel:${e.telefono}`">{{ e.telefono }}</a><span v-else class="text-muted">Sin teléfono</span></td>
              <td><a :href="`/tickets/ver/${e.ticket_id}`" target="_blank">#{{ e.ticket_id }}</a> <span class="text-muted">{{ e.tema }}</span></td>
              <td>{{ e.atendio || '—' }}</td>
              <td>{{ fecha(e.fecha) }}<div v-if="e.canal === 'correo'" class="small text-muted">No contestó el correo</div></td>
              <td>{{ e.intentos }} de 3</td>
              <td class="text-nowrap">
                <button class="tc-btn tc-btn-primary me-1" @click="abrir(e)"><i class="fa fa-pencil-alt me-1"></i>Capturar</button>
                <button class="tc-btn tc-btn-seg" :disabled="guardando" @click="noContesto(e)">No contestó</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── CONTESTADAS ── -->
    <div v-else-if="tab === 'contestadas'">
      <div class="d-flex gap-2 align-items-center mb-2">
        <label class="small text-muted mb-0" for="filtro-persona">Persona</label>
        <select id="filtro-persona" v-model="filtroPersona" class="form-select form-select-sm tc-select" style="max-width:260px">
          <option value="">Todas</option>
          <option v-for="p in personas" :key="p" :value="p">{{ p }}</option>
        </select>
        <span class="small text-muted">Últimos 30 días</span>
      </div>
      <div v-if="contestadasFiltradas.length === 0" class="text-center text-muted py-4">Sin encuestas en estos días.</div>
      <div v-else class="table-responsive">
        <table class="table tc-table align-middle tabla-listado">
          <thead>
            <tr>
              <th>Fecha</th>
              <th>Lo atendió</th>
              <th>Cliente</th>
              <th>Por</th>
              <th>Atención</th>
              <th>¿Se resolvió?</th>
              <th>Comentario</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="e in contestadasFiltradas" :key="e.id">
              <td>{{ fecha(e.fecha) }}</td>
              <td>{{ e.atendio || '—' }}</td>
              <td>{{ e.cliente || '—' }}</td>
              <td>
                <a v-if="e.ticket_id" :href="`/tickets/ver/${e.ticket_id}`" target="_blank">Ticket #{{ e.ticket_id }}</a>
                <template v-else><i class="fa fa-phone me-1 text-muted" aria-hidden="true"></i>Llamada automática</template>
              </td>
              <td>
                <span v-if="e.estado === 'respondida'" class="estrellas" :title="`${e.calificacion} de 5`">
                  <!-- <b> y no <span>: en oscuro el tema pinta de blanco todo span y un 4 se veía igual que un 5. -->
                  <b v-for="i in 5" :key="i" :class="i <= e.calificacion ? 'llena' : 'vacia'">★</b>
                </span>
                <span v-else class="text-muted small">Sin respuesta</span>
              </td>
              <td>{{ e.resuelto || '—' }}</td>
              <td class="small">{{ e.comentario || '' }}<span v-if="e.por_llamada" class="badge tc-badge ms-1">Por llamada</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── SEMANA ── -->
    <div v-else>
      <h6 class="mb-2">Semana del {{ fecha(semana.desde) }} al {{ fecha(semana.hasta) }}</h6>
      <div v-if="!semana.resumen || semana.resumen.length === 0" class="text-center text-muted py-4">Todavía no hay encuestas contestadas esta semana.</div>
      <div v-else class="table-responsive">
        <table class="table tc-table align-middle">
          <thead>
            <tr><th>Persona</th><th>Contestadas</th><th>Promedio</th><th>No se resolvió o sigue</th></tr>
          </thead>
          <tbody>
            <tr v-for="r in semana.resumen" :key="r.persona">
              <td>{{ r.persona }}</td>
              <td>{{ r.contestadas }}<span v-if="r.por_telefono" class="small text-muted"> · {{ r.por_telefono }} por llamada automática</span></td>
              <td><strong>{{ Number(r.promedio).toFixed(1) }}</strong> de 5</td>
              <td>{{ r.sin_resolver }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="small text-muted">El bono se paga si el promedio llega al mínimo de la regla del puesto (Reglas de desempeño → Atención al cliente).</p>
    </div>

    <!-- ── CAPTURA DE LA LLAMADA ── -->
    <div v-if="modal.e" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:2000" role="dialog" aria-modal="true" aria-labelledby="enc-titulo">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 id="enc-titulo" class="modal-title">Encuesta de {{ modal.e.cliente || 'cliente' }}</h5>
            <button type="button" class="btn-close" aria-label="Cerrar" @click="modal.e = null"></button>
          </div>
          <div class="modal-body">
            <p class="small text-muted">
              Ticket #{{ modal.e.ticket_id }} {{ modal.e.tema ? '«' + modal.e.tema + '»' : '' }} · lo atendió {{ modal.e.atendio || '—' }}.
              Pregúntale tal cual:
            </p>
            <div class="mb-3">
              <label class="form-label fw-semibold">1. Del 1 al 5, ¿qué tan bien lo atendimos?</label>
              <div class="d-flex gap-2">
                <button v-for="i in 5" :key="i" type="button" class="tc-btn" :class="modal.calificacion === i ? 'tc-btn-primary' : 'tc-btn-seg'"
                        :aria-pressed="modal.calificacion === i" @click="modal.calificacion = i">{{ i }}</button>
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">2. ¿Se resolvió lo que necesitaba?</label>
              <div class="d-flex gap-2 flex-wrap">
                <button v-for="(texto, valor) in opciones" :key="valor" type="button" class="tc-btn"
                        :class="modal.resuelto === valor ? 'tc-btn-primary' : 'tc-btn-seg'" :aria-pressed="modal.resuelto === valor"
                        @click="modal.resuelto = valor">{{ texto }}</button>
              </div>
            </div>
            <div>
              <label class="form-label fw-semibold" for="enc-comentario">3. ¿Algo que quiera contarnos? (opcional)</label>
              <textarea id="enc-comentario" v-model="modal.comentario" class="form-control" rows="3" maxlength="1000"></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button class="tc-btn tc-btn-seg" @click="modal.e = null">Cancelar</button>
            <button class="tc-btn tc-btn-primary" :disabled="guardando || !modal.calificacion || !modal.resuelto" @click="guardar">
              <i v-if="guardando" class="fa fa-spinner fa-spin me-1"></i>Guardar respuestas
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import axios from 'axios';
import { darkMode } from '../../../hook/appConfig.js';

export default {
  name: 'TalentoEncuestasAtencion',
  setup() {
    return { darkMode };
  },
  data() {
    return {
      tab: 'llamar',
      cargando: true,
      error: null,
      guardando: false,
      porLlamar: [],
      contestadas: [],
      semana: {},
      opciones: {},
      filtroPersona: '',
      modal: { e: null, calificacion: null, resuelto: null, comentario: '' },
    };
  },
  computed: {
    personas() {
      return [...new Set(this.contestadas.map((e) => e.atendio).filter(Boolean))].sort();
    },
    contestadasFiltradas() {
      return this.filtroPersona ? this.contestadas.filter((e) => e.atendio === this.filtroPersona) : this.contestadas;
    },
  },
  mounted() {
    this.cargar();
  },
  methods: {
    async cargar() {
      try {
        const { data } = await axios.get('/talento/api/encuestas');
        this.porLlamar = data.por_llamar;
        this.contestadas = data.contestadas;
        this.semana = data.semana;
        this.opciones = data.opciones;
        this.error = null;
      } catch (e) {
        this.error = e.response?.data?.message || 'No se pudieron cargar las encuestas.';
      } finally {
        this.cargando = false;
      }
    },
    fecha(valor) {
      if (!valor) return '—';
      const d = new Date(String(valor).replace(' ', 'T'));
      return isNaN(d) ? valor : d.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' });
    },
    abrir(e) {
      this.modal = { e, calificacion: null, resuelto: null, comentario: '' };
    },
    async guardar() {
      this.guardando = true;
      try {
        await axios.post(`/talento/api/encuestas/${this.modal.e.id}/responder`, {
          calificacion: this.modal.calificacion,
          resuelto: this.modal.resuelto,
          comentario: this.modal.comentario,
        });
        this.modal.e = null;
        window.toastr?.success('Respuestas guardadas.');
        await this.cargar();
      } catch (e) {
        window.toastr?.error(e.response?.data?.message || 'No se guardó. Inténtalo de nuevo.');
      } finally {
        this.guardando = false;
      }
    },
    async noContesto(e) {
      this.guardando = true;
      try {
        const { data } = await axios.post(`/talento/api/encuestas/${e.id}/no-contesto`);
        window.toastr?.info(data.estado === 'sin_respuesta' ? 'Tercer intento: la encuesta se cerró sin respuesta.' : `Intento ${data.intentos} de 3 anotado.`);
        await this.cargar();
      } catch (err) {
        window.toastr?.error(err.response?.data?.message || 'No se anotó el intento.');
      } finally {
        this.guardando = false;
      }
    },
  },
};
</script>

<style scoped>
.estrellas .llena { color: #f59e0b; }
.estrellas .vacia { color: #d1d5db; }
.tc-dark .estrellas .vacia { color: #4b5563; }
.estrellas b { font-weight: 400; }
.tc-badge { background: var(--tc-bg2, #eef1f4); color: inherit; font-weight: 500; }
</style>
