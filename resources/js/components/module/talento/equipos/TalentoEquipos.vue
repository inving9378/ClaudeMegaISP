<template>
  <div class="talento-equipos tc-wrap" :class="{ 'tc-dark': darkMode }">
    <div class="tc-card">
      <div class="tc-cardhead d-flex align-items-center justify-content-between flex-wrap gap-2 p-3">
        <div>
          <h5 class="tc-h1 mb-0">Equipos</h5>
          <small class="text-muted">Equipos fijos del área. A una orden de planta externa se le podrá asignar un equipo completo.</small>
        </div>
        <button class="tc-btn tc-btn-ok" :disabled="!estado" @click="abrir('nuevo')"><i class="fa fa-plus me-1"></i> Nuevo equipo</button>
      </div>

      <div class="p-3">
        <div v-if="cargando" class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></div>
        <div v-else-if="error" class="alert alert-danger">{{ error }} <button class="tc-btn tc-btn-bad ms-2" @click="cargar()">Reintentar</button></div>
        <template v-else-if="estado">
          <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
            <div v-if="estado.areas.length > 1">
              <label class="form-label small mb-0" for="teq_area">Área</label>
              <select id="teq_area" class="form-select form-select-sm" :value="estado.area.id" @change="cargar($event.target.value)">
                <option v-for="a in estado.areas" :key="a.id" :value="a.id">{{ a.nombre }}</option>
              </select>
            </div>
            <div v-else class="fw-semibold">Área: {{ estado.area.nombre }}</div>
            <div class="teq-sup">
              <span class="text-muted small">Supervisor del área:</span>
              <strong class="ms-1">{{ estado.area.supervisor ? estado.area.supervisor.nombre : 'Sin supervisor' }}</strong>
              <button class="tc-btn tc-btn-info ms-2" @click="abrir('supervisor')">Cambiar</button>
            </div>
          </div>

          <div v-if="aviso" class="alert alert-success py-2">{{ aviso }}</div>

          <div v-if="!activos.length" class="text-center text-muted py-4">Todavía no hay equipos en esta área. Crea el primero con «Nuevo equipo».</div>
          <div class="row g-3">
            <div v-for="e in activos" :key="e.id" class="col-12 col-md-6 col-xl-4">
              <div class="tc-card h-100 teq-equipo">
                <div class="d-flex align-items-start justify-content-between gap-2 p-3 pb-2">
                  <div>
                    <div class="fw-semibold">{{ e.nombre }}</div>
                    <small class="text-muted">{{ e.integrantes.length }} {{ e.integrantes.length === 1 ? 'integrante' : 'integrantes' }}</small>
                  </div>
                  <button class="tc-btn" title="Editar nombre" :aria-label="'Editar nombre de ' + e.nombre" @click="abrir('renombrar', e)"><i class="fa fa-pen"></i></button>
                </div>
                <ul class="list-unstyled px-3 mb-2">
                  <li v-if="!e.integrantes.length" class="text-muted small">Sin integrantes.</li>
                  <li v-for="i in e.integrantes" :key="i.colaborador_id" class="d-flex align-items-center justify-content-between gap-2 py-1 teq-int">
                    <span>{{ i.nombre }} <small class="text-muted">· desde {{ i.desde }}</small></span>
                    <button class="tc-btn tc-btn-bad teq-quitar" :disabled="ocupado" :aria-label="'Quitar a ' + i.nombre" @click="quitar(e, i)">Quitar</button>
                  </li>
                </ul>
                <div class="d-flex flex-wrap gap-2 px-3 pb-3">
                  <button class="tc-btn tc-btn-primary" @click="abrir('agregar', e)"><i class="fa fa-user-plus me-1"></i> Agregar integrante</button>
                  <button class="tc-btn tc-btn-bad" :disabled="ocupado" @click="desactivar(e)">Desactivar equipo</button>
                </div>
              </div>
            </div>
          </div>

          <details v-if="inactivos.length" class="mt-3">
            <summary class="text-muted">Equipos desactivados ({{ inactivos.length }})</summary>
            <ul class="mt-2 mb-0">
              <li v-for="e in inactivos" :key="e.id" class="text-muted">{{ e.nombre }}</li>
            </ul>
          </details>
        </template>
      </div>
    </div>

    <div v-if="modal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:9999" @keydown.esc="modal.show = false">
      <div class="modal-dialog">
        <div class="modal-content tc-wrap" :class="{ 'tc-dark': darkMode }">
          <div class="modal-header">
            <h5 class="modal-title">{{ titulos[modal.tipo] }}</h5>
            <button type="button" class="btn-close" aria-label="Cerrar" @click="modal.show = false"></button>
          </div>
          <div class="modal-body">
            <div v-if="modal.tipo === 'nuevo' || modal.tipo === 'renombrar'">
              <label class="form-label" for="teq_nombre">Nombre del equipo</label>
              <input id="teq_nombre" v-model="modal.valor" type="text" class="form-control" maxlength="100" placeholder="Por ejemplo: Equipo 1" @keyup.enter="guardar">
            </div>
            <div v-else-if="modal.tipo === 'agregar'">
              <label class="form-label" for="teq_col">Integrante para «{{ modal.equipo.nombre }}»</label>
              <select id="teq_col" v-model="modal.valor" class="form-select">
                <option :value="null" disabled>Elige a una persona del área…</option>
                <option v-for="c in candidatosPara(modal.equipo)" :key="c.id" :value="c.id" :disabled="!!c.equipo">
                  {{ c.nombre }}{{ c.equipo ? ` — ya está en «${c.equipo.nombre}»` : '' }}
                </option>
              </select>
              <small class="text-muted d-block mt-1">Solo personas del área. Quien ya está en otro equipo aparece deshabilitado: primero quítalo de ahí.</small>
              <div v-if="!candidatosPara(modal.equipo).length" class="alert alert-warning py-2 mt-2 mb-0">No hay personas del área disponibles.</div>
            </div>
            <div v-else-if="modal.tipo === 'supervisor'">
              <label class="form-label" for="teq_sup">Supervisor del área «{{ estado.area.nombre }}»</label>
              <select id="teq_sup" v-model="modal.valor" class="form-select">
                <option :value="null">Sin supervisor</option>
                <option v-for="s in estado.supervisores_posibles" :key="s.id" :value="s.id">{{ s.nombre }}</option>
              </select>
              <small class="text-muted d-block mt-1">El supervisor no entra a ningún equipo: quien ya está en uno no aparece aquí.</small>
            </div>
            <div v-if="modal.error" class="alert alert-danger py-2 mt-3 mb-0">{{ modal.error }}</div>
          </div>
          <div class="modal-footer">
            <button class="tc-btn" @click="modal.show = false">Cancelar</button>
            <button class="tc-btn tc-btn-ok" :disabled="modal.guardando || (modal.tipo === 'agregar' && !modal.valor)" @click="guardar">
              <span v-if="modal.guardando" class="spinner-border spinner-border-sm me-1"></span> Guardar
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import axios from 'axios';
import { darkMode } from '../../../../hook/appConfig.js';

const API = '/talento/api';

export default {
  name: 'TalentoEquipos',
  setup() {
    return { darkMode };
  },
  data() {
    return {
      estado: null, cargando: true, error: '', aviso: '', ocupado: false,
      modal: { show: false, tipo: '', equipo: null, valor: null, error: '', guardando: false },
      titulos: { nuevo: 'Nuevo equipo', renombrar: 'Editar nombre', agregar: 'Agregar integrante', supervisor: 'Supervisor del área' },
    };
  },
  computed: {
    activos() {
      return (this.estado?.equipos || []).filter(e => e.active);
    },
    inactivos() {
      return (this.estado?.equipos || []).filter(e => !e.active);
    },
  },
  mounted() {
    this.cargar();
  },
  methods: {
    mensaje(e, respaldo) {
      return e?.response?.data?.message || respaldo;
    },
    async cargar(areaId) {
      this.cargando = true;
      this.error = '';
      try {
        const { data } = await axios.get(API + '/equipos', { params: { area_id: areaId || this.estado?.area?.id || undefined } });
        this.estado = data;
      } catch (e) {
        this.error = this.mensaje(e, 'No se pudieron cargar los equipos.');
      } finally {
        this.cargando = false;
      }
    },
    candidatosPara(equipo) {
      const dentro = new Set((equipo?.integrantes || []).map(i => i.colaborador_id));
      return (this.estado?.candidatos || []).filter(c => !dentro.has(c.id));
    },
    abrir(tipo, equipo = null) {
      this.aviso = '';
      const valor = tipo === 'renombrar' ? equipo.nombre
        : tipo === 'supervisor' ? (this.estado.area.supervisor?.id || null) : (tipo === 'nuevo' ? '' : null);
      this.modal = { show: true, tipo, equipo, valor, error: '', guardando: false };
    },
    async guardar() {
      const m = this.modal;
      m.guardando = true;
      m.error = '';
      try {
        let res;
        if (m.tipo === 'nuevo') res = await axios.post(API + '/equipos', { area_id: this.estado.area.id, nombre: m.valor });
        else if (m.tipo === 'renombrar') res = await axios.put(`${API}/equipos/${m.equipo.id}`, { nombre: m.valor });
        else if (m.tipo === 'agregar') res = await axios.post(`${API}/equipos/${m.equipo.id}/integrantes`, { colaborador_id: m.valor });
        else res = await axios.put(`${API}/areas/${this.estado.area.id}/supervisor`, { colaborador_id: m.valor });
        this.estado = res.data.estado || res.data;
        m.show = false;
      } catch (e) {
        m.error = this.mensaje(e, 'No se pudo guardar.');
      } finally {
        m.guardando = false;
      }
    },
    async quitar(equipo, integrante) {
      if (!window.confirm(`¿Quitar a ${integrante.nombre} de «${equipo.nombre}»? Queda registrado hasta qué fecha estuvo.`)) return;
      await this.accion(() => axios.delete(`${API}/equipos/${equipo.id}/integrantes/${integrante.colaborador_id}`), `${integrante.nombre} ya no está en «${equipo.nombre}».`);
    },
    async desactivar(equipo) {
      if (!window.confirm(`¿Desactivar «${equipo.nombre}»? Sus integrantes quedan libres para otro equipo. No se borra nada.`)) return;
      await this.accion(() => axios.patch(`${API}/equipos/${equipo.id}/desactivar`), `«${equipo.nombre}» quedó desactivado.`);
    },
    async accion(llamada, ok) {
      this.ocupado = true;
      this.aviso = '';
      try {
        const { data } = await llamada();
        this.estado = data;
        this.aviso = ok;
      } catch (e) {
        window.alert(this.mensaje(e, 'No se pudo completar la acción.'));
      } finally {
        this.ocupado = false;
      }
    },
  },
};
</script>

<style scoped>
.teq-int + .teq-int { border-top: 1px solid rgba(128, 128, 128, .2); }
.teq-quitar { padding: .1rem .5rem; font-size: .8rem; }
@media (max-width: 576px) {
  .teq-sup { width: 100%; }
}
</style>
