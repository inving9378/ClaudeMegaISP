<template>
  <div class="talento-evidencia-config tc-wrap" :class="{ 'tc-dark': darkMode }">
    <!-- 30-nov-2026 (Irving): la potencia se lee de la ONU al cerrar; aquí se prende y se pone el límite. -->
    <div class="tc-card mb-3">
      <div class="tc-cardhead p-3">
        <h5 class="tc-h1 mb-0">Potencia de la ONU al cerrar</h5>
        <small class="text-muted">
          En los tipos de orden que piden «Lectura dBm» (los marcados abajo), el sistema le pregunta a SmartOLT
          cuánto recibe la ONU del cliente (bajada) y cuánto recibe la OLT de la ONU (subida). Si la bajada está por
          debajo de su límite, o arriba de -8 dBm, el técnico no puede cerrar: solo ve «fuera de lo permitido», sin números.
          La subida no frena el cierre: si sale fuera de su límite, la orden cierra y el supervisor recibe un aviso.
          Si no se puede leer la ONU, la orden se cierra «sin verificar» y espera al supervisor.
          Al cerrar, la ONU y la lectura que escribió el técnico se comparan contra lo que entrega su caja en el Mapa de Red;
          si se alejan más de la diferencia aceptada, se le avisa por la app y por WhatsApp al jefe directo del técnico,
          al supervisor de su área (en planta interna, que no tiene área, al supervisor de Mostrador) y a las personas elegidas abajo. También cuando la IA lee en la foto del medidor un número distinto al escrito.
        </small>
      </div>
      <div class="p-3 d-flex align-items-end flex-wrap gap-3">
        <div class="form-check form-switch mb-1">
          <input id="potencia-onu-activa" v-model="potencia.activa" class="form-check-input" type="checkbox" :disabled="potencia.cargando">
          <label class="form-check-label" for="potencia-onu-activa">Revisar la potencia al cerrar</label>
        </div>
        <div>
          <label class="form-label small mb-1" for="potencia-onu-limite">Bajada: lo menos que puede recibir la ONU (dBm)</label>
          <input id="potencia-onu-limite" v-model.number="potencia.limite_dbm" class="form-control form-control-sm"
                 type="number" step="0.1" min="-40" max="-8" style="width: 9rem" :disabled="potencia.cargando || !potencia.activa">
        </div>
        <div>
          <label class="form-label small mb-1" for="potencia-onu-limite-subida">Subida: debajo de esto, aviso al supervisor (dBm)</label>
          <input id="potencia-onu-limite-subida" v-model.number="potencia.limite_subida_dbm" class="form-control form-control-sm"
                 type="number" step="0.1" min="-40" max="-8" style="width: 9rem" :disabled="potencia.cargando || !potencia.activa">
        </div>
        <div>
          <label class="form-label small mb-1" for="potencia-tolerancia-caja">Diferencia aceptada contra la caja (dB)</label>
          <input id="potencia-tolerancia-caja" v-model.number="potencia.tolerancia_caja_db" class="form-control form-control-sm"
                 type="number" step="0.1" min="0" max="10" style="width: 9rem" :disabled="potencia.cargando || !potencia.activa">
        </div>
        <div style="min-width: 18rem; max-width: 28rem">
          <label class="form-label small mb-1">Avisar siempre a</label>
          <q-select v-model="potencia.avisar_a" :options="potencia.candidatos" option-value="id" option-label="nombre"
                    emit-value map-options multiple use-chips dense outlined :disable="potencia.cargando || !potencia.activa"
                    placeholder="Además del jefe y del supervisor (aquí va la dirección)" />
        </div>
        <button class="tc-btn tc-btn-primary" :disabled="potencia.cargando || potencia.guardando" @click="guardarPotencia">
          <i class="fas" :class="potencia.guardando ? 'fa-spinner fa-spin' : 'fa-save'"></i> Guardar
        </button>
        <span v-if="potencia.guardado" class="tc-status is-ok"><i class="fas fa-check me-1"></i>Guardado</span>
        <span v-if="potencia.error" class="text-danger small">{{ potencia.error }}</span>
      </div>
    </div>

    <!-- 30-nov-2026 (Irving): la foto oscura, tapada o movida no se guarda; el técnico la toma otra vez. -->
    <div class="tc-card mb-3">
      <div class="p-3 d-flex align-items-center flex-wrap gap-3">
        <div class="form-check form-switch mb-0">
          <input id="fotos-rechazar" v-model="fotos.rechazar" class="form-check-input" type="checkbox"
                 :disabled="fotos.cargando || fotos.guardando" @change="guardarFotos">
          <label class="form-check-label fw-semibold" for="fotos-rechazar">Rechazar al subir las fotos oscuras, tapadas o movidas</label>
        </div>
        <small class="text-muted">Al técnico le sale el motivo y «Tomar otra». No aplica a la firma del cliente.</small>
        <span v-if="fotos.guardado" class="tc-status is-ok"><i class="fas fa-check me-1"></i>Guardado</span>
        <span v-if="fotos.error" class="text-danger small">{{ fotos.error }}</span>
      </div>
    </div>

    <div class="tc-card">
      <!-- Encabezado -->
      <div class="tc-cardhead d-flex align-items-center justify-content-between flex-wrap gap-2 p-3">
        <div>
          <h5 class="tc-h1 mb-0">Matriz de evidencias obligatorias</h5>
          <small class="text-muted">
            Cada celda marcada exige esa evidencia para cerrar el tipo de OT correspondiente.
            Las reglas condicionales (ej: "solo si hubo cambio de equipo") no se muestran aquí.
          </small>
        </div>
        <span v-if="saving" class="tc-status is-warn ms-3">
          <i class="fas fa-spinner fa-spin me-1"></i>Guardando…
        </span>
        <span v-else-if="lastSaved" class="tc-status is-ok ms-3">
          <i class="fas fa-check me-1"></i>Guardado
        </span>
      </div>

      <div class="p-3">
        <!-- Skeleton / error -->
        <div v-if="loading" class="text-center py-5">
          <div class="spinner-border text-primary" role="status"></div>
          <div class="mt-2 text-muted">Cargando catálogo…</div>
        </div>

        <div v-else-if="errorMsg" class="alert alert-danger">
          <i class="fas fa-exclamation-triangle me-2"></i>{{ errorMsg }}
          <button class="tc-btn tc-btn-bad ms-3" @click="load">Reintentar</button>
        </div>

        <!-- Tabla principal -->
        <div v-else class="table-responsive">
          <table class="table table-bordered table-sm align-middle" style="min-width:760px">
            <thead class="table-dark">
              <tr>
                <th style="min-width:220px">Tipo de evidencia</th>
                <th
                  v-for="ot in otTypes"
                  :key="ot.id"
                  class="text-center"
                  style="min-width:110px"
                >
                  <div class="fw-semibold">{{ ot.name }}</div>
                  <div class="text-warning small">{{ ot.points }} pts</div>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="ev in evTypes" :key="ev.id">
                <!-- Nombre + badges -->
                <td>
                  <div class="fw-semibold text-dark">{{ ev.name }}</div>
                  <div class="d-flex flex-wrap gap-1 mt-1">
                    <span v-if="ev.es_lectura_dbm"        class="tc-status is-info">dBm</span>
                    <span v-if="ev.es_firma"              class="tc-status is-slate">Firma</span>
                    <span v-if="ev.permite_varias"        class="tc-status is-accent">Varias</span>
                    <span v-if="ev.requiere_justificacion" class="tc-status is-warn">Justif.</span>
                  </div>
                </td>
                <!-- Checkboxes -->
                <td
                  v-for="ot in otTypes"
                  :key="ot.id"
                  class="text-center"
                >
                  <div class="form-check d-flex justify-content-center mb-0">
                    <input
                      class="form-check-input"
                      type="checkbox"
                      style="width:1.2rem;height:1.2rem;cursor:pointer"
                      :checked="isRequired(ot.id, ev.id)"
                      :disabled="pendingKey === cellKey(ot.id, ev.id)"
                      @change="toggle(ot.id, ev.id, $event.target.checked)"
                    />
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Toast de error inline -->
        <div
          v-if="saveError"
          class="alert alert-danger alert-dismissible mt-2"
          role="alert"
        >
          <i class="fas fa-exclamation-circle me-2"></i>{{ saveError }}
          <button type="button" class="btn-close" @click="saveError = null"></button>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import axios from 'axios';
import { darkMode } from "../../../hook/appConfig.js";

export default {
  name: 'TalentoEvidenciaConfig',

  setup() {
    return { darkMode };
  },

  data() {
    return {
      loading:    true,
      errorMsg:   null,
      saving:     false,
      lastSaved:  false,
      saveError:  null,
      pendingKey: null,

      otTypes:      [],   // [{id, name, points}]
      evTypes:      [],   // [{id, name, permite_varias, ...}]
      // Set of "otId-evId" strings que están marcados como obligatorios
      requiredSet:  new Set(),

      potencia: { activa: true, limite_dbm: -26.7, limite_subida_dbm: -28, tolerancia_caja_db: 0.3, avisar_a: [], candidatos: [], cargando: true, guardando: false, guardado: false, error: null },
      fotos: { rechazar: true, cargando: true, guardando: false, guardado: false, error: null },
    };
  },

  mounted() {
    this.load();
    this.cargarPotencia();
    this.cargarFotos();
  },

  methods: {
    async cargarPotencia() {
      try {
        const { data } = await axios.get('/talento/api/config/potencia-onu');
        this.potencia.activa = !!data.activa;
        this.potencia.limite_dbm = data.limite_dbm;
        this.potencia.limite_subida_dbm = data.limite_subida_dbm;
        this.ponerAvisosPotencia(data);
      } catch (e) {
        this.potencia.error = e?.response?.data?.message ?? 'No se pudo leer la configuración de la potencia.';
      } finally {
        this.potencia.cargando = false;
      }
    },

    // 14-dic-2026: diferencia aceptada contra la caja y a quién se le avisa siempre.
    ponerAvisosPotencia(data) {
      this.potencia.tolerancia_caja_db = data.tolerancia_caja_db;
      this.potencia.avisar_a = data.avisar_a || [];
      this.potencia.candidatos = data.candidatos || [];
    },

    async cargarFotos() {
      try {
        const { data } = await axios.get('/talento/api/config/fotos-evidencia');
        this.fotos.rechazar = !!data.rechazar;
      } catch (e) {
        this.fotos.error = 'No se pudo leer la configuración de las fotos.';
      } finally {
        this.fotos.cargando = false;
      }
    },

    async guardarFotos() {
      this.fotos.guardando = true;
      this.fotos.guardado = false;
      this.fotos.error = null;
      try {
        const { data } = await axios.put('/talento/api/config/fotos-evidencia', { rechazar: this.fotos.rechazar });
        this.fotos.rechazar = !!data.rechazar;
        this.fotos.guardado = true;
        setTimeout(() => { this.fotos.guardado = false; }, 2500);
      } catch (e) {
        this.fotos.rechazar = !this.fotos.rechazar;
        this.fotos.error = e?.response?.data?.message ?? 'No se pudo guardar.';
      } finally {
        this.fotos.guardando = false;
      }
    },

    async guardarPotencia() {
      this.potencia.guardando = true;
      this.potencia.guardado = false;
      this.potencia.error = null;
      try {
        const { data } = await axios.put('/talento/api/config/potencia-onu', {
          activa: this.potencia.activa,
          limite_dbm: this.potencia.limite_dbm,
          limite_subida_dbm: this.potencia.limite_subida_dbm,
          tolerancia_caja_db: this.potencia.tolerancia_caja_db,
          avisar_a: this.potencia.avisar_a,
        });
        this.potencia.activa = !!data.activa;
        this.potencia.limite_dbm = data.limite_dbm;
        this.potencia.limite_subida_dbm = data.limite_subida_dbm;
        this.ponerAvisosPotencia(data);
        this.potencia.guardado = true;
        setTimeout(() => { this.potencia.guardado = false; }, 2500);
      } catch (e) {
        const errores = e?.response?.data?.errors;
        this.potencia.error = errores?.tolerancia_caja_db
          ? 'La diferencia contra la caja va de 0 a 10 dB.'
          : errores?.limite_dbm || errores?.limite_subida_dbm
          ? 'Los límites van de -40 a -8 dBm.'
          : (e?.response?.data?.message ?? 'No se pudo guardar.');
      } finally {
        this.potencia.guardando = false;
      }
    },

    async load() {
      this.loading  = true;
      this.errorMsg = null;
      try {
        const res = await axios.get('/talento/api/config/evidencias');
        this.otTypes = res.data?.ot_types ?? [];
        this.evTypes = res.data?.ev_types ?? [];

        const reqs = res.data?.requirements ?? [];
        this.requiredSet = new Set(
          reqs.map(r => this.cellKey(r.ot_type_id, r.evidence_type_id))
        );
      } catch (e) {
        this.errorMsg = e?.response?.data?.message ?? 'No se pudo cargar el catálogo.';
      } finally {
        this.loading = false;
      }
    },

    cellKey(otId, evId) {
      return `${otId}-${evId}`;
    },

    isRequired(otId, evId) {
      return this.requiredSet.has(this.cellKey(otId, evId));
    },

    async toggle(otId, evId, checked) {
      const key = this.cellKey(otId, evId);
      this.pendingKey = key;
      this.saving     = true;
      this.lastSaved  = false;
      this.saveError  = null;

      // Optimistic update
      if (checked) {
        this.requiredSet.add(key);
      } else {
        this.requiredSet.delete(key);
      }
      // trigger reactivity (Set no es reactivo de forma nativa en Vue 2; forzamos)
      this.requiredSet = new Set(this.requiredSet);

      try {
        await axios.post('/talento/api/config/evidencias/toggle', {
          work_order_type_id: otId,
          evidence_type_id:   evId,
          obligatoria:        checked,
        });
        this.lastSaved = true;
        setTimeout(() => { this.lastSaved = false; }, 2500);
      } catch (e) {
        // Revertir
        if (checked) {
          this.requiredSet.delete(key);
        } else {
          this.requiredSet.add(key);
        }
        this.requiredSet = new Set(this.requiredSet);

        const msg = e?.response?.data?.message ?? 'Error al guardar.';
        this.saveError = msg;
      } finally {
        this.saving     = false;
        this.pendingKey = null;
      }
    },
  },
};
</script>
