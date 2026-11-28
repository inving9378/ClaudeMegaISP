<template>
  <!-- #2206 — siguiente mejor acción, qué terminar primero y plan por áreas. Solo recomienda: no ejecuta. -->
  <div>
    <p v-if="error" class="text-danger small">
      <i class="bi bi-exclamation-triangle me-1"></i>{{ error }}
      <button type="button" class="btn btn-sm btn-link" @click="cargar">Reintentar</button>
    </p>
    <p v-if="aviso" class="small" role="status"><i class="bi bi-check-circle me-1"></i>{{ aviso }}</p>
    <p v-if="!d && !error" class="small cd-muted">Cargando…</p>

    <template v-if="d">
      <section class="cd-caja">
        <h3 class="cd-titulo">Siguiente mejor acción</h3>
        <p class="mb-1">
          <strong>{{ ACCION[d.siguiente.accion] || d.siguiente.accion }}</strong>
          <template v-if="d.siguiente.componente">
            :
            <button type="button" class="btn btn-sm btn-link p-0 align-baseline" @click="$emit('abrir', d.siguiente.componente.id)">{{ d.siguiente.componente.nombre }}</button>
          </template>
          <span v-if="d.siguiente.para" class="cd-muted"> para destrabar {{ d.siguiente.para.nombre }}</span>
        </p>
        <ul class="small mb-1"><li v-for="(m, i) in d.siguiente.motivos" :key="i">{{ m }}</li></ul>
        <details v-if="d.siguiente.alternativas.length" class="small">
          <summary>Otras opciones</summary>
          <ul class="mt-1 mb-0">
            <li v-for="(a, i) in d.siguiente.alternativas" :key="i">
              {{ ACCION[a.accion] }}:
              <button type="button" class="btn btn-sm btn-link p-0 align-baseline" @click="$emit('abrir', a.componente.id)">{{ a.componente.nombre }}</button>
              — {{ a.motivos.join(' ') }}
            </li>
          </ul>
        </details>
        <p class="small cd-muted mb-0 mt-1">Es una recomendación: no crea tareas, no ejecuta nada y no cambia el despacho del circuito.</p>
      </section>

      <section class="cd-caja">
        <h3 class="cd-titulo">Qué terminar primero</h3>
        <div class="d-flex flex-wrap gap-2 mb-2">
          <select v-model="filtroEtapa" class="form-select form-select-sm w-auto cd-control" aria-label="Área" @change="pagina = 1">
            <option value="">Todas las áreas</option>
            <option value="0">Sin área confirmada</option>
            <option v-for="e in d.etapas" :key="e.id" :value="String(e.id)">{{ e.nombre }}</option>
          </select>
          <select v-model="filtroNivel" class="form-select form-select-sm w-auto cd-control" aria-label="Prioridad" @change="pagina = 1">
            <option value="">Todas las prioridades</option>
            <option v-for="n in d.catalogos.niveles" :key="n" :value="n">{{ n }}</option>
            <option value="sin">Sin información</option>
          </select>
          <select v-model="filtroSituacion" class="form-select form-select-sm w-auto cd-control" aria-label="Situación" @change="pagina = 1">
            <option value="">Cualquier situación</option>
            <option v-for="(s, clave) in SITUACION_PLAN" :key="clave" :value="clave">{{ s.texto }}</option>
          </select>
          <span class="small cd-muted align-self-center">{{ filtrados.length }} componente(s)</span>
        </div>
        <p v-if="!filtrados.length" class="small cd-muted mb-0">No hay componentes con ese filtro.</p>
        <div v-else class="table-responsive">
          <table class="cd-tabla">
            <thead><tr><th>Componente</th><th>Prioridad</th><th>Puntaje</th><th>Esfuerzo</th><th>Desbloquea</th><th>Situación</th><th>Área</th></tr></thead>
            <tbody>
              <tr v-for="c in visibles" :key="c.id">
                <td><button type="button" class="btn btn-sm btn-link p-0 text-start" @click="$emit('abrir', c.id)">{{ c.nombre }}</button></td>
                <td class="text-nowrap">
                  <template v-if="c.nivel">
                    <strong>{{ c.nivel }}</strong>
                    <div class="cd-muted">
                      <i v-if="c.origen_nivel === 'escalamiento'" class="bi bi-exclamation-octagon me-1"></i>{{ ORIGEN_NIVEL[c.origen_nivel] }}<template v-if="c.provisional">, provisional</template>
                    </div>
                  </template>
                  <span v-else class="cd-muted">Sin información</span>
                </td>
                <td>
                  <template v-if="c.puntaje !== null">{{ c.puntaje }}<div v-if="c.sin_dato.length" class="cd-muted">faltan {{ c.sin_dato.length }} factor(es)</div></template>
                  <span v-else class="cd-muted">Sin información</span>
                </td>
                <td>{{ ESFUERZO[c.esfuerzo] }}</td>
                <td>{{ c.desbloquea === null ? 'Sin información' : c.desbloquea }}</td>
                <td><i class="bi me-1" :class="SITUACION_PLAN[c.situacion].icono"></i>{{ SITUACION_PLAN[c.situacion].texto }}</td>
                <td>
                  <div v-if="c.congelada"><i class="bi bi-snow me-1"></i>Congelada</div><template v-if="c.etapa_id">{{ nombreEtapa(c.etapa_id) }}</template>
                  <template v-else>
                    <span class="cd-muted">Sin confirmar<template v-if="c.etapa_sugerida_id"> · sugerida: {{ nombreEtapa(c.etapa_sugerida_id) }}</template></span>
                    <div v-if="c.etapa_sugerida_id && d.puede.priorizar">
                      <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="guardando" @click="confirmar(c)">Confirmar área</button>
                    </div>
                  </template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="paginas > 1" class="d-flex gap-2 align-items-center justify-content-end mt-2">
          <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="paginaActual <= 1" @click="pagina = paginaActual - 1">Anterior</button>
          <span class="small cd-muted">Página {{ paginaActual }} de {{ paginas }}</span>
          <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="paginaActual >= paginas" @click="pagina = paginaActual + 1">Siguiente</button>
        </div>
      </section>

      <h3 class="cd-titulo">Plan por áreas</h3>
      <p class="small cd-muted">Congelar un área es un aviso: no frena el despacho. Una corrección con escalamiento se sigue recomendando.</p>
      <div class="cd-rejilla mb-3">
        <section v-for="e in d.etapas" :key="e.id" class="cd-caja">
          <h4 class="cd-titulo">{{ e.orden }}. {{ e.nombre }}</h4>
          <p v-if="e.congelada" class="small mb-1"><i class="bi bi-snow me-1"></i>Congelada: {{ e.motivo_congelamiento }}</p>
          <p class="small mb-1">
            {{ e.componentes }} componente(s) confirmados.
            <span v-for="(total, n) in e.por_nivel" :key="n" class="cd-etiqueta me-1">{{ n }}: {{ total }}</span>
            <span class="cd-etiqueta">Sin prioridad: {{ e.sin_prioridad }}</span>
          </p>
          <p class="small mb-1"><strong>Condiciones de avance:</strong> {{ e.condiciones_avance || 'Sin definir' }}</p>
          <p v-if="e.fuera_del_inventario.length" class="small cd-muted mb-1">En el plan y no en el inventario: {{ e.fuera_del_inventario.join(', ') }}</p>
          <details v-if="d.puede.priorizar" class="small" @toggle="abrirEtapa(e, $event.target.open)">
            <summary>Editar</summary>
            <form v-if="formas[e.id]" class="row g-2 mt-1" @submit.prevent="guardarEtapa(e)">
              <label class="col-4 mb-0">Orden<input v-model.number="formas[e.id].orden" type="number" min="1" max="999" class="form-control form-control-sm cd-control" required /></label>
              <label class="col-8 mb-0 align-self-end"><input v-model="formas[e.id].congelada" type="checkbox" class="me-1" />Congelada</label>
              <div v-if="formas[e.id].congelada" class="col-12">
                <input v-model="formas[e.id].motivo_congelamiento" class="form-control form-control-sm cd-control" maxlength="1000" required placeholder="Motivo del congelamiento" aria-label="Motivo del congelamiento" />
              </div>
              <div class="col-12"><textarea v-model="formas[e.id].condiciones_avance" class="form-control form-control-sm cd-control" rows="2" maxlength="2000" placeholder="Condiciones de avance" aria-label="Condiciones de avance"></textarea></div>
              <div class="col-9"><input v-model="formas[e.id].motivo" class="form-control form-control-sm cd-control" maxlength="500" required placeholder="Motivo del cambio" aria-label="Motivo del cambio" /></div>
              <div class="col-3"><button type="submit" class="btn btn-sm btn-primary w-100" :disabled="guardando">Guardar</button></div>
            </form>
          </details>
          <details v-if="e.historial.length" class="small">
            <summary>Historial</summary>
            <ul class="list-unstyled mt-1 mb-0">
              <li v-for="(h, i) in e.historial" :key="i">
                <span class="cd-muted">{{ fechaHora(h.fecha) }} · {{ h.usuario || 'Sin información' }}</span> — {{ Object.keys(h.cambios).join(', ') }}: {{ h.motivo }}
              </li>
            </ul>
          </details>
        </section>
      </div>

      <section class="cd-caja">
        <h3 class="cd-titulo">Configuración de prioridades (versión {{ d.config.version }})</h3>
        <p class="small cd-muted mb-2">{{ d.config.notas }}</p>
        <form class="row g-2" @submit.prevent="guardarConfig">
          <label v-for="(nombre, k) in d.catalogos.factores" :key="k" class="col-md-2 small mb-0">{{ nombre }}
            <input v-model.number="config.pesos[k]" type="number" min="0" max="100" step="0.01" class="form-control form-control-sm cd-control" :disabled="!d.puede.configurar" required />
          </label>
          <label v-for="(v, n) in config.umbrales" :key="n" class="col-md-2 small mb-0">{{ n }} desde
            <input v-model.number="config.umbrales[n]" type="number" min="0" max="100" step="0.01" class="form-control form-control-sm cd-control" :disabled="!d.puede.configurar" required />
          </label>
          <label class="col-md-4 small mb-0">Desbloqueos que valen el factor completo
            <input v-model.number="config.tope_desbloqueos" type="number" min="1" max="100" class="form-control form-control-sm cd-control" :disabled="!d.puede.configurar" required />
          </label>
          <label v-for="(nombre, k) in d.catalogos.escalamientos" :key="k" class="col-md-3 small mb-0">{{ nombre }}: mínimo
            <select v-model="config.escalamientos[k]" class="form-select form-select-sm cd-control" :disabled="!d.puede.configurar">
              <option v-for="n in d.catalogos.niveles" :key="n" :value="n">{{ n }}</option>
            </select>
          </label>
          <template v-if="d.puede.configurar">
            <div class="col-md-9"><input v-model="config.notas" class="form-control form-control-sm cd-control" maxlength="2000" required placeholder="Quién lo decidió y por qué (obligatorio)" aria-label="Notas de la versión nueva" /></div>
            <div class="col-md-3"><button type="submit" class="btn btn-sm btn-primary w-100" :disabled="guardando">Guardar versión nueva</button></div>
          </template>
        </form>
      </section>
    </template>
  </div>
</template>

<script>
import { ref, reactive, computed, onMounted } from "vue";
import axios from "axios";
import { BASE, ACCION, ESFUERZO, ORIGEN_NIVEL, SITUACION_PLAN, fechaHora, mensajeError } from "./controlTextos.js";

const POR_PAGINA = 25;

export default {
    name: "ControlPlan",
    emits: ["abrir"],
    setup() {
        const d = ref(null);
        const error = ref("");
        const aviso = ref("");
        const guardando = ref(false);
        const filtroEtapa = ref("");
        const filtroNivel = ref("");
        const filtroSituacion = ref("");
        const pagina = ref(1);
        const formas = reactive({});
        const config = reactive({ pesos: {}, umbrales: {}, escalamientos: {}, tope_desbloqueos: 1, notas: "" });

        const filtrados = computed(() => (d.value?.componentes || []).filter((c) =>
            (filtroEtapa.value === "" || String(c.etapa_id || 0) === filtroEtapa.value)
            && (filtroNivel.value === "" || (c.nivel || "sin") === filtroNivel.value)
            && (filtroSituacion.value === "" || c.situacion === filtroSituacion.value)
        ));
        const paginas = computed(() => Math.max(1, Math.ceil(filtrados.value.length / POR_PAGINA)));
        const paginaActual = computed(() => Math.min(pagina.value, paginas.value));
        const visibles = computed(() => filtrados.value.slice((paginaActual.value - 1) * POR_PAGINA, paginaActual.value * POR_PAGINA));
        const nombreEtapa = (id) => d.value.etapas.find((e) => e.id === id)?.nombre || "Sin información";

        function precargarConfig() {
            const c = d.value.config;
            config.pesos = { ...c.pesos };
            // En orden P0..P3: la base puede devolver las claves del JSON en otro orden.
            config.umbrales = Object.fromEntries(Object.keys(c.umbrales).sort().map((n) => [n, c.umbrales[n]]));
            config.escalamientos = { ...c.escalamientos };
            config.tope_desbloqueos = c.tope_desbloqueos;
            config.notas = "";
        }

        async function pedir() {
            const { data } = await axios.get(`${BASE}/plan`);
            d.value = data;
        }

        async function cargar() {
            error.value = "";
            try {
                await pedir();
                precargarConfig();
            } catch (e) {
                error.value = mensajeError(e, "No se pudo cargar el plan.");
            }
        }

        // Un rechazo conserva lo escrito.
        async function enviar(url, cuerpo, hecho, despues) {
            guardando.value = true;
            error.value = "";
            aviso.value = "";
            try {
                await axios.post(`${BASE}/priorizacion/${url}`, cuerpo);
                await pedir();
                despues?.();
                aviso.value = hecho;
            } catch (e) {
                error.value = mensajeError(e, "No se pudo guardar.");
            } finally {
                guardando.value = false;
            }
        }

        const confirmar = (c) => enviar(`componentes/${c.id}/etapa`, { etapa_id: c.etapa_sugerida_id }, `Área confirmada para ${c.nombre}.`);

        function abrirEtapa(e, abierto) {
            if (!abierto) return;
            formas[e.id] = {
                orden: e.orden, congelada: e.congelada, motivo_congelamiento: e.motivo_congelamiento || "",
                condiciones_avance: e.condiciones_avance || "", motivo: "",
            };
        }

        const guardarEtapa = (e) => {
            const f = formas[e.id];

            return enviar(`etapas/${e.id}`, { ...f, motivo_congelamiento: f.congelada ? f.motivo_congelamiento : null },
                `Área «${e.nombre}» guardada.`, () => { f.motivo = ""; });
        };

        const guardarConfig = () => enviar("configuracion", { ...config }, "Configuración guardada como versión nueva.", precargarConfig);

        onMounted(cargar);

        return {
            d, error, aviso, guardando, filtroEtapa, filtroNivel, filtroSituacion, pagina, paginas, paginaActual,
            filtrados, visibles, formas, config, cargar, confirmar, abrirEtapa, guardarEtapa, guardarConfig, nombreEtapa,
            fechaHora, ACCION, ESFUERZO, ORIGEN_NIVEL, SITUACION_PLAN,
        };
    },
};
</script>
