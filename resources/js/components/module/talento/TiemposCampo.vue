<template>
  <!-- 2-dic-2026 (jefe de planta externa): el día de cada persona — cuánto fue de órdenes, de trayectos y de otras cosas,
       y por orden lo estimado contra lo real con el motivo. -->
  <div class="tiempos-campo">
    <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
      <div>
        <label class="form-label small mb-1" for="tc_fecha">Día</label>
        <input id="tc_fecha" v-model="fecha" type="date" class="form-control form-control-sm" @change="cargar">
      </div>
      <button type="button" class="btn btn-sm btn-outline-secondary" @click="moverDia(-1)" aria-label="Día anterior"><i class="fa fa-chevron-left"></i></button>
      <button type="button" class="btn btn-sm btn-outline-secondary" @click="moverDia(1)" aria-label="Día siguiente"><i class="fa fa-chevron-right"></i></button>
      <div class="small text-muted ms-auto">
        Jornada = de «Iniciar mi día» a «Terminar mi día». Otros = lo que no fue orden ni trayecto.
      </div>
    </div>

    <div v-if="cargando" class="text-center py-4"><i class="fa fa-spinner fa-spin"></i></div>
    <div v-else-if="error" class="alert alert-danger py-2 small">{{ error }}</div>
    <div v-else-if="!personas.length" class="text-muted small py-3">Nadie registró órdenes, trayectos ni jornada ese día.</div>

    <div v-else class="table-responsive">
      <table class="table table-sm align-middle tabla-listado">
        <thead>
          <tr>
            <th>Persona</th>
            <th class="text-end">Jornada</th>
            <th class="text-end">Órdenes</th>
            <th class="text-end">Trayectos</th>
            <th class="text-end">Otros</th>
            <th style="min-width: 160px">Reparto</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <template v-for="p in personas" :key="p.colaborador_id">
            <tr class="fila" @click="alternar(p.colaborador_id)">
              <td>
                <strong>{{ p.nombre }}</strong>
                <div class="small text-muted">{{ hora(p.inicio_dia) }}{{ p.inicio_dia ? ' – ' : '' }}{{ p.fin_dia ? hora(p.fin_dia) : (p.inicio_dia ? 'sigue' : '') }}</div>
              </td>
              <td class="text-end">{{ dur(p.jornada_min) }}</td>
              <td class="text-end">{{ dur(p.ordenes_min) }}</td>
              <td class="text-end">{{ dur(p.trayectos_min) }}</td>
              <td class="text-end" :class="p.otros_min > 60 ? 'text-danger fw-bold' : ''">{{ dur(p.otros_min) }}</td>
              <td>
                <div class="reparto" :title="`Órdenes ${pct(p, 'ordenes_min')} %, trayectos ${pct(p, 'trayectos_min')} %, otros ${pct(p, 'otros_min')} %`">
                  <span class="r-ordenes" :style="{ width: pct(p, 'ordenes_min') + '%' }"></span>
                  <span class="r-trayectos" :style="{ width: pct(p, 'trayectos_min') + '%' }"></span>
                  <span class="r-otros" :style="{ width: pct(p, 'otros_min') + '%' }"></span>
                </div>
              </td>
              <td class="text-end"><i class="fa" :class="abiertos[p.colaborador_id] ? 'fa-chevron-up' : 'fa-chevron-down'"></i></td>
            </tr>
            <tr v-if="abiertos[p.colaborador_id]">
              <td colspan="7" class="detalle">
                <div class="row g-3">
                  <div class="col-lg-7">
                    <h6 class="small fw-bold mb-1">Órdenes</h6>
                    <div v-if="!p.ordenes.length" class="small text-muted">Sin órdenes con tiempo ese día.</div>
                    <table v-else class="table table-sm mb-0 small">
                      <thead><tr><th>Orden</th><th class="text-end">Su tiempo hoy</th><th class="text-end">Estimado</th><th class="text-end">Real</th><th>Por qué tardó más</th></tr></thead>
                      <tbody>
                        <tr v-for="o in p.ordenes" :key="o.id">
                          <td>#{{ o.id }} <span class="text-muted">{{ o.titulo }}</span></td>
                          <td class="text-end">{{ dur(o.suyo_hoy_min) }}</td>
                          <td class="text-end">{{ o.estimado_min === null ? '—' : dur(o.estimado_min) }}</td>
                          <td class="text-end" :class="o.excedido ? 'text-danger fw-bold' : ''">
                            {{ o.real_min === null ? '—' : dur(o.real_min) }}
                            <span v-if="o.excedido"> (+{{ dur(o.real_min - o.estimado_min) }})</span>
                          </td>
                          <td>{{ o.motivo_excedido || (o.excedido ? 'Sin cerrar todavía' : '') }}</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                  <div class="col-lg-5">
                    <h6 class="small fw-bold mb-1">Trayectos</h6>
                    <div v-if="!p.trayectos.length" class="small text-muted">Sin trayectos ese día.</div>
                    <ul v-else class="list-unstyled small mb-0">
                      <li v-for="(t, i) in p.trayectos" :key="i" class="mb-1">
                        <strong>{{ hora(t.inicio_at) }}–{{ t.fin_at ? hora(t.fin_at) : 'en camino' }}</strong> · {{ dur(t.minutos) }}
                        <span v-if="t.metros !== null"> · {{ metros(t.metros) }} en línea recta</span>
                        <div class="text-muted">
                          De {{ t.desde ? `#${t.desde.id}` : 'su punto' }} a
                          {{ t.hasta ? `#${t.hasta.id}` : (t.motivo === 'dia' ? 'fin del día' : 'donde terminó') }}
                          <a v-if="t.inicio && t.fin" :href="ruta(t)" target="_blank" rel="noopener">ver en el mapa</a>
                        </div>
                      </li>
                    </ul>
                  </div>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
      <div class="small text-muted"><span class="leyenda r-ordenes"></span> órdenes <span class="leyenda r-trayectos ms-2"></span> trayectos <span class="leyenda r-otros ms-2"></span> otros</div>
    </div>
  </div>
</template>

<script>
const MINUTOS_DIA = 8 * 60;

export default {
  name: "TiemposCampo",
  data() {
    return { fecha: new Date().toLocaleDateString("sv-SE"), personas: [], cargando: false, error: "", abiertos: {} };
  },
  mounted() {
    this.cargar();
  },
  methods: {
    async cargar() {
      this.cargando = true;
      this.error = "";
      try {
        const { data } = await axios.get("/talento/api/recorridos/productividad", { params: { fecha: this.fecha } });
        this.personas = data.personas || [];
      } catch (e) {
        this.error = e.response?.data?.message || "No se pudieron cargar los tiempos.";
      } finally {
        this.cargando = false;
      }
    },
    moverDia(n) {
      const d = new Date(`${this.fecha}T12:00:00`);
      d.setDate(d.getDate() + n);
      this.fecha = d.toLocaleDateString("sv-SE");
      this.cargar();
    },
    alternar(id) {
      this.abiertos = { ...this.abiertos, [id]: !this.abiertos[id] };
    },
    dur(min) {
      if (min === null || min === undefined) return "—";
      const m = Math.max(0, Math.round(min));
      const h = Math.floor(m / 60), r = m % 60;
      if (m >= MINUTOS_DIA * 2) return `${Math.floor(m / MINUTOS_DIA)} días ${Math.floor((m % MINUTOS_DIA) / 60)} h`;
      return h ? `${h} h${r ? ` ${r} min` : ""}` : `${r} min`;
    },
    pct(p, campo) {
      const total = Math.max(p.jornada_min, p.ordenes_min + p.trayectos_min + p.otros_min, 1);
      return Math.round((p[campo] / total) * 100);
    },
    hora(v) {
      if (!v) return "";
      const d = new Date(String(v).replace(" ", "T"));
      return isNaN(d) ? "" : d.toLocaleTimeString("es-MX", { hour: "2-digit", minute: "2-digit", hour12: false });
    },
    metros(m) {
      return m >= 1000 ? `${(m / 1000).toFixed(1)} km` : `${m} m`;
    },
    ruta(t) {
      return `https://www.openstreetmap.org/directions?route=${t.inicio[0]},${t.inicio[1]};${t.fin[0]},${t.fin[1]}`;
    },
  },
};
</script>

<style scoped>
.fila { cursor: pointer; }
.detalle { background: var(--bs-tertiary-bg, #f8f9fa); }
.reparto { display: flex; height: 10px; border-radius: 5px; overflow: hidden; background: var(--bs-border-color, #e5e7eb); }
.r-ordenes { background: #2e7d32; }
.r-trayectos { background: #1565c0; }
.r-otros { background: #ef6c00; }
.leyenda { display: inline-block; width: 10px; height: 10px; border-radius: 2px; vertical-align: middle; }
</style>
