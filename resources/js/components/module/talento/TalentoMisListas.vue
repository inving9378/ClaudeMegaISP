<template>
  <!-- «Mis tareas» y «Mis tickets» de la ficha propia (UNI-T N3.3, #2192). Solo lectura: el servidor
       entrega únicamente lo del usuario de la sesión y manda `url` solo si puede abrir el registro. -->
  <div>
    <form class="d-flex flex-wrap align-items-end gap-2 mb-3" @submit.prevent="cargar(1)">
      <label class="tc-muted-txt">
        Estado
        <select v-model="filtros.estado" class="form-select form-select-sm">
          <option value="">Todos</option>
          <option v-for="e in estados" :key="e.value" :value="e.value">{{ e.label }}</option>
        </select>
      </label>
      <label class="tc-muted-txt">
        Desde
        <input v-model="filtros.desde" type="date" class="form-control form-control-sm" />
      </label>
      <label class="tc-muted-txt">
        Hasta
        <input v-model="filtros.hasta" type="date" class="form-control form-control-sm" />
      </label>
      <button type="submit" class="tc-btn tc-btn-primary" :disabled="cargando">Filtrar</button>
      <button v-if="hayFiltros" type="button" class="tc-btn" :disabled="cargando" @click="limpiar">Limpiar</button>
    </form>

    <div v-if="cargando" class="text-center py-5"><div class="spinner-border text-primary"></div></div>
    <div v-else-if="error" class="alert alert-warning small">{{ error }}</div>
    <template v-else>
      <div v-if="rango" class="tc-muted-txt mb-2">{{ rango }}</div>
      <div v-if="!filas.length" class="text-center text-muted small py-4">
        {{ hayFiltros ? `No hay ${tipo} con esos filtros.` : vacio }}
      </div>
      <div v-else class="tc-card">
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead>
              <tr>
                <th>#</th>
                <th>{{ esTickets ? "Asunto" : "Tarea" }}</th>
                <th>Fecha</th>
                <th>Estado</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="f in filas" :key="f.id">
                <td class="small text-muted">{{ f.id }}</td>
                <td class="small">
                  <span class="fw-semibold">{{ f.titulo || f.tipo || "Sin título" }}</span>
                  <div class="tc-muted-txt">{{ detalle(f) }}</div>
                </td>
                <td class="small text-nowrap">{{ fecha(f) }}</td>
                <td><span class="tc-status" :class="estadoDe(f.estado || f.status).clase">{{ estadoDe(f.estado || f.status).label }}</span></td>
                <td class="text-end">
                  <a v-if="f.url" :href="f.url" class="tc-btn tc-btn-seg">Abrir</a>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      <div v-if="ultima > 1" class="d-flex justify-content-between align-items-center">
        <button type="button" class="tc-btn" :disabled="pagina <= 1" @click="cargar(pagina - 1)">Anterior</button>
        <span class="tc-muted-txt">Página {{ pagina }} de {{ ultima }} · {{ total }} en total</span>
        <button type="button" class="tc-btn" :disabled="pagina >= ultima" @click="cargar(pagina + 1)">Siguiente</button>
      </div>
    </template>
  </div>
</template>

<script>
const ESTADOS_TAREA = [
  { value: "pending", label: "Pendiente", clase: "is-warn" },
  { value: "in_progress", label: "En curso", clase: "is-info" },
  { value: "completed", label: "Completada", clase: "is-info" },
  { value: "validated", label: "Validada", clase: "is-ok" },
];
// Los mismos que acepta MisTicketsService::ESTADOS.
const ESTADOS_TICKET = [
  { value: "Nuevo", label: "Nuevo", clase: "is-warn" },
  { value: "Trabajo en curso", label: "Trabajo en curso", clase: "is-info" },
  { value: "Esperando al cliente", label: "Esperando al cliente", clase: "is-warn" },
  { value: "Esperando al agente", label: "Esperando al agente", clase: "is-warn" },
  { value: "Resuelto", label: "Resuelto", clase: "is-ok" },
  { value: "Cerrado", label: "Cerrado", clase: "is-ok" },
];
const SIN_FILTROS = () => ({ estado: "", desde: "", hasta: "" });

export default {
  name: "TalentoMisListas",
  props: {
    tipo: { type: String, required: true, validator: (v) => ["tareas", "tickets"].includes(v) },
  },
  data() {
    return {
      filtros: SIN_FILTROS(),
      filas: [],
      pagina: 1,
      ultima: 1,
      total: 0,
      desdeAplicada: null,
      hastaAplicada: null,
      cargando: true,
      error: "",
    };
  },
  computed: {
    esTickets() {
      return this.tipo === "tickets";
    },
    estados() {
      return this.esTickets ? ESTADOS_TICKET : ESTADOS_TAREA;
    },
    hayFiltros() {
      return Object.values(this.filtros).some(Boolean);
    },
    vacio() {
      return this.esTickets ? "No tienes tickets en los últimos 30 días." : "No tienes tareas asignadas.";
    },
    // Tickets sin fechas devuelve solo los últimos 30 días: se dice para que no parezca que faltan.
    rango() {
      if (!this.esTickets) return "";
      const d = this.dia(this.desdeAplicada), h = this.dia(this.hastaAplicada);
      if (d && h) return `Creados del ${d} al ${h}.`;
      if (d) return `Creados desde el ${d}. Cambia «Desde» para ver anteriores.`;
      return h ? `Creados hasta el ${h}.` : "";
    },
  },
  mounted() {
    this.cargar(1);
  },
  methods: {
    async cargar(page) {
      this.cargando = true;
      this.error = "";
      try {
        const params = { page };
        Object.entries(this.filtros).forEach(([k, v]) => { if (v) params[k] = v; });
        const { data } = await axios.get(`/talento/portal/mis-${this.tipo}`, { params });
        this.filas = data.data;
        this.pagina = data.current_page;
        this.ultima = data.last_page;
        this.total = data.total;
        this.desdeAplicada = data.desde ?? null;
        this.hastaAplicada = data.hasta ?? null;
      } catch (e) {
        const errores = e.response?.data?.errors;
        this.error = errores
          ? Object.values(errores).flat().join(" ")
          : `No se pudieron cargar tus ${this.tipo}.`;
      } finally {
        this.cargando = false;
      }
    },
    limpiar() {
      this.filtros = SIN_FILTROS();
      this.cargar(1);
    },
    estadoDe(valor) {
      if (valor === "incidencia") return { label: "Incidencia", clase: "is-bad" };
      return this.estados.find((e) => e.value === valor) ?? { label: valor || "—", clase: "is-info" };
    },
    detalle(f) {
      if (this.esTickets) return [f.tipo, f.asignado ? "Asignado a mí" : "Levantado por mí"].filter(Boolean).join(" · ");
      return [f.titulo ? f.tipo : null, f.cliente, f.direccion].filter((v) => v && v !== "—").join(" · ");
    },
    dia(iso) {
      return iso ? iso.split("-").reverse().join("/") : "";
    },
    fecha(f) {
      return f.fecha ? `${this.dia(f.fecha)}${f.hora ? " " + f.hora : ""}` : "Sin fecha";
    },
  },
};
</script>
