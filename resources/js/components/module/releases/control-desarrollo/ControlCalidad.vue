<template>
  <section class="cd-caja">
    <h3 class="cd-titulo">Evidencias y certificación</h3>

    <p v-if="error" class="text-danger small"><i class="bi bi-exclamation-triangle me-1"></i>{{ error }}</p>
    <p v-if="aviso" class="small" role="status"><i class="bi bi-check-circle me-1"></i>{{ aviso }}</p>
    <p v-if="!d" class="small cd-muted mb-0">
      <button v-if="error" type="button" class="btn btn-sm btn-link p-0" @click="cargar">Reintentar</button>
      <span v-else>Cargando…</span>
    </p>

    <template v-else>
      <dl class="cd-datos">
        <div><dt>Versión que se demuestra</dt><dd>{{ d.version_actual || 'Sin información' }}</dd></div>
        <div><dt>Cobertura de criterios</dt><dd>{{ medida(d.calculo && d.calculo.cobertura) }}</dd></div>
        <div><dt>Confianza (evidencia vigente)</dt><dd>{{ medida(d.calculo && d.calculo.confianza) }}</dd></div>
      </dl>

      <h4 class="h6 fw-bold mt-3">Certificaciones</h4>
      <p v-if="!d.certificaciones.length" class="small cd-muted mb-2">Ninguna versión certificada.</p>
      <ul v-else class="list-unstyled small mb-2">
        <li v-for="x in d.certificaciones" :key="x.id" class="py-1">
          <strong>{{ x.version }}</strong> —
          <i class="bi me-1" :class="CERTIFICACION[x.estado]?.icono"></i>{{ CERTIFICACION[x.estado]?.texto || x.estado }}
          <span class="cd-muted"> · {{ x.certificada_por }} · {{ fechaHora(x.certificada_at) }}<template v-if="x.commit"> · {{ x.commit }}</template></span>
          <div>{{ x.nota }}</div>
          <div v-if="x.revalidacion_at" class="cd-muted">
            {{ MOTIVO[x.revalidacion_motivo] }} ({{ fechaHora(x.revalidacion_at) }}): {{ x.revalidacion_detalle }}
          </div>
        </li>
      </ul>

      <form v-if="d.puede.certificar" class="row g-2 mb-2" @submit.prevent="certificar">
        <div class="col-md-3"><input v-model="cert.version" class="form-control form-control-sm cd-control" maxlength="60" placeholder="Versión" aria-label="Versión a certificar" required /></div>
        <div class="col-md-3"><input v-model="cert.commit" class="form-control form-control-sm cd-control" maxlength="40" placeholder="Commit (opcional)" aria-label="Commit" /></div>
        <div class="col-md-6"><input v-model="cert.nota" class="form-control form-control-sm cd-control" maxlength="2000" placeholder="Qué se aprueba (obligatorio)" aria-label="Nota de certificación" required /></div>
        <div class="col-12 d-flex flex-wrap gap-2 align-items-center">
          <label class="small mb-0"><input v-model="cert.confirmo" type="checkbox" class="me-1" />Revisé las evidencias y apruebo esta versión a mi nombre.</label>
          <button type="submit" class="btn btn-sm btn-primary" :disabled="guardando || !cert.confirmo"><i class="bi bi-patch-check me-1"></i>Certificar</button>
        </div>
      </form>

      <details v-if="d.puede.evaluar" class="mb-2">
        <summary class="small">Marcar para revalidación</summary>
        <form class="row g-2 mt-1" @submit.prevent="revalidar">
          <div class="col-md-3">
            <select v-model="rev.motivo" class="form-select form-select-sm cd-control" aria-label="Motivo" required>
              <option value="" disabled>— motivo —</option>
              <option v-for="m in d.catalogos.motivos" :key="m" :value="m">{{ MOTIVO[m] || m }}</option>
            </select>
          </div>
          <div class="col-md-5"><input v-model="rev.detalle" class="form-control form-control-sm cd-control" maxlength="2000" placeholder="Qué cambió (obligatorio)" aria-label="Detalle" required /></div>
          <div class="col-md-2"><input v-model="rev.version_nueva" class="form-control form-control-sm cd-control" maxlength="60" placeholder="Versión nueva" aria-label="Versión nueva" /></div>
          <div class="col-md-2"><button type="submit" class="btn btn-sm btn-outline-warning w-100" :disabled="guardando">Marcar</button></div>
        </form>
      </details>

      <h4 class="h6 fw-bold mt-3">Evidencias</h4>
      <p v-if="!d.evidencias.length" class="small cd-muted mb-2">Sin evidencias registradas.</p>
      <div v-else class="table-responsive">
        <table class="cd-tabla">
          <thead><tr><th>#</th><th>Tipo</th><th>Alcance y origen</th><th>Versión</th><th>Fecha</th><th>Vigencia</th></tr></thead>
          <tbody>
            <tr v-for="e in d.evidencias" :key="e.id">
              <td>{{ e.id }}</td>
              <td>{{ TIPO_EVIDENCIA[e.tipo] || e.tipo }}</td>
              <td>{{ e.alcance }}<div class="cd-muted">{{ e.origen }}<template v-if="e.referencia"> · {{ e.referencia }}</template> · {{ e.registrada_por || 'Sin información' }}</div></td>
              <td>{{ e.version }}<div v-if="e.commit" class="cd-muted">{{ e.commit }}</div></td>
              <td>{{ e.fecha }}</td>
              <td><i class="bi me-1" :class="VIGENCIA[e.vigencia].icono"></i>{{ VIGENCIA[e.vigencia].texto }}<div class="cd-muted">hasta {{ e.vigente_hasta }}</div></td>
            </tr>
          </tbody>
        </table>
      </div>

      <details v-if="d.puede.evaluar" class="mt-2">
        <summary class="small">Registrar evidencia</summary>
        <p class="small cd-muted mt-1 mb-1">Sin contraseñas, llaves ni datos personales: el texto se rechaza.</p>
        <form class="row g-2" @submit.prevent="registrar">
          <div class="col-md-3">
            <select v-model="nueva.tipo" class="form-select form-select-sm cd-control" aria-label="Tipo de evidencia" required>
              <option value="" disabled>— tipo —</option>
              <option v-for="t in d.catalogos.tipos_evidencia" :key="t" :value="t">{{ TIPO_EVIDENCIA[t] || t }}</option>
            </select>
          </div>
          <div class="col-md-3"><input v-model="nueva.version" class="form-control form-control-sm cd-control" maxlength="60" placeholder="Versión" aria-label="Versión" required /></div>
          <div class="col-md-2"><input v-model="nueva.commit" class="form-control form-control-sm cd-control" maxlength="40" placeholder="Commit (opcional)" aria-label="Commit" /></div>
          <label class="col-md-2 small mb-0">Obtenida<input v-model="nueva.fecha" type="date" class="form-control form-control-sm cd-control" required /></label>
          <label class="col-md-2 small mb-0">Vigente hasta<input v-model="nueva.vigente_hasta" type="date" class="form-control form-control-sm cd-control" required /></label>
          <div class="col-md-6"><input v-model="nueva.origen" class="form-control form-control-sm cd-control" maxlength="190" placeholder="Origen (de dónde sale)" aria-label="Origen" required /></div>
          <div class="col-md-6"><input v-model="nueva.referencia" class="form-control form-control-sm cd-control" maxlength="500" placeholder="Referencia (opcional)" aria-label="Referencia" /></div>
          <div class="col-md-10"><input v-model="nueva.alcance" class="form-control form-control-sm cd-control" maxlength="2000" placeholder="Alcance: qué demuestra y qué no" aria-label="Alcance" required /></div>
          <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100" :disabled="guardando">Registrar</button></div>
        </form>
      </details>

      <h4 class="h6 fw-bold mt-3">Criterios</h4>
      <p v-if="!d.calculo" class="small cd-muted mb-0">Sin información: no hay metodología activa.</p>
      <div v-else class="table-responsive">
        <table class="cd-tabla">
          <thead><tr><th>Criterio</th><th>Resultado</th><th>Evidencia</th></tr></thead>
          <tbody>
            <tr v-for="x in d.calculo.criterios" :key="x.clave">
              <td>{{ x.nombre }}<span v-if="x.bloqueante" class="cd-muted"> · bloqueante</span><div v-if="x.motivo || x.justificacion" class="cd-muted">{{ x.motivo || x.justificacion }}</div></td>
              <td>{{ RESULTADO[x.resultado] }}</td>
              <td>
                <template v-if="x.evidencia"><i class="bi me-1" :class="VIGENCIA[x.evidencia].icono"></i>{{ VIGENCIA[x.evidencia].texto }}</template>
                <span v-else class="cd-muted">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <details v-if="d.puede.evaluar && d.calculo" class="mt-2">
        <summary class="small">Calificar un criterio</summary>
        <form class="row g-2 mt-1" @submit.prevent="calificar">
          <div class="col-md-8">
            <select v-model="cal.criterio" class="form-select form-select-sm cd-control" aria-label="Criterio" required>
              <option value="" disabled>— criterio —</option>
              <option v-for="x in d.calculo.criterios" :key="x.clave" :value="x.clave">{{ x.nombre }}</option>
            </select>
          </div>
          <div class="col-md-4">
            <select v-model="cal.resultado" class="form-select form-select-sm cd-control" aria-label="Resultado" required>
              <option value="" disabled>— resultado —</option>
              <option v-for="r in d.catalogos.resultados" :key="r" :value="r">{{ RESULTADO[r] }}</option>
            </select>
          </div>
          <fieldset class="col-12 small">
            <legend class="small mb-1">Evidencias que lo respaldan («cumple» exige una vigente)</legend>
            <span v-if="!d.evidencias.length" class="cd-muted">Registre primero una evidencia.</span>
            <label v-for="e in d.evidencias" :key="e.id" class="me-3 mb-0">
              <input v-model="cal.evidencias" type="checkbox" :value="e.id" class="me-1" />#{{ e.id }} {{ e.version }} ({{ VIGENCIA[e.vigencia].texto.toLowerCase() }})
            </label>
          </fieldset>
          <div class="col-md-10"><input v-model="cal.justificacion" class="form-control form-control-sm cd-control" maxlength="2000" placeholder="Justificación (obligatoria en «no aplica»)" aria-label="Justificación" /></div>
          <div class="col-md-2"><button type="submit" class="btn btn-sm btn-primary w-100" :disabled="guardando">Guardar</button></div>
        </form>
      </details>
    </template>
  </section>
</template>

<script>
import { ref, reactive, onMounted } from "vue";
import axios from "axios";
import { BASE, CERTIFICACION, MOTIVO, RESULTADO, TIPO_EVIDENCIA, VIGENCIA, fechaHora, mensajeError } from "./controlTextos.js";

const vacios = {
    nueva: () => ({ tipo: "", version: "", commit: "", fecha: "", vigente_hasta: "", origen: "", referencia: "", alcance: "" }),
    cal: () => ({ criterio: "", resultado: "", justificacion: "", evidencias: [] }),
    rev: () => ({ motivo: "", detalle: "", version_nueva: "" }),
    cert: () => ({ version: "", commit: "", nota: "", confirmo: false }),
};

export default {
    name: "ControlCalidad",
    props: { id: { type: Number, required: true } },
    emits: ["cambio"],
    setup(props, { emit }) {
        const d = ref(null);
        const error = ref("");
        const aviso = ref("");
        const guardando = ref(false);
        const nueva = reactive(vacios.nueva());
        const cal = reactive(vacios.cal());
        const rev = reactive(vacios.rev());
        const cert = reactive(vacios.cert());

        async function cargar() {
            error.value = "";
            try {
                const { data } = await axios.get(`${BASE}/componentes/${props.id}/calidad`);
                d.value = data;
            } catch (e) {
                error.value = mensajeError(e, "No se pudieron cargar las evidencias.");
            }
        }

        // El formulario solo se limpia si el servidor aceptó: un rechazo conserva lo escrito.
        async function enviar(url, formulario, nombre, hecho) {
            guardando.value = true;
            error.value = "";
            aviso.value = "";
            try {
                await axios.post(`${BASE}/${url}`, { ...formulario });
                Object.assign(formulario, vacios[nombre]());
                await cargar();
                aviso.value = hecho;
                emit("cambio");
            } catch (e) {
                error.value = mensajeError(e, "No se pudo guardar.");
            } finally {
                guardando.value = false;
            }
        }

        const base = `evaluaciones/componentes/${props.id}`;
        const registrar = () => enviar(`${base}/evidencias`, nueva, "nueva", "Evidencia registrada.");
        const calificar = () => enviar(`${base}/criterios`, cal, "cal", "Calificación guardada.");
        const revalidar = () => enviar(`${base}/revalidacion`, rev, "rev", "Marcado: las certificaciones vigentes quedan pendientes.");
        const certificar = () => enviar(`certificaciones/componentes/${props.id}`, cert, "cert", "Versión certificada.");

        const medida = (m) => (m && m.estado === "calculado" ? `${m.porcentaje} %` : "Sin información");

        onMounted(cargar);

        return {
            d, error, aviso, guardando, nueva, cal, rev, cert, cargar, registrar, calificar, revalidar, certificar,
            medida, fechaHora, CERTIFICACION, MOTIVO, RESULTADO, TIPO_EVIDENCIA, VIGENCIA,
        };
    },
};
</script>
