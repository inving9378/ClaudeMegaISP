<template>
  <!-- 17-dic-2026 (jefe de planta externa): puntos por horas de la semana de pago. Cada orden terminada y validada vale
       sus horas estimadas; la meta es de 46 (las horas de la semana desde 2027). La eficiencia es lo que se ahorró:
       estimado contra real de lo validado. Solo mide: no cambia el pago. -->
  <div class="puntos-semana">
    <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
      <button type="button" class="btn btn-sm btn-outline-secondary" @click="mover(-1)" aria-label="Semana anterior"><i class="fa fa-chevron-left"></i></button>
      <div class="fw-semibold">{{ rango }}</div>
      <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="esActual" @click="mover(1)" aria-label="Semana siguiente"><i class="fa fa-chevron-right"></i></button>
      <div class="ms-3">
        <label class="form-label small mb-1" for="ps_meta">Meta de la semana</label>
        <div class="d-flex gap-1 align-items-center">
          <input id="ps_meta" v-model.number="metaEditable" type="number" min="1" max="168" step="0.5"
                 class="form-control form-control-sm ps-meta" :disabled="!puedeCambiarMeta || guardandoMeta">
          <span class="small text-muted">puntos (horas)</span>
          <button v-if="puedeCambiarMeta && metaEditable !== meta" type="button" class="btn btn-sm btn-primary"
                  :disabled="guardandoMeta" @click="guardarMeta">Guardar</button>
        </div>
      </div>
      <div class="small text-muted ms-auto ps-ayuda">
        1 punto = 1 hora estimada de una orden terminada y validada (1 h 30 min = 1.5). Si la terminó antes, cuenta igual
        lo estimado; la diferencia son las horas ahorradas. La semana es la de pago: de sábado 18:00 a sábado 18:00.
      </div>
    </div>

    <div v-if="cargando" class="text-center py-4"><i class="fa fa-spinner fa-spin"></i></div>
    <div v-else-if="error" class="alert alert-danger py-2 small">{{ error }}</div>
    <div v-else-if="!personas.length" class="text-muted small py-3">Nadie terminó órdenes esta semana.</div>
    <div v-else class="table-responsive">
      <table class="table table-sm align-middle tabla-listado">
        <thead>
          <tr>
            <th>Persona</th>
            <th class="ps-col-avance">Puntos de la semana</th>
            <th class="text-end text-nowrap">Por validar</th>
            <th class="text-end text-nowrap">Horas ahorradas</th>
            <th class="text-end">Órdenes</th>
            <th class="text-end text-nowrap">Sin tiempo estimado</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <template v-for="p in personas" :key="p.colaborador_id">
            <tr>
              <td class="fw-semibold">{{ p.nombre }}</td>
              <td>
                <div class="d-flex justify-content-between small">
                  <strong>{{ num(p.puntos) }} de {{ num(p.meta) }}</strong>
                  <span :class="p.puntos >= p.meta ? 'text-success fw-bold' : 'text-muted'">
                    {{ p.puntos >= p.meta ? 'Meta cumplida' : `faltan ${num(p.faltan)}` }}
                  </span>
                </div>
                <div class="ps-barra" role="progressbar" :aria-valuenow="p.avance_pct" aria-valuemin="0" aria-valuemax="100"
                     :aria-label="`${p.avance_pct} % de la meta`">
                  <div :class="{ cumplida: p.puntos >= p.meta }" :style="{ width: Math.min(100, p.avance_pct) + '%' }"></div>
                </div>
              </td>
              <td class="text-end">{{ p.por_validar ? num(p.por_validar) : '—' }}</td>
              <td class="text-end">
                <template v-if="p.horas_estimadas">
                  <span :class="p.horas_ahorradas >= 0 ? 'text-success' : 'text-danger'" class="fw-bold">
                    {{ p.horas_ahorradas >= 0 ? horas(p.horas_ahorradas) : `${horas(-p.horas_ahorradas)} de más` }}
                  </span>
                  <div class="small text-muted text-nowrap">estimado {{ horas(p.horas_estimadas) }}, real {{ horas(p.horas_reales) }}</div>
                </template>
                <span v-else class="text-muted">—</span>
                <div v-if="p.reloj_dudoso" class="small text-warning text-nowrap"
                     title="El tiempo real es menor a la cuarta parte de lo estimado: casi siempre la orden se inició al final. Da sus puntos, pero no cuenta aquí.">
                  {{ p.reloj_dudoso }} sin contar: reloj dudoso
                </div>
              </td>
              <td class="text-end">{{ p.ordenes }}<span v-if="p.ordenes_por_validar" class="text-muted"> + {{ p.ordenes_por_validar }}</span></td>
              <td class="text-end" :class="{ 'text-warning fw-bold': p.sin_estimado }">{{ p.sin_estimado || '—' }}</td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-link p-0" :aria-expanded="!!abiertos[p.colaborador_id]" @click="alternar(p.colaborador_id)">
                  {{ abiertos[p.colaborador_id] ? 'Ocultar' : 'Órdenes' }}
                </button>
              </td>
            </tr>
            <tr v-if="abiertos[p.colaborador_id]" class="ps-detalle">
              <td colspan="7">
                <table class="table table-sm mb-0 small">
                  <thead>
                    <tr><th>Orden</th><th>Tipo</th><th class="text-end">Estimado</th><th class="text-end">Real</th><th class="text-end">Puntos</th><th>Estado</th></tr>
                  </thead>
                  <tbody>
                    <tr v-for="o in p.detalle" :key="o.id">
                      <td>#{{ o.id }}</td>
                      <td>{{ o.tipo || '—' }}</td>
                      <td class="text-end">{{ o.estimado_min !== null ? horas(o.estimado_min / 60) : 'sin estimado' }}</td>
                      <td class="text-end">
                        {{ o.real_min !== null ? horas(o.real_min / 60) : '—' }}
                        <span v-if="o.reloj_dudoso" class="text-warning" title="Se inició al final: no cuenta para las horas ahorradas">(dudoso)</span>
                      </td>
                      <td class="text-end">{{ num(o.puntos) }}</td>
                      <td>{{ estados[o.estado] || o.estado }}</td>
                    </tr>
                  </tbody>
                </table>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
      <div class="small text-muted">
        «Por validar»: terminadas esta semana y todavía sin validar; cuentan cuando se validan (en la semana en que se validan,
        igual que el pago). «Sin tiempo estimado»: órdenes que no dan puntos porque no se les puso tiempo estimado.
        Una garantía de un trabajo propio no da puntos. «Reloj dudoso»: el tiempo real es menor a la cuarta parte de lo
        estimado (la orden se inició al final); da sus puntos, pero no entra a las horas ahorradas. Para que la eficiencia
        sea real, cada quien inicia la orden al llegar.
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: "PuntosSemanaCampo",
  data() {
    return {
      semana: new Date().toLocaleDateString("sv-SE"),
      periodo: null,
      meta: 46,
      metaEditable: 46,
      puedeCambiarMeta: false,
      guardandoMeta: false,
      personas: [],
      cargando: false,
      error: "",
      abiertos: {},
      estados: { validada: "Validada", por_validar: "Por validar", garantia: "Garantía (sin puntos)" },
    };
  },
  computed: {
    rango() {
      if (!this.periodo) return "";
      const f = (v) => new Date(String(v).replace(" ", "T")).toLocaleDateString("es-MX", { weekday: "short", day: "numeric", month: "short" });
      return `${f(this.periodo.inicio)} 18:00 a ${f(this.periodo.fin)} 18:00`;
    },
    esActual() {
      return !!this.periodo && new Date(String(this.periodo.fin).replace(" ", "T")) >= new Date();
    },
  },
  mounted() {
    this.cargar();
  },
  methods: {
    async cargar() {
      this.cargando = true;
      this.error = "";
      try {
        const { data } = await axios.get("/talento/api/recorridos/puntos-semana", { params: { semana: this.semana } });
        this.periodo = data.periodo;
        this.meta = data.meta;
        this.metaEditable = data.meta;
        this.puedeCambiarMeta = !!data.puede_cambiar_meta;
        this.personas = data.personas || [];
      } catch (e) {
        this.error = e.response?.data?.message || "No se pudieron cargar los puntos.";
      } finally {
        this.cargando = false;
      }
    },
    mover(n) {
      const d = new Date(`${this.semana}T12:00:00`);
      d.setDate(d.getDate() + 7 * n);
      this.semana = d.toLocaleDateString("sv-SE");
      this.abiertos = {};
      this.cargar();
    },
    async guardarMeta() {
      this.guardandoMeta = true;
      this.error = "";
      try {
        const { data } = await axios.put("/talento/api/recorridos/puntos-semana/meta", { meta: this.metaEditable });
        this.meta = data.meta;
        await this.cargar();
      } catch (e) {
        this.error = e.response?.data?.message || Object.values(e.response?.data?.errors || {})[0]?.[0] || "No se pudo guardar la meta.";
      } finally {
        this.guardandoMeta = false;
      }
    },
    alternar(id) {
      this.abiertos = { ...this.abiertos, [id]: !this.abiertos[id] };
    },
    num(v) {
      return Number(v || 0).toLocaleString("es-MX", { maximumFractionDigits: 2 });
    },
    horas(h) {
      const m = Math.round(Math.abs(h) * 60);
      const hh = Math.floor(m / 60), r = m % 60;
      return hh ? `${hh} h${r ? ` ${r} min` : ""}` : `${r} min`;
    },
  },
};
</script>

<style scoped>
.ps-meta { width: 90px; }
.ps-ayuda { max-width: 520px; }
.ps-col-avance { min-width: 220px; }
.ps-barra { height: 8px; background: #e9ecef; border-radius: 4px; overflow: hidden; margin-top: 4px; }
.ps-barra > div { height: 100%; background: #0d47a1; }
.ps-barra > div.cumplida { background: #198754; }
.ps-detalle > td { background: #f8f9fa; }
</style>
