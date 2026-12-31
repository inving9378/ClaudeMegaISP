<template>
  <div class="talento-sitios tc-wrap" :class="{ 'tc-dark': darkMode }">

    <div class="tc-card">
      <div class="tc-cardhead d-flex align-items-center justify-content-between flex-wrap gap-2 p-3">
        <h5 class="tc-h1 mb-0"><i class="fa fa-map-pin me-2 text-primary"></i>Ubicaciones de Checada</h5>
        <div class="d-flex align-items-center gap-3">
          <div v-if="puedeAdministrar" class="d-flex align-items-center gap-2">
            <label class="form-label mb-0 small fw-semibold">Radio global:</label>
            <input v-model.number="defaultRadius" type="number" min="10" max="5000" step="10"
                   class="form-control form-control-sm" style="width:90px;">
            <span class="small text-muted">m</span>
            <button @click="saveDefaultRadius" class="tc-btn tc-btn-ok" :disabled="savingRadius">
              <span v-if="savingRadius"><span class="spinner-border spinner-border-sm"></span></span>
              <span v-else>Guardar</span>
            </button>
          </div>
          <button v-if="puedeAdministrar" @click="openCreate" class="tc-btn tc-btn-ok">
            <i class="fa fa-plus me-1"></i> Nueva ubicación
          </button>
        </div>
      </div>

      <div class="p-3">
      <!-- Filtros -->
      <div class="row g-2 mb-3">
        <div class="col-md-3">
          <input v-model="filters.search" @input="debounceLoad" type="text"
                 class="form-control form-control-sm" placeholder="Buscar…">
        </div>
        <div class="col-md-2">
          <select v-model="filters.type" @change="load" class="form-select form-select-sm tc-select">
            <option value="">Todos los tipos</option>
            <option value="bodega">Bodega</option>
            <option value="oficina">Oficina</option>
            <option value="predio">Predio</option>
            <option value="otro">Otro</option>
          </select>
        </div>
      </div>

      <!-- Tabla -->
      <div v-if="loading" class="text-center py-5"><div class="spinner-border text-primary"></div></div>
      <div v-else class="table-responsive mb-3">
        <table class="table table-hover table-sm align-middle">
          <thead class="table-light">
            <tr>
              <th>Nombre</th>
              <th>Tipo</th>
              <th class="text-center">Radio</th>
              <th>Coordenadas</th>
              <th v-if="puedeRedes">Internet del lugar</th>
              <th class="text-center">Activa</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="s in sites" :key="s.id">
              <td class="fw-semibold">{{ s.name }}</td>
              <td><span class="tc-status is-slate">{{ typeLabel(s.type) }}</span></td>
              <td class="text-center">{{ s.radius_m }}m</td>
              <td class="font-monospace small">{{ round(s.latitude, 5) }}, {{ round(s.longitude, 5) }}</td>
              <td v-if="puedeRedes" class="small">
                <span v-if="s.networks?.length" class="font-monospace">{{ s.networks.join(', ') }}</span>
                <span v-else class="text-muted">Sin registrar</span>
              </td>
              <td class="text-center">
                <span class="tc-status" :class="s.active ? 'is-ok' : 'is-slate'">{{ s.active ? 'Sí' : 'No' }}</span>
              </td>
              <td>
                <button v-if="puedeAdministrar" @click="openEdit(s)" class="tc-btn tc-btn-info me-1">Editar</button>
                <button v-if="puedeAdministrar" @click="deleteSite(s)" class="tc-btn tc-btn-bad">Borrar</button>
              </td>
            </tr>
            <tr v-if="!sites.length">
              <td :colspan="puedeRedes ? 7 : 6" class="text-center text-muted py-4">No hay ubicaciones configuradas. Crea la primera.</td>
            </tr>
          </tbody>
        </table>
      </div>
      </div>
    </div>

    <!-- Modal crear/editar con mapa -->
    <div v-if="modal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:9999">
      <div class="modal-dialog modal-xl">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">{{ modal.id ? 'Editar ubicación' : 'Nueva ubicación de checada' }}</h5>
            <button @click="closeModal" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body">
            <div class="row g-3">
              <div class="col-md-4">
                <div class="row g-3">
                  <div class="col-12">
                    <label class="form-label">Nombre <span class="text-danger">*</span></label>
                    <input v-model="modal.name" type="text" class="form-control">
                  </div>
                  <div class="col-6">
                    <label class="form-label">Tipo <span class="text-danger">*</span></label>
                    <select v-model="modal.type" class="form-select tc-select">
                      <option value="bodega">Bodega</option>
                      <option value="oficina">Oficina</option>
                      <option value="predio">Predio</option>
                      <option value="otro">Otro</option>
                    </select>
                  </div>
                  <div class="col-6">
                    <label class="form-label">Radio (m) <span class="text-danger">*</span></label>
                    <input v-model.number="modal.radius_m" type="number" min="10" max="5000" class="form-control">
                  </div>
                  <div class="col-6">
                    <label class="form-label">Latitud</label>
                    <input v-model.number="modal.latitude" type="number" step="0.0000001" class="form-control" @change="updateMarker">
                  </div>
                  <div class="col-6">
                    <label class="form-label">Longitud</label>
                    <input v-model.number="modal.longitude" type="number" step="0.0000001" class="form-control" @change="updateMarker">
                  </div>
                  <div class="col-12">
                    <div class="form-check">
                      <input v-model="modal.active" type="checkbox" class="form-check-input" id="siteActive">
                      <label class="form-check-label" for="siteActive">Activa</label>
                    </div>
                  </div>
                  <!-- 24-dic-2026: marcar desde la red de la oficina cuenta como estar ahí, aunque la PC no tenga GPS. -->
                  <div v-if="puedeRedes" class="col-12">
                    <label class="form-label" for="siteRedes">Internet de este lugar</label>
                    <textarea id="siteRedes" v-model="modal.redes" rows="2" class="form-control font-monospace"
                              placeholder="Una dirección por renglón"></textarea>
                    <button type="button" class="tc-btn tc-btn-seg mt-2" :disabled="modal.buscandoRed" @click="usarMiRed">
                      <span v-if="modal.buscandoRed" class="spinner-border spinner-border-sm me-1"></span><i v-else class="fa fa-wifi me-1"></i>Usar la red en la que estoy
                    </button>
                    <div v-if="modal.avisoRed" class="small mt-2" role="status">{{ modal.avisoRed }}</div>
                    <div class="text-muted small mt-2">
                      Quien marque desde esta red cuenta como que está aquí. Regístrala estando en el lugar, y solo si es
                      propia: si las casas de los clientes salen por la misma, contarían como la oficina.
                    </div>
                  </div>
                  <div class="col-12 text-muted small">
                    <i class="fa fa-info-circle me-1"></i>Haz clic en el mapa para fijar las coordenadas.
                  </div>
                </div>
              </div>
              <div class="col-md-8">
                <div v-if="modal.mapReady" ref="siteMapEl" style="height:380px;border-radius:8px;"></div>
                <div v-else class="tc-map-placeholder d-flex align-items-center justify-content-center" style="height:380px;border-radius:8px;">
                  <div class="spinner-border text-primary"></div>
                </div>
              </div>
              <div v-if="modal.error" class="col-12">
                <div class="alert alert-danger py-2 small mb-0">{{ modal.error }}</div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button @click="closeModal" class="tc-btn tc-btn-seg" :disabled="modal.saving">Cancelar</button>
            <button @click="saveSite" class="tc-btn tc-btn-ok" :disabled="modal.saving">
              <span v-if="modal.saving"><span class="spinner-border spinner-border-sm me-1"></span>Guardando…</span>
              <span v-else>Guardar</span>
            </button>
          </div>
        </div>
      </div>
    </div>

  </div>
</template>

<script>
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { darkMode } from "../../../hook/appConfig.js";

export default {
  name: 'TalentoSitios',
  props: {
    puedeAdministrar: { type: Boolean, default: false },
    // Las redes deciden quién cuenta como «en la oficina»: solo un administrador las ve y las cambia.
    puedeRedes: { type: Boolean, default: false },
  },
  setup() { return { darkMode }; },
  data() {
    return {
      sites: [],
      loading: true,
      filters: { search: '', type: '' },
      defaultRadius: 300,
      savingRadius: false,
      modal: { show: false, id: null, name: '', type: 'oficina', radius_m: 200,
               latitude: 19.4326, longitude: -99.1332, active: true, redes: '', buscandoRed: false, avisoRed: '',
               mapReady: false, saving: false, error: '' },
      siteMap: null,
      siteMarker: null,
      siteCircle: null,
      searchTimeout: null,
    };
  },
  mounted() { this.load(); this.loadDefaultRadius(); },
  methods: {
    debounceLoad() {
      clearTimeout(this.searchTimeout);
      this.searchTimeout = setTimeout(() => this.load(), 350);
    },
    async load() {
      this.loading = true;
      try {
        const { data } = await axios.get('/talento/api/sitios', { params: this.filters });
        this.sites = data ?? [];
      } finally { this.loading = false; }
    },
    async loadDefaultRadius() {
      try {
        const { data } = await axios.get('/talento/api/sitios/config/radio');
        this.defaultRadius = data?.default_radius_m ?? 300;
      } catch {}
    },
    async saveDefaultRadius() {
      this.savingRadius = true;
      try {
        await axios.put('/talento/api/sitios/config/radio', { radius_m: this.defaultRadius });
      } finally { this.savingRadius = false; }
    },
    openCreate() {
      this.modal = { show: true, id: null, name: '', type: 'oficina', radius_m: 200,
                     latitude: 19.4326, longitude: -99.1332, active: true, redes: '', buscandoRed: false, avisoRed: '',
                     mapReady: false, saving: false, error: '' };
      this.initSiteMap();
    },
    openEdit(s) {
      this.modal = { show: true, id: s.id, name: s.name, type: s.type, radius_m: s.radius_m,
                     latitude: parseFloat(s.latitude), longitude: parseFloat(s.longitude),
                     active: s.active, redes: (s.networks ?? []).join('\n'), buscandoRed: false, avisoRed: '', mapReady: false, saving: false, error: '' };
      this.initSiteMap();
    },
    closeModal() {
      if (this.siteMap) { this.siteMap.remove(); this.siteMap = null; this.siteMarker = null; this.siteCircle = null; }
      this.modal.show = false;
    },
    async initSiteMap() {
      this.modal.mapReady = true;
      await this.$nextTick();
      if (!this.$refs.siteMapEl) return;
      if (this.siteMap) { this.siteMap.remove(); }
      const lat = this.modal.latitude || 19.4326;
      const lng = this.modal.longitude || -99.1332;
      this.siteMap = L.map(this.$refs.siteMapEl).setView([lat, lng], 16);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(this.siteMap);
      this.siteMarker = L.marker([lat, lng], { draggable: true }).addTo(this.siteMap);
      this.siteCircle = L.circle([lat, lng], { radius: this.modal.radius_m, color: '#3b82f6', fillOpacity: 0.15 }).addTo(this.siteMap);
      this.siteMap.on('click', (e) => {
        const { lat, lng } = e.latlng;
        this.modal.latitude  = Math.round(lat * 1e7) / 1e7;
        this.modal.longitude = Math.round(lng * 1e7) / 1e7;
        this.updateMarker();
      });
      this.siteMarker.on('dragend', (e) => {
        const { lat, lng } = e.target.getLatLng();
        this.modal.latitude  = Math.round(lat * 1e7) / 1e7;
        this.modal.longitude = Math.round(lng * 1e7) / 1e7;
        this.updateCircle();
      });
    },
    updateMarker() {
      if (!this.siteMarker) return;
      const ll = [this.modal.latitude, this.modal.longitude];
      this.siteMarker.setLatLng(ll);
      this.updateCircle();
      this.siteMap?.panTo(ll);
    },
    updateCircle() {
      if (!this.siteCircle) return;
      this.siteCircle.setLatLng([this.modal.latitude, this.modal.longitude]);
      this.siteCircle.setRadius(this.modal.radius_m || 200);
    },
    async usarMiRed() {
      this.modal.buscandoRed = true;
      this.modal.avisoRed = '';
      try {
        const { data } = await axios.get('/talento/api/sitios/config/mi-red');
        if (!data.sugerida) { this.modal.avisoRed = data.aviso; return; }
        const redes = this.listaRedes();
        if (!redes.includes(data.sugerida)) this.modal.redes = [...redes, data.sugerida].join('\n');
        this.modal.avisoRed = `Tu equipo sale por ${data.ip}. Falta guardar.`;
      } catch (e) {
        this.modal.avisoRed = 'No se pudo consultar tu red. Intenta de nuevo.';
      } finally { this.modal.buscandoRed = false; }
    },
    listaRedes() { return this.modal.redes.split(/[\s,]+/).filter(Boolean); },
    async saveSite() {
      this.modal.error = '';
      if (!this.modal.name) { this.modal.error = 'El nombre es requerido.'; return; }
      if (!this.modal.latitude || !this.modal.longitude) { this.modal.error = 'Fija las coordenadas en el mapa.'; return; }
      this.modal.saving = true;
      try {
        const payload = {
          name: this.modal.name, type: this.modal.type,
          latitude: this.modal.latitude, longitude: this.modal.longitude,
          radius_m: this.modal.radius_m, active: this.modal.active,
        };
        if (this.puedeRedes) payload.networks = this.listaRedes();
        if (this.modal.id) {
          await axios.put(`/talento/api/sitios/${this.modal.id}`, payload);
        } else {
          await axios.post('/talento/api/sitios', payload);
        }
        this.closeModal();
        this.load();
      } catch (e) {
        this.modal.error = e.response?.data?.message ?? 'Error al guardar.';
      } finally { this.modal.saving = false; }
    },
    async deleteSite(s) {
      if (!confirm(`¿Eliminar "${s.name}"?`)) return;
      await axios.delete(`/talento/api/sitios/${s.id}`);
      this.load();
    },
    typeLabel(t) { return { bodega: 'Bodega', oficina: 'Oficina', predio: 'Predio', otro: 'Otro' }[t] ?? t; },
    round(n, d) { return Number(n ?? 0).toFixed(d); },
  },
  watch: {
    'modal.radius_m'() { this.updateCircle(); },
  },
};
</script>

<style scoped>
.tc-map-placeholder {
  background: var(--tc-bg2, #f8fafc);
}
</style>
