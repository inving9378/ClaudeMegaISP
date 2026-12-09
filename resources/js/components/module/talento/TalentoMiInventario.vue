<template>
  <!-- #2538 — «Mi inventario» (pantalla 6 de #2516): lo que la persona tiene a su cargo, sus préstamos y lo que
       le entregaron y falta confirmar. Todo self-scoped en el servidor (/inventory/mi_inventario/*); confirmar y
       rechazar usan los endpoints de #2537. Sale solo con la clave inventario.entregas_colaborador.activo. -->
  <div class="talento-mi-inventario">
    <!-- Entregas pendientes de confirmar -->
    <div v-if="pendientes.length" class="mi-inv-pendientes mb-3">
      <div class="mi-inv-titulo">Por confirmar de recibido</div>
      <div v-for="e in pendientes" :key="e.id" class="mi-inv-card mb-2">
        <div class="d-flex justify-content-between flex-wrap gap-2">
          <div>
            <strong>{{ e.folio }}</strong>
            <span class="mi-inv-muted"> · {{ e.almacen || 'Almacén' }} · vence {{ fecha(e.vence_at) }}</span>
          </div>
          <div class="mi-inv-muted small">Código para confirmar en el almacén: <strong>{{ e.codigo }}</strong></div>
        </div>
        <ul class="mi-inv-lineas">
          <li v-for="(l, i) in e.lineas" :key="i">
            {{ cant(l.cantidad) }} × {{ l.articulo }}
            <span class="mi-inv-muted">· {{ l.forma_txt }}<template v-if="l.estado_articulo"> · {{ l.estado_articulo }}</template><template v-if="l.regreso_at"> · regresa {{ fecha(l.regreso_at) }}</template></span>
          </li>
        </ul>
        <div v-if="rechazando === e.id" class="mt-2">
          <textarea v-model="motivo" class="form-control form-control-sm mb-2" rows="2" maxlength="500" placeholder="Motivo del rechazo"></textarea>
          <button class="btn btn-sm mi-inv-btn-sec me-2" :disabled="ocupado" @click="rechazando = null">Cancelar</button>
          <button class="btn btn-sm btn-outline-danger" :disabled="ocupado || !motivo.trim()" @click="rechazar(e)">Rechazar entrega</button>
        </div>
        <div v-else class="mt-2">
          <button class="btn btn-sm mi-inv-btn me-2" :disabled="ocupado" @click="confirmar(e)">Confirmar recibido</button>
          <button class="btn btn-sm mi-inv-btn-sec" :disabled="ocupado" @click="rechazando = e.id; motivo = ''">Rechazar con motivo</button>
        </div>
      </div>
    </div>

    <ul class="nav nav-pills nav-sm mb-3 gap-1">
      <li v-for="t in pestanas" :key="t.key" class="nav-item">
        <a class="nav-link py-1 px-3 small" :class="{ active: tab === t.key }" href="#" @click.prevent="cambiarTab(t.key)">
          {{ t.label }} <span class="mi-inv-muted">({{ conteos[t.key] ?? 0 }})</span>
        </a>
      </li>
    </ul>

    <div v-if="aviso" class="alert py-2 small" :class="avisoError ? 'alert-danger' : 'alert-primary'">{{ aviso }}</div>
    <div v-if="cargando" class="text-center py-5"><div class="spinner-border text-primary"></div></div>

    <template v-else>
      <div v-if="!filas.length" class="text-center text-muted small py-4">{{ vacio }}</div>

      <!-- Herramientas y material: existencia a su nombre -->
      <div v-else-if="tab !== 'prestamos'" class="mi-inv-card p-0">
        <ul class="list-group list-group-flush">
          <li v-for="f in filas" :key="f.inventory_item_id" class="list-group-item bg-transparent small">
            <div class="d-flex justify-content-between flex-wrap gap-2">
              <span><strong>{{ f.articulo }}</strong> <span class="mi-inv-muted">· {{ f.tipo || 'Sin tipo' }}<template v-if="f.condicion"> · {{ f.condicion }}</template></span></span>
              <span>{{ cant(f.cantidad) }}</span>
            </div>
            <template v-if="tab === 'herramientas'">
              <div v-if="f.cambio_solicitado_at" class="mi-inv-muted mt-1">Cambio por desgaste pedido el {{ fecha(f.cambio_solicitado_at) }}; lo tiene el almacén.</div>
              <div v-else-if="cambiando === f.inventory_item_id" class="mt-2">
                <textarea v-model="motivo" class="form-control form-control-sm mb-2" rows="2" maxlength="500" placeholder="¿Qué desgaste tiene?"></textarea>
                <button class="btn btn-sm mi-inv-btn-sec me-2" :disabled="ocupado" @click="cambiando = null">Cancelar</button>
                <button class="btn btn-sm mi-inv-btn" :disabled="ocupado || !motivo.trim()" @click="pedirCambio(f)">Enviar solicitud</button>
              </div>
              <button v-else class="btn btn-link btn-sm p-0 mt-1 mi-inv-link" @click="cambiando = f.inventory_item_id; motivo = ''">Solicitar cambio por desgaste</button>
            </template>
          </li>
        </ul>
      </div>

      <!-- Préstamos -->
      <div v-else class="mi-inv-card p-0">
        <ul class="list-group list-group-flush">
          <li v-for="f in filas" :key="f.linea_id" class="list-group-item bg-transparent small">
            <div class="d-flex justify-content-between flex-wrap gap-2">
              <span><strong>{{ f.articulo }}</strong> <span class="mi-inv-muted">· {{ f.folio }} · {{ f.almacen }}</span></span>
              <span>{{ cant(f.cantidad) }}</span>
            </div>
            <div :class="f.vencido ? 'text-danger' : 'mi-inv-muted'">
              {{ f.vencido ? 'Debió regresar' : (f.regresa_hoy ? 'Regresa hoy' : 'Regresa') }} {{ fecha(f.regreso_at) }}
            </div>
            <div v-if="f.devolucion_solicitada_at" class="mi-inv-muted mt-1">Devolución avisada el {{ fecha(f.devolucion_solicitada_at) }}; entrégalo en el almacén.</div>
            <button v-else class="btn btn-sm mi-inv-btn mt-1" :disabled="ocupado" @click="devolver(f)">Devolver</button>
          </li>
        </ul>
      </div>

      <div v-if="total > porPagina" class="d-flex justify-content-between align-items-center mt-2 small">
        <button class="btn btn-sm mi-inv-btn-sec" :disabled="pagina <= 1" @click="ir(pagina - 1)">Anterior</button>
        <span class="mi-inv-muted">Página {{ pagina }} de {{ paginas }}</span>
        <button class="btn btn-sm mi-inv-btn-sec" :disabled="pagina >= paginas" @click="ir(pagina + 1)">Siguiente</button>
      </div>
    </template>
  </div>
</template>

<script>
export default {
  name: "TalentoMiInventario",
  data() {
    return {
      pestanas: [
        { key: "herramientas", label: "Herramientas" },
        { key: "material", label: "Material" },
        { key: "prestamos", label: "Préstamos" },
      ],
      tab: "herramientas",
      pagina: 1,
      porPagina: 25,
      total: 0,
      filas: [],
      conteos: {},
      pendientes: [],
      cargando: true,
      ocupado: false,
      rechazando: null,
      cambiando: null,
      motivo: "",
      aviso: "",
      avisoError: false,
    };
  },
  computed: {
    paginas() { return Math.max(1, Math.ceil(this.total / this.porPagina)); },
    vacio() {
      return { herramientas: "No tienes herramientas a tu cargo.", material: "No tienes material a tu cargo.", prestamos: "No tienes préstamos activos." }[this.tab];
    },
  },
  mounted() { this.cargar(); },
  methods: {
    async cargar() {
      this.cargando = true;
      try {
        const { data } = await axios.get("/inventory/mi_inventario/datos", { params: { pestana: this.tab, pagina: this.pagina } });
        this.filas = data.filas || [];
        this.total = data.total || 0;
        this.porPagina = data.por_pagina || 25;
        this.conteos = data.conteos || {};
        this.pendientes = data.pendientes || [];
      } catch (e) {
        this.mensaje(this.error(e, "No se pudo cargar tu inventario."), true);
      }
      this.cargando = false;
    },
    cambiarTab(t) { this.tab = t; this.pagina = 1; this.cambiando = null; this.cargar(); },
    ir(p) { this.pagina = p; this.cargar(); },
    async accion(url, body, ok) {
      this.ocupado = true;
      try {
        await axios.post(url, body);
        this.mensaje(ok, false);
        this.rechazando = null;
        this.cambiando = null;
        await this.cargar();
      } catch (e) {
        this.mensaje(this.error(e, "No se pudo guardar."), true);
      }
      this.ocupado = false;
    },
    confirmar(e) { this.accion(`/inventory/entregas_colaborador/${e.id}/aceptar`, {}, `Recibido confirmado: ${e.folio}.`); },
    rechazar(e) { this.accion(`/inventory/entregas_colaborador/${e.id}/rechazar`, { motivo: this.motivo }, `Rechazaste ${e.folio}; el almacén ya lo sabe.`); },
    devolver(f) { this.accion(`/inventory/mi_inventario/devolver/${f.linea_id}`, {}, "Devolución avisada al almacén. Entrégalo ahí para cerrarla."); },
    pedirCambio(f) { this.accion(`/inventory/mi_inventario/cambio/${f.inventory_item_id}`, { motivo: this.motivo }, "Solicitud de cambio enviada al almacén."); },
    mensaje(t, err) { this.aviso = t; this.avisoError = err; },
    error(e, def) {
      const d = e?.response?.data;
      if (d?.errors) return Object.values(d.errors).flat()[0];
      return d?.message || def;
    },
    cant(n) { return Number(n || 0).toLocaleString("es-MX", { maximumFractionDigits: 2 }); },
    fecha(d) {
      const m = String(d || "").match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
      if (!m) return d || "";
      const f = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), Number(m[4] || 0), Number(m[5] || 0));
      return f.toLocaleDateString("es-MX", { day: "numeric", month: "short" }) + (m[4] ? " " + m[4] + ":" + m[5] : "");
    },
  },
};
</script>

<style scoped>
.mi-inv-titulo { font-weight: 600; color: #1E88E5; margin-bottom: .5rem; }
.mi-inv-card { border: 1px solid rgba(30, 136, 229, .25); border-radius: 6px; padding: .75rem; }
.mi-inv-lineas { margin: .5rem 0 0; padding-left: 1.1rem; font-size: .875rem; }
.mi-inv-muted { color: #6c757d; }
.mi-inv-btn { background: #1E88E5; border-color: #1E88E5; color: #fff; }
.mi-inv-btn:hover { background: #1976D2; color: #fff; }
.mi-inv-btn-sec { border: 1px solid #1E88E5; color: #1E88E5; background: transparent; }
.mi-inv-link { color: #1E88E5; text-decoration: none; }
</style>
