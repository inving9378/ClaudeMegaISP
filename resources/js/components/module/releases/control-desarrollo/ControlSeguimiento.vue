<template>
  <!-- #2207 — hallazgos y deuda técnica del componente. Nada crea una tarea sin la aprobación de una persona. -->
  <section class="cd-caja">
    <h3 class="cd-titulo">Hallazgos y deuda técnica</h3>

    <p v-if="error" class="text-danger small"><i class="bi bi-exclamation-triangle me-1"></i>{{ error }}</p>
    <p v-if="aviso" class="small" role="status"><i class="bi bi-check-circle me-1"></i>{{ aviso }}</p>
    <p v-if="!d" class="small cd-muted mb-0">
      <button v-if="error" type="button" class="btn btn-sm btn-link p-0" @click="cargar">Reintentar</button>
      <span v-else>Cargando…</span>
    </p>

    <template v-else>
      <template v-for="g in GRUPOS" :key="g.tipo">
        <h4 class="h6 fw-bold mt-3">{{ g.titulo }} ({{ d.totales[g.tipo] }})</h4>
        <p v-if="!d[g.tipo].length" class="small cd-muted mb-1">Sin registros.</p>
        <p v-else-if="d.totales[g.tipo] > d[g.tipo].length" class="small cd-muted mb-1">Se muestran {{ d[g.tipo].length }}, los abiertos primero.</p>

        <article v-for="r in d[g.tipo]" :key="r.id" class="border-top py-2 small" style="border-color: var(--cd-line) !important">
          <div class="d-flex flex-wrap gap-2 align-items-center">
            <strong>#{{ r.id }} · {{ r.titulo }}</strong>
            <span class="cd-etiqueta"><i class="bi me-1" :class="REGISTRO[r.estado]?.icono"></i>{{ REGISTRO[r.estado]?.texto || r.estado }}</span>
            <span class="cd-etiqueta">Severidad: {{ estado(r.severidad) }}</span>
            <span v-if="r.bloqueo" class="cd-etiqueta"><i class="bi bi-slash-circle me-1"></i>Bloqueo</span>
          </div>
          <div style="white-space: pre-line">{{ r.detalle }}</div>
          <div class="cd-muted">{{ r.registrado_por || 'Sin información' }} · {{ fechaHora(r.fecha) }}<template v-if="r.finding_id"> · del hallazgo #{{ r.finding_id }}</template></div>
          <div v-if="r.bloqueo_motivo" class="cd-muted">Motivo del bloqueo: {{ r.bloqueo_motivo }}</div>
          <div>
            Tarea:
            <template v-if="r.tarea">
              <a :href="`/roadmap/item/${r.tarea.id}`" target="_blank" rel="noopener">#{{ r.tarea.id }}</a>
              {{ r.tarea.title }} ({{ (r.tarea.estado_aprobacion || 'sin información').replace(/_/g, ' ') }})
            </template>
            <span v-else class="cd-muted">sin tarea ligada</span>
          </div>
          <div v-if="r.resolucion" class="cd-muted">{{ r.resolucion }}<template v-if="r.evidencia_id"> · evidencia #{{ r.evidencia_id }}</template></div>

          <div v-if="r.propuesta" class="mt-1">
            <i class="bi bi-hourglass-split me-1"></i>Propuesta esperando aprobación:
            <template v-if="r.propuesta.accion === 'crear'">crear la tarea «{{ r.propuesta.titulo }}» (nivel {{ r.propuesta.nivel }})</template>
            <template v-else>vincular la tarea #{{ r.propuesta.item_id }}</template>
            <template v-if="d.puede.priorizar">
              <button type="button" class="btn btn-sm btn-success ms-2" :disabled="guardando" @click="aprobar(g.tipo, r)"><i class="bi bi-check-lg me-1"></i>Aprobar</button>
              <button type="button" class="btn btn-sm btn-outline-secondary ms-1" :disabled="guardando" @click="abrir(g.tipo, r, 'rechazo')">Rechazar</button>
            </template>
          </div>

          <div v-if="r.estado === 'abierto'" class="d-flex flex-wrap gap-1 mt-1">
            <template v-if="d.puede.evaluar">
              <button v-if="!r.propuesta" type="button" class="btn btn-sm btn-outline-primary" @click="abrir(g.tipo, r, 'propuesta')">Proponer tarea</button>
              <button type="button" class="btn btn-sm btn-outline-warning" @click="abrir(g.tipo, r, 'bloqueo')">{{ r.bloqueo ? 'Quitar bloqueo' : 'Marcar bloqueo' }}</button>
              <button type="button" class="btn btn-sm btn-outline-success" @click="abrir(g.tipo, r, 'resolucion')">Resolver</button>
            </template>
            <button v-if="d.puede.priorizar" type="button" class="btn btn-sm btn-outline-secondary" @click="abrir(g.tipo, r, 'descarte')">Descartar</button>
          </div>

          <form v-if="activo && activo.tipo === g.tipo && activo.id === r.id" class="row g-2 mt-1" @submit.prevent="confirmar(r)">
            <template v-if="activo.accion === 'propuesta'">
              <div class="col-md-3">
                <select v-model="f.accion" class="form-select form-select-sm cd-control" aria-label="Qué se propone">
                  <option value="crear">Crear una tarea nueva</option>
                  <option value="vincular">Vincular una existente</option>
                </select>
              </div>
              <template v-if="f.accion === 'crear'">
                <div class="col-md-5"><input v-model="f.titulo" class="form-control form-control-sm cd-control" maxlength="190" placeholder="Título de la tarea (si se deja vacío, el del registro)" aria-label="Título de la tarea" /></div>
                <div class="col-md-2">
                  <select v-model="f.nivel" class="form-select form-select-sm cd-control" aria-label="Nivel de riesgo">
                    <option value="B">Nivel B</option><option value="C">Nivel C</option>
                  </select>
                </div>
              </template>
              <div v-else class="col-md-7"><input v-model.number="f.item_id" type="number" min="1" class="form-control form-control-sm cd-control" placeholder="Número de la tarea" aria-label="Número de la tarea" required /></div>
            </template>
            <template v-else>
              <div v-if="activo.accion === 'resolucion'" class="col-md-3">
                <input v-model.number="f.evidencia_id" type="number" min="1" class="form-control form-control-sm cd-control" placeholder="# de evidencia vigente" aria-label="Número de evidencia vigente" required />
              </div>
              <div :class="activo.accion === 'resolucion' ? 'col-md-7' : 'col-md-10'">
                <input v-model="f.texto" class="form-control form-control-sm cd-control" maxlength="2000" :placeholder="PIDE[activo.accion]" :aria-label="PIDE[activo.accion]" required />
              </div>
            </template>
            <div class="col-md-2 d-flex gap-1">
              <button type="submit" class="btn btn-sm btn-primary flex-grow-1" :disabled="guardando">Enviar</button>
              <button type="button" class="btn btn-sm btn-outline-secondary" aria-label="Cancelar" @click="activo = null"><i class="bi bi-x-lg"></i></button>
            </div>
          </form>
        </article>
      </template>

      <template v-if="d.puede.evaluar">
        <details class="mt-3">
          <summary class="small">Registrar hallazgo o deuda</summary>
          <p class="small cd-muted mt-1 mb-1">Sin contraseñas, llaves ni datos personales: el texto se rechaza.</p>
          <form class="row g-2" @submit.prevent="registrar">
            <div class="col-md-2">
              <select v-model="nuevo.tipo" class="form-select form-select-sm cd-control" aria-label="Clase">
                <option value="hallazgos">Hallazgo</option><option value="deudas">Deuda técnica</option>
              </select>
            </div>
            <div class="col-md-8"><input v-model="nuevo.titulo" class="form-control form-control-sm cd-control" minlength="5" maxlength="190" placeholder="Título" aria-label="Título" required /></div>
            <div class="col-md-2">
              <select v-model="nuevo.severidad" class="form-select form-select-sm cd-control" aria-label="Severidad">
                <option v-for="s in d.catalogos.severidades" :key="s" :value="s">{{ estado(s) }}</option>
              </select>
            </div>
            <div class="col-12"><textarea v-model="nuevo.detalle" class="form-control form-control-sm cd-control" rows="2" maxlength="4000" placeholder="Detalle (obligatorio)" aria-label="Detalle" required></textarea></div>
            <div v-if="nuevo.tipo === 'deudas'" class="col-md-4"><input v-model.number="nuevo.finding_id" type="number" min="1" class="form-control form-control-sm cd-control" placeholder="# de hallazgo de origen (opcional)" aria-label="Hallazgo de origen" /></div>
            <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100" :disabled="guardando">Registrar</button></div>
          </form>
        </details>

        <details class="mt-2">
          <summary class="small">Solicitar auditoría o revisión humana</summary>
          <p class="small cd-muted mt-1 mb-1">Queda anotado en el historial; no lanza nada automático. La revalidación se marca en «Evidencias y certificación».</p>
          <form class="row g-2" @submit.prevent="solicitar">
            <div class="col-md-3">
              <select v-model="pedido.tipo" class="form-select form-select-sm cd-control" aria-label="Qué se solicita" required>
                <option value="" disabled>— qué se pide —</option>
                <option v-for="s in d.catalogos.solicitudes" :key="s" :value="s">{{ SOLICITUD[s] || s }}</option>
              </select>
            </div>
            <div class="col-md-7"><input v-model="pedido.motivo" class="form-control form-control-sm cd-control" maxlength="2000" placeholder="Motivo (obligatorio)" aria-label="Motivo" required /></div>
            <div class="col-md-2"><button type="submit" class="btn btn-sm btn-outline-primary w-100" :disabled="guardando">Solicitar</button></div>
          </form>
        </details>
      </template>
    </template>
  </section>
</template>

<script>
import { ref, reactive, onMounted } from "vue";
import axios from "axios";
import { BASE, REGISTRO, SOLICITUD, estado, fechaHora, mensajeError } from "./controlTextos.js";

const GRUPOS = [{ tipo: "hallazgos", titulo: "Hallazgos" }, { tipo: "deudas", titulo: "Deuda técnica" }];
const PIDE = {
    rechazo: "Motivo del rechazo", bloqueo: "Motivo (obligatorio)",
    resolucion: "Qué se resolvió", descarte: "Motivo del descarte",
};
const vacioNuevo = () => ({ tipo: "hallazgos", titulo: "", detalle: "", severidad: "sin_informacion", finding_id: "" });

export default {
    name: "ControlSeguimiento",
    props: { id: { type: Number, required: true } },
    emits: ["cambio"],
    setup(props, { emit }) {
        const d = ref(null);
        const error = ref("");
        const aviso = ref("");
        const guardando = ref(false);
        const activo = ref(null);
        const f = reactive({});
        const nuevo = reactive(vacioNuevo());
        const pedido = reactive({ tipo: "", motivo: "" });

        async function cargar() {
            error.value = "";
            try {
                const { data } = await axios.get(`${BASE}/componentes/${props.id}/seguimiento`);
                d.value = data;
            } catch (e) {
                error.value = mensajeError(e, "No se pudieron cargar los hallazgos.");
            }
        }

        // Un rechazo conserva lo escrito.
        async function enviar(url, cuerpo, hecho, limpiar) {
            guardando.value = true;
            error.value = "";
            aviso.value = "";
            try {
                const { data } = await axios.post(`${BASE}/${url}`, cuerpo);
                limpiar?.();
                await cargar();
                aviso.value = typeof hecho === "function" ? hecho(data) : hecho;
                emit("cambio");
            } catch (e) {
                error.value = mensajeError(e, "No se pudo guardar.");
            } finally {
                guardando.value = false;
            }
        }

        function abrir(tipo, r, accion) {
            activo.value = { tipo, id: r.id, accion };
            Object.assign(f, { accion: "crear", titulo: "", nivel: "B", item_id: "", evidencia_id: "", texto: "" });
        }

        function confirmar(r) {
            const { tipo, id, accion } = activo.value;
            const cuerpo = {
                propuesta: () => (f.accion === "crear"
                    ? { accion: "crear", titulo: f.titulo.trim() || null, nivel: f.nivel }
                    : { accion: "vincular", item_id: f.item_id }),
                bloqueo: () => ({ bloqueo: !r.bloqueo, motivo: f.texto }),
                resolucion: () => ({ evidencia_id: f.evidencia_id, nota: f.texto }),
                rechazo: () => ({ motivo: f.texto }),
                descarte: () => ({ motivo: f.texto }),
            }[accion]();
            const grupo = ["rechazo", "descarte"].includes(accion) ? "priorizacion" : "evaluaciones";
            enviar(`${grupo}/${tipo}/${id}/${accion}`, cuerpo, "Guardado.", () => { activo.value = null; });
        }

        function aprobar(tipo, r) {
            const que = r.propuesta.accion === "crear"
                ? "crear la tarea (nacerá sin aprobar)"
                : `vincular la tarea #${r.propuesta.item_id}`;
            if (!window.confirm(`¿Aprobar ${que}?`)) return;
            enviar(`priorizacion/${tipo}/${r.id}/aprobacion`, { confirmo: true },
                (x) => (x.creada ? `Se creó la tarea #${x.item_id}, pendiente de aprobación.` : `Quedó ligada la tarea #${x.item_id}.`));
        }

        const registrar = () => {
            const { tipo, finding_id: origen, ...datos } = nuevo;
            if (tipo === "deudas" && origen) datos.finding_id = origen;
            enviar(`evaluaciones/componentes/${props.id}/${tipo}`, datos,
                (x) => (x.nuevo ? "Registrado." : `Ya existía como #${x.id}: no se duplicó.`),
                () => Object.assign(nuevo, vacioNuevo()));
        };

        const solicitar = () => enviar(`evaluaciones/componentes/${props.id}/solicitud`, { ...pedido },
            "Solicitud anotada en el historial.", () => Object.assign(pedido, { tipo: "", motivo: "" }));

        onMounted(cargar);

        return {
            d, error, aviso, guardando, activo, f, nuevo, pedido, cargar, abrir, confirmar, aprobar, registrar,
            solicitar, estado, fechaHora, GRUPOS, PIDE, REGISTRO, SOLICITUD,
        };
    },
};
</script>
