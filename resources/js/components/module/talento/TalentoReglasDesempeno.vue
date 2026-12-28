<template>
  <div class="talento-reglas-desempeno tc-wrap" :class="{ 'tc-dark': darkMode }">

    <ul class="nav nav-tabs mb-3" role="tablist" aria-label="Reglas de desempeño">
      <li v-for="t in pestanas" :key="t.id" class="nav-item" role="presentation">
        <button :id="`rd-tab-${t.id}`" type="button" class="nav-link" :class="{ active: tab === t.id }" role="tab"
                :aria-selected="tab === t.id ? 'true' : 'false'" :aria-controls="`rd-panel-${t.id}`"
                :tabindex="tab === t.id ? 0 : -1" @click="tab = t.id"
                @keydown.left.prevent="otraPestana" @keydown.right.prevent="otraPestana">
          <i class="fa me-1" :class="t.icono" aria-hidden="true"></i>{{ t.nombre }}
          <span v-if="t.cuenta" class="tc-status is-warn ms-1">{{ t.cuenta }}</span>
        </button>
      </li>
    </ul>

    <!-- ── REGLAS ── -->
    <div v-if="tab === 'rules'" id="rd-panel-rules" role="tabpanel" aria-labelledby="rd-tab-rules">
      <div class="rd-cabeza">
        <div>
          <h5 class="tc-h1">Reglas por puesto</h5>
          <p class="rd-texto text-muted">
            Cada regla se crea una vez para un puesto (su rol en Administración) y la reciben todos los de ese
            puesto: sueldo de la semana, cuota, bono y penalización. Si alguien necesita otra cosa, se le pone
            una regla propia en su ficha → Compensación.
          </p>
        </div>
        <button v-if="puedeGestionar" type="button" class="tc-btn tc-btn-primary" @click="openNewRule">
          <i class="fa fa-plus" aria-hidden="true"></i>Nueva regla
        </button>
      </div>

      <div v-if="rulesError" class="alert alert-danger rd-aviso" role="alert">
        <div>{{ rulesError }}</div>
        <button type="button" class="tc-btn" @click="loadRules">Reintentar</button>
      </div>
      <div v-else-if="loadingRules" class="rd-esqueleto" role="status" aria-label="Cargando reglas">
        <div v-for="i in 3" :key="i"></div>
      </div>
      <div v-else-if="!rules.length" class="rd-vacio">
        <p class="fw-semibold mb-1">Todavía no hay reglas</p>
        <p class="text-muted mb-0">Crea la primera para un puesto y la recibirán todos los que lo tengan.</p>
      </div>
      <div v-else class="table-responsive">
        <table class="table rd-tabla align-middle">
          <thead>
            <tr>
              <th>Regla</th>
              <th>Puesto</th>
              <th class="text-end">Sueldo semanal</th>
              <th>Cuota</th>
              <th>Bono</th>
              <th>Si no cumple</th>
              <th>Estado</th>
              <th v-if="puedeGestionar"><div class="visually-hidden">Acciones</div></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in rules" :key="r.id">
              <td class="rd-principal">
                <div class="fw-semibold">{{ r.name }}</div>
                <div class="small text-muted">Mide {{ unitLabel(r.metric_type) }}</div>
              </td>
              <td data-label="Puesto">{{ (r.roles || []).map(puestoLabel).join(' + ') || '—' }}</td>
              <td data-label="Sueldo semanal" class="text-md-end rd-num">{{ dinero(r.base_salary) }}</td>
              <td data-label="Cuota" class="rd-num">{{ cuotaTexto(r) }}</td>
              <td data-label="Bono" class="rd-num">
                <div>
                  <div>{{ bonoTexto(r) }}</div>
                  <div v-if="Number(r.bonus_amount)" class="small text-muted">{{ dinero(r.bonus_amount) }}</div>
                </div>
              </td>
              <td data-label="Si no cumple">{{ r.penalty_type?.name ?? 'Sin penalización' }}</td>
              <td data-label="Estado">
                <span class="tc-status" :class="r.active ? 'is-ok' : 'is-slate'">{{ r.active ? 'Activa' : 'Inactiva' }}</span>
              </td>
              <td v-if="puedeGestionar" class="text-md-end">
                <button type="button" class="tc-btn" :aria-label="`Editar la regla ${r.name}`" @click="openEditRule(r)">Editar</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- 29-nov-2026: las llamadas que contesta quien está en un grupo de timbrado suman puntos a su semana
           (mismo conteo del pago) y se pueden poner como métrica «Llamadas» en una regla. -->
      <form class="tc-card rd-llamadas" novalidate @submit.prevent="guardarLlamadas">
        <div class="rd-llamadas-texto">
          <h5 class="tc-h1">Llamadas de los grupos de timbrado</h5>
          <p class="rd-texto text-muted">
            Cada llamada de un cliente que entra por un grupo y contesta alguien del grupo suma estos puntos a su
            semana (cuentan para la cuota y la sobreproducción).
            <template v-if="llamadas.cargado">Hoy hay {{ llamadas.contestan }} {{ llamadas.contestan === 1 ? 'persona' : 'personas' }} con extensión en un grupo.</template>
          </p>
          <p v-if="llamadas.cambios.length" class="rd-texto text-muted">
            Último cambio: {{ Number(llamadas.cambios[0].puntos) }} {{ Number(llamadas.cambios[0].puntos) === 1 ? 'punto' : 'puntos' }}
            desde el {{ fecha(llamadas.cambios[0].desde) }}<template v-if="llamadas.cambios[0].por"> ({{ llamadas.cambios[0].por }})</template>.
            Las llamadas de antes conservan lo que valían.
          </p>
        </div>
        <div>
          <label class="form-label" for="tc-puntos-llamada">Puntos por llamada contestada</label>
          <div class="d-flex gap-2">
            <input id="tc-puntos-llamada" v-model="llamadas.puntos" type="number" min="0" max="100" step="0.5"
                   class="form-control rd-puntos" :disabled="!puedeGestionar || !llamadas.cargado || llamadas.guardando"
                   :aria-invalid="llamadas.error ? 'true' : null" aria-describedby="rd-llamadas-error">
            <button v-if="puedeGestionar" type="submit" class="tc-btn tc-btn-primary" :disabled="!llamadas.cargado || llamadas.guardando || !llamadasCambiaron">
              <i v-if="llamadas.guardando" class="fa fa-spinner fa-spin" aria-hidden="true"></i>{{ llamadas.guardando ? 'Guardando…' : 'Guardar' }}
            </button>
          </div>
          <div id="rd-llamadas-error" class="small text-danger mt-1" role="alert">{{ llamadas.error }}</div>
        </div>
      </form>
    </div>

    <!-- ── PENDIENTES ── -->
    <div v-if="tab === 'pending'" id="rd-panel-pending" role="tabpanel" aria-labelledby="rd-tab-pending">
      <p class="rd-texto text-muted mb-3">
        Las reglas proponen estos descuentos según la semana de cada quien. Nada se descuenta hasta que alguien lo confirma.
      </p>

      <div v-if="pendingError" class="alert alert-danger rd-aviso" role="alert">
        <div>{{ pendingError }}</div>
        <button type="button" class="tc-btn" @click="loadPending">Reintentar</button>
      </div>
      <div v-if="loadingPending" class="rd-esqueleto" role="status" aria-label="Cargando pendientes">
        <div v-for="i in 4" :key="i"></div>
      </div>

      <template v-else>
        <!-- 18-nov-2026: descuentos por retardos de la semana; como toda penalización, no se aplican solos. -->
        <section v-if="asistenciaPendientes.length" class="mb-4">
          <h5 class="tc-h1 mb-2">Descuentos por retardos</h5>
          <div class="table-responsive">
            <table class="table rd-tabla align-middle">
              <thead>
                <tr><th>Colaborador</th><th>Semana</th><th>Retardos</th><th class="text-end">Descuento</th><th><div class="visually-hidden">Acciones</div></th></tr>
              </thead>
              <tbody>
                <tr v-for="s in asistenciaPendientes" :key="s.id">
                  <td class="rd-principal fw-semibold">{{ nombreDe(s) }}</td>
                  <td data-label="Semana" class="rd-num">{{ semana(s) }}</td>
                  <td data-label="Retardos" class="rd-num">{{ s.retardos }}</td>
                  <td data-label="Descuento" class="text-md-end rd-num fw-semibold">{{ dinero(s.descuento_retardos) }}</td>
                  <td>
                    <div class="rd-acciones">
                      <button type="button" class="tc-btn" :disabled="!!confirmingId" @click="resolverDescuento(s, 'descartar')">Descartar</button>
                      <button type="button" class="tc-btn tc-btn-bad" :disabled="!!confirmingId" :aria-label="`Confirmar el descuento de ${nombreDe(s)}`" @click="resolverDescuento(s, 'confirmar')">
                        <i v-if="confirmingId === 'a' + s.id" class="fa fa-spinner fa-spin" aria-hidden="true"></i>Confirmar
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <section v-if="confirmables.length">
          <h5 class="tc-h1 mb-2">Penalizaciones por regla</h5>
          <div class="table-responsive">
            <table class="table rd-tabla align-middle">
              <thead>
                <tr>
                  <th>Colaborador</th><th>Semana</th><th>Resultado</th><th>Penalización</th>
                  <th class="text-end">Descuento</th><th><div class="visually-hidden">Acciones</div></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="ev in confirmables" :key="ev.id">
                  <td class="rd-principal">
                    <div class="fw-semibold">{{ nombreDe(ev) }}</div>
                    <div class="small text-muted">{{ ev.rule?.name ?? 'Regla eliminada' }}</div>
                  </td>
                  <td data-label="Semana" class="rd-num">{{ semana(ev) }}</td>
                  <td data-label="Resultado" class="rd-num">{{ resultadoTexto(ev) }}</td>
                  <td data-label="Penalización">{{ ev.penalty_type?.name ?? '—' }}</td>
                  <td data-label="Descuento" class="text-md-end rd-num fw-semibold">{{ dinero(ev.penalty_amount) }}</td>
                  <td>
                    <div class="rd-acciones">
                      <button type="button" class="tc-btn tc-btn-bad" :disabled="!!confirmingId" :aria-label="`Confirmar la penalización de ${nombreDe(ev)}`" @click="confirmPenalty(ev)">
                        <i v-if="confirmingId === ev.id" class="fa fa-spinner fa-spin" aria-hidden="true"></i>Confirmar
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div v-if="!pendingCount && !pendingError" class="rd-vacio">
          <p class="fw-semibold mb-1">No hay descuentos por confirmar</p>
          <p class="text-muted mb-0">Aquí aparecen cuando alguien no llega a la cuota de su regla o acumula retardos.</p>
        </div>

        <!-- Semanas evaluadas cuando la regla no tenía penalización: no hay monto que aplicar y el servidor
             rechaza la confirmación, así que se listan aparte y sin botón. -->
        <details v-if="sinMonto.length" class="rd-sin-monto">
          <summary>{{ sinMonto.length }} {{ sinMonto.length === 1 ? 'semana' : 'semanas' }} bajo la cuota sin descuento</summary>
          <p class="rd-texto text-muted">La regla no tenía penalización cuando se evaluaron, por eso no hay nada que confirmar.</p>
          <ul>
            <li v-for="ev in sinMonto" :key="ev.id">
              <b>{{ nombreDe(ev) }}</b> · {{ semana(ev) }} · {{ resultadoTexto(ev) }}
            </li>
          </ul>
        </details>
        <p v-if="pendingTotal > pendingEvaluations.length" class="rd-texto text-muted mt-3">
          Se muestran las {{ pendingEvaluations.length }} más recientes de {{ pendingTotal }}.
        </p>
      </template>
    </div>

    <!-- ── REGLA (crear / editar) ── -->
    <div @keydown.esc.stop="cerrarRegla">
      <ModalSimple :show="ruleModal.show" size="lg modal-dialog-scrollable" ocultar-cancelar atrapar-foco
                   :title="ruleModal.id ? 'Editar regla' : 'Nueva regla'" @update:show="cerrarRegla">
        <template #body>
          <form id="rd-form" class="rd-form" novalidate @submit.prevent="saveRule">
            <fieldset>
              <div class="rd-campos rd-dos">
                <div class="rd-ancho">
                  <label class="form-label" for="rd-name">Nombre</label>
                  <input id="rd-name" ref="nombre" v-model="form.name" type="text" maxlength="150" class="form-control" required
                         :class="{ 'is-invalid': errorDe('name') }" placeholder="Ej. Mostrador, semana estándar">
                  <div v-if="errorDe('name')" class="invalid-feedback">{{ errorDe('name') }}</div>
                </div>
                <div>
                  <label class="form-label" for="rd-roles">Puesto</label>
                  <select id="rd-roles" v-model="form.baseRole" class="form-select tc-select" required :class="{ 'is-invalid': errorDe('roles') }">
                    <option value="" disabled>Elige un puesto</option>
                    <option v-for="p in puestosDelFormulario" :key="p.value" :value="p.value">{{ p.label }}</option>
                  </select>
                  <div v-if="errorDe('roles')" class="invalid-feedback">{{ errorDe('roles') }}</div>
                  <div class="form-text">Es el rol de la persona en Administración → Usuarios.</div>
                </div>
                <div>
                  <label class="form-label" for="rd-metric_type">Qué mide</label>
                  <select id="rd-metric_type" v-model="form.metric_type" class="form-select tc-select" aria-describedby="rd-metrica-ayuda">
                    <option v-for="(m, k) in metricas" :key="k" :value="k">{{ m.nombre }}</option>
                  </select>
                  <div id="rd-metrica-ayuda" class="form-text">{{ metricas[form.metric_type]?.ayuda }}</div>
                </div>
                <div class="form-check rd-ancho">
                  <input id="rd-mas-roles" v-model="form.tieneMasRoles" type="checkbox" class="form-check-input">
                  <label for="rd-mas-roles" class="form-check-label">Solo para quien además tiene otro puesto</label>
                </div>
                <fieldset v-if="form.tieneMasRoles" class="rd-ancho rd-otros">
                  <legend class="form-label">Otros puestos de la combinación</legend>
                  <div v-for="p in otrosRolesDisponibles" :key="p.value" class="form-check">
                    <input :id="`rd-otro-${p.value}`" v-model="form.otrosRoles" :value="p.value" type="checkbox" class="form-check-input">
                    <label :for="`rd-otro-${p.value}`" class="form-check-label">{{ p.label }}</label>
                  </div>
                  <div v-if="errorDe('otrosRoles')" class="small text-danger w-100">{{ errorDe('otrosRoles') }}</div>
                  <div class="form-text w-100">Le gana a la regla del puesto solo a quien tenga también estos puestos.</div>
                </fieldset>
              </div>
            </fieldset>

            <fieldset v-for="s in secciones" :key="s.id">
              <legend>{{ s.titulo }}</legend>
              <p v-if="s.id === 'potencia'" class="rd-texto text-muted">
                Al validar cada orden se compara la potencia del cliente con la referencia de su caja, que se
                registra en <a href="/talento/cajas" target="_blank" rel="noopener">Potencia de cajas</a>. Si queda en el rango bajo o fuera
                de rango, en vez del bono se le descuenta, como penalización que se puede apelar.
              </p>
              <p v-else-if="s.ayuda" class="rd-texto text-muted">{{ s.ayuda }}</p>
              <!-- 25-dic (Romelio): la llamada automática es una campaña de Campañas/Blaster; aquí se ve si está encendida. -->
              <div v-if="s.id === 'atencion' && calificacion" class="rd-campana" :class="{ 'is-activa': calificacion.campana }">
                <i class="fa" :class="calificacion.campana ? 'fa-phone' : 'fa-phone-slash'" aria-hidden="true"></i>
                <div v-if="calificacion.campana">
                  <b>Llamada automática encendida.</b> A cada cliente que habla con Mostrador se le llama
                  {{ calificacion.campana.horas }} {{ calificacion.campana.horas === 1 ? 'hora' : 'horas' }} después.
                  <a v-if="calificacion.puede_ver" :href="`/cobranza/campanas/${calificacion.campana.id}/ver`" target="_blank" rel="noopener">Ver «{{ calificacion.campana.nombre }}»</a>
                </div>
                <div v-else>
                  <b>Llamada automática apagada.</b> Hoy solo cuentan las encuestas de los tickets.
                  <a v-if="calificacion.puede_crear" href="/cobranza/campanas?nueva=calificacion" target="_blank" rel="noopener">Crear la campaña</a>
                  <template v-else>La enciende quien maneja Campañas/Blaster, con una campaña de motivo «Calificación de atención».</template>
                </div>
              </div>
              <div class="rd-campos">
                <div v-for="c in s.campos" :key="c.k">
                  <label class="form-label" :for="`rd-${c.k}`">{{ c.l }}</label>
                  <select v-if="c.k === 'penalty_type_id'" id="rd-penalty_type_id" v-model="form.penalty_type_id" class="form-select tc-select">
                    <option :value="null">Sin penalización</option>
                    <option v-for="t in penalizacionesDelFormulario" :key="t.id" :value="t.id">{{ t.name }} ({{ dinero(t.amount) }})</option>
                  </select>
                  <input v-else-if="c.hora" :id="`rd-${c.k}`" v-model="form[c.k]" type="time" class="form-control"
                         :class="{ 'is-invalid': errorDe(c.k) }" :aria-describedby="`rd-${c.k}-ayuda`">
                  <div v-else class="input-group has-validation">
                    <div v-if="c.pesos" class="input-group-text">$</div>
                    <input :id="`rd-${c.k}`" v-model.number="form[c.k]" type="number" class="form-control"
                           :class="{ 'is-invalid': errorDe(c.k) }" :min="c.min ?? 0" :max="c.max" :step="c.step ?? (c.pesos ? 0.01 : 1)"
                           :placeholder="c.ej" :aria-describedby="`rd-${c.k}-ayuda`">
                    <div v-if="c.u" class="input-group-text">{{ c.u }}</div>
                  </div>
                  <div v-if="errorDe(c.k)" class="small text-danger mt-1">{{ errorDe(c.k) }}</div>
                  <div v-if="c.a" :id="`rd-${c.k}-ayuda`" class="form-text">{{ c.a }}</div>
                </div>
              </div>
            </fieldset>

            <div class="form-check form-switch rd-activa">
              <input id="rd-active" v-model="form.active" type="checkbox" class="form-check-input" role="switch">
              <label for="rd-active" class="form-check-label">Regla activa</label>
            </div>
          </form>
        </template>
        <template #footer>
          <div v-if="ruleModal.error" class="rd-error-pie text-danger" role="alert">{{ ruleModal.error }}</div>
          <button type="button" class="tc-btn" :disabled="ruleModal.saving" @click="ruleModal.show = false">Cancelar</button>
          <button type="submit" form="rd-form" class="tc-btn tc-btn-primary" :disabled="ruleModal.saving">
            <i v-if="ruleModal.saving" class="fa fa-spinner fa-spin" aria-hidden="true"></i>{{ ruleModal.saving ? 'Guardando…' : 'Guardar regla' }}
          </button>
        </template>
      </ModalSimple>
    </div>

  </div>
</template>

<script>
import axios from 'axios';
import Swal from 'sweetalert2';
import ModalSimple from '../../../shared/ModalSimple.vue';
import { darkMode } from '../../../hook/appConfig.js';
import Permission from '../../../helpers/Permission.js';
import { allViewHasPermission } from '../../../helpers/Request.js';

const METRICAS = {
  ventas: { nombre: 'Ventas', unidad: 'ventas', ayuda: 'Cuenta los prospectos y las ventas activadas del vendedor.' },
  tecnico: { nombre: 'Técnico', unidad: 'puntos', ayuda: 'Cuenta los puntos de los trabajos validados, lo mismo que cuenta el pago.' },
  mostrador: { nombre: 'Mostrador', unidad: 'pagos capturados', ayuda: 'Cuenta los pagos capturados.' },
  calidad_senal: { nombre: 'Calidad de señal', unidad: 'instalaciones fuera de rango', ayuda: 'Cuenta las instalaciones fuera de rango (dBm). Es aparte de la cantidad: un puesto puede tener a la vez una regla de Técnico y una de Calidad de señal.' },
  llamadas: { nombre: 'Llamadas', unidad: 'llamadas contestadas', ayuda: 'Cuenta las llamadas de grupo contestadas.' },
};
// Campos que solo existen en una regla de técnico; en las demás se guardan vacíos.
const SOLO_TECNICO = ['bono_calidad', 'calidad_max_db', 'calidad_dbm_bajo', 'descuento_calidad_bajo', 'calidad_dbm_fuera', 'descuento_calidad_fuera', 'bono_calificacion', 'calificacion_minima'];
const NUMERICOS = ['base_salary', 'max_loss_db', 'tolerancia_min', 'bono_asistencia', 'bono_puntualidad', 'descuento_retardo', ...SOLO_TECNICO,
  'bono_atencion', 'atencion_minima', 'min_prospects', 'min_sales', 'bonus_prospects_threshold', 'bonus_sales_threshold', 'bonus_amount'];
const vacio = (v) => v === '' || v === null || v === undefined;

export default {
  name: 'TalentoReglasDesempeno',
  components: { ModalSimple },
  setup() {
    return { darkMode, metricas: METRICAS };
  },
  data() {
    return {
      tab: 'rules',
      permisos: null,

      rules: [], loadingRules: true, rulesError: '',
      puestos: [], penaltyTypes: [], tiposOrden: [],

      pendingEvaluations: [], pendingTotal: 0, asistenciaPendientes: [],
      loadingPending: true, pendingError: '', confirmingId: null,

      form: this.formVacio(),
      ruleModal: { show: false, id: null, penaltyType: null, inicial: '', saving: false, error: '', errores: {} },

      calificacion: null,   // la campaña «Calificación de atención» (Campañas/Blaster), si está ese módulo

      llamadas: { cargado: false, puntos: 1, guardado: 1, contestan: 0, cambios: [], guardando: false, error: '' },
    };
  },
  computed: {
    // Mientras no se sabe, no se ofrecen acciones; si los permisos no se pueden leer, decide el servidor.
    puedeGestionar() {
      return this.permisos !== null && (this.permisos === false || new Permission(this.permisos).canDo('talento.reglas_desempeno.manage'));
    },
    pestanas() {
      return [
        { id: 'rules', nombre: 'Reglas', icono: 'fa-balance-scale', cuenta: 0 },
        { id: 'pending', nombre: 'Pendientes de confirmar', icono: 'fa-hourglass-half', cuenta: this.pendingCount },
      ];
    },
    confirmables() { return this.pendingEvaluations.filter(e => e.penalty_type_id); },
    sinMonto() { return this.pendingEvaluations.filter(e => !e.penalty_type_id); },
    pendingCount() { return this.confirmables.length + this.asistenciaPendientes.length; },
    llamadasCambiaron() {
      return this.llamadas.puntos !== '' && Number(this.llamadas.puntos) !== Number(this.llamadas.guardado);
    },
    // La regla puede traer un puesto o una penalización que ya no se ofrecen: se conservan para no perderlos al guardar.
    puestosDelFormulario() {
      const faltan = [this.form.baseRole, ...this.form.otrosRoles].filter(r => r && !this.puestos.some(p => p.value === r));
      return [...this.puestos, ...faltan.map(r => ({ value: r, label: r }))];
    },
    penalizacionesDelFormulario() {
      const p = this.ruleModal.penaltyType;
      return p && !this.penaltyTypes.some(t => t.id === p.id) ? [...this.penaltyTypes, p] : this.penaltyTypes;
    },
    otrosRolesDisponibles() {
      return this.puestosDelFormulario.filter(p => p.value !== this.form.baseRole);
    },
    secciones() {
      const f = this.form;
      const m = f.metric_type;
      const ventas = m === 'ventas';
      const tecnico = m === 'tecnico';
      const penal = { k: 'penalty_type_id', l: 'Penalización si no cumple' };

      if (m === 'calidad_senal') {
        return [{
          id: 'senal', titulo: 'Medición y resultado',
          ayuda: 'Una instalación queda fuera de rango si su pérdida de señal contra la referencia de su caja supera el máximo. Este máximo es solo de esta regla; no tiene que coincidir con el de Cajas ODB.',
          campos: [
            { k: 'max_loss_db', l: 'Pérdida máxima', u: 'dB', max: 50, step: 0.1, ej: '1.0' },
            { k: 'min_sales', l: 'Penaliza desde', ej: '1', a: 'Instalaciones fuera de rango en la semana.' },
            penal,
            { k: 'bonus_sales_threshold', l: 'Gana el bono con máximo', ej: '0', a: 'Instalaciones fuera de rango en la semana.' },
            { k: 'bonus_amount', l: 'Monto del bono', pesos: true },
          ],
        }];
      }

      const u = METRICAS[m]?.unidad ?? 'unidades';
      const lista = [
        {
          id: 'pago', titulo: 'Sueldo y cuota de la semana',
          campos: [
            { k: 'base_salary', l: 'Sueldo base', pesos: true, a: 'Vacío si esta regla solo da bono o penalización.' },
            ventas && { k: 'min_prospects', l: 'Mínimo de prospectos' },
            { k: 'min_sales', l: tecnico ? 'Cuota de puntos' : `Mínimo de ${u}`, a: tecnico ? this.ayudaCuota : '' },
            penal,
          ],
        },
        {
          id: 'bono', titulo: 'Bono por superar la cuota',
          campos: [
            ventas && { k: 'bonus_prospects_threshold', l: 'Desde cuántos prospectos' },
            { k: 'bonus_sales_threshold', l: m === 'llamadas' ? 'Desde cuántas llamadas' : ventas ? 'Desde cuántas ventas' : `Desde cuántos ${u}` },
            { k: 'bonus_amount', l: 'Monto del bono', pesos: true },
          ],
        },
        {
          id: 'asistencia', titulo: 'Asistencia y puntualidad',
          ayuda: 'Cuentan los días laborales de la ficha (o de lunes a sábado). Un día de vacaciones, permiso o incapacidad registrado no quita bonos; uno sin marcar y sin justificar, sí (pero no descuenta sueldo). Requiere el sueldo base.',
          campos: [
            { k: 'hora_entrada', l: 'Hora de entrada', hora: true, a: 'Si la ficha de la persona tiene otra, manda la de la ficha.' },
            { k: 'tolerancia_min', l: 'Tolerancia', u: 'min', max: 180, ej: '10' },
            { k: 'bono_asistencia', l: 'Bono de asistencia', pesos: true, a: 'Si en la semana no faltó.' },
            { k: 'bono_puntualidad', l: 'Bono de puntualidad', pesos: true, a: 'Si además no llegó tarde.' },
            { k: 'descuento_retardo', l: 'Descuento por retardo', pesos: true, a: 'Por cada uno; se confirma en Pendientes.' },
          ],
        },
        tecnico && {
          id: 'potencia', titulo: 'Potencia de la instalación',
          campos: [
            { k: 'bono_calidad', l: 'Bono por instalación', pesos: true, a: 'Vacío usa el bono general; 0 es que este puesto no lo cobra.' },
            { k: 'calidad_max_db', l: 'Pérdida máxima', u: 'dB', max: 50, step: 0.1, ej: '1.0', a: 'Contra la referencia de la caja.' },
            { k: 'calidad_dbm_bajo', l: 'Rango bajo', u: 'dBm', min: -40, max: -10, step: 0.5, ej: '-26', a: 'Ese valor o menos. Vacío, sin castigo.' },
            { k: 'descuento_calidad_bajo', l: 'Descuento por rango bajo', pesos: true, ej: '20' },
            { k: 'calidad_dbm_fuera', l: 'Fuera de rango', u: 'dBm', min: -40, max: -10, step: 0.5, ej: '-27', a: 'Peor que este valor. Vacío, sin castigo.' },
            { k: 'descuento_calidad_fuera', l: 'Descuento fuera de rango', pesos: true, ej: '200' },
          ],
        },
        tecnico && {
          id: 'trabajo', titulo: 'Calidad del trabajo',
          ayuda: 'Al validar cada orden el supervisor le pone de 1 a 5. Si el promedio de la semana llega al mínimo, cobra el bono. Pensado para planta externa.',
          campos: [
            { k: 'bono_calificacion', l: 'Bono de la semana', pesos: true },
            { k: 'calificacion_minima', l: 'Promedio mínimo', u: 'de 5', min: 1, max: 5, step: 0.1, ej: '4' },
          ],
        },
        {
          id: 'atencion', titulo: 'Atención al cliente',
          ayuda: 'El cliente califica de 1 a 5 cómo lo atendieron: al día siguiente de cada ticket que levanta (por correo o por llamada) y, si habló por teléfono con Mostrador, en una llamada automática. Si el promedio de la semana, con todas juntas, llega al mínimo, cobra el bono. Pensado para Mostrador.',
          campos: [
            { k: 'bono_atencion', l: 'Bono de la semana', pesos: true },
            { k: 'atencion_minima', l: 'Promedio mínimo', u: 'de 5', min: 1, max: 5, step: 0.1, ej: '4' },
          ],
        },
      ];
      return lista.filter(Boolean).map(s => ({ ...s, campos: s.campos.filter(Boolean) }));
    },
    ayudaCuota() {
      const { min_sales: cuota, base_salary: sueldo } = this.form;
      if (!cuota) return 'Es el mínimo de la semana y la cuota del pago.';
      const eq = this.equivalencia(cuota);
      return [eq && `Equivale a ${eq}.`, sueldo && `Cada punto arriba de la cuota se paga a ${this.dinero(sueldo / cuota)}.`].filter(Boolean).join(' ');
    },
  },
  watch: {
    // Al corregir, los avisos del intento anterior ya no aplican.
    form: { deep: true, handler() { this.ruleModal.error = ''; this.ruleModal.errores = {}; } },
  },
  mounted() {
    this.loadPermisos();
    this.loadRules();
    this.loadPending();
    this.loadLlamadas();
    this.cargarCatalogo('puestos', '/talento/api/reglas-desempeno/puestos');
    this.cargarCatalogo('penaltyTypes', '/talento/api/penalty-types', { active_only: 1 });
    this.cargarCatalogo('tiposOrden', '/talento/api/order-types');
  },
  methods: {
    formVacio() {
      return {
        name: '', baseRole: '', tieneMasRoles: false, otrosRoles: [], metric_type: 'tecnico',
        hora_entrada: '', penalty_type_id: null, active: true,
        ...Object.fromEntries(NUMERICOS.map(k => [k, null])),
      };
    },

    // ── Textos ──
    // Fechas de semana (sin hora): se toma el día tal cual, sin pasar por la zona horaria.
    fecha(d, conAnio = true) {
      const m = String(d ?? '').match(/^(\d{4})-(\d{2})-(\d{2})/);
      if (!m) return '—';
      return new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString('es-MX', { day: 'numeric', month: 'short', ...(conAnio && { year: 'numeric' }) });
    },
    semana(x) { return `${this.fecha(x.week_start, false)} – ${this.fecha(x.week_end)}`; },
    dinero(n) {
      return vacio(n) ? '—' : '$' + Number(n).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },
    nombreDe(x) {
      const u = x.colaborador?.user;
      return [u?.name, u?.father_last_name].filter(Boolean).join(' ') || 'Sin nombre';
    },
    unitLabel(m) { return METRICAS[m]?.unidad ?? 'unidades'; },
    // Nombre del puesto como en la ficha (un rol que ya no es puesto se muestra tal cual).
    puestoLabel(rol) { return this.puestos.find(p => p.value === rol)?.label ?? rol; },
    limites(prospectos, unidades, metrica) {
      return [
        metrica === 'ventas' && !vacio(prospectos) && `${prospectos} prospectos`,
        !vacio(unidades) && `${unidades} ${this.unitLabel(metrica)}`,
      ].filter(Boolean).join(' / ');
    },
    cuotaTexto(r) {
      const t = this.limites(r.min_prospects, r.min_sales, r.metric_type);
      if (!t) return '—';
      return r.metric_type === 'calidad_senal' ? `Penaliza desde ${t}` : t;
    },
    bonoTexto(r) {
      const t = this.limites(r.bonus_prospects_threshold, r.bonus_sales_threshold, r.metric_type);
      if (!t) return '—';
      return r.metric_type === 'calidad_senal' ? `Máximo ${t}` : `Desde ${t}`;
    },
    resultadoTexto(ev) {
      const m = ev.rule?.metric_type;
      const t = this.limites(ev.prospects_count, ev.sales_count, m);
      const minimo = m === 'calidad_senal' ? '' : [m === 'ventas' ? ev.rule?.min_prospects : null, ev.rule?.min_sales].filter(v => !vacio(v)).join(' / ');
      return minimo ? `${t} (mínimo ${minimo})` : t;
    },
    // A cuántas órdenes de cada tipo con puntos equivale la cuota: "8 Instalación nueva o 24 Soporte…".
    equivalencia(puntos) {
      return this.tiposOrden
        .filter(t => t.active && t.is_billable && Number(t.points) > 0)
        .sort((a, b) => Number(b.points) - Number(a.points))
        .map(t => `${+(puntos / Number(t.points)).toFixed(1)} de «${t.name}» (${Number(t.points)} pts)`)
        .join(' o ');
    },
    mensaje(e, respaldo) {
      const errores = e.response?.data?.errors;
      return (errores && Object.values(errores)[0]?.[0]) || e.response?.data?.message || respaldo;
    },
    otraPestana() {
      this.tab = this.tab === 'rules' ? 'pending' : 'rules';
      this.$nextTick(() => document.getElementById(`rd-tab-${this.tab}`)?.focus());
    },

    // ── Carga ──
    async loadPermisos() {
      try { this.permisos = await allViewHasPermission(); } catch { this.permisos = false; }
    },
    async cargarCatalogo(destino, url, params) {
      try { this[destino] = (await axios.get(url, { params })).data || []; } catch { this[destino] = []; }
    },
    async loadRules() {
      this.rulesError = '';
      this.loadingRules = !this.rules.length;
      try {
        this.rules = (await axios.get('/talento/api/reglas-desempeno')).data || [];
      } catch (e) {
        this.rulesError = 'No se pudieron cargar las reglas.';
      } finally { this.loadingRules = false; }
    },
    async loadPending() {
      this.pendingError = '';
      const [retardos, evaluaciones] = await Promise.allSettled([
        axios.get('/talento/api/reglas-desempeno/asistencia-pendientes'),
        axios.get('/talento/api/reglas-desempeno/evaluaciones', { params: { outcome: 'penalty_pending' } }),
      ]);
      if (retardos.status === 'fulfilled') this.asistenciaPendientes = retardos.value.data || [];
      if (evaluaciones.status === 'fulfilled') {
        this.pendingEvaluations = evaluaciones.value.data?.data || [];
        this.pendingTotal = evaluaciones.value.data?.total ?? this.pendingEvaluations.length;
      }
      if (retardos.status === 'rejected' || evaluaciones.status === 'rejected') {
        this.pendingError = 'No se pudieron cargar todos los pendientes.';
      }
      this.loadingPending = false;
    },
    aplicarLlamadas(data) {
      this.llamadas = { ...this.llamadas, cargado: true, puntos: data.puntos, guardado: data.puntos, contestan: data.contestan, cambios: data.cambios || [], error: '' };
    },
    async loadLlamadas() {
      try {
        this.aplicarLlamadas((await axios.get('/talento/api/reglas-desempeno/llamadas')).data);
      } catch (e) {
        this.llamadas.error = 'No se pudo leer cuántos puntos vale una llamada.';
      }
    },
    async guardarLlamadas() {
      if (!this.llamadas.cargado || this.llamadas.guardando || !this.llamadasCambiaron) return;
      this.llamadas.guardando = true;
      this.llamadas.error = '';
      try {
        this.aplicarLlamadas((await axios.put('/talento/api/reglas-desempeno/llamadas', { puntos: Number(this.llamadas.puntos) })).data);
        window.toastr?.success('Puntos por llamada guardados.');
      } catch (e) {
        this.llamadas.error = this.mensaje(e, 'No se pudo guardar.');
      } finally { this.llamadas.guardando = false; }
    },

    // ── Regla ──
    // Si hay campaña «Calificación de atención» activa. Se vuelve a ver cada vez: pudieron crearla en la otra pestaña.
    async cargarCalificacion() {
      try {
        const { data } = await axios.get('/talento/api/reglas-desempeno/calificacion');
        this.calificacion = data.disponible ? data : null;
      } catch { this.calificacion = null; }
    },
    abrirRegla(form, r = null) {
      this.cargarCalificacion();
      this.form = form;
      this.ruleModal = { show: true, id: r?.id ?? null, penaltyType: r?.penalty_type ?? null, inicial: JSON.stringify(form), saving: false, error: '', errores: {} };
      this.$nextTick(() => this.$refs.nombre?.focus({ preventScroll: true }));
    },
    openNewRule() { this.abrirRegla(this.formVacio()); },
    openEditRule(r) {
      const [baseRole = '', ...otros] = r.roles || [];
      this.abrirRegla({
        name: r.name, baseRole, tieneMasRoles: otros.length > 0, otrosRoles: otros,
        metric_type: r.metric_type ?? 'ventas',
        hora_entrada: r.hora_entrada ? String(r.hora_entrada).substring(0, 5) : '',
        penalty_type_id: r.penalty_type_id ?? null, active: !!r.active,
        ...Object.fromEntries(NUMERICOS.map(k => [k, vacio(r[k]) ? null : Number(r[k])])),
      }, r);
    },
    // La × y Escape avisan si hay cambios; «Cancelar» descarta sin preguntar.
    async cerrarRegla() {
      if (!this.ruleModal.show || this.ruleModal.saving) return;
      if (JSON.stringify(this.form) !== this.ruleModal.inicial) {
        const r = await Swal.fire({
          icon: 'question', title: '¿Descartar los cambios?', text: 'Lo que cambiaste en esta regla no se guardará.',
          showCancelButton: true, confirmButtonText: 'Descartar', cancelButtonText: 'Seguir editando',
        });
        if (!r.isConfirmed) return;
      }
      this.ruleModal.show = false;
    },
    errorDe(campo) { return this.ruleModal.errores[campo]?.[0] ?? ''; },
    mostrarErrores(errores, resumen) {
      this.ruleModal.errores = errores;
      this.ruleModal.error = resumen;
      this.$nextTick(() => {
        const campo = Object.keys(errores).map(k => document.getElementById(`rd-${k}`)).find(Boolean);
        campo?.focus();
      });
    },
    async saveRule() {
      if (this.ruleModal.saving) return;
      const f = this.form;
      const otros = f.otrosRoles.filter(r => r !== f.baseRole);
      const faltan = {};
      if (!f.name.trim()) faltan.name = ['Escribe el nombre de la regla.'];
      if (!f.baseRole) faltan.roles = ['Elige el puesto.'];
      if (f.tieneMasRoles && !otros.length) faltan.otrosRoles = ['Elige al menos otro puesto o quita la casilla de arriba.'];
      if (Object.keys(faltan).length) { this.mostrarErrores(faltan, 'Falta completar la regla.'); return; }

      const m = f.metric_type;
      const payload = {
        name: f.name.trim(), roles: f.tieneMasRoles ? [f.baseRole, ...otros] : [f.baseRole], metric_type: m,
        hora_entrada: f.hora_entrada || null, penalty_type_id: f.penalty_type_id, active: f.active,
        ...Object.fromEntries(NUMERICOS.map(k => [k, vacio(f[k]) ? null : f[k]])),
      };
      const limpiar = [
        ...(m !== 'tecnico' ? SOLO_TECNICO : []),
        ...(m !== 'ventas' ? ['min_prospects', 'bonus_prospects_threshold'] : []),
        m === 'calidad_senal' ? 'base_salary' : 'max_loss_db',
      ];
      limpiar.forEach(k => { payload[k] = null; });

      this.ruleModal.saving = true;
      this.ruleModal.error = '';
      this.ruleModal.errores = {};
      try {
        if (this.ruleModal.id) await axios.put(`/talento/api/reglas-desempeno/${this.ruleModal.id}`, payload);
        else await axios.post('/talento/api/reglas-desempeno', payload);
        this.ruleModal.show = false;
        window.toastr?.success('Regla guardada.');
        this.loadRules();
      } catch (e) {
        this.mostrarErrores(e.response?.data?.errors ?? {}, this.mensaje(e, 'No se pudo guardar la regla. Inténtalo de nuevo.'));
      } finally { this.ruleModal.saving = false; }
    },

    // ── Pendientes ──
    async resolverPendiente(id, url, pregunta, listo) {
      if (this.confirmingId) return;
      const r = await Swal.fire({ icon: 'warning', showCancelButton: true, cancelButtonText: 'Cancelar', confirmButtonColor: '#dc2626', ...pregunta });
      if (!r.isConfirmed) return;
      this.confirmingId = id;
      try {
        await axios.post(url);
        window.toastr?.success(listo);
        await this.loadPending();
      } catch (e) {
        Swal.fire({ icon: 'error', title: 'No se pudo guardar', text: this.mensaje(e, 'Inténtalo de nuevo.') });
      } finally { this.confirmingId = null; }
    },
    resolverDescuento(s, accion) {
      const nombre = this.nombreDe(s);
      const confirmar = accion === 'confirmar';
      return this.resolverPendiente('a' + s.id, `/talento/api/reglas-desempeno/asistencia/${s.id}/${accion}`, confirmar
        ? { title: `¿Descontar ${this.dinero(s.descuento_retardos)} a ${nombre}?`, text: `Por ${s.retardos} ${s.retardos === 1 ? 'retardo' : 'retardos'} en la semana ${this.semana(s)}. Se descuenta en esa semana.`, confirmButtonText: 'Sí, descontar' }
        : { title: '¿Descartar el descuento?', text: `Ya no se le cobrarán a ${nombre} los retardos de la semana ${this.semana(s)}.`, confirmButtonText: 'Sí, descartar' },
      confirmar ? 'Descuento confirmado.' : 'Descuento descartado.');
    },
    confirmPenalty(ev) {
      return this.resolverPendiente(ev.id, `/talento/api/reglas-desempeno/evaluaciones/${ev.id}/confirmar-penalizacion`, {
        title: `¿Descontar ${this.dinero(ev.penalty_amount)} a ${this.nombreDe(ev)}?`,
        text: `«${ev.penalty_type?.name ?? 'Penalización'}», semana ${this.semana(ev)}. El descuento se aplica de inmediato en esa semana.`,
        confirmButtonText: 'Sí, descontar',
      }, 'Penalización confirmada.');
    },
  },
};
</script>

<style scoped>
.rd-cabeza { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 16px; }
.rd-cabeza .tc-btn { flex-shrink: 0; }
.rd-texto { font-size: 13px; line-height: 1.5; max-width: 72ch; margin: 4px 0 0; }
/* Contraste de lectura (4.5:1): el rojo y el gris de la plantilla no llegan en claro ni dentro de la ventana en oscuro. */
.text-danger { color: var(--tc-bad) !important; }
.form-text { color: var(--tc-muted); }
.tc-dark .rd-form .rd-texto { color: #b6c0d0 !important; }
.rd-num { font-variant-numeric: tabular-nums; }
.rd-aviso { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.rd-acciones { display: flex; justify-content: flex-end; gap: 8px; }
.tc-btn { justify-content: center; gap: 6px; white-space: nowrap; }
/* Las burbujas flotantes (JARVIS, ayuda, teléfono) no deben tapar el último «Confirmar». */
#rd-panel-pending { padding-bottom: 80px; }
.tc-btn:focus-visible, .nav-link:focus-visible, .rd-sin-monto summary:focus-visible {
  outline: 2px solid var(--mn-principal, #1e88e5) !important;
  outline-offset: 2px;
}
.tc-dark input { color-scheme: dark; }

.rd-llamadas { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 16px 32px; padding: 20px; margin-top: 24px; }
.rd-llamadas-texto { flex: 1 1 320px; }
.rd-puntos { width: 110px; }

.rd-vacio { padding: 40px 16px; text-align: center; border: 1px dashed var(--tc-line); border-radius: 12px; }
.rd-esqueleto div { height: 52px; margin-bottom: 8px; border-radius: 8px; background: var(--tc-zebra); animation: rd-pulso 1.4s ease-in-out infinite; }
@keyframes rd-pulso { 50% { opacity: .5; } }

.rd-sin-monto { margin-top: 24px; font-size: 13px; }
.rd-sin-monto summary { cursor: pointer; font-weight: 600; width: fit-content; }
.rd-sin-monto ul { margin: 8px 0 0; padding: 0; list-style: none; }
.rd-sin-monto li { padding: 6px 0; border-bottom: 1px solid var(--tc-line); }

.rd-form fieldset { min-width: 0; }
.rd-form > fieldset + fieldset { margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--tc-line); }
.rd-form > fieldset > legend { float: left; width: 100%; margin: 0; font-size: 15px; font-weight: 700; color: var(--tc-ink); }
.rd-campos { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 16px; }
.rd-dos { grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); }
.rd-form > fieldset > legend + * { clear: both; }
.rd-form > fieldset > legend + .rd-campos, .rd-texto + .rd-campos, .rd-campana + .rd-campos { padding-top: 12px; }
.rd-campana { display: flex; gap: 10px; align-items: baseline; max-width: 72ch; margin-top: 12px; padding: 10px 14px; border-radius: 8px; background: rgba(127, 127, 127, .12); color: var(--tc-ink); font-size: 13px; line-height: 1.5; }
/* Con !important: el tema le quita el subrayado y, en oscuro, el color; sin eso no se ve que es una liga. */
.rd-campana a { font-weight: 600; text-decoration: underline !important; text-underline-offset: 3px; }
.rd-campana .fa { flex: none; width: 14px; color: var(--tc-muted); }
.rd-campana.is-activa .fa { color: var(--tc-ok, #15803d); }
.rd-ancho { grid-column: 1 / -1; }
.rd-otros { display: flex; flex-wrap: wrap; gap: 6px 20px; }
.rd-otros legend { float: none; margin: 0; font-size: 14px; line-height: 1.5; }
.rd-form .form-label { margin-bottom: 4px; }
.rd-activa { margin-top: 24px; }
.rd-error-pie { flex: 1 1 100%; font-size: 13px; }

@media (max-width: 767.98px) {
  .rd-cabeza { flex-direction: column; }
  .rd-tabla.table { box-shadow: none; }
  .rd-tabla.table thead { display: none; }
  .rd-tabla.table tbody, .rd-tabla.table tbody td { display: block; }
  .rd-tabla.table tbody tr { display: block; margin-bottom: 12px; padding: 12px 16px; border: 1px solid var(--tc-line); border-radius: 12px; }
  .rd-tabla.table tbody tr > td { padding: 5px 0; background: transparent; }
  .rd-tabla.table tbody td[data-label] { display: flex; justify-content: space-between; gap: 16px; text-align: right; }
  .rd-tabla.table tbody td[data-label]::before { content: attr(data-label); color: var(--tc-muted); font-weight: 400; text-align: left; }
  .rd-tabla.table tbody tr > td:last-child:not([data-label]) { padding-top: 10px; }
  .rd-tabla .tc-btn { min-height: 44px; flex: 1; width: 100%; }
}
@media (prefers-reduced-motion: reduce) {
  .rd-esqueleto div { animation: none; }
}
</style>
