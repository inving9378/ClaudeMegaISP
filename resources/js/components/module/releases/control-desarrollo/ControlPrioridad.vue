<template>
  <!-- #2206 — prioridad de un componente: la explicación reproduce el puntaje; lo que falta se declara. -->
  <section class="cd-caja">
    <h3 class="cd-titulo">Prioridad</h3>

    <p v-if="error" class="text-danger small"><i class="bi bi-exclamation-triangle me-1"></i>{{ error }}</p>
    <p v-if="aviso" class="small" role="status"><i class="bi bi-check-circle me-1"></i>{{ aviso }}</p>
    <p v-if="!d" class="small cd-muted mb-0">
      <button v-if="error" type="button" class="btn btn-sm btn-link p-0" @click="cargar">Reintentar</button>
      <span v-else>Cargando…</span>
    </p>

    <template v-else>
      <dl class="cd-datos">
        <div>
          <dt>Prioridad</dt>
          <dd>
            <template v-if="r.nivel">
              <strong>{{ r.nivel }}</strong> <span class="cd-muted">por {{ ORIGEN_NIVEL[r.origen_nivel] }}</span>
              <span v-if="r.provisional"><i class="bi bi-hourglass ms-1 me-1"></i>provisional</span>
            </template>
            <template v-else>Sin información</template>
          </dd>
        </div>
        <div><dt>Puntaje</dt><dd>{{ r.puntaje === null ? 'Sin información' : `${r.puntaje} de 100 (máximo posible ${r.puntaje_maximo})` }}</dd></div>
        <div><dt>Esfuerzo (aparte del puntaje)</dt><dd>{{ ESFUERZO[r.esfuerzo] }}</dd></div>
        <div><dt>Configuración</dt><dd>Versión {{ r.config_version }}</dd></div>
      </dl>

      <details class="mt-2">
        <summary class="small">Cómo se calcula</summary>
        <ul class="small mt-1 mb-0"><li v-for="(linea, i) in r.explicacion" :key="i">{{ linea }}</li></ul>
      </details>

      <div v-if="d.puede.priorizar" class="d-flex flex-wrap gap-2 align-items-center mt-3">
        <label class="small mb-0" :for="`cd-etapa-${id}`">Área del plan</label>
        <select :id="`cd-etapa-${id}`" class="form-select form-select-sm w-auto cd-control" :value="d.etapa_id || ''" :disabled="guardando" @change="asignarEtapa($event.target.value)">
          <option value="">Sin confirmar</option>
          <option v-for="e in d.etapas" :key="e.id" :value="e.id">{{ e.nombre }}{{ e.congelada ? ' (congelada)' : '' }}</option>
        </select>
      </div>
      <p v-else class="small cd-muted mt-2 mb-0">Área del plan: {{ nombreEtapa || 'Sin confirmar' }}</p>

      <details v-if="d.puede.priorizar" class="mt-2">
        <summary class="small">Calificar o ajustar la prioridad</summary>
        <p class="small cd-muted mt-1 mb-1">
          Cada registro reemplaza al anterior, que queda en el historial. Lo que se deje «sin calificar» se declara sin dato.
          Sin contraseñas, llaves ni datos personales.
        </p>
        <form class="row g-2" @submit.prevent="calificar">
          <template v-for="clave in d.catalogos.declarables" :key="clave">
            <label class="col-md-4 small mb-0">{{ d.catalogos.factores[clave] }}
              <select v-model="f.factores[clave].nivel" class="form-select form-select-sm cd-control">
                <option value="">Sin calificar</option>
                <option v-for="n in d.catalogos.escala" :key="n" :value="n">{{ ESCALA[n] }}</option>
              </select>
            </label>
            <div class="col-md-8 align-self-end">
              <input v-model="f.factores[clave].justificacion" class="form-control form-control-sm cd-control" maxlength="1000"
                     :required="!!f.factores[clave].nivel" :disabled="!f.factores[clave].nivel"
                     placeholder="Por qué (obligatorio si se califica)" :aria-label="`Justificación de ${d.catalogos.factores[clave]}`" />
            </div>
          </template>

          <fieldset class="col-12">
            <legend class="small mb-1">Escalamientos (ganan al puntaje)</legend>
            <div v-for="(nombre, clave) in d.catalogos.escalamientos" :key="clave" class="row g-2 mb-1">
              <label class="col-md-4 small mb-0"><input v-model="f.escalamientos[clave].activo" type="checkbox" class="me-1" />{{ nombre }}</label>
              <div class="col-md-8">
                <input v-if="f.escalamientos[clave].activo" v-model="f.escalamientos[clave].texto" class="form-control form-control-sm cd-control"
                       maxlength="1000" required placeholder="Qué lo demuestra (obligatorio)" :aria-label="`Justificación de ${nombre}`" />
              </div>
            </div>
          </fieldset>

          <label class="col-md-3 small mb-0">Esfuerzo
            <select v-model="f.esfuerzo" class="form-select form-select-sm cd-control">
              <option v-for="e in d.catalogos.esfuerzos" :key="e" :value="e">{{ ESFUERZO[e] }}</option>
            </select>
          </label>
          <label class="col-md-3 small mb-0">Ajuste manual
            <select v-model="f.ajuste_nivel" class="form-select form-select-sm cd-control">
              <option value="">Sin ajuste</option>
              <option v-for="n in d.catalogos.niveles" :key="n" :value="n">{{ n }}</option>
            </select>
          </label>
          <div class="col-md-4 align-self-end">
            <input v-model="f.motivo" class="form-control form-control-sm cd-control" maxlength="1000" required
                   placeholder="Motivo (obligatorio)" aria-label="Motivo" />
          </div>
          <div class="col-md-2 align-self-end">
            <button type="submit" class="btn btn-sm btn-primary w-100" :disabled="guardando || f.motivo.trim().length < 3">Guardar</button>
          </div>
        </form>
      </details>

      <h4 class="h6 fw-bold mt-3">Historial de calificaciones</h4>
      <p v-if="!d.historial.length" class="small cd-muted mb-0">Nadie la ha calificado.</p>
      <ul v-else class="list-unstyled small mb-0">
        <li v-for="h in d.historial" :key="h.id" class="py-1">
          <span class="cd-muted">{{ fechaHora(h.fecha) }} · {{ h.usuario || 'Sin información' }} · configuración {{ h.config_version }}</span>
          — {{ h.nivel || 'Sin información' }}<template v-if="h.puntaje !== null"> ({{ h.puntaje }})</template><template v-if="h.ajuste_nivel">, ajuste a {{ h.ajuste_nivel }}</template>.
          {{ h.motivo }}
        </li>
      </ul>
    </template>
  </section>
</template>

<script>
import { ref, reactive, computed, onMounted } from "vue";
import axios from "axios";
import { BASE, ESCALA, ESFUERZO, ORIGEN_NIVEL, fechaHora, mensajeError } from "./controlTextos.js";

export default {
    name: "ControlPrioridad",
    props: { id: { type: Number, required: true } },
    emits: ["cambio"],
    setup(props, { emit }) {
        const d = ref(null);
        const error = ref("");
        const aviso = ref("");
        const guardando = ref(false);
        const f = reactive({ factores: {}, escalamientos: {}, esfuerzo: "sin_informacion", ajuste_nivel: "", motivo: "" });

        const r = computed(() => d.value?.calculo);
        const nombreEtapa = computed(() => d.value?.etapas.find((e) => e.id === d.value.etapa_id)?.nombre);

        // El formulario parte de lo vigente: registrar reemplaza la calificación completa.
        function precargar() {
            const v = d.value.declarado || {};
            d.value.catalogos.declarables.forEach((k) => {
                f.factores[k] = { nivel: v.factores?.[k]?.nivel || "", justificacion: v.factores?.[k]?.justificacion || "" };
            });
            Object.keys(d.value.catalogos.escalamientos).forEach((k) => {
                f.escalamientos[k] = { activo: !!v.escalamientos?.[k], texto: v.escalamientos?.[k] || "" };
            });
            f.esfuerzo = v.esfuerzo || "sin_informacion";
            f.ajuste_nivel = v.ajuste_nivel || "";
            f.motivo = "";
        }

        async function pedir() {
            const { data } = await axios.get(`${BASE}/componentes/${props.id}/prioridad`);
            d.value = data;
        }

        // Al cargar, los datos y el formulario se llenan en el MISMO turno: si `d` se asigna y el formulario se
        // llena después de un await, Vue pinta en medio y el formulario lee f.factores[clave].nivel sin crear
        // («Cannot read properties of undefined (reading 'nivel')» tumbaba toda la pestaña).
        async function cargar() {
            error.value = "";
            try {
                const { data } = await axios.get(`${BASE}/componentes/${props.id}/prioridad`);
                d.value = data;
                precargar();
            } catch (e) {
                error.value = mensajeError(e, "No se pudo cargar la prioridad.");
            }
        }

        // Un rechazo conserva lo escrito.
        async function enviar(accion, hecho, despues) {
            guardando.value = true;
            error.value = "";
            aviso.value = "";
            try {
                await accion();
                await pedir();
                despues?.();
                aviso.value = hecho;
                emit("cambio");
            } catch (e) {
                error.value = mensajeError(e, "No se pudo guardar.");
            } finally {
                guardando.value = false;
            }
        }

        const calificar = () => {
            const factores = {};
            Object.entries(f.factores).forEach(([k, v]) => {
                if (v.nivel) factores[k] = { nivel: v.nivel, justificacion: v.justificacion.trim() };
            });
            const escalamientos = {};
            Object.entries(f.escalamientos).forEach(([k, v]) => {
                if (v.activo) escalamientos[k] = v.texto.trim();
            });

            return enviar(() => axios.post(`${BASE}/priorizacion/componentes/${props.id}`, {
                factores, escalamientos, esfuerzo: f.esfuerzo, ajuste_nivel: f.ajuste_nivel || null, motivo: f.motivo.trim(),
            }), "Calificación guardada.", precargar);
        };

        const asignarEtapa = (valor) => enviar(
            () => axios.post(`${BASE}/priorizacion/componentes/${props.id}/etapa`, { etapa_id: valor ? Number(valor) : null }),
            "Área del plan guardada."
        );

        onMounted(cargar);

        return {
            d, r, f, error, aviso, guardando, nombreEtapa, cargar, calificar, asignarEtapa, fechaHora,
            ESCALA, ESFUERZO, ORIGEN_NIVEL,
        };
    },
};
</script>
