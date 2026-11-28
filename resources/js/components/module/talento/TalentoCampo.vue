<template>
  <div class="talento-campo tc-wrap" :class="{ 'tc-dark': darkMode }">

    <!-- LIST VIEW -->
    <template v-if="!selectedOrderId">
      <div class="tc-card">
        <div class="tc-cardhead d-flex align-items-center justify-content-between flex-wrap gap-2 p-3">
          <h5 class="tc-h1 mb-0"><i class="fa fa-hard-hat me-2 text-primary"></i>Órdenes de Campo</h5>
          <button v-if="colaboradorId && puedeCrear" @click="showCrearModal = true" class="tc-btn tc-btn-ok">
            <i class="fa fa-plus me-1"></i> Nuevo flujo
          </button>
        </div>

        <div class="p-3">
          <div class="row g-2 mb-3">
            <div class="col-md-3">
              <input v-model="filters.search" @input="debounce" type="text"
                     class="form-control form-control-sm" placeholder="Buscar técnico o cliente…">
            </div>
            <div class="col-md-2">
              <select v-model="filters.status" @change="load" class="form-select form-select-sm tc-select">
                <option value="">Todos los estados</option>
                <option value="in_progress">En curso</option>
                <option value="completed">Completada</option>
                <option value="validated">Validada</option>
                <option value="pending_activation">Pend. Activación</option>
                <option value="active">Activa</option>
                <option value="survey_pending">Pend. Encuesta</option>
              </select>
            </div>
          </div>

          <div v-if="loading" class="text-center py-5"><div class="spinner-border text-primary"></div></div>
          <div v-else class="table-responsive">
            <table class="table table-hover table-sm align-middle">
              <thead class="table-light">
                <tr>
                  <th>OT#</th>
                  <th>Técnico</th>
                  <th>Tipo</th>
                  <th>Agendada</th>
                  <th>Estado</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="o in orders" :key="o.id">
                  <td class="text-muted small">{{ o.id }}</td>
                  <td class="small fw-semibold">{{ o.colaborador?.user?.name }}</td>
                  <td class="small">{{ o.type?.name }}</td>
                  <td class="small">{{ fechaAgenda(o.scheduled_at) }}</td>
                  <td><span class="tc-status" :class="statusColor(o.status)">{{ statusLabel(o.status) }}</span></td>
                  <td>
                    <button @click="openOrder(o.id)" class="tc-btn tc-btn-info btn-xs">
                      <i class="fa fa-bolt me-1"></i>Ver flujo
                    </button>
                  </td>
                </tr>
                <tr v-if="!orders.length">
                  <td colspan="6" class="text-center text-muted py-4">Sin órdenes de campo.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </template>

    <!-- FIELD FLOW DETAIL VIEW -->
    <template v-else>
      <div class="d-flex align-items-center gap-3 mb-3">
        <button @click="selectedOrderId=null; flow=null" class="tc-btn tc-btn-seg btn-sm">
          <i class="fa fa-arrow-left me-1"></i>Volver
        </button>
        <h5 class="mb-0">
          OT #{{ flow?.order?.id }} — {{ flow?.order?.type?.name }}
          <span class="ms-2 tc-status" :class="statusColor(flow?.order?.status)">{{ statusLabel(flow?.order?.status) }}</span>
        </h5>
      </div>

      <div v-if="loadingFlow" class="text-center py-5"><div class="spinner-border text-primary"></div></div>
      <template v-else-if="flow">

        <!-- Colaborador + info rápida -->
        <div class="row g-3 mb-4">
          <div class="col-md-6">
            <div class="tc-card p-3">
              <div class="d-flex gap-3 align-items-center">
                <i class="fa fa-id-badge fa-2x text-primary"></i>
                <div>
                  <div class="fw-bold">{{ flow.order?.colaborador?.user?.name }}</div>
                  <div class="small text-muted">
                    Agendada: {{ fechaAgenda(flow.order?.scheduled_at) }}
                    <span v-if="flow.order?.modem_sn" class="ms-3">SN: <code>{{ flow.order.modem_sn }}</code></span>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <!-- Progress stepper -->
          <div class="col-md-6">
            <div class="d-flex align-items-center justify-content-between gap-1 pt-2">
              <div v-for="(step, i) in steps" :key="i" class="text-center flex-fill">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center"
                     :class="stepClass(step.status)"
                     style="width:28px;height:28px;font-size:12px;">
                  <i :class="step.icon"></i>
                </div>
                <div class="small text-muted mt-1" style="font-size:10px;">{{ step.label }}</div>
              </div>
            </div>
          </div>
        </div>

        <div class="row g-3">

          <!-- COL IZQUIERDA: pasos del flujo -->
          <div class="col-md-8">

            <!-- PASO 1: Evidencia -->
            <div class="tc-card mb-3">
              <div class="tc-cardhead d-flex align-items-center justify-content-between p-3">
                <span><i class="fa fa-camera me-2"></i>Evidencia fotográfica</span>
                <span v-if="mediaComplete" class="tc-status is-ok"><i class="fa fa-check me-1"></i>Completa</span>
                <span v-else class="tc-status is-warn">Pendiente</span>
              </div>
              <div class="p-3">
                <div class="row g-2">
                  <div v-for="mtype in mediaTypes" :key="mtype.key" class="col-6 col-md-4">
                    <div class="border rounded p-2 text-center small"
                         :class="mediaHas(mtype.key) ? 'border-success tc-slot-filled' : 'border-dashed tc-slot-empty'">
                      <i :class="['fa fa-2x mb-1 d-block', mtype.icon, mtype.sensitive ? 'text-warning' : 'text-primary']"></i>
                      <div>{{ mtype.label }}</div>
                      <div v-if="mediaHas(mtype.key)" class="text-success mt-1">
                        <i class="fa fa-check-circle"></i>
                        <span v-if="mediaGet(mtype.key)?.location_flagged" class="tc-status is-warn ms-1">⚠️GPS</span>
                      </div>
                      <div v-else class="text-muted mt-1">Falta</div>
                    </div>
                  </div>
                </div>
                <!-- Upload form: uno mismo, supervisor directo o staff — quien estuvo
                     en el sitio (David, 30-sep). Distinto de Firmas/Aceptar. -->
                <div v-if="!puedeSubirEvidenciaAqui" class="mt-3 border-top pt-3 small text-muted">
                  <i class="fa fa-lock me-1"></i>No tienes acceso para subir evidencia aquí.
                </div>
                <div v-else class="mt-3 border-top pt-3">
                  <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                      <select v-model="upload.type" class="form-select form-select-sm tc-select">
                        <option v-for="m in mediaTypes" :key="m.key" :value="m.key">{{ m.label }}</option>
                      </select>
                    </div>
                    <div class="col-md-4">
                      <!-- PC (sin capture): abre el explorador de archivos para subir una imagen ya
                           existente. Celular (capture="environment"): el navegador prioriza abrir la
                           cámara trasera directo, para tomar la foto en el momento — David, 29-sep. -->
                      <input type="file" ref="fileInput" @change="onFileChange" accept="image/*"
                             :capture="esMovil ? 'environment' : null"
                             class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                      <button @click="uploadMedia" class="tc-btn tc-btn-ok btn-sm" :disabled="upload.uploading || !upload.file">
                        <span v-if="upload.uploading"><span class="spinner-border spinner-border-sm me-1"></span></span>
                        <span v-else><i class="fa fa-upload me-1"></i>Subir</span>
                      </button>
                    </div>
                  </div>
                  <div v-if="upload.error" class="small text-danger mt-1">{{ upload.error }}</div>
                </div>
              </div>
            </div>

            <!-- PASO 2: Validación IA -->
            <div class="tc-card mb-3">
              <div class="tc-cardhead d-flex align-items-center justify-content-between p-3">
                <span><i class="fa fa-robot me-2"></i>Validación IA</span>
                <button @click="runIa" class="tc-btn tc-btn-seg btn-xs" :disabled="ia.running">
                  <span v-if="ia.running"><span class="spinner-border spinner-border-sm me-1"></span></span>
                  <span v-else><i class="fa fa-sync-alt me-1"></i>Ejecutar</span>
                </button>
              </div>
              <div class="p-3">
                <div v-if="!flow.ia_validation" class="text-muted small">Sin validación ejecutada aún.</div>
                <div v-else>
                  <div v-if="!flow.ia_validation.flags?.length" class="text-success small">
                    <i class="fa fa-check-circle me-1"></i>Sin banderas.
                  </div>
                  <div v-for="(flag, fi) in flow.ia_validation.flags" :key="fi"
                       class="d-flex align-items-start gap-2 mb-2 small">
                    <span class="tc-status mt-1" :class="flag.severity==='error'?'is-bad':'is-warn'">
                      {{ flag.severity === 'error' ? 'Error' : 'Aviso' }}
                    </span>
                    <span>{{ flag.issue }}</span>
                  </div>
                  <div v-if="!flow.ia_validation.overridden && flow.ia_validation.flags?.length" class="mt-2">
                    <div class="input-group input-group-sm">
                      <input v-model="ia.overrideReason" type="text" class="form-control" placeholder="Motivo del override…">
                      <button @click="overrideIa" class="tc-btn tc-btn-warn" :disabled="!ia.overrideReason">
                        Confirmar override
                      </button>
                    </div>
                  </div>
                  <div v-else-if="flow.ia_validation.overridden" class="mt-1 text-muted small">
                    <i class="fa fa-check me-1 text-success"></i>Override: "{{ flow.ia_validation.override_reason }}"
                  </div>
                </div>
              </div>
            </div>

            <!-- PASO 3: Firmas -->
            <div class="tc-card mb-3">
              <div class="tc-cardhead p-3"><i class="fa fa-signature me-2"></i>Firmas</div>
              <div class="p-3 d-flex gap-4 flex-wrap">
                <div v-for="st in ['technician','client']" :key="st" class="flex-fill" style="min-width:220px;">
                  <div class="border rounded p-3 text-center" :class="hasSig(st) ? 'border-success tc-slot-filled' : 'tc-slot-empty'">
                    <i class="fa fa-pen-fancy fa-2x mb-2 d-block" :class="hasSig(st) ? 'text-success' : 'text-muted'"></i>
                    <div class="small fw-semibold">{{ st === 'technician' ? 'Técnico' : 'Cliente' }}</div>
                    <div v-if="hasSig(st)" class="small text-success mt-1">
                      <i class="fa fa-check-circle me-1"></i>{{ fmtdt(getSig(st)?.signed_at) }}
                    </div>
                    <template v-else>
                      <div class="small text-muted mt-1 mb-2">Pendiente</div>
                      <button v-if="puedeFirmarYAceptar && firma.signerType !== st"
                              @click="abrirFirma(st)" class="tc-btn tc-btn-seg btn-xs">
                        <i class="fa fa-pen me-1"></i>Firmar
                      </button>
                      <div v-else-if="!puedeFirmarYAceptar" class="small text-muted">
                        <i class="fa fa-lock me-1"></i>Solo el supervisor o staff puede capturarla aquí
                      </div>

                      <!-- Canvas de captura -->
                      <div v-if="firma.signerType === st" class="mt-2 text-start">
                        <FirmaCanvas ref="firmaCanvas" :disabled="firma.saving" />
                        <div v-if="firma.error" class="small text-danger mt-1">{{ firma.error }}</div>
                        <div class="d-flex gap-2 mt-2">
                          <button @click="guardarFirma(st)" class="tc-btn tc-btn-ok btn-xs" :disabled="firma.saving">
                            <span v-if="firma.saving"><span class="spinner-border spinner-border-sm me-1"></span></span>
                            <span v-else><i class="fa fa-check me-1"></i>Guardar</span>
                          </button>
                          <button @click="limpiarFirmaCanvas" class="tc-btn tc-btn-seg btn-xs" :disabled="firma.saving">Limpiar</button>
                          <button @click="cerrarFirma" class="tc-btn tc-btn-seg btn-xs" :disabled="firma.saving">Cancelar</button>
                        </div>
                      </div>
                    </template>
                  </div>
                </div>
              </div>
            </div>

            <!-- PASO 4: Aceptar -->
            <div class="tc-card mb-3">
              <div class="tc-cardhead p-3"><i class="fa fa-check-double me-2"></i>Aceptar instalación</div>
              <div class="p-3">
                <div v-if="!canAccept" class="text-muted small">
                  <i class="fa fa-lock me-1"></i>Requiere ambas firmas
                  <span v-if="!iaCleared"> y validación IA resuelta</span>.
                </div>
                <div v-else-if="!puedeFirmarYAceptar" class="text-muted small">
                  <i class="fa fa-check-circle me-1 text-success"></i>Firmas completas — falta que tu supervisor o staff confirme este paso.
                </div>
                <div v-else>
                  <p class="small text-muted mb-2">
                    Al aceptar: se registra la ubicación GPS oficial, se transfiere la custodia del módem al cliente y la orden avanza a <strong>Pendiente de Activación</strong>.
                  </p>
                  <button @click="acceptOrder" class="tc-btn tc-btn-ok" :disabled="accepting">
                    <span v-if="accepting"><span class="spinner-border spinner-border-sm me-1"></span></span>
                    <span v-else><i class="fa fa-check-double me-1"></i>Aceptar instalación</span>
                  </button>
                </div>
              </div>
            </div>

            <!-- PASO 5: Activación (solo admin/activaciones) -->
            <div v-if="flow.order?.status === 'pending_activation' || flow.activation" class="tc-card mb-3">
              <div class="tc-cardhead d-flex align-items-center justify-content-between p-3">
                <span><i class="fa fa-bolt me-2"></i>Activación</span>
                <span v-if="flow.order?.activation_confirmed_at" class="tc-status is-ok">Activada</span>
                <span v-else class="tc-status is-warn">Pendiente</span>
              </div>
              <div class="p-3">
                <div v-if="flow.order?.activation_confirmed_at" class="small text-success">
                  <i class="fa fa-check-circle me-1"></i>Activada por {{ flow.activation?.activated_by }}
                  el {{ fmtdt(flow.order.activation_confirmed_at) }}
                  <span v-if="flow.activation?.olt_dispatched" class="ms-2 tc-status is-info">OLT ✓</span>
                </div>
                <div v-else>
                  <div class="d-flex align-items-center gap-3">
                    <div class="form-check mb-0">
                      <input v-model="activation.dispatchOlt" type="checkbox" class="form-check-input" id="dispOlt">
                      <label class="form-check-label small" for="dispOlt">Disparar OLT (OLTsService)</label>
                    </div>
                    <button @click="confirmActivation" class="tc-btn tc-btn-warn-solid btn-sm" :disabled="activation.confirming">
                      <span v-if="activation.confirming"><span class="spinner-border spinner-border-sm me-1"></span></span>
                      <span v-else><i class="fa fa-bolt me-1"></i>Confirmar activación</span>
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <!-- PASO 6: Onboarding + Encuesta -->
            <div v-if="flow.order?.status === 'active' || flow.order?.status === 'survey_pending'" class="tc-card mb-3">
              <div class="tc-cardhead p-3"><i class="fa fa-user-plus me-2"></i>Onboarding + Encuesta</div>
              <div class="p-3">
                <div v-if="!onboarding.done && flow.order?.status === 'active'">
                  <p class="small text-muted mb-2">Muestra con qué entra el cliente a su portal y crea la encuesta de instalación.</p>
                  <button @click="doOnboard" class="tc-btn tc-btn-ok btn-sm" :disabled="onboarding.loading">
                    <span v-if="onboarding.loading"><span class="spinner-border spinner-border-sm me-1"></span></span>
                    <span v-else><i class="fa fa-user-plus me-1"></i>Acceso al portal y encuesta</span>
                  </button>
                </div>
                <div v-if="onboarding.result?.temp_password" class="alert alert-success small py-2 mt-2">
                  <div class="mb-1">Para entrar a <a :href="onboarding.result.portal_url" target="_blank" rel="noopener">{{ onboarding.result.portal_url }}</a>:</div>
                  <div><strong>Usuario:</strong> <code>{{ onboarding.result.login_user }}</code> (también sirve su número de cliente o su correo)</div>
                  <div><strong>Contraseña:</strong> <code>{{ onboarding.result.temp_password }}</code></div>
                  <div class="text-muted mt-1">
                    {{ onboarding.result.password_generada ? 'No tenía contraseña: esta es nueva y ya quedó en su ficha.' : 'Es la que ya tenía registrada.' }}
                    Ayúdale a entrar desde su celular; puede cambiarla en el portal, en Mi Perfil. Esto se borra al cerrar el panel.
                  </div>
                </div>
                <div v-else-if="onboarding.result" class="alert alert-warning small py-2 mt-2">
                  No se encontró la ficha del cliente, así que no se pudo preparar su acceso al portal. La encuesta sí se creó.
                </div>
                <!-- Encuesta -->
                <div v-if="flow.order?.status === 'survey_pending' || flow.survey" class="mt-3 border-top pt-3">
                  <h6 class="small text-uppercase text-muted">Encuesta de satisfacción</h6>
                  <div v-if="flow.survey?.submitted_at" class="small text-success">
                    <i class="fa fa-check-circle me-1"></i>Respondida el {{ fmtdt(flow.survey.submitted_at) }}
                    · {{ flow.survey.rating_overall }}/5 general · {{ flow.survey.rating_technician }}/5 técnico
                  </div>
                  <div v-else>
                    <div class="row g-2 align-items-end">
                      <div class="col-md-2">
                        <label class="form-label form-label-sm">General</label>
                        <select v-model.number="survey.rating_overall" class="form-select form-select-sm tc-select">
                          <option value="">—</option>
                          <option v-for="n in 5" :key="n" :value="n">{{ n }}</option>
                        </select>
                      </div>
                      <div class="col-md-2">
                        <label class="form-label form-label-sm">Técnico</label>
                        <select v-model.number="survey.rating_technician" class="form-select form-select-sm tc-select">
                          <option value="">—</option>
                          <option v-for="n in 5" :key="n" :value="n">{{ n }}</option>
                        </select>
                      </div>
                      <div class="col-md-4">
                        <label class="form-label form-label-sm">Comentarios</label>
                        <input v-model="survey.comments" type="text" class="form-control form-control-sm">
                      </div>
                      <div class="col-md-2 d-flex flex-column gap-1">
                        <div class="form-check form-check-sm">
                          <input v-model="survey.google_review_offered" type="checkbox" class="form-check-input">
                          <label class="form-check-label small">Ofreció G-Review</label>
                        </div>
                        <div class="form-check form-check-sm">
                          <input v-model="survey.google_review_opened" type="checkbox" class="form-check-input">
                          <label class="form-check-label small">Abrió enlace</label>
                        </div>
                      </div>
                      <div class="col-md-2">
                        <button @click="submitSurvey" class="tc-btn tc-btn-ok btn-sm w-100" :disabled="survey.submitting">
                          <span v-if="survey.submitting"><span class="spinner-border spinner-border-sm"></span></span>
                          <span v-else>Guardar</span>
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

          </div><!-- /col-izquierda -->

          <!-- COL DERECHA: fotos capturadas -->
          <div class="col-md-4">
            <div class="tc-card">
              <div class="tc-cardhead small text-uppercase text-muted p-3">Evidencia capturada</div>
              <div class="p-2">
                <div v-if="!flow.media?.length" class="text-muted small text-center py-3">Sin fotos aún.</div>
                <div v-for="m in flow.media" :key="m.id" class="mb-2 border rounded overflow-hidden">
                  <div v-if="m.url" class="position-relative">
                    <img :src="m.url" class="img-fluid w-100" style="max-height:120px;object-fit:cover;" @error="m.url=null">
                    <span v-if="m.watermark_applied" class="position-absolute bottom-0 start-0 tc-status is-slate m-1" style="font-size:9px;">Marca de agua ✓</span>
                  </div>
                  <div v-else class="tc-slot-empty d-flex align-items-center justify-content-center" style="height:60px;">
                    <span class="small text-muted">{{ m.restricted ? '🔒 Restringido' : '—' }}</span>
                  </div>
                  <div class="px-2 py-1 d-flex justify-content-between align-items-center">
                    <span class="tc-status is-slate" style="font-size:10px;">{{ mediaLabel(m.type) }}</span>
                    <span v-if="m.location_flagged" class="tc-status is-warn" style="font-size:10px;">⚠️GPS</span>
                  </div>
                </div>
              </div>
            </div>
          </div>

        </div><!-- /row -->
      </template>
    </template>

    <talento-flujo-crear-modal
      :show="showCrearModal"
      :colaborador-id="colaboradorId"
      :colaborador-nombre="colaboradorNombre"
      @close="showCrearModal = false"
      @created="onFlujoCreado"
    />
  </div>
</template>

<script>
import { darkMode } from "../../../hook/appConfig.js";
import Permission from "../../../helpers/Permission.js";
import { allViewHasPermission } from "../../../helpers/Request.js";
import TalentoFlujoCrearModal from "./TalentoFlujoCrearModal.vue";
import FirmaCanvas from "../../firma/FirmaCanvas.vue";
import { fechaAgenda } from "./fechaAgenda.js";

// Mismo umbral que TalentoExpedienteDocumentos.vue (trazos mínimos para
// considerar la firma real, no un simple toque accidental).
const MIN_PUNTOS_FIRMA = 8;

export default {
  name: 'TalentoCampo',
  // Registro LOCAL — mismo motivo que TalentoColaboradorFicha.vue: el
  // objeto `components` de createApp() en app.js solo es local a la
  // instancia RAÍZ, un componente anidado no lo hereda.
  components: { TalentoFlujoCrearModal, FirmaCanvas },
  props: {
    colaboradorId: { type: [Number, String], default: null },
    // Nombre a mostrar en el modal de creación cuando colaboradorId viene
    // fijo — el padre (TalentoColaboradorFicha.vue) ya lo tiene cargado.
    colaboradorNombre: { type: String, default: '' },
    // Resuelto server-side por la ficha, igual que en TalentoOrdenes.vue:
    // admin/DESARROLLADOR (permiso general) o supervisor directo de ESTE
    // colaborador — ver TalentoColaboradorController::ficha().
    puedeGestionar: { type: Boolean, default: false },
    // David (30-sep): distinto de puedeGestionar — la evidencia la sube
    // quien estuvo en el sitio, incluye a uno mismo (campo_evidencia_manage
    // en la ficha). puedeGestionar sigue siendo solo staff/supervisor
    // (firmas/aceptar), a propósito sin uno mismo.
    puedeSubirEvidencia: { type: Boolean, default: false },
  },
  setup() {
    return { darkMode };
  },
  data() {
    return {
      orders: [],
      loading: true,
      filters: { search: '', status: '' },
      debounceTimer: null,
      selectedOrderId: null,
      permisosGlobales: {},
      showCrearModal: false,
      flow: null,
      loadingFlow: false,

      upload: { type: 'presentation', file: null, uploading: false, error: '' },
      ia: { running: false, overrideReason: '' },
      accepting: false,
      firma: { signerType: null, saving: false, error: '' },
      activation: { dispatchOlt: false, confirming: false },
      onboarding: { loading: false, done: false, result: null },
      survey: { rating_overall: '', rating_technician: '', comments: '', google_review_offered: false, google_review_opened: false, submitting: false },

      mediaTypes: [
        { key: 'presentation',  label: 'Presentación',  icon: 'fa-image',       sensitive: false },
        { key: 'completion',    label: 'Completado',    icon: 'fa-check-square', sensitive: false },
        { key: 'modem_sn',      label: 'SN Módem',      icon: 'fa-barcode',      sensitive: false },
        { key: 'ine_front',     label: 'INE Frente',    icon: 'fa-id-card',      sensitive: true  },
        { key: 'ine_back',      label: 'INE Reverso',   icon: 'fa-id-card',      sensitive: true  },
        { key: 'proof_address', label: 'Comprobante',   icon: 'fa-file-alt',     sensitive: true  },
      ],

      steps: [
        { label: 'Inicio',    icon: 'fa fa-play',        status: 'done' },
        { label: 'Evidencia', icon: 'fa fa-camera',      status: 'pending' },
        { label: 'IA',        icon: 'fa fa-robot',       status: 'pending' },
        { label: 'Firmas',    icon: 'fa fa-signature',   status: 'pending' },
        { label: 'Aceptar',   icon: 'fa fa-check-double',status: 'pending' },
        { label: 'Activación',icon: 'fa fa-bolt',        status: 'pending' },
        { label: 'Onboard',   icon: 'fa fa-user-plus',   status: 'pending' },
        { label: 'Encuesta',  icon: 'fa fa-star',        status: 'pending' },
      ],
    };
  },
  computed: {
    mediaComplete() {
      const required = ['presentation', 'completion'];
      return required.every(t => this.mediaHas(t));
    },
    iaCleared() {
      if (!this.flow?.ia_validation) return true;
      if (!this.flow.ia_validation.flags?.length) return true;
      return this.flow.ia_validation.overridden === true;
    },
    canAccept() {
      return this.hasSig('technician') && this.hasSig('client') && this.iaCleared;
    },
    puedeCrear() {
      return this.puedeGestionar || new Permission(this.permisosGlobales).canDo('talento.work_orders.manage');
    },
    // Firmar/aceptar es gestión, no autoservicio — mismo criterio que
    // ordenes_manage en TalentoColaboradorController::ficha() (staff o
    // supervisor directo, nunca uno mismo). puedeGestionar ya llega
    // resuelto server-side cuando el componente vive dentro de una ficha;
    // el fallback a permisosGlobales cubre la pantalla admin suelta
    // (/talento/campo, sin colaboradorId fijo), igual que puedeCrear.
    puedeFirmarYAceptar() {
      return this.puedeGestionar || new Permission(this.permisosGlobales).canDo('talento.work_orders.manage');
    },
    // David (30-sep): subir evidencia NO es lo mismo que firmar/aceptar —
    // quien estuvo en el sitio (uno mismo) puede subir su propia evidencia,
    // sin depender de que su supervisor vaya a comprobarlo en persona.
    puedeSubirEvidenciaAqui() {
      return this.puedeSubirEvidencia || new Permission(this.permisosGlobales).canDo('talento.work_orders.manage');
    },
    // El atributo HTML `capture` no tiene efecto en navegadores de
    // escritorio (el selector de archivos normal sigue funcionando ahí);
    // en un celular hace que el navegador priorice abrir la cámara en vez
    // del picker de galería — David, 29-sep: "si esta en una pc que se
    // puedan subir las imagenes y si esta en un telefono que se puedan
    // tirar las fotos directo".
    esMovil() {
      return /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
    },
  },
  async mounted() {
    this.load();
    this.permisosGlobales = await allViewHasPermission();
  },
  methods: {
    onFlujoCreado() {
      this.load();
    },
    debounce() {
      clearTimeout(this.debounceTimer);
      this.debounceTimer = setTimeout(() => this.load(), 350);
    },
    async load() {
      this.loading = true;
      try {
        const params = { ...this.filters, per_page: 50, order: 'fecha' };
        if (this.colaboradorId) params.colaborador_id = this.colaboradorId;
        const { data } = await axios.get('/talento/api/ordenes', { params });
        this.orders = data?.data ?? [];
      } finally { this.loading = false; }
    },
    async openOrder(id) {
      this.selectedOrderId = id;
      this.loadingFlow = true;
      try {
        const { data } = await axios.get(`/talento/api/campo/${id}/estado`);
        this.flow = data;
        this.updateSteps();
      } finally { this.loadingFlow = false; }
    },
    updateSteps() {
      if (!this.flow) return;
      const s = this.flow.order?.status;
      const steps = this.steps;
      const map = { 0: 'done', 1: this.mediaComplete?'done':'active', 2: this.flow.ia_validation?'done':'pending',
                    3: (this.hasSig('technician')&&this.hasSig('client'))?'done':'pending',
                    4: ['pending_activation','active','survey_pending','validated'].includes(s)?'done':'pending',
                    5: ['active','survey_pending','validated'].includes(s)?'done':'pending',
                    6: ['survey_pending','validated'].includes(s)?'done':'pending',
                    7: s==='validated'?'done':'pending' };
      Object.keys(map).forEach(i => { steps[i].status = map[i]; });
    },
    stepClass(status) {
      if (status === 'done')   return 'bg-success text-white';
      if (status === 'active') return 'bg-primary text-white';
      return 'tc-step-pending';
    },
    mediaHas(type) { return (this.flow?.media ?? []).some(m => m.type === type); },
    mediaGet(type) { return (this.flow?.media ?? []).find(m => m.type === type); },
    mediaLabel(t) { return this.mediaTypes.find(m => m.key === t)?.label ?? t; },
    hasSig(st) { return (this.flow?.signatures ?? []).some(s => s.signer_type === st); },
    getSig(st) { return (this.flow?.signatures ?? []).find(s => s.signer_type === st); },
    onFileChange(e) { this.upload.file = e.target.files[0] || null; },
    async uploadMedia() {
      if (!this.upload.file) return;
      this.upload.uploading = true; this.upload.error = '';
      try {
        const fd = new FormData();
        fd.append('file', this.upload.file);
        fd.append('type', this.upload.type);
        await axios.post(`/talento/api/campo/${this.selectedOrderId}/media`, fd, {
          headers: { 'Content-Type': 'multipart/form-data' }
        });
        this.upload.file = null;
        if (this.$refs.fileInput) this.$refs.fileInput.value = '';
        await this.openOrder(this.selectedOrderId);
      } catch (e) {
        this.upload.error = e.response?.data?.message ?? 'Error al subir.';
      } finally { this.upload.uploading = false; }
    },
    async runIa() {
      this.ia.running = true;
      try {
        await axios.post(`/talento/api/campo/${this.selectedOrderId}/ia-validacion`);
        await this.openOrder(this.selectedOrderId);
      } finally { this.ia.running = false; }
    },
    async overrideIa() {
      if (!this.ia.overrideReason) return;
      await axios.post(`/talento/api/campo/ia-validacion/${this.flow.ia_validation.id}/override`, { reason: this.ia.overrideReason });
      this.ia.overrideReason = '';
      await this.openOrder(this.selectedOrderId);
    },
    async acceptOrder() {
      this.accepting = true;
      try {
        await axios.post(`/talento/api/campo/${this.selectedOrderId}/aceptar`);
        await this.openOrder(this.selectedOrderId);
      } catch (e) {
        alert(e.response?.data?.error ?? 'Error al aceptar.');
      } finally { this.accepting = false; }
    },
    abrirFirma(signerType) {
      this.firma.signerType = signerType;
      this.firma.error = '';
    },
    cerrarFirma() {
      this.firma.signerType = null;
      this.firma.error = '';
    },
    limpiarFirmaCanvas() {
      const canvas = Array.isArray(this.$refs.firmaCanvas) ? this.$refs.firmaCanvas[0] : this.$refs.firmaCanvas;
      canvas?.clear();
      this.firma.error = '';
    },
    // Mismo patrón que TalentoExpedienteDocumentos.vue: ubicación opt-in con
    // timeout corto — si el navegador no responde o el usuario la niega,
    // resuelve null y NUNCA bloquea el guardado de la firma.
    obtenerGeolocalizacionFirma() {
      return new Promise((resolve) => {
        if (!navigator.geolocation) { resolve(null); return; }
        navigator.geolocation.getCurrentPosition(
          (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
          () => resolve(null),
          { timeout: 6000, maximumAge: 60000 }
        );
      });
    },
    async guardarFirma(signerType) {
      const canvasRef = Array.isArray(this.$refs.firmaCanvas) ? this.$refs.firmaCanvas[0] : this.$refs.firmaCanvas;
      if (!canvasRef || canvasRef.isEmpty()) {
        this.firma.error = 'La firma está vacía.';
        return;
      }
      const trazos = canvasRef.getTrazos();
      const puntos = trazos.reduce((total, t) => total + ((t.points || t).length || 0), 0);
      if (puntos < MIN_PUNTOS_FIRMA) {
        this.firma.error = 'La firma parece incompleta, inténtalo de nuevo.';
        return;
      }

      this.firma.saving = true;
      this.firma.error = '';
      try {
        const geo = await this.obtenerGeolocalizacionFirma();
        await axios.post(`/talento/api/campo/${this.selectedOrderId}/firma`, {
          signer_type: signerType,
          signature_data: canvasRef.toPNG(),
          signed_lat: geo?.lat ?? null,
          signed_lng: geo?.lng ?? null,
        });
        this.firma.signerType = null;
        await this.openOrder(this.selectedOrderId);
      } catch (e) {
        this.firma.error = e.response?.data?.message ?? 'No se pudo guardar la firma, intenta de nuevo.';
      } finally {
        this.firma.saving = false;
      }
    },
    async confirmActivation() {
      this.activation.confirming = true;
      try {
        await axios.post(`/talento/api/campo/${this.selectedOrderId}/activar`, { dispatch_olt: this.activation.dispatchOlt });
        await this.openOrder(this.selectedOrderId);
      } catch (e) {
        alert(e.response?.data?.error ?? 'Error al activar.');
      } finally { this.activation.confirming = false; }
    },
    async doOnboard() {
      this.onboarding.loading = true;
      try {
        const { data } = await axios.post(`/talento/api/campo/${this.selectedOrderId}/onboarding`);
        this.onboarding.result = data;
        this.onboarding.done = true;
        await this.openOrder(this.selectedOrderId);
      } catch (e) {
        alert(e.response?.data?.error ?? 'Error en onboarding.');
      } finally { this.onboarding.loading = false; }
    },
    async submitSurvey() {
      this.survey.submitting = true;
      try {
        await axios.post(`/talento/api/campo/${this.selectedOrderId}/encuesta`, {
          rating_overall:       this.survey.rating_overall || null,
          rating_technician:    this.survey.rating_technician || null,
          comments:             this.survey.comments || null,
          google_review_offered: this.survey.google_review_offered,
          google_review_opened:  this.survey.google_review_opened,
        });
        await this.openOrder(this.selectedOrderId);
      } finally { this.survey.submitting = false; }
    },
    statusColor(s) {
      const m = { pending:'is-slate', in_progress:'is-info', completed:'is-warn',
                  validated:'is-ok', cancelled:'is-bad',
                  pending_activation:'is-warn', active:'is-ok',
                  survey_pending:'is-info' };
      return m[s] ?? 'is-slate';
    },
    statusLabel(s) {
      const m = { pending:'Pendiente', in_progress:'En curso', completed:'Completada',
                  validated:'Validada', cancelled:'Cancelada',
                  pending_activation:'Pend. Activación', active:'Activa',
                  survey_pending:'Pend. Encuesta' };
      return m[s] ?? s;
    },
    fechaAgenda,
    fmtdt(d) {
      if (!d) return '—';
      return new Date(d).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });
    },
  },
};
</script>

<style scoped>
/* Los estados de "slot" (evidencia/firma pendiente vs. capturada) y el paso
   pendiente del stepper usaban border-success/bg-success-subtle y bg-light
   (Bootstrap) — no cubiertos por _torre-theme.scss, quedan sin contraste en
   modo oscuro (mismo hallazgo que en otras pantallas Talento). Recoloreados
   con los tokens --tc-*. */
.talento-campo .tc-slot-filled {
  background: rgba(21, 128, 61, 0.12);
}
.talento-campo .tc-slot-empty {
  background: var(--tc-bg2);
}
.talento-campo .tc-step-pending {
  background: var(--tc-bg2);
  color: var(--tc-muted);
  border: 1px solid var(--tc-line);
}
</style>
