<template>
  <div class="talento-custodia tc-wrap" :class="{ 'tc-dark': darkMode }">

    <div class="tc-card">
      <div class="tc-cardhead d-flex flex-wrap align-items-center justify-content-between gap-2 p-3">
        <h5 class="tc-h1"><i class="fa fa-boxes me-2 text-primary"></i>Custodia de Material por Colaborador</h5>
      </div>

      <div class="p-3">
        <p class="text-muted small mb-3">
          Muestra el inventario en custodia asignado a cada colaborador (solo lectura, desde Inventario).
        </p>

        <!-- Selección de colaborador — David, 28-sep: "a no ser que sea
             supervisor o los otros roles... quita el buscador de
             colaboradores" — buscar/navegar entre TODOS es de
             supervisor/staff; un técnico solo ve lo suyo directo. -->
        <div v-if="puedeGestionarResuelto" class="row mb-3">
          <div class="col-md-5">
            <input v-model="searchColaborador" @input="debounceBuscar" type="text"
                   class="form-control" placeholder="Buscar colaborador...">
          </div>
        </div>

        <div v-if="loadingLista" class="text-center py-3">
          <div class="spinner-border spinner-border-sm text-primary"></div>
        </div>

        <div v-else-if="puedeGestionarResuelto && !selected" class="row g-3">
          <div v-for="col in colaboradores" :key="col.id" class="col-md-6 col-xl-4">
            <div class="card card-hover border-0 shadow-sm cursor-pointer" @click="selectColaborador(col)">
              <div class="card-body d-flex align-items-center gap-3">
                <div class="avatar-sm bg-primary-subtle rounded-circle d-flex align-items-center justify-content-center">
                  <i class="fa fa-user text-primary"></i>
                </div>
                <div>
                  <div class="fw-semibold">{{ col.user?.name }}</div>
                  <div class="small text-muted">{{ col.user?.email }}</div>
                  <span class="tc-status" :class="col.type === 'interno' ? 'is-info' : 'is-slate'">
                    {{ col.type }}
                  </span>
                </div>
              </div>
            </div>
          </div>
          <div v-if="!colaboradores.length" class="col-12 text-center text-muted py-4">
            No se encontraron colaboradores.
          </div>
        </div>

        <!-- Detalle custodia de colaborador seleccionado -->
        <div v-else-if="selected">
          <button v-if="puedeGestionarResuelto" @click="selected = null" class="tc-btn tc-btn-seg mb-3">
            <i class="fa fa-arrow-left me-1"></i> Volver
          </button>
          <div class="d-flex align-items-center gap-2 mb-3">
            <i class="fa fa-user-circle fa-2x text-primary"></i>
            <div>
              <div class="fw-semibold fs-5">{{ selected.colaborador?.name }}</div>
              <span class="tc-status is-slate">{{ selected.colaborador?.type }}</span>
            </div>
          </div>

          <div v-if="loadingDetalle" class="text-center py-3">
            <div class="spinner-border spinner-border-sm text-primary"></div>
          </div>
          <div v-else>
            <h6 class="mb-2">Material en custodia</h6>
            <div v-if="!selected.stocks?.length" class="alert alert-light text-muted">
              Este colaborador no tiene material en custodia registrado.
            </div>
            <div v-else class="table-responsive mb-4">
              <table class="table table-sm table-hover align-middle">
                <thead class="table-light">
                  <tr>
                    <th>Artículo</th>
                    <th>No. serie</th>
                    <th>Categoría</th>
                    <th>Cantidad</th>
                    <th>Condición</th>
                    <th>Asignado</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="s in selected.stocks" :key="s.stock_id">
                    <td>{{ s.item_name }}</td>
                    <td class="font-monospace small">{{ s.serial_number ?? '—' }}</td>
                    <td>{{ categoryLabel(s.category) }}</td>
                    <td>{{ s.current_stock }} {{ s.unidad === 'metro' ? 'm' : 'pzas' }}</td>
                    <td>{{ s.condition ?? '—' }}</td>
                    <td class="small">{{ formatDate(s.assigned_at) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <h6 class="mb-2">Últimos movimientos (50)</h6>
            <div v-if="!selected.movements?.length" class="text-muted small fst-italic">Sin movimientos registrados.</div>
            <div v-else class="table-responsive">
              <table class="table table-sm table-hover align-middle">
                <thead class="table-light">
                  <tr>
                    <th>Fecha</th>
                    <th>Artículo</th>
                    <th>Tipo</th>
                    <th>Cantidad</th>
                    <th>Descripción</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="m in selected.movements" :key="m.id">
                    <td class="small">{{ formatDate(m.created_at) }}</td>
                    <td>{{ m.item_name }}</td>
                    <td><span class="tc-status is-slate">{{ m.type }}</span></td>
                    <td>{{ m.quantity }}</td>
                    <td class="small text-muted">{{ m.description ?? '—' }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { darkMode } from "../../../hook/appConfig.js";
import Permission from "../../../helpers/Permission.js";
import { allViewHasPermission } from "../../../helpers/Request.js";

export default {
  name: 'TalentoCustodia',
  props: {
    // Si viene, salta directo a la custodia de este colaborador (uso: pestaña
    // "Custodia" de la ficha) en vez de mostrar la grilla de selección.
    colaboradorId: { type: [Number, String], default: null },
    // Resuelto server-side por la ficha (permisos.custodia_buscador):
    // talento.employees.view o CUALQUIER supervisor — NO
    // talento.custody.view (esa también la tiene TECNICO directo, no sirve
    // para distinguir). David, 28-sep: "quita el buscador de
    // colaboradores" para quien no es supervisor/staff.
    puedeGestionar: { type: Boolean, default: false },
  },
  setup() {
    return { darkMode };
  },
  data() {
    return {
      colaboradores: [],
      searchColaborador: '',
      selected: null,
      loadingLista: true,
      loadingDetalle: false,
      searchTimeout: null,
      permisosGlobales: {},
      // "¿Soy supervisor de alguien?" no es un permiso de Spatie (es
      // talento_colaboradores.supervisor_id) — allViewHasPermission() no
      // lo puede contestar. Se resuelve aparte en mounted() reusando
      // /talento/api/mi-equipo (ya scoped a "mis subordinados directos").
      esSupervisorGlobal: false,
    };
  },
  computed: {
    // Dentro de la ficha: lo que ya resolvió el servidor (prop). En la
    // pantalla suelta (/talento/custodia): el permiso global del viewer, o
    // ser supervisor de alguien — mismo patrón que
    // TalentoRutas.vue/TalentoProyectos.vue + el matiz de supervisor.
    puedeGestionarResuelto() {
      return this.colaboradorId
        ? this.puedeGestionar
        : (new Permission(this.permisosGlobales).canDo('talento.employees.view') || this.esSupervisorGlobal);
    },
    // David (29-sep, verificando Roles múltiples — mismo bug latente en
    // esta pantalla): un supervisor puro (sin talento.employees.view) no
    // debe pedir el roster completo (/talento/api/colaboradores, 403 en
    // silencio para él) — debe pedir SOLO su equipo.
    esStaffCompleto() {
      return new Permission(this.permisosGlobales).canDo('talento.employees.view');
    },
  },
  async mounted() {
    if (this.colaboradorId) {
      this.loadingLista = false;
      this.selectColaborador({ id: this.colaboradorId, user: {}, type: '' });
      return;
    }
    // Pantalla suelta (/talento/custodia): resolver permiso global +
    // "¿tengo equipo?" primero, para decidir si el técnico ve el buscador
    // o solo lo suyo.
    this.permisosGlobales = await allViewHasPermission();
    if (!new Permission(this.permisosGlobales).canDo('talento.employees.view')) {
      try {
        const { data } = await axios.get('/talento/api/mi-equipo', { params: { per_page: 1 } });
        this.esSupervisorGlobal = (data?.total ?? 0) > 0;
      } catch { this.esSupervisorGlobal = false; }
    }
    if (!this.puedeGestionarResuelto) {
      this.loadingLista = false;
      try {
        const { data } = await axios.get('/talento/mi-ficha');
        if (data?.id) this.selectColaborador({ id: data.id, user: {}, type: '' });
      } catch { /* sin colaborador propio — se queda sin nada que mostrar */ }
      return;
    }
    this.loadLista();
  },
  methods: {
    debounceBuscar() {
      clearTimeout(this.searchTimeout);
      this.searchTimeout = setTimeout(() => this.loadLista(), 350);
    },
    async loadLista() {
      this.loadingLista = true;
      this.selected = null;
      try {
        const url = this.esStaffCompleto ? '/talento/api/colaboradores' : '/talento/api/mi-equipo';
        const { data } = await axios.get(url, {
          params: { search: this.searchColaborador, per_page: 60, status: 'active' }
        });
        this.colaboradores = data?.data ?? [];
      } finally {
        this.loadingLista = false;
      }
    },
    async selectColaborador(col) {
      this.loadingDetalle = true;
      this.selected = { colaborador: { name: col.user?.name, type: col.type }, stocks: [], movements: [] };
      try {
        const { data } = await axios.get(`/talento/api/colaboradores/${col.id}/custodia`);
        this.selected = data ?? this.selected;
      } finally {
        this.loadingDetalle = false;
      }
    },
    formatDate(d) {
      if (!d) return '—';
      return new Date(d).toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
    },
    categoryLabel(c) {
      // inventory_item_types.categoria — item #218/#684/#1007: 'herramienta'/
      // 'material'/'equipo_cliente'/'equipo_red'; NULL = sin clasificar.
      return {
        herramienta: 'Herramienta', material: 'Material',
        equipo_cliente: 'Equipo de cliente', equipo_red: 'Equipo de red',
      }[c] ?? (c ?? 'Sin clasificar');
    },
  },
};
</script>
